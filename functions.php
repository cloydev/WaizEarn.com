<?php
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/shared/db-session.php';

// Shared translation helper. The mini app and dashboard both load this file,
// sometimes before lang.php, so the helper must be available here to prevent a
// fatal "undefined function __()" on wallet/registration error paths.
if (!function_exists('__')) {
    function __(string $key, array $replace = []): string {
        static $catalogs = [];
        $lang = strtolower(trim((string) ($_SESSION['language'] ?? $_COOKIE['waiz_language'] ?? 'english')));
        if (!isset($catalogs[$lang])) {
            if (!function_exists('loadLanguage')) {
                require_once __DIR__ . '/lang.php';
            }
            $catalogs[$lang] = function_exists('loadLanguage') ? loadLanguage($lang) : [];
        }
        $text = (string) ($catalogs[$lang][$key] ?? $key);
        foreach ($replace as $name => $value) {
            $text = str_replace(['{' . $name . '}', ':' . $name], (string) $value, $text);
        }
        return $text;
    }
}

// DB + app constants are defined FIRST, before the session bootstrap below, so a
// failure in session setup can never leave functions.php partially loaded with
// these undefined (which caused "Undefined constant DB_HOST" on getDB()). Each is
// guarded so a double include cannot fatally redefine them.
if (!defined('DB_LOCAL_HOST'))   define('DB_LOCAL_HOST', 'localhost');
// LOCAL: the imported copy of production under the production name (see
// learnify/functions.php). getDB() falls back to demo_db when it is missing.
if (!defined('DB_LOCAL_NAME'))   define('DB_LOCAL_NAME', 'u450699559_waiz_ding');
if (!defined('DB_LOCAL_USER'))   define('DB_LOCAL_USER', 'root');
if (!defined('DB_LOCAL_PASS'))   define('DB_LOCAL_PASS', '');
if (!defined('DB_HOST'))         define('DB_HOST', 'localhost');
if (!defined('DB_FALLBACK_HOST')) define('DB_FALLBACK_HOST', 'srv1987.hstgr.io');
if (!defined('DB_NAME'))         define('DB_NAME', 'u450699559_waiz_ding');
if (!defined('DB_USER'))         define('DB_USER', 'u450699559_newwaiz');
if (!defined('DB_PASS'))         define('DB_PASS', 'Kzenjutsu.27');
if (!defined('DB_CHARSET'))      define('DB_CHARSET', 'utf8mb4');
if (!defined('ADMIN_PIN'))       define('ADMIN_PIN', '102317');
// Hidden portal doors. dashboard.php / agent.php return a plain 404 unless the
// visitor already holds a dashboard session OR arrives through these secret
// paths (rewritten in .htaccess):
//   Admin: https://waizearn.com/admin52193847706314
//   Agent: https://waizearn.com/agent91480273655092
// Public origin for 3rd-party callbacks (Monetag postbacks, webhooks). Never
// use HTTP_HOST for these - on localhost that produces an unreachable URL.
if (!defined('WAIZ_PUBLIC_ORIGIN')) define('WAIZ_PUBLIC_ORIGIN', getenv('WAIZ_PUBLIC_ORIGIN') ?: 'https://waizearn.com');
if (!defined('WAIZ_ADMIN_URL_KEY')) define('WAIZ_ADMIN_URL_KEY', 'admin52193847706314');
if (!defined('WAIZ_AGENT_URL_KEY')) define('WAIZ_AGENT_URL_KEY', 'agent91480273655092');
if (!defined('WAIZ_RANKING_CYCLES_ENABLED')) define('WAIZ_RANKING_CYCLES_ENABLED', false);
// MINI-APP database (waizapp). The admin DASHBOARD manages this DB; the public main
// site (login + transfer) keeps using the legacy website DB (waiz_ding) above.
if (!defined('MINI_DB_NAME'))       define('MINI_DB_NAME', 'u450699559_waizapp');
if (!defined('MINI_DB_USER'))       define('MINI_DB_USER', 'u450699559_miniwaiz');
if (!defined('MINI_DB_PASS'))       define('MINI_DB_PASS', 'Kzenjutsu.27');
if (!defined('MINI_DB_LOCAL_NAME')) define('MINI_DB_LOCAL_NAME', 'demo_db');

// Optional local secrets (SMTP credentials, mail-relay secret, etc.). Kept under
// /protected so they are never web-served or committed. Safe to be missing.
if (is_file(__DIR__ . '/protected/config.local.php')) {
    require_once __DIR__ . '/protected/config.local.php';
}

function ensureWaizDbConstants(): void {
    if (!defined('DB_LOCAL_HOST'))    define('DB_LOCAL_HOST', 'localhost');
    if (!defined('DB_LOCAL_NAME'))    define('DB_LOCAL_NAME', 'u450699559_waiz_ding');
    if (!defined('DB_LOCAL_USER'))    define('DB_LOCAL_USER', 'root');
    if (!defined('DB_LOCAL_PASS'))    define('DB_LOCAL_PASS', '');
    if (!defined('DB_HOST'))          define('DB_HOST', 'localhost');
    if (!defined('DB_FALLBACK_HOST')) define('DB_FALLBACK_HOST', 'srv1987.hstgr.io');
    if (!defined('DB_NAME'))          define('DB_NAME', 'u450699559_waiz_ding');
    if (!defined('DB_USER'))          define('DB_USER', 'u450699559_newwaiz');
    if (!defined('DB_PASS'))          define('DB_PASS', 'Kzenjutsu.27');
    if (!defined('DB_CHARSET'))       define('DB_CHARSET', 'utf8mb4');
    if (!defined('WAIZ_RANKING_CYCLES_ENABLED')) define('WAIZ_RANKING_CYCLES_ENABLED', false);
    if (!defined('MINI_DB_NAME'))       define('MINI_DB_NAME', 'u450699559_waizapp');
    if (!defined('MINI_DB_USER'))       define('MINI_DB_USER', 'u450699559_miniwaiz');
    if (!defined('MINI_DB_PASS'))       define('MINI_DB_PASS', 'Kzenjutsu.27');
    if (!defined('MINI_DB_LOCAL_NAME')) define('MINI_DB_LOCAL_NAME', 'demo_db');
}

// Gzip every PHP response when the web server itself does not compress.
// The homepage HTML is ~600KB raw; this cuts it ~80% on slow connections.
// mod_deflate skips responses that already carry Content-Encoding, so this
// can never double-compress.
if (PHP_SAPI !== 'cli' && !headers_sent() && extension_loaded('zlib')
    && !ini_get('zlib.output_compression')
    && strpos((string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') !== false) {
    @ini_set('zlib.output_compression', '1');
}

/*
 * The public website opts out of the automatic session for anonymous GETs
 * by defining WAIZ_SKIP_AUTO_SESSION before including this file. A session
 * file costs an inode and lives thirty days; a visitor who only reads the
 * marketing page never touches it, and at scale those files are what fill
 * the hosting quota.
 *
 * The Mini Apps never define it, so their behaviour here is unchanged:
 * they authenticate on first load and genuinely need the session.
 */
if (session_status() === PHP_SESSION_NONE
    && !(defined('WAIZ_SKIP_AUTO_SESSION') && WAIZ_SKIP_AUTO_SESSION)) {
    $sessionPath = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessionPath)) {
        @mkdir($sessionPath, 0775, true);
    }
    // is_writable() alone is not enough: a full disk or a stale ACL still makes
    // session_start() fail with "open(... sess_xxx) failed". Probe an actual
    // write and fall back to the system temp dir when it does not stick.
    $sessionUsable = false;
    if (is_dir($sessionPath) && is_writable($sessionPath)) {
        $probe = $sessionPath . DIRECTORY_SEPARATOR . '.probe';
        if (@file_put_contents($probe, '1') !== false) { @unlink($probe); $sessionUsable = true; }
    }
    if ($sessionUsable) {
        session_save_path($sessionPath);
    } else {
        $fallback = sys_get_temp_dir();
        if (is_dir($fallback) && is_writable($fallback)) session_save_path($fallback);
        error_log('Session path not writable, falling back: ' . $sessionPath);
    }
    $sessionLifetime = 60 * 60 * 24 * 30;
    ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => $sessionLifetime,
        'path' => '/',
        'domain' => '',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    @session_start();

    // Custom save paths get no PHP garbage collection at all, so session files
    // accumulate until the hosting inode quota fills. Sweep occasionally.
    require_once __DIR__ . '/shared/session-gc.php';
    waizMaybeSweepSessions();
    waizDiscardEmptySessionAtShutdown();
}

function getGoogleClientId(): string {
    $clientId = trim((string) getenv('WAIZ_GOOGLE_CLIENT_ID'));
    if ($clientId !== '') {
        return $clientId;
    }
    return '757219126931-r5q2ms34k6onfjj984a3ni9bjk2nr5iv.apps.googleusercontent.com';
}

if (!function_exists('regenerateSessionForLogin')) {
    /**
     * Regenerate the PHP session ID on a successful login (prevents session
     * fixation) while keeping the current $_SESSION data. Called by the main
     * landing's `login` and `google_login` actions. Safe no-op if no session is
     * active, and never fatals — a regenerate hiccup must not break sign-in.
     */
    function regenerateSessionForLogin(): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            try { session_regenerate_id(true); } catch (Throwable $e) { /* ignore */ }
        }
    }
}

// Ensure upload directories exist — at the web root, which is where every
// uploads/* URL is served from. These paths used to be relative to the working
// directory, and getDB() calls this on every connection, so each entry point
// that touched the database (app/, app/api/, dashboard/, dashboard/api/,
// tracearn/, the test folders) grew its own empty copy of the tree: about a
// hundred empty directories, every one an inode, none ever used. The upload
// writers create their own target directory, so nothing relied on those copies.
function ensureUploadDirs(): void {
    $root = __DIR__ . '/';
    $dirs = [
        'uploads/',
        'uploads/avatars/',
        'uploads/proofs/',
        'uploads/withdrawal_proofs/',
        'uploads/tasks/',
        'uploads/floating/',
        'uploads/level_max_proofs/',
        'uploads/posts/',
        'uploads/linktree/',
        'images/'
    ];
    foreach ($dirs as $dir) {
        if (!is_dir($root . $dir)) {
            mkdir($root . $dir, 0775, true);
        }
    }
}

function getBaseUrl(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost'));
    if ($host === '') {
        $host = 'localhost';
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $basePath = '';
    if ($scriptName !== '') {
        $dir = rtrim(dirname($scriptName), '/');
        if ($dir !== '.' && $dir !== '' && $dir !== '/') {
            $basePath = $dir;
        }
    }

    return $scheme . '://' . $host . ($basePath !== '' ? $basePath : '');
}

function exitDatabaseFailure(string $error = ''): void {
    $message = 'Database connection failed.';
    if ($error !== '') {
        $message .= ' ' . $error;
    }

    if (PHP_SAPI !== 'cli' && isset($_POST['action'])) {
        header('Content-Type: application/json');
        die(json_encode(['ok' => false, 'msg' => $message], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    http_response_code(500);
    exit($message);
}

// Get PDO connection
function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    ensureWaizDbConstants();

    $isLocalRequest = PHP_SAPI === 'cli'
        || in_array(strtolower((string) ($_SERVER['SERVER_NAME'] ?? '')), ['localhost', '127.0.0.1'], true)
        || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? ''));

    // The admin DASHBOARD will manage the MINI-APP database (waizapp) once the
    // migration is live. STAGED OFF for now ($useMini = false) so everything stays
    // on waiz_ding until the waizapp schema is imported — flip to the in_array()
    // check below to enable the dashboard→waizapp routing.
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $useMini = false; // TODO: enable after waizapp schema import: in_array($script, ['dashboard.php', 'api.php'], true);
    $dbName  = $useMini ? MINI_DB_NAME : DB_NAME;
    $dbUser  = $useMini ? MINI_DB_USER : DB_USER;
    $dbPass  = $useMini ? MINI_DB_PASS : DB_PASS;
    $dbLocal = $useMini ? MINI_DB_LOCAL_NAME : DB_LOCAL_NAME;

    $candidates = [];
    if ($isLocalRequest) {
        // The local copy of production first, then the old demo database — so a
        // machine without the import still runs locally instead of falling
        // through to the production host below.
        foreach (array_unique([$dbLocal, 'demo_db']) as $localName) {
            $candidates[] = [
                'label' => 'local',
                'host' => DB_LOCAL_HOST,
                'name' => $localName,
                'user' => DB_LOCAL_USER,
                'pass' => DB_LOCAL_PASS,
            ];
        }
    }
    $candidates[] = [
        'label' => 'primary',
        'host' => DB_HOST,
        'name' => $dbName,
        'user' => $dbUser,
        'pass' => $dbPass,
    ];
    if (defined('DB_FALLBACK_HOST') && DB_FALLBACK_HOST !== DB_HOST) {
        $candidates[] = [
            'label' => 'fallback',
            'host' => DB_FALLBACK_HOST,
            'name' => $dbName,
            'user' => $dbUser,
            'pass' => $dbPass,
        ];
    }

    $errors = [];
    foreach ($candidates as $cfg) {
        $dsn = 'mysql:host=' . $cfg['host'] . ';dbname=' . $cfg['name'] . ';charset=' . DB_CHARSET;
        try {
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 3,
            ];
            // On Windows the generic PDO timeout does not reliably cap a
            // mysqlnd TCP handshake. Use the MySQL-specific option as well so
            // a dead fallback host cannot hold the dashboard for 600 seconds.
            if (defined('PDO::MYSQL_ATTR_CONNECT_TIMEOUT')) $options[PDO::MYSQL_ATTR_CONNECT_TIMEOUT] = 3;
            $pdo = new WaizPDO($dsn, $cfg['user'], $cfg['pass'], $options);
            waizDbSessionInit($pdo);
            break;
        } catch (PDOException $e) {
            // Keep every candidate's failure so the surfaced message shows the real
            // root cause (e.g. the primary/localhost attempt), not just the last host
            // tried. Access-denied here means the MySQL user/password is wrong or the
            // connecting IP isn't granted remote access — fix the credentials in the
            // DB_* constants above or enable Remote MySQL in the host panel.
            $errors[] = $cfg['label'] . " (host={$cfg['host']}) failed: " . $e->getMessage();
            $pdo = null;
        }
    }

    if (!$pdo) {
        error_log('getDB() exhausted all candidates: ' . implode(' | ', $errors));
        exitDatabaseFailure(implode(' | ', $errors));
    }

    ensureUploadDirs();
    ensureSchema($pdo);
    return $pdo;
}

function getMiniAppDB(): ?PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    ensureWaizDbConstants();

    $isLocalRequest = PHP_SAPI === 'cli'
        || in_array(strtolower((string) ($_SERVER['SERVER_NAME'] ?? '')), ['localhost', '127.0.0.1'], true)
        || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? ''));

    $candidates = [];
    if ($isLocalRequest) {
        $candidates[] = ['host' => DB_LOCAL_HOST, 'name' => MINI_DB_LOCAL_NAME, 'user' => DB_LOCAL_USER, 'pass' => DB_LOCAL_PASS];
    }
    $candidates[] = ['host' => DB_HOST, 'name' => MINI_DB_NAME, 'user' => MINI_DB_USER, 'pass' => MINI_DB_PASS];
    if (defined('DB_FALLBACK_HOST') && DB_FALLBACK_HOST !== DB_HOST) {
        $candidates[] = ['host' => DB_FALLBACK_HOST, 'name' => MINI_DB_NAME, 'user' => MINI_DB_USER, 'pass' => MINI_DB_PASS];
    }

    foreach ($candidates as $c) {
        try {
            $dsn = 'mysql:host=' . $c['host'] . ';dbname=' . $c['name'] . ';charset=' . DB_CHARSET;
            $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            waizDbSessionInit($pdo, null);
            return $pdo;
        } catch (Throwable $e) {}
    }
    error_log('getMiniAppDB(): could not connect to mini app DB.');
    return null;
}

function getSchemaSyncCacheFile(): string {
    return __DIR__ . DIRECTORY_SEPARATOR . '.schema-sync.cache';
}

function shouldRunSchemaSync(int $ttl = 3600): bool {
    $cacheFile = getSchemaSyncCacheFile();
    if (!is_file($cacheFile)) {
        return true;
    }
    $lastRun = @filemtime($cacheFile);
    if ($lastRun === false) {
        return true;
    }
    return (time() - $lastRun) >= $ttl;
}

function markSchemaSyncComplete(): void {
    $cacheFile = getSchemaSyncCacheFile();
    if (!is_file($cacheFile)) {
        @file_put_contents($cacheFile, (string) time(), LOCK_EX);
        return;
    }
    @touch($cacheFile);
}

function ensureQuizTables(PDO $pdo): void {
    // Run the DDL at most once per request. CREATE/ALTER cause an implicit COMMIT in
    // MySQL, so calling this inside an open transaction (e.g. from quizGetQuestionById
    // during quizSubmitAnswer) would silently end the transaction and make the later
    // commit() throw "no active transaction" → "Quiz answer could not be saved".
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS quiz_questions (
            id INT(11) NOT NULL,
            type VARCHAR(40) NOT NULL,
            category VARCHAR(120) DEFAULT '',
            question TEXT NOT NULL,
            choices_json LONGTEXT DEFAULT NULL,
            answer VARCHAR(255) NOT NULL,
            answer_text VARCHAR(255) DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            bank VARCHAR(20) NOT NULL DEFAULT 'general',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_quiz_questions_active_id (active, id),
            KEY idx_quiz_questions_bank (bank, active, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    // Self-heal older installs that pre-date the per-bank partition. The Hard Quiz
    // draws only from bank='hard'; every existing/general question stays 'general'.
    ensureColumns($pdo, 'quiz_questions', [
        'bank' => "ALTER TABLE quiz_questions ADD COLUMN bank VARCHAR(20) NOT NULL DEFAULT 'general' AFTER active",
    ]);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_quiz_sessions (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            difficulty VARCHAR(20) NOT NULL,
            question_ids TEXT NOT NULL,
            current_index INT(11) NOT NULL DEFAULT 0,
            correct_count INT(11) NOT NULL DEFAULT 0,
            points_earned INT(11) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_quiz_user_status (user_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    seedQuizQuestionsFromJson($pdo);
    seedHardQuizQuestionsFromJson($pdo);
    seedChallengerQuizQuestionsFromJson($pdo);
}



function schemaNeedsCriticalUserSync(PDO $pdo): bool {
    /*
     * "Is the schema still complete?" costs ~150 ms of information_schema and
     * SHOW COLUMNS lookups, and it ran on every request. A clean verdict is
     * remembered for ten minutes, keyed to this file's own mtime — uploading a
     * build that demands a new column changes the mtime and forces a re-check
     * on the very next request. A dirty verdict is never cached.
     */
    $stamp = __DIR__ . DIRECTORY_SEPARATOR . '.schema-critical-ok.cache';
    $sig = (string) @filemtime(__FILE__);
    $seenAt = @filemtime($stamp);
    if ($seenAt !== false && (time() - $seenAt) < 600 && @file_get_contents($stamp) === $sig) {
        return false;
    }
    $needs = schemaNeedsCriticalUserSyncUncached($pdo);
    if (!$needs) @file_put_contents($stamp, $sig);
    return $needs;
}

function schemaNeedsCriticalUserSyncUncached(PDO $pdo): bool {
    if (!tableExists($pdo, 'users')) {
        return false;
    }

    foreach (['email', 'google_id', 'auth_provider', 'email_verified', 'tokens', 'brainpass', 'brainpass_recharged_at'] as $column) {
        if (!tableHasColumn($pdo, 'users', $column)) {
            return true;
        }
    }

    if (!tableHasColumn($pdo, 'users', 'password_needs_setup')) {
        return true;
    }

    // Welcome-bonus / username onboarding columns must exist before login flows run.
    foreach (['username_needs_setup', 'welcome_bonus_claimed_at'] as $column) {
        if (!tableHasColumn($pdo, 'users', $column)) {
            return true;
        }
    }

    // Rank system columns/table must exist before rank UI and claims run.
    foreach (['badge_color', 'badge_effect'] as $column) {
        if (!tableHasColumn($pdo, 'users', $column)) {
            return true;
        }
    }
    if (!tableExists($pdo, 'user_rank_claims')) {
        return true;
    }

    // A fresh import of the clean dump lacks these tables — force a re-sync
    // immediately instead of waiting for the schema cache TTL to expire.
    foreach (['task_submissions', 'referral_level_rewards', 'level_max_requests', 'user_wallets', 'user_spin_state', 'user_quiz_sessions', 'quiz_questions', 'user_daily_missions'] as $table) {
        if (!tableExists($pdo, $table)) {
            return true;
        }
    }

    if (tableExists($pdo, 'user_spin_state') && !tableHasColumn($pdo, 'user_spin_state', 'invite_offset')) {
        return true;
    }

    if (!tableColumnAllowsNull($pdo, 'users', 'phone')) {
        return true;
    }

    if (!tableColumnAllowsNull($pdo, 'users', 'wallet_number')) {
        return true;
    }

    return false;
}

// Reset avatar references whose uploaded file no longer exists on disk (e.g.
// a DB imported without the uploads/ folder), so every avatar emitter — feeds,
// rankings, top earners, profile — stops sending browsers to dead URLs (404s).
function cleanupMissingAvatarFiles(PDO $pdo): void {
    try {
        $stmt = $pdo->query("
            SELECT id, avatar
            FROM users
            WHERE avatar IS NOT NULL
              AND avatar NOT IN ('', 'default')
              AND avatar NOT LIKE 'http%'
            LIMIT 1000
        ");
        // A database restored without its files (a local copy of production, a
        // fresh host) has EVERY avatar missing at once. Resetting them all is not
        // cleanup, it is data loss that no later upload can undo — so do nothing
        // unless the avatar store is actually present.
        $hasFiles = static function (string $dir): bool {
            if (!is_dir($dir)) return false;
            foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $f) {
                $n = $f->getFilename();
                if ($f->isFile() && $n[0] !== '.' && strcasecmp($n, 'index.html') !== 0) return true;
            }
            return false;
        };
        if (!$hasFiles(__DIR__ . '/uploads/avatars') && !$hasFiles(__DIR__ . '/learnify/uploads/avatars')) {
            return;
        }

        $reset = [];
        foreach ($stmt->fetchAll() as $row) {
            $path = str_replace('\\', '/', (string) $row['avatar']);
            $rel = ltrim($path, '/');
            if (strpos($path, '..') !== false) {
                $reset[] = (int) $row['id'];
                continue;
            }
            // Learnify avatars uploaded between 2026-08-22 and 2026-09-11 sit in
            // learnify/uploads/ until tools/move-stray-uploads.php moves them.
            // They are real files; this sweep must not reset them.
            $exists = is_file(__DIR__ . '/' . $rel)
                || (str_starts_with($rel, 'uploads/') && is_file(__DIR__ . '/learnify/' . $rel));
            if (!$exists) {
                $reset[] = (int) $row['id'];
            }
        }
        if ($reset) {
            $pdo->exec("UPDATE users SET avatar = 'default' WHERE id IN (" . implode(',', $reset) . ")");
        }
    } catch (Throwable $e) {
        // Best effort; missing avatars retry on the next schema sync.
    }
}

function ensureSchema(PDO $pdo): void {
    static $done = false;
    if ($done) {
        return;
    }

    removeDisabledRankingCycleSchema($pdo);

    if (!shouldRunSchemaSync() && !schemaNeedsCriticalUserSync($pdo) && tableExists($pdo, 'linktree_pages') && tableExists($pdo, 'linktree_links')) {
        $done = true;
        return;
    }

    try {
        ensureCoreTables($pdo);
        ensureWaizAdSettingsSchema($pdo);

        if (tableExists($pdo, 'users')) {
            // First deploy of the rank system: migrate legacy levels after the columns land.
            $rankMigrationNeeded = !tableHasColumn($pdo, 'users', 'badge_color');
            ensureColumns($pdo, 'users', [
                'email' => "ALTER TABLE users ADD COLUMN email VARCHAR(190) DEFAULT NULL AFTER username",
                'google_id' => "ALTER TABLE users ADD COLUMN google_id VARCHAR(191) DEFAULT NULL AFTER email",
                'auth_provider' => "ALTER TABLE users ADD COLUMN auth_provider VARCHAR(30) NOT NULL DEFAULT 'local' AFTER google_id",
                'email_verified' => "ALTER TABLE users ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER auth_provider",
                'password_needs_setup' => "ALTER TABLE users ADD COLUMN password_needs_setup TINYINT(1) NOT NULL DEFAULT 0 AFTER email_verified",
                'username_needs_setup' => "ALTER TABLE users ADD COLUMN username_needs_setup TINYINT(1) NOT NULL DEFAULT 0 AFTER password_needs_setup",
                'welcome_bonus_claimed_at' => "ALTER TABLE users ADD COLUMN welcome_bonus_claimed_at DATETIME DEFAULT NULL AFTER username_needs_setup",
                'tokens' => "ALTER TABLE users ADD COLUMN tokens INT(11) NOT NULL DEFAULT 0 AFTER points",
                'wallet_method' => "ALTER TABLE users ADD COLUMN wallet_method VARCHAR(50) DEFAULT 'GCash'",
                'wallet_name' => "ALTER TABLE users ADD COLUMN wallet_name VARCHAR(255) DEFAULT NULL",
                'wallet_number' => "ALTER TABLE users ADD COLUMN wallet_number VARCHAR(128) DEFAULT NULL",
                'tasks_earned_points' => "ALTER TABLE users ADD COLUMN tasks_earned_points INT(11) NOT NULL DEFAULT 0",
                'successful_invites' => "ALTER TABLE users ADD COLUMN successful_invites INT(11) NOT NULL DEFAULT 0",
                'level_2_claimed' => "ALTER TABLE users ADD COLUMN level_2_claimed TINYINT(1) NOT NULL DEFAULT 0",
                'level_3_claimed' => "ALTER TABLE users ADD COLUMN level_3_claimed TINYINT(1) NOT NULL DEFAULT 0",
                'level_4_claimed' => "ALTER TABLE users ADD COLUMN level_4_claimed TINYINT(1) NOT NULL DEFAULT 0",
                'level_5_claimed' => "ALTER TABLE users ADD COLUMN level_5_claimed TINYINT(1) NOT NULL DEFAULT 0",
                'level_max_claimed' => "ALTER TABLE users ADD COLUMN level_max_claimed TINYINT(1) NOT NULL DEFAULT 0",
                'ranking_cooldown_until' => "ALTER TABLE users ADD COLUMN ranking_cooldown_until DATETIME DEFAULT NULL",
                'active_room_id' => "ALTER TABLE users ADD COLUMN active_room_id INT(11) NOT NULL DEFAULT 0",
                'last_viewed_points_history' => "ALTER TABLE users ADD COLUMN last_viewed_points_history DATETIME DEFAULT NULL",
                'last_viewed_redeem_tx' => "ALTER TABLE users ADD COLUMN last_viewed_redeem_tx DATETIME DEFAULT NULL",
                'last_viewed_my_posts' => "ALTER TABLE users ADD COLUMN last_viewed_my_posts DATETIME DEFAULT NULL",
                'last_viewed_task_updates' => "ALTER TABLE users ADD COLUMN last_viewed_task_updates DATETIME DEFAULT NULL",
                'last_viewed_guide_cards' => "ALTER TABLE users ADD COLUMN last_viewed_guide_cards LONGTEXT DEFAULT NULL",
                'posting_suspended_until' => "ALTER TABLE users ADD COLUMN posting_suspended_until DATETIME DEFAULT NULL",
                'tokens_earned_from_invites' => "ALTER TABLE users ADD COLUMN tokens_earned_from_invites INT(11) NOT NULL DEFAULT 0",
                'token_3d' => "ALTER TABLE users ADD COLUMN token_3d INT(11) NOT NULL DEFAULT 0",
                'token_15d' => "ALTER TABLE users ADD COLUMN token_15d INT(11) NOT NULL DEFAULT 0",
                'daily_checkin_cycle_start' => "ALTER TABLE users ADD COLUMN daily_checkin_cycle_start DATE DEFAULT NULL",
                'daily_checkin_claimed_mask' => "ALTER TABLE users ADD COLUMN daily_checkin_claimed_mask INT(11) NOT NULL DEFAULT 0",
                'daily_checkin_last_claim_date' => "ALTER TABLE users ADD COLUMN daily_checkin_last_claim_date DATE DEFAULT NULL",
                'dashboard_role' => "ALTER TABLE users ADD COLUMN dashboard_role VARCHAR(20) NOT NULL DEFAULT 'user'",
                'ui_theme' => "ALTER TABLE users ADD COLUMN ui_theme VARCHAR(10) NOT NULL DEFAULT 'dark'",
                'dashboard_password' => "ALTER TABLE users ADD COLUMN dashboard_password VARCHAR(255) DEFAULT NULL",
                'waiz_code_progress_count' => "ALTER TABLE users ADD COLUMN waiz_code_progress_count INT(11) NOT NULL DEFAULT 0",
                'waiz_code_total_claimed' => "ALTER TABLE users ADD COLUMN waiz_code_total_claimed INT(11) NOT NULL DEFAULT 0",
                'waiz_cash' => "ALTER TABLE users ADD COLUMN waiz_cash DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                'level' => "ALTER TABLE users ADD COLUMN level INT(11) NOT NULL DEFAULT 1",
                'xp' => "ALTER TABLE users ADD COLUMN xp INT(11) NOT NULL DEFAULT 0",
                'badge_color' => "ALTER TABLE users ADD COLUMN badge_color VARCHAR(16) NOT NULL DEFAULT 'auto'",
                'badge_effect' => "ALTER TABLE users ADD COLUMN badge_effect VARCHAR(16) NOT NULL DEFAULT 'auto'",
                'brainpass' => "ALTER TABLE users ADD COLUMN brainpass INT(11) NOT NULL DEFAULT 25",
                'brainpass_recharged_at' => "ALTER TABLE users ADD COLUMN brainpass_recharged_at DATETIME DEFAULT NULL",
                'bp_claim_date' => "ALTER TABLE users ADD COLUMN bp_claim_date DATE DEFAULT NULL",
                'bp_claim_count' => "ALTER TABLE users ADD COLUMN bp_claim_count INT(11) NOT NULL DEFAULT 0",
                'fb_group_claimed' => "ALTER TABLE users ADD COLUMN fb_group_claimed TINYINT(1) NOT NULL DEFAULT 0",
            ]);
            if ($rankMigrationNeeded) {
                migrateLegacyLevelsToRanks($pdo);
            }
            try {
                $pdo->exec("ALTER TABLE users MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
            try {
                $pdo->exec("ALTER TABLE users MODIFY phone VARCHAR(15) DEFAULT NULL");
            } catch (Exception $e) {}
            try {
                $pdo->exec("ALTER TABLE users MODIFY wallet_number VARCHAR(128) DEFAULT NULL");
            } catch (Exception $e) {}
            try {
                $pdo->exec("UPDATE users SET language = LOWER(language) WHERE language IS NOT NULL");
            } catch (Exception $e) {}
            try {
                $pdo->exec("UPDATE users SET language = 'tagalog' WHERE LOWER(COALESCE(language, '')) IN ('bisaya', 'cebuano', 'ceb')");
            } catch (Exception $e) {}
            try {
                $pdo->exec("UPDATE users SET password_needs_setup = 1 WHERE COALESCE(auth_provider, 'local') = 'google' AND (password_needs_setup IS NULL OR password_needs_setup = 0)");
            } catch (Exception $e) {}
            normalizeUserWalletNumbers($pdo);
            ensureTableIndex($pdo, 'users', 'uniq_users_phone', "ALTER TABLE users ADD UNIQUE KEY uniq_users_phone (phone)");
            ensureTableIndex($pdo, 'users', 'uniq_users_email', "ALTER TABLE users ADD UNIQUE KEY uniq_users_email (email)");
            ensureTableIndex($pdo, 'users', 'uniq_users_google_id', "ALTER TABLE users ADD UNIQUE KEY uniq_users_google_id (google_id)");
            ensureTableIndex($pdo, 'users', 'uniq_users_wallet_number', "ALTER TABLE users ADD UNIQUE KEY uniq_users_wallet_number (wallet_number)");
            ensureTableIndex($pdo, 'users', 'idx_users_status_last_seen', "ALTER TABLE users ADD KEY idx_users_status_last_seen (status, last_seen)");
            cleanupMissingAvatarFiles($pdo);
        }

        ensureNotificationsTable($pdo);

        if (tableExists($pdo, 'points_history')) {
            ensureColumns($pdo, 'points_history', [
                'admin_note' => "ALTER TABLE points_history ADD COLUMN admin_note TEXT DEFAULT NULL AFTER reason_detail",
                'submission_id' => "ALTER TABLE points_history ADD COLUMN submission_id INT(11) DEFAULT NULL AFTER task_id",
            ]);
            repairLegacyAutoIncrementTable($pdo, 'points_history');
            // Weekly top-earners window scans by date.
            ensureTableIndex($pdo, 'points_history', 'idx_points_history_created_status', "ALTER TABLE points_history ADD KEY idx_points_history_created_status (created_at, status)");
        }

        if (tableExists($pdo, 'waiz_cash_transactions')) {
            ensureTableIndex($pdo, 'waiz_cash_transactions', 'idx_wct_created_type', "ALTER TABLE waiz_cash_transactions ADD KEY idx_wct_created_type (created_at, type)");
        }

        if (tableExists($pdo, 'referrals')) {
            ensureColumns($pdo, 'referrals', [
                'rewarded' => "ALTER TABLE referrals ADD COLUMN rewarded TINYINT(1) NOT NULL DEFAULT 0 AFTER referred_id",
                'bonus_500_granted' => "ALTER TABLE referrals ADD COLUMN bonus_500_granted TINYINT(1) NOT NULL DEFAULT 0 AFTER rewarded",
                'points_reward_units_granted' => "ALTER TABLE referrals ADD COLUMN points_reward_units_granted INT(11) DEFAULT NULL AFTER bonus_500_granted",
                'points_reward_paid' => "ALTER TABLE referrals ADD COLUMN points_reward_paid INT(11) DEFAULT NULL AFTER points_reward_units_granted",
            ]);
            try {
                $pdo->exec("ALTER TABLE referrals MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
        }

        if (tableExists($pdo, 'level_max_requests')) {
            ensureColumns($pdo, 'level_max_requests', [
                'updated_at' => "ALTER TABLE level_max_requests ADD COLUMN updated_at DATETIME DEFAULT NULL AFTER created_at",
            ]);
            try {
                $pdo->exec("ALTER TABLE level_max_requests MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
        }

        if (tableExists($pdo, 'tasks')) {
            ensureColumns($pdo, 'tasks', [
                'tokens' => "ALTER TABLE tasks ADD COLUMN tokens INT(11) NOT NULL DEFAULT 1 AFTER points",
                'admin_invitation_id' => "ALTER TABLE tasks ADD COLUMN admin_invitation_id VARCHAR(120) DEFAULT NULL AFTER instructions",
                'required_level' => "ALTER TABLE tasks ADD COLUMN required_level INT(11) NOT NULL DEFAULT 1 AFTER admin_invitation_id",
                'promote_requirement_type' => "ALTER TABLE tasks ADD COLUMN promote_requirement_type VARCHAR(20) DEFAULT NULL AFTER required_level",
                'promote_requirement_value' => "ALTER TABLE tasks ADD COLUMN promote_requirement_value INT(11) DEFAULT NULL AFTER promote_requirement_type",
                'promote_cheat_warning' => "ALTER TABLE tasks ADD COLUMN promote_cheat_warning TEXT DEFAULT NULL AFTER promote_requirement_value",
                'post_card_id' => "ALTER TABLE tasks ADD COLUMN post_card_id INT(11) DEFAULT NULL AFTER promote_cheat_warning",
            ]);
            repairLegacyAutoIncrementTable($pdo, 'tasks');
        }

        if (tableExists($pdo, 'task_submissions')) {
            ensureColumns($pdo, 'task_submissions', [
                'reward_tokens_snapshot' => "ALTER TABLE task_submissions ADD COLUMN reward_tokens_snapshot INT(11) DEFAULT NULL AFTER task_id",
                'token_reward_granted' => "ALTER TABLE task_submissions ADD COLUMN token_reward_granted TINYINT(1) NOT NULL DEFAULT 0 AFTER reward_tokens_snapshot",
                'proof_type' => "ALTER TABLE task_submissions ADD COLUMN proof_type VARCHAR(20) NOT NULL DEFAULT 'image' AFTER proof_image",
                'admin_invitation_id' => "ALTER TABLE task_submissions ADD COLUMN admin_invitation_id VARCHAR(120) DEFAULT NULL AFTER admin_note",
            ]);
            repairLegacyAutoIncrementTable($pdo, 'task_submissions');
            try {
                $pdo->exec("ALTER TABLE task_submissions MODIFY status ENUM('pending','success','approved','declined') NOT NULL DEFAULT 'pending'");
            } catch (Exception $e) {}
        }

        if (tableExists($pdo, 'posts')) {
            ensureColumns($pdo, 'posts', [
                'guide_card_id' => "ALTER TABLE posts ADD COLUMN guide_card_id INT(11) DEFAULT NULL AFTER user_id",
                'show_in_home' => "ALTER TABLE posts ADD COLUMN show_in_home TINYINT(1) NOT NULL DEFAULT 1 AFTER guide_card_id",
                'media_items_json' => "ALTER TABLE posts ADD COLUMN media_items_json LONGTEXT DEFAULT NULL AFTER media_url",
                'manual_likes_count' => "ALTER TABLE posts ADD COLUMN manual_likes_count INT(11) DEFAULT NULL AFTER media_items_json",
            ]);
        }

        if (tableExists($pdo, 'withdrawal_proofs')) {
            ensureColumns($pdo, 'withdrawal_proofs', [
                'redeem_transaction_id' => "ALTER TABLE withdrawal_proofs ADD COLUMN redeem_transaction_id INT(11) NOT NULL AFTER user_id",
                'description' => "ALTER TABLE withdrawal_proofs ADD COLUMN description VARCHAR(280) NOT NULL AFTER redeem_transaction_id",
                'media_items_json' => "ALTER TABLE withdrawal_proofs ADD COLUMN media_items_json LONGTEXT DEFAULT NULL AFTER description",
                'amount_points' => "ALTER TABLE withdrawal_proofs ADD COLUMN amount_points INT(11) NOT NULL DEFAULT 0 AFTER media_items_json",
                'amount_pesos' => "ALTER TABLE withdrawal_proofs ADD COLUMN amount_pesos DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER amount_points",
                'wallet_method' => "ALTER TABLE withdrawal_proofs ADD COLUMN wallet_method VARCHAR(20) DEFAULT NULL AFTER amount_pesos",
                'updated_at' => "ALTER TABLE withdrawal_proofs ADD COLUMN updated_at DATETIME DEFAULT NULL AFTER created_at",
            ]);
            repairLegacyAutoIncrementTable($pdo, 'withdrawal_proofs');
        }

        if (tableExists($pdo, 'comments')) {
            ensureColumns($pdo, 'comments', [
                'parent_id' => "ALTER TABLE comments ADD COLUMN parent_id INT(11) DEFAULT NULL AFTER post_id",
                'created_at' => "ALTER TABLE comments ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP AFTER content",
            ]);
            try {
                $pdo->exec("ALTER TABLE comments MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
            ensureTableIndex($pdo, 'comments', 'idx_comments_post_parent_created', "ALTER TABLE comments ADD KEY idx_comments_post_parent_created (post_id, parent_id, created_at, id)");
            ensureTableIndex($pdo, 'comments', 'idx_comments_parent_id', "ALTER TABLE comments ADD KEY idx_comments_parent_id (parent_id)");
        }

        if (tableExists($pdo, 'reactions')) {
            ensureColumns($pdo, 'reactions', [
                'type' => "ALTER TABLE reactions ADD COLUMN type VARCHAR(20) NOT NULL DEFAULT 'like' AFTER post_id",
                'created_at' => "ALTER TABLE reactions ADD COLUMN created_at DATETIME DEFAULT CURRENT_TIMESTAMP AFTER type",
            ]);
            try {
                $pdo->exec("ALTER TABLE reactions MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
            ensureTableIndex($pdo, 'reactions', 'uniq_reactions_user_post_type', "ALTER TABLE reactions ADD UNIQUE KEY uniq_reactions_user_post_type (user_id, post_id, type)");
            ensureTableIndex($pdo, 'reactions', 'idx_reactions_post_type', "ALTER TABLE reactions ADD KEY idx_reactions_post_type (post_id, type)");
        }

        if (tableExists($pdo, 'ranking_rooms')) {
            ensureColumns($pdo, 'ranking_rooms', [
                'name' => "ALTER TABLE ranking_rooms ADD COLUMN name VARCHAR(255) NOT NULL DEFAULT '' AFTER id",
                'token_deduction' => "ALTER TABLE ranking_rooms ADD COLUMN token_deduction INT(11) NOT NULL DEFAULT 0 AFTER token_requirement",
                'is_upcoming' => "ALTER TABLE ranking_rooms ADD COLUMN is_upcoming TINYINT(1) NOT NULL DEFAULT 0 AFTER active",
                'room_order' => "ALTER TABLE ranking_rooms ADD COLUMN room_order INT(11) NOT NULL DEFAULT 0 AFTER is_upcoming",
                'current_cycle_id' => "ALTER TABLE ranking_rooms ADD COLUMN current_cycle_id INT(11) DEFAULT 0 AFTER room_order",
            ]);
            try {
                $pdo->exec("ALTER TABLE ranking_rooms MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
        }

        if (tableExists($pdo, 'ranking_3day_cycles')) {
            ensureColumns($pdo, 'ranking_3day_cycles', [
                'end_date' => "ALTER TABLE ranking_3day_cycles ADD COLUMN end_date DATETIME DEFAULT NULL AFTER start_date",
                'status' => "ALTER TABLE ranking_3day_cycles ADD COLUMN status ENUM('active','ended') NOT NULL DEFAULT 'active' AFTER end_date",
                'created_at' => "ALTER TABLE ranking_3day_cycles ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER status",
            ]);
            try {
                $pdo->exec("ALTER TABLE ranking_3day_cycles MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
            try {
                $pdo->exec("UPDATE ranking_3day_cycles SET end_date = DATE_ADD(start_date, INTERVAL 3 DAY) WHERE end_date IS NULL");
            } catch (Exception $e) {}
            $activeCount = (int) $pdo->query("SELECT COUNT(*) FROM ranking_3day_cycles WHERE status = 'active'")->fetchColumn();
            if ($activeCount === 0) {
                $pdo->exec("INSERT INTO ranking_3day_cycles (start_date, end_date, status) VALUES (NOW(), DATE_ADD(NOW(), INTERVAL 3 DAY), 'active')");
            }
        }

        if (tableExists($pdo, 'ranking_15day_cycles')) {
            ensureColumns($pdo, 'ranking_15day_cycles', [
                'end_date' => "ALTER TABLE ranking_15day_cycles ADD COLUMN end_date DATETIME DEFAULT NULL AFTER start_date",
                'status' => "ALTER TABLE ranking_15day_cycles ADD COLUMN status ENUM('active','ended') NOT NULL DEFAULT 'active' AFTER end_date",
                'created_at' => "ALTER TABLE ranking_15day_cycles ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER status",
                'duration_days' => "ALTER TABLE ranking_15day_cycles ADD COLUMN duration_days INT(11) NOT NULL DEFAULT 15 AFTER status",
                'season_number' => "ALTER TABLE ranking_15day_cycles ADD COLUMN season_number INT(11) NOT NULL DEFAULT 0 AFTER duration_days",
            ]);
            try {
                $pdo->exec("ALTER TABLE ranking_15day_cycles MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
            try {
                $pdo->exec("ALTER TABLE ranking_15day_cycles MODIFY status ENUM('active','upcoming','ended') NOT NULL DEFAULT 'active'");
            } catch (Exception $e) {}
            try {
                $pdo->exec("
                    UPDATE ranking_15day_cycles
                    SET duration_days = GREATEST(
                        1,
                        COALESCE(
                            NULLIF(duration_days, 0),
                            TIMESTAMPDIFF(DAY, start_date, COALESCE(end_date, DATE_ADD(start_date, INTERVAL 15 DAY))),
                            15
                        )
                    )
                    WHERE duration_days IS NULL OR duration_days <= 0
                ");
            } catch (Exception $e) {}
            try {
                $pdo->exec("UPDATE ranking_15day_cycles SET season_number = id WHERE season_number IS NULL OR season_number <= 0");
            } catch (Exception $e) {}
            try {
                $pdo->exec("UPDATE ranking_15day_cycles SET end_date = DATE_ADD(start_date, INTERVAL duration_days DAY) WHERE end_date IS NULL");
            } catch (Exception $e) {}
            $activeCount = (int) $pdo->query("SELECT COUNT(*) FROM ranking_15day_cycles WHERE status = 'active'")->fetchColumn();
            if ($activeCount === 0) {
                $pdo->exec("
                    INSERT INTO ranking_15day_cycles (start_date, end_date, status, duration_days, season_number)
                    VALUES (NOW(), DATE_ADD(NOW(), INTERVAL 15 DAY), 'active', 15, 1)
                ");
            }
            $upcomingCount = (int) $pdo->query("SELECT COUNT(*) FROM ranking_15day_cycles WHERE status = 'upcoming'")->fetchColumn();
            if ($upcomingCount === 0) {
                try {
                    $activeCycle = $pdo->query("
                        SELECT season_number, end_date, duration_days
                        FROM ranking_15day_cycles
                        WHERE status = 'active'
                        ORDER BY id DESC
                        LIMIT 1
                    ")->fetch(PDO::FETCH_ASSOC);
                    if ($activeCycle) {
                        $seasonNumber = (int) ($activeCycle['season_number'] ?? 0);
                        $endDate = (string) ($activeCycle['end_date'] ?? date('Y-m-d H:i:s', time() + (15 * 86400)));
                        $durationDays = max(1, (int) ($activeCycle['duration_days'] ?? 15));
                        $stmt = $pdo->prepare("
                            INSERT INTO ranking_15day_cycles (start_date, end_date, status, duration_days, season_number)
                            VALUES (?, DATE_ADD(?, INTERVAL ? DAY), 'upcoming', ?, ?)
                        ");
                        $stmt->execute([$endDate, $endDate, $durationDays, $durationDays, $seasonNumber + 1]);
                    }
                } catch (Exception $e) {}
            }
        }

        if (tableExists($pdo, 'ranking_history')) {
            ensureColumns($pdo, 'ranking_history', [
                'room_name_snapshot' => "ALTER TABLE ranking_history ADD COLUMN room_name_snapshot VARCHAR(255) DEFAULT NULL AFTER room_id",
            ]);
            try {
                $pdo->exec("ALTER TABLE ranking_history MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
        }

        if (tableExists($pdo, 'ranking_15day_top_rewards')) {
            try {
                $pdo->exec("ALTER TABLE ranking_15day_top_rewards MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
            } catch (Exception $e) {}
        }

        if (tableExists($pdo, 'notifications')) {
            repairLegacyAutoIncrementTable($pdo, 'notifications');
        }

        if (tableExists($pdo, 'ranking_participants')) {
            repairLegacyAutoIncrementTable($pdo, 'ranking_participants');
            ensureTableIndex($pdo, 'ranking_participants', 'idx_ranking_participants_room_cycle_status', "ALTER TABLE ranking_participants ADD KEY idx_ranking_participants_room_cycle_status (room_id, cycle_3day_id, status)");
            ensureTableIndex($pdo, 'ranking_participants', 'idx_ranking_participants_user_room', "ALTER TABLE ranking_participants ADD KEY idx_ranking_participants_user_room (user_id, room_id)");
        }

        if (tableExists($pdo, 'posts')) {
            ensureTableIndex($pdo, 'posts', 'idx_posts_status_visibility_id', "ALTER TABLE posts ADD KEY idx_posts_status_visibility_id (status, visibility, id)");
            ensureTableIndex($pdo, 'posts', 'idx_posts_user_created', "ALTER TABLE posts ADD KEY idx_posts_user_created (user_id, created_at)");
        }

        if (tableExists($pdo, 'withdrawal_proofs')) {
            ensureTableIndex($pdo, 'withdrawal_proofs', 'uniq_withdrawal_proofs_redeem_tx', "ALTER TABLE withdrawal_proofs ADD UNIQUE KEY uniq_withdrawal_proofs_redeem_tx (redeem_transaction_id)");
            ensureTableIndex($pdo, 'withdrawal_proofs', 'idx_withdrawal_proofs_user_created', "ALTER TABLE withdrawal_proofs ADD KEY idx_withdrawal_proofs_user_created (user_id, created_at)");
            ensureTableIndex($pdo, 'withdrawal_proofs', 'idx_withdrawal_proofs_created', "ALTER TABLE withdrawal_proofs ADD KEY idx_withdrawal_proofs_created (created_at, id)");
        }

        if (tableExists($pdo, 'shares')) {
            ensureTableIndex($pdo, 'shares', 'idx_shares_post_id', "ALTER TABLE shares ADD KEY idx_shares_post_id (post_id)");
            ensureTableIndex($pdo, 'shares', 'idx_shares_user_post', "ALTER TABLE shares ADD KEY idx_shares_user_post (user_id, post_id)");
        }

        if (tableExists($pdo, 'tasks')) {
            ensureTableIndex($pdo, 'tasks', 'idx_tasks_section_active_id', "ALTER TABLE tasks ADD KEY idx_tasks_section_active_id (section, active, id)");
        }

        if (tableExists($pdo, 'task_submissions')) {
            ensureTableIndex($pdo, 'task_submissions', 'idx_task_submissions_user_task_status', "ALTER TABLE task_submissions ADD KEY idx_task_submissions_user_task_status (user_id, task_id, status)");
            ensureTableIndex($pdo, 'task_submissions', 'idx_task_submissions_task_status_created', "ALTER TABLE task_submissions ADD KEY idx_task_submissions_task_status_created (task_id, status, created_at)");
        }

        if (tableExists($pdo, 'decline_scripts')) {
            ensureColumns($pdo, 'decline_scripts', [
                'active' => "ALTER TABLE decline_scripts ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1",
                'sort_order' => "ALTER TABLE decline_scripts ADD COLUMN sort_order INT(11) NOT NULL DEFAULT 0",
                'updated_at' => "ALTER TABLE decline_scripts ADD COLUMN updated_at DATETIME DEFAULT NULL",
            ]);
            ensureTableIndex($pdo, 'decline_scripts', 'idx_decline_scripts_active_sort', "ALTER TABLE decline_scripts ADD KEY idx_decline_scripts_active_sort (active, sort_order, id)");
        }

        if (tableExists($pdo, 'waiz_code_settings')) {
            ensureColumns($pdo, 'waiz_code_settings', [
                'button_shortener_link' => "ALTER TABLE waiz_code_settings ADD COLUMN button_shortener_link TEXT DEFAULT NULL AFTER id",
                'shortener_link' => "ALTER TABLE waiz_code_settings ADD COLUMN shortener_link TEXT DEFAULT NULL",
                'destination_link' => "ALTER TABLE waiz_code_settings ADD COLUMN destination_link TEXT DEFAULT NULL",
                'reward_points' => "ALTER TABLE waiz_code_settings ADD COLUMN reward_points INT(11) NOT NULL DEFAULT 50",
                'codes_per_token' => "ALTER TABLE waiz_code_settings ADD COLUMN codes_per_token INT(11) NOT NULL DEFAULT 3",
                'daily_limit' => "ALTER TABLE waiz_code_settings ADD COLUMN daily_limit INT(11) NOT NULL DEFAULT 30",
                'countdown_seconds' => "ALTER TABLE waiz_code_settings ADD COLUMN countdown_seconds INT(11) NOT NULL DEFAULT 10",
                'cheat_warning' => "ALTER TABLE waiz_code_settings ADD COLUMN cheat_warning TEXT DEFAULT NULL",
                'active' => "ALTER TABLE waiz_code_settings ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1",
                'updated_at' => "ALTER TABLE waiz_code_settings ADD COLUMN updated_at DATETIME DEFAULT NULL",
            ]);
        }

        if (tableExists($pdo, 'waiz_code_claims')) {
            ensureColumns($pdo, 'waiz_code_claims', [
                'user_id' => "ALTER TABLE waiz_code_claims ADD COLUMN user_id INT(11) NOT NULL",
                'access_nonce' => "ALTER TABLE waiz_code_claims ADD COLUMN access_nonce VARCHAR(64) NOT NULL",
                'code_value' => "ALTER TABLE waiz_code_claims ADD COLUMN code_value VARCHAR(16) NOT NULL",
                'status' => "ALTER TABLE waiz_code_claims ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'issued'",
                'shortener_started_at' => "ALTER TABLE waiz_code_claims ADD COLUMN shortener_started_at DATETIME DEFAULT NULL",
                'revealed_at' => "ALTER TABLE waiz_code_claims ADD COLUMN revealed_at DATETIME DEFAULT NULL",
                'claim_available_at' => "ALTER TABLE waiz_code_claims ADD COLUMN claim_available_at DATETIME DEFAULT NULL",
                'claimed_at' => "ALTER TABLE waiz_code_claims ADD COLUMN claimed_at DATETIME DEFAULT NULL",
                'points_awarded' => "ALTER TABLE waiz_code_claims ADD COLUMN points_awarded INT(11) NOT NULL DEFAULT 0",
                'token_awarded' => "ALTER TABLE waiz_code_claims ADD COLUMN token_awarded TINYINT(1) NOT NULL DEFAULT 0",
                'expires_at' => "ALTER TABLE waiz_code_claims ADD COLUMN expires_at DATETIME DEFAULT NULL",
                'session_fingerprint' => "ALTER TABLE waiz_code_claims ADD COLUMN session_fingerprint VARCHAR(64) DEFAULT NULL AFTER expires_at",
                'user_agent' => "ALTER TABLE waiz_code_claims ADD COLUMN user_agent VARCHAR(255) DEFAULT NULL",
                'ip_address' => "ALTER TABLE waiz_code_claims ADD COLUMN ip_address VARCHAR(64) DEFAULT NULL",
            ]);
            ensureTableIndex($pdo, 'waiz_code_claims', 'uniq_waiz_code_access_nonce', "ALTER TABLE waiz_code_claims ADD UNIQUE KEY uniq_waiz_code_access_nonce (access_nonce)");
            ensureTableIndex($pdo, 'waiz_code_claims', 'uniq_waiz_code_value', "ALTER TABLE waiz_code_claims ADD UNIQUE KEY uniq_waiz_code_value (code_value)");
            ensureTableIndex($pdo, 'waiz_code_claims', 'idx_waiz_code_claims_user_status', "ALTER TABLE waiz_code_claims ADD KEY idx_waiz_code_claims_user_status (user_id, status, created_at)");
        }
    } catch (Exception $e) {
        // Best effort schema sync only.
    }

    markSchemaSyncComplete();
    $done = true;
}

function ensureCoreTables(PDO $pdo): void {
    removeDisabledRankingCycleSchema($pdo);
    waizEnsureUsersTableUsable($pdo);

    if (WAIZ_RANKING_CYCLES_ENABLED) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ranking_3day_cycles (
            id INT(11) NOT NULL AUTO_INCREMENT,
            start_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            end_date DATETIME DEFAULT NULL,
            status ENUM('active','ended') NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ranking_3day_cycles_status_end (status, end_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS guide_cards (
            id INT(11) NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            subtitle VARCHAR(255) DEFAULT NULL,
            icon VARCHAR(80) DEFAULT NULL,
            accent VARCHAR(30) DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT(11) NOT NULL DEFAULT 0,
            created_by INT(11) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_guide_cards_active_sort (active, sort_order, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS linktree_pages (
            id INT(11) NOT NULL DEFAULT 1,
            slug VARCHAR(80) NOT NULL,
            title VARCHAR(160) NOT NULL,
            hero_text VARCHAR(180) NOT NULL,
            effect_text VARCHAR(180) NOT NULL,
            app_link VARCHAR(255) DEFAULT '',
            image_path VARCHAR(255) DEFAULT '',
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_linktree_slug (slug)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS linktree_links (
            id INT(11) NOT NULL AUTO_INCREMENT,
            page_id INT(11) NOT NULL DEFAULT 1,
            label VARCHAR(120) NOT NULL DEFAULT '',
            url VARCHAR(255) NOT NULL DEFAULT '',
            sort_order INT(11) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_linktree_links_page_sort (page_id, active, sort_order, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS withdrawal_proofs (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            redeem_transaction_id INT(11) NOT NULL,
            description VARCHAR(280) NOT NULL,
            media_items_json LONGTEXT DEFAULT NULL,
            amount_points INT(11) NOT NULL DEFAULT 0,
            amount_pesos DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            wallet_method VARCHAR(20) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_withdrawal_proofs_redeem_tx (redeem_transaction_id),
            KEY idx_withdrawal_proofs_user_created (user_id, created_at),
            KEY idx_withdrawal_proofs_created (created_at, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_wallets (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            method VARCHAR(20) NOT NULL,
            acc_name VARCHAR(255) NOT NULL,
            acc_number VARCHAR(128) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_user_wallets_user_method (user_id, method),
            KEY idx_user_wallets_number (acc_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Seed per-method wallets from the legacy single-wallet columns on users.
    try {
        $pdo->exec("
            INSERT IGNORE INTO user_wallets (user_id, method, acc_name, acc_number)
            SELECT id,
                   CASE WHEN wallet_method = 'Maya' THEN 'Maya' ELSE 'GCash' END,
                   wallet_name,
                   wallet_number
            FROM users
            WHERE wallet_number IS NOT NULL AND TRIM(wallet_number) <> ''
              AND wallet_name IS NOT NULL AND TRIM(wallet_name) <> ''
        ");
    } catch (Throwable $e) {
        // users table may not exist yet on a fresh install; seeding retries next sync.
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_rank_claims (
            user_id INT(11) NOT NULL,
            rank_key VARCHAR(30) NOT NULL,
            claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, rank_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_spin_state (
            user_id INT(11) NOT NULL,
            phase VARCHAR(20) NOT NULL DEFAULT 'intro',
            intro_used INT(11) NOT NULL DEFAULT 0,
            coins DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            spins INT(11) NOT NULL DEFAULT 2,
            invite_offset INT(11) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    ensureColumns($pdo, 'user_spin_state', [
        'invite_offset' => "ALTER TABLE user_spin_state ADD COLUMN invite_offset INT(11) NOT NULL DEFAULT 0 AFTER spins",
    ]);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS quiz_questions (
            id INT(11) NOT NULL,
            type VARCHAR(40) NOT NULL,
            category VARCHAR(120) DEFAULT '',
            question TEXT NOT NULL,
            choices_json LONGTEXT DEFAULT NULL,
            answer VARCHAR(255) NOT NULL,
            answer_text VARCHAR(255) DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            bank VARCHAR(20) NOT NULL DEFAULT 'general',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_quiz_questions_active_id (active, id),
            KEY idx_quiz_questions_bank (bank, active, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    ensureColumns($pdo, 'quiz_questions', [
        'bank' => "ALTER TABLE quiz_questions ADD COLUMN bank VARCHAR(20) NOT NULL DEFAULT 'general' AFTER active",
    ]);
    seedQuizQuestionsFromJson($pdo);
    seedHardQuizQuestionsFromJson($pdo);
    seedChallengerQuizQuestionsFromJson($pdo);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_quiz_sessions (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            difficulty VARCHAR(20) NOT NULL,
            question_ids TEXT NOT NULL,
            current_index INT(11) NOT NULL DEFAULT 0,
            correct_count INT(11) NOT NULL DEFAULT 0,
            points_earned INT(11) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_quiz_user_status (user_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Quiz milestone confirmations. The record is keyed by user_id, so a user
    // changing their username keeps the same confirmation record.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS quiz_confirmed_users (
            user_id INT(11) NOT NULL,
            correct_at_confirm INT(11) NOT NULL DEFAULT 0,
            confirmed_by VARCHAR(10) NOT NULL DEFAULT 'manual',
            confirmed_admin_id INT(11) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id),
            KEY idx_quiz_confirmed_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Single-row config for the confirmation threshold and auto-confirm toggle.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS quiz_confirm_config (
            id TINYINT(1) NOT NULL DEFAULT 1,
            threshold INT(11) NOT NULL DEFAULT 50,
            auto_confirm TINYINT(1) NOT NULL DEFAULT 0,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Single-row config for dashboard access — holds the admin-set manager PIN
    // (hashed) and the canonical manager user the PIN logs in as.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS dashboard_config (
            id TINYINT(1) NOT NULL DEFAULT 1,
            manager_pin_hash VARCHAR(255) DEFAULT NULL,
            manager_user_id INT(11) DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_daily_missions (
            user_id INT(11) NOT NULL,
            mission_date DATE NOT NULL,
            checkin_done TINYINT(1) NOT NULL DEFAULT 0,
            exp_progress INT(11) NOT NULL DEFAULT 0,
            correct_answers INT(11) NOT NULL DEFAULT 0,
            waiz_codes INT(11) NOT NULL DEFAULT 0,
            stars INT(11) NOT NULL DEFAULT 0,
            claimed_mask INT(11) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (user_id, mission_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS dashboard_activity_logs (
            id INT(11) NOT NULL AUTO_INCREMENT,
            actor_user_id INT(11) DEFAULT NULL,
            actor_role VARCHAR(20) NOT NULL DEFAULT 'admin',
            action_type VARCHAR(60) NOT NULL,
            target_type VARCHAR(60) NOT NULL,
            target_id INT(11) DEFAULT NULL,
            summary VARCHAR(255) NOT NULL,
            meta_json LONGTEXT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_dashboard_activity_actor (actor_user_id, created_at),
            KEY idx_dashboard_activity_target (target_type, target_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS decline_scripts (
            id INT(11) NOT NULL AUTO_INCREMENT,
            title VARCHAR(120) NOT NULL,
            script_text TEXT NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT(11) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_decline_scripts_active_sort (active, sort_order, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS waiz_code_settings (
            id INT(11) NOT NULL AUTO_INCREMENT,
            button_shortener_link TEXT DEFAULT NULL,
            shortener_link TEXT DEFAULT NULL,
            destination_link TEXT DEFAULT NULL,
            reward_points INT(11) NOT NULL DEFAULT 50,
            codes_per_token INT(11) NOT NULL DEFAULT 3,
            daily_limit INT(11) NOT NULL DEFAULT 30,
            countdown_seconds INT(11) NOT NULL DEFAULT 10,
            cheat_warning TEXT DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS waiz_cash_progress (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            amount INT(11) NOT NULL,
            tokens_claimed INT(11) NOT NULL DEFAULT 0,
            progress_percent DECIMAL(6,3) NOT NULL DEFAULT 0.000,
            mission_tokens INT(11) NOT NULL DEFAULT 0,
            invite_tokens INT(11) NOT NULL DEFAULT 0,
            last_mission_date DATE DEFAULT NULL,
            wallet_method VARCHAR(50) DEFAULT NULL,
            wallet_account VARCHAR(120) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            held TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_wcp_user_status (user_id, status),
            KEY idx_wcp_user_amount (user_id, amount, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS waiz_cash_transactions (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            amount DECIMAL(10,2) NOT NULL,
            type VARCHAR(30) NOT NULL DEFAULT 'credit',
            description VARCHAR(255) DEFAULT NULL,
            reference_id INT(11) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_wct_user (user_id),
            KEY idx_wct_user_type (user_id, type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS posts (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL DEFAULT 0,
            content TEXT NOT NULL,
            status ENUM('pending','approved','declined','cashout') NOT NULL DEFAULT 'pending',
            visibility ENUM('public','limited','onlyme') NOT NULL DEFAULT 'public',
            media_type VARCHAR(20) NOT NULL DEFAULT 'none',
            media_url TEXT DEFAULT NULL,
            media_items_json LONGTEXT DEFAULT NULL,
            guide_card_id INT(11) DEFAULT NULL,
            show_in_home TINYINT(1) NOT NULL DEFAULT 1,
            manual_likes_count INT(11) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_posts_user_created (user_id, created_at),
            KEY idx_posts_status_visibility_id (status, visibility, id),
            KEY idx_posts_guide_card_status (guide_card_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS waiz_code_claims (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            access_nonce VARCHAR(64) NOT NULL,
            code_value VARCHAR(16) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'issued',
            shortener_started_at DATETIME DEFAULT NULL,
            revealed_at DATETIME DEFAULT NULL,
            claim_available_at DATETIME DEFAULT NULL,
            claimed_at DATETIME DEFAULT NULL,
            points_awarded INT(11) NOT NULL DEFAULT 0,
            token_awarded TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            expires_at DATETIME DEFAULT NULL,
            session_fingerprint VARCHAR(64) DEFAULT NULL,
            user_agent VARCHAR(255) DEFAULT NULL,
            ip_address VARCHAR(64) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_waiz_code_access_nonce (access_nonce),
            UNIQUE KEY uniq_waiz_code_value (code_value),
            KEY idx_waiz_code_claims_user_status (user_id, status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS redeem_transactions (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            points INT(11) NOT NULL DEFAULT 0,
            pesos DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            method VARCHAR(50) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            admin_comment TEXT DEFAULT NULL,
            row_key VARCHAR(120) DEFAULT NULL,
            acc_number VARCHAR(120) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_rt_user_status (user_id, status),
            KEY idx_rt_status_updated (status, updated_at, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS tasks (
            id INT(11) NOT NULL AUTO_INCREMENT,
            section VARCHAR(60) DEFAULT NULL,
            type VARCHAR(30) NOT NULL DEFAULT 'normal',
            title VARCHAR(255) NOT NULL DEFAULT '',
            description TEXT DEFAULT NULL,
            points INT(11) NOT NULL DEFAULT 0,
            tokens INT(11) NOT NULL DEFAULT 1,
            instructions TEXT DEFAULT NULL,
            admin_invitation_id VARCHAR(120) DEFAULT NULL,
            required_level INT(11) NOT NULL DEFAULT 1,
            promote_requirement_type VARCHAR(20) DEFAULT NULL,
            promote_requirement_value INT(11) DEFAULT NULL,
            promote_cheat_warning TEXT DEFAULT NULL,
            post_card_id INT(11) DEFAULT NULL,
            action_link TEXT DEFAULT NULL,
            youtube_url TEXT DEFAULT NULL,
            image_path VARCHAR(255) DEFAULT NULL,
            header_image VARCHAR(255) DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_tasks_active (active, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS task_submissions (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            task_id INT(11) NOT NULL DEFAULT 0,
            reward_tokens_snapshot INT(11) DEFAULT NULL,
            token_reward_granted TINYINT(1) NOT NULL DEFAULT 0,
            ign VARCHAR(120) DEFAULT NULL,
            post_url TEXT DEFAULT NULL,
            proof_image TEXT DEFAULT NULL,
            proof_type VARCHAR(20) NOT NULL DEFAULT 'image',
            status ENUM('pending','success','approved','declined') NOT NULL DEFAULT 'pending',
            admin_note TEXT DEFAULT NULL,
            admin_invitation_id VARCHAR(120) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_task_submissions_user_task_status (user_id, task_id, status),
            KEY idx_task_submissions_task_status_created (task_id, status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS level_max_requests (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            proof_image VARCHAR(255) DEFAULT NULL,
            social_url VARCHAR(500) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            admin_note TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_level_max_requests_user_status (user_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS floating_images (
            id INT(11) NOT NULL AUTO_INCREMENT,
            path VARCHAR(255) NOT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT(11) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_floating_images_sort (sort_order, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ranking_rooms (
            id INT(11) NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL DEFAULT '',
            token_requirement INT(11) NOT NULL DEFAULT 0,
            token_deduction INT(11) NOT NULL DEFAULT 0,
            reward_points INT(11) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            is_upcoming TINYINT(1) NOT NULL DEFAULT 0,
            room_order INT(11) NOT NULL DEFAULT 0,
            current_cycle_id INT(11) DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ranking_rooms_active_order (active, is_upcoming, room_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ranking_participants (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            room_id INT(11) NOT NULL,
            cycle_3day_id INT(11) NOT NULL DEFAULT 0,
            cycle_15day_id INT(11) NOT NULL DEFAULT 0,
            tokens_earned INT(11) NOT NULL DEFAULT 0,
            tokens_deducted INT(11) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'participating',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_ranking_participants_room_cycle_status (room_id, cycle_3day_id, status),
            KEY idx_ranking_participants_user_room (user_id, room_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ranking_history (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            room_id INT(11) DEFAULT NULL,
            cycle_3day_id INT(11) DEFAULT NULL,
            cycle_15day_id INT(11) DEFAULT NULL,
            rank_position INT(11) NOT NULL DEFAULT 0,
            tokens_gained INT(11) NOT NULL DEFAULT 0,
            points_earned INT(11) NOT NULL DEFAULT 0,
            started_at DATETIME DEFAULT NULL,
            ended_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ranking_history_user (user_id, created_at),
            KEY idx_ranking_history_room (room_id, started_at, ended_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    if (WAIZ_RANKING_CYCLES_ENABLED) {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ranking_15day_cycles (
            id INT(11) NOT NULL AUTO_INCREMENT,
            start_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            end_date DATETIME DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            duration_days INT(11) NOT NULL DEFAULT 15,
            season_number INT(11) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ranking_15day_cycles_status (status, end_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ranking_15day_results (
            id INT(11) NOT NULL AUTO_INCREMENT,
            cycle_15day_id INT(11) NOT NULL,
            user_id INT(11) NOT NULL,
            rank_position INT(11) NOT NULL DEFAULT 0,
            total_tokens INT(11) NOT NULL DEFAULT 0,
            points_earned INT(11) NOT NULL DEFAULT 0,
            claimed_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ranking_15day_results_cycle (cycle_15day_id, rank_position),
            KEY idx_ranking_15day_results_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ranking_15day_top_rewards (
            id INT(11) NOT NULL AUTO_INCREMENT,
            cycle_15day_id INT(11) NOT NULL,
            rank_position INT(11) NOT NULL DEFAULT 0,
            points_reward INT(11) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ranking_15day_top_rewards_cycle (cycle_15day_id, rank_position)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS referral_level_rewards (
            id INT(11) NOT NULL AUTO_INCREMENT,
            referrer_id INT(11) NOT NULL,
            referred_id INT(11) NOT NULL,
            level INT(11) NOT NULL,
            points INT(11) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_referral_level_reward (referred_id, level),
            KEY idx_referral_level_rewards_referrer (referrer_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

}

function logDashboardActivity(string $actionType, string $targetType, ?int $targetId, string $summary, array $meta = []): void {
    try {
        $db = getDB();
        // Agent sessions stamp who exactly acted, so the admin's monitor can
        // attribute every action to a named agent.
        if (isset($_SESSION['dashboard_agent_id']) && (int) $_SESSION['dashboard_agent_id'] > 0) {
            $meta['agent_id'] = (int) $_SESSION['dashboard_agent_id'];
            $meta['agent_name'] = (string) ($_SESSION['dashboard_agent_name'] ?? 'Agent');
        }
        insertRowWithLegacyId($db, 'dashboard_activity_logs', [
            'actor_user_id' => isset($_SESSION['dashboard_user_id']) ? (int) $_SESSION['dashboard_user_id'] : null,
            'actor_role' => (string) (getDashboardAuthRole() ?: 'admin'),
            'action_type' => $actionType,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'summary' => trim($summary) !== '' ? trim($summary) : ucfirst(str_replace('_', ' ', $actionType)),
            'meta_json' => !empty($meta) ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        // Best effort only.
    }
}

function normalizePostMediaItems(mixed $mediaInput, ?string $legacyType = null, ?string $legacyUrl = null): array {
    $items = [];
    if (is_array($mediaInput)) {
        $isAssoc = array_key_exists('type', $mediaInput) || array_key_exists('url', $mediaInput);
        $items = $isAssoc ? [$mediaInput] : $mediaInput;
    }

    $normalized = [];
    $seen = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $type = strtolower(trim((string) ($item['type'] ?? '')));
        $url = trim((string) ($item['url'] ?? ''));
        if ($type === '' || $url === '') {
            continue;
        }
        if (!in_array($type, ['image', 'video', 'youtube'], true)) {
            continue;
        }
        $key = $type . '|' . $url;
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $normalized[] = [
            'type' => $type,
            'url' => $url,
        ];
    }

    if (!$normalized && $legacyType && $legacyUrl) {
        $legacyType = strtolower(trim($legacyType));
        $legacyUrl = trim($legacyUrl);
        if ($legacyType !== '' && $legacyUrl !== '' && in_array($legacyType, ['image', 'video', 'youtube'], true)) {
            $normalized[] = ['type' => $legacyType, 'url' => $legacyUrl];
        }
    }

    return $normalized;
}

function getPostMediaItemsFromRow(array $post): array {
    $decoded = null;
    if (!empty($post['media_items_json']) && is_string($post['media_items_json'])) {
        $decoded = json_decode($post['media_items_json'], true);
    }
    return normalizePostMediaItems($decoded, (string) ($post['media_type'] ?? ''), (string) ($post['media_url'] ?? ''));
}


function preparePostMediaColumns(array $mediaItems): array {
    $mediaItems = normalizePostMediaItems($mediaItems);
    if (!$mediaItems) {
        return [
            'media_type' => null,
            'media_url' => null,
            'media_items_json' => null,
        ];
    }

    $primary = $mediaItems[0];
    return [
        'media_type' => $primary['type'],
        'media_url' => $primary['url'],
        'media_items_json' => json_encode($mediaItems, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
    ];
}


function deletePost(int $postId): array {
    if ($postId <= 0) return ['success' => false, 'msg' => 'Invalid post ID.'];
    try {
        $db = getDB();
        $db->prepare("DELETE FROM posts WHERE id = ?")->execute([$postId]);
        return ['success' => true];
    } catch (Throwable $e) {
        return ['success' => false, 'msg' => $e->getMessage()];
    }
}

function approvePost(int $postId): array {
    if ($postId <= 0) return ['success' => false, 'msg' => 'Invalid post ID.'];
    try {
        $db = getDB();
        $db->prepare("UPDATE posts SET status = 'approved' WHERE id = ?")->execute([$postId]);
        return ['success' => true];
    } catch (Throwable $e) {
        return ['success' => false, 'msg' => $e->getMessage()];
    }
}

function declinePost(int $postId, string $note = ''): array {
    if ($postId <= 0) return ['success' => false, 'msg' => 'Invalid post ID.'];
    try {
        $db = getDB();
        $db->prepare("UPDATE posts SET status = 'declined' WHERE id = ?")->execute([$postId]);
        return ['success' => true];
    } catch (Throwable $e) {
        return ['success' => false, 'msg' => $e->getMessage()];
    }
}

function adminLikePostFromAllUsers(int $postId): array {
    if ($postId <= 0) return ['success' => false, 'msg' => 'Invalid post ID.'];
    try {
        $db = getDB();
        $count = (int) $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $db->prepare("UPDATE posts SET manual_likes_count = ? WHERE id = ?")->execute([$count, $postId]);
        return ['success' => true, 'likes_count' => $count];
    } catch (Throwable $e) {
        return ['success' => false, 'msg' => $e->getMessage()];
    }
}

function setPostLikeCount(int $postId, int $targetLikes): array {
    if ($postId <= 0) return ['success' => false, 'msg' => 'Invalid post ID.'];
    if ($targetLikes < 0) return ['success' => false, 'msg' => 'Likes count cannot be negative.'];
    try {
        $db = getDB();
        $db->prepare("UPDATE posts SET manual_likes_count = ? WHERE id = ?")->execute([$targetLikes, $postId]);
        return ['success' => true, 'likes_count' => $targetLikes];
    } catch (Throwable $e) {
        return ['success' => false, 'msg' => $e->getMessage()];
    }
}

function createPost(int $userId, string $content, mixed $mediaItem, string $visibility, bool $isAdmin, ?int $guideCardId, bool $showInHome, ?string $statusOverride = null): array {
    if ($userId <= 0) return ['success' => false, 'msg' => 'Invalid user.'];
    try {
        $db = getDB();
        $mediaItems = [];
        if (is_array($mediaItem) && !empty($mediaItem)) {
            $mediaItems = [$mediaItem];
        } elseif (is_string($mediaItem) && trim($mediaItem) !== '') {
            $decoded = json_decode($mediaItem, true);
            if (is_array($decoded)) $mediaItems = $decoded;
        }
        $mediaCols = preparePostMediaColumns($mediaItems);
        // The only special externally-requested state is the verified withdrawal
        // proof feed. All other callers retain the existing admin/pending rules.
        $status = $statusOverride === 'cashout' ? 'cashout' : ($isAdmin ? 'approved' : 'pending');
        $stmt = $db->prepare("INSERT INTO posts (user_id, content, status, visibility, media_type, media_url, media_items_json, guide_card_id, show_in_home, created_at) VALUES (?,?,?,?,?,?,?,?,?, NOW())");
        $stmt->execute([
            $userId,
            $content,
            $status,
            $visibility,
            $mediaCols['media_type'],
            $mediaCols['media_url'],
            $mediaCols['media_items_json'],
            $guideCardId ?: null,
            $showInHome ? 1 : 0,
        ]);
        return ['success' => true, 'post_id' => (int) $db->lastInsertId()];
    } catch (Throwable $e) {
        return ['success' => false, 'msg' => $e->getMessage()];
    }
}


function getPostUploadPaths(array $post): array {
    $items = getPostMediaItemsFromRow($post);
    $paths = [];
    foreach ($items as $item) {
        if (!in_array(($item['type'] ?? ''), ['image', 'video'], true)) {
            continue;
        }
        $paths[] = (string) ($item['url'] ?? '');
    }
    return array_values(array_unique(array_filter($paths)));
}




function requestFlagEnabled(mixed $value): bool {
    if (is_bool($value)) {
        return $value;
    }
    if (is_int($value) || is_float($value)) {
        return (int) $value !== 0;
    }
    if (is_string($value)) {
        $normalized = strtolower(trim($value));
        return $normalized !== '' && !in_array($normalized, ['0', 'false', 'off', 'no'], true);
    }
    return !empty($value);
}

function resolvePostDestinationRequest(array $input, bool $canPublishCardPosts, bool $defaultShowInHome = true, ?int $fallbackGuideCardId = null): array {
    $guideCardId = isset($input['guide_card_id']) ? intval($input['guide_card_id']) : intval($fallbackGuideCardId ?? 0);
    $legacyDestination = strtolower(trim((string) ($input['post_destination'] ?? '')));
    $hasExplicitHomeSelection = array_key_exists('show_in_home', $input) || array_key_exists('home_feed', $input);
    if ($hasExplicitHomeSelection) {
        $showInHome = requestFlagEnabled($input['show_in_home'] ?? $input['home_feed'] ?? null);
    } else {
        $showInHome = $defaultShowInHome;
        if ($legacyDestination !== '') {
            if ($legacyDestination === 'card') {
                $showInHome = false;
            } elseif (in_array($legacyDestination, ['home', 'both'], true)) {
                $showInHome = true;
            }
        } elseif ($guideCardId > 0) {
            $showInHome = false;
        }
    }

    if ($guideCardId > 0 && !$canPublishCardPosts) {
        return ['success' => false, 'message' => 'Only admin can post in profile cards.'];
    }
    if (!$showInHome && $guideCardId <= 0) {
        return ['success' => false, 'message' => 'Please select at least one post destination.'];
    }

    $mode = 'invalid';
    if ($guideCardId > 0 && $showInHome) {
        $mode = 'both';
    } elseif ($guideCardId > 0) {
        $mode = 'card';
    } elseif ($showInHome) {
        $mode = 'home';
    }

    return [
        'success' => true,
        'guide_card_id' => $guideCardId > 0 ? $guideCardId : 0,
        'show_in_home' => $showInHome,
        'mode' => $mode,
    ];
}

function getPostImagePaths(array $post): array {
    // Backward-compatible alias used by older post-management code paths.
    // The modern post payload can contain both image and video uploads.
    return getPostUploadPaths($post);
}

function getWithdrawalProofMediaItemsFromRow(array $proof): array {
    $decoded = [];
    if (!empty($proof['media_items_json']) && is_string($proof['media_items_json'])) {
        $decoded = json_decode($proof['media_items_json'], true);
    }
    if (!is_array($decoded)) {
        return [];
    }

    $items = [];
    foreach ($decoded as $item) {
        $type = strtolower(trim((string) ($item['type'] ?? 'image')));
        $url = trim((string) ($item['url'] ?? ''));
        if ($type === 'image' && $url !== '') {
            $items[] = ['type' => 'image', 'url' => $url];
        }
    }
    return $items;
}

function deleteWithdrawalProofMediaFiles(array $proof): void {
    foreach (getWithdrawalProofMediaItemsFromRow($proof) as $item) {
        deleteUploadedFileIfExists((string) ($item['url'] ?? ''));
    }
}

function normalizeUploadedFiles(array $fileField): array {
    if (!isset($fileField['name'])) {
        return [];
    }

    if (!is_array($fileField['name'])) {
        return (($fileField['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) ? [] : [$fileField];
    }

    $files = [];
    $count = count($fileField['name']);
    for ($i = 0; $i < $count; $i++) {
        $error = $fileField['error'][$i] ?? UPLOAD_ERR_NO_FILE;
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $files[] = [
            'name' => $fileField['name'][$i] ?? '',
            'type' => $fileField['type'][$i] ?? '',
            'tmp_name' => $fileField['tmp_name'][$i] ?? '',
            'error' => $error,
            'size' => $fileField['size'][$i] ?? 0,
        ];
    }
    return $files;
}

function saveUploadedImages(array $files, string $dir, string $prefix = 'img', int $maxBytes = 10485760, int $maxFiles = 10): array {
    if (count($files) > $maxFiles) {
        return ['ok' => false, 'items' => [], 'msg' => 'Too many images selected. Max ' . $maxFiles . '.'];
    }

    $items = [];
    foreach ($files as $file) {
        $res = saveUploadedImage($file, $dir, $prefix, $maxBytes);
        if (!$res['ok']) {
            foreach ($items as $item) {
                deleteUploadedFileIfExists((string) ($item['url'] ?? ''));
            }
            return ['ok' => false, 'items' => [], 'msg' => $res['msg']];
        }
        $items[] = ['type' => 'image', 'url' => $res['path']];
    }

    return ['ok' => true, 'items' => $items, 'msg' => ''];
}

function indexExists(PDO $db, string $table, string $indexName): bool {
    try {
        $stmt = $db->prepare("
            SELECT 1
            FROM information_schema.statistics
            WHERE table_schema = DATABASE()
              AND table_name = ?
              AND index_name = ?
            LIMIT 1
        ");
        $stmt->execute([$table, $indexName]);
        return (bool) $stmt->fetchColumn();
    } catch (Exception $e) {
        return false;
    }
}

function ensureTableIndex(PDO $db, string $table, string $indexName, string $sql): void {
    if (!tableExists($db, $table) || indexExists($db, $table, $indexName)) {
        return;
    }

    try {
        $db->exec($sql);
    } catch (Exception $e) {
        // Best effort only.
    }
}

function normalizeUserWalletNumbers(PDO $db): void {
    try {
        $db->exec("
            UPDATE users
            SET wallet_number = phone
            WHERE phone IS NOT NULL
              AND TRIM(phone) <> ''
              AND (wallet_number IS NULL OR TRIM(wallet_number) = '')
        ");
    } catch (Exception $e) {}

    try {
        $db->exec("
            UPDATE users
            SET wallet_name = NULL
            WHERE wallet_name IS NOT NULL
              AND (TRIM(wallet_name) = '' OR wallet_name = phone)
        ");
    } catch (Exception $e) {}
}

function ensureColumns(PDO $pdo, string $table, array $definitions): void {
    try {
        // Through the request's column cache: one SHOW COLUMNS per table per
        // request, not one per ensureColumns() call (several per screen).
        foreach ($definitions as $column => $sql) {
            if (!tableHasColumn($pdo, $table, (string) $column)) {
                $pdo->exec($sql);
                waizColumnCache($pdo, $table, null, true);
            }
        }
    } catch (Exception $e) {
        // Ignore schema sync failures.
    }
}

/**
 * Column lists, cached for the rest of this request (2026-11-06).
 *
 * tableHasColumn() runs dozens of times per request — the Get Code claim alone
 * asks about `users` four times — and every call was a SHOW COLUMNS round trip,
 * as was every insertRowWithLegacyId(). A column that exists stays cached. A
 * column that looks MISSING is always re-checked live and then drops the
 * table's entry, because that is exactly when a caller ALTERs it in.
 */
function waizColumnCache(PDO $pdo, string $table, ?array $set = null, bool $drop = false): ?array {
    static $cache = [];
    $key = spl_object_id($pdo) . '|' . strtolower($table);
    if ($drop) { unset($cache[$key]); return null; }
    if ($set !== null) return $cache[$key] = $set;
    return $cache[$key] ?? null;
}

function getExistingTableColumns(PDO $pdo, string $table, bool $fresh = false): array {
    if (!$fresh && ($hit = waizColumnCache($pdo, $table)) !== null) return $hit;
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
        $columns = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $field = strtolower((string) ($row['Field'] ?? ''));
            if ($field !== '') {
                $columns[$field] = true;
            }
        }
        if ($columns) waizColumnCache($pdo, $table, $columns);
        return $columns;
    } catch (Exception $e) {
        return [];
    }
}

function getTableColumnMeta(PDO $pdo, string $table, string $column): ?array {
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `$table`");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (strcasecmp((string) ($row['Field'] ?? ''), $column) === 0) {
                return $row;
            }
        }
    } catch (Exception $e) {
    }

    return null;
}

function tableHasColumn(PDO $pdo, string $table, string $column): bool {
    $col = strtolower($column);
    $cached = waizColumnCache($pdo, $table);
    if ($cached !== null && isset($cached[$col])) return true;
    if (isset(getExistingTableColumns($pdo, $table, true)[$col])) return true;
    waizColumnCache($pdo, $table, null, true);   // likely about to be added
    return false;
}

function tableColumnAllowsNull(PDO $pdo, string $table, string $column): bool {
    $meta = getTableColumnMeta($pdo, $table, $column);
    return strtoupper((string) ($meta['Null'] ?? 'NO')) === 'YES';
}

function tableIdIsAutoIncrement(PDO $pdo, string $table): bool {
    static $cache = [];
    $key = strtolower($table);
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `$table` LIKE 'id'");
        $column = $stmt->fetch(PDO::FETCH_ASSOC);
        $cache[$key] = isset($column['Extra']) && stripos((string) $column['Extra'], 'auto_increment') !== false;
    } catch (Exception $e) {
        $cache[$key] = true;
    }

    return $cache[$key];
}

function getNextTableId(PDO $pdo, string $table): int {
    $stmt = $pdo->query("SELECT COALESCE(MAX(id), 0) + 1 FROM `$table`");
    return (int) $stmt->fetchColumn();
}

function insertRowWithLegacyIdReturningId(PDO $pdo, string $table, array $data): int {
    $existingColumns = getExistingTableColumns($pdo, $table);
    // A key the cached list lacks may be a column added earlier in this request.
    if ($existingColumns && array_diff_key(array_change_key_case($data, CASE_LOWER), $existingColumns)) {
        $existingColumns = getExistingTableColumns($pdo, $table, true);
    }
    if (!empty($existingColumns)) {
        $data = array_filter(
            $data,
            static fn($value, $column) => isset($existingColumns[strtolower((string) $column)]),
            ARRAY_FILTER_USE_BOTH
        );
    }

    if (empty($data)) {
        throw new RuntimeException("No valid columns available for insert into {$table}.");
    }

    $explicitId = null;
    if (!tableIdIsAutoIncrement($pdo, $table)) {
        $explicitId = getNextTableId($pdo, $table);
        $data = ['id' => $explicitId] + $data;
    }

    $columns = array_keys($data);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $columnSql = '`' . implode('`, `', $columns) . '`';
    $stmt = $pdo->prepare("INSERT INTO `$table` ({$columnSql}) VALUES ({$placeholders})");
    $stmt->execute(array_values($data));

    if ($explicitId !== null) {
        return $explicitId;
    }

    return (int) $pdo->lastInsertId();
}

function insertRowWithLegacyId(PDO $pdo, string $table, array $data): bool {
    return insertRowWithLegacyIdReturningId($pdo, $table, $data) > 0;
}

function insertPointsHistory(PDO $pdo, array $data): bool {
    return insertRowWithLegacyId($pdo, 'points_history', $data);
}

function insertReferralRow(PDO $pdo, array $data): bool {
    return insertRowWithLegacyId($pdo, 'referrals', $data);
}

function insertRedeemTransactionRow(PDO $pdo, array $data): bool {
    return insertRowWithLegacyId($pdo, 'redeem_transactions', $data);
}

// Best-effort log of a Waiz cash balance change (profile earnings record).
// type: 'credit' (earned) or 'debit' (spent/withdrawn). Amount is stored positive.
function insertWaizCashTransaction(PDO $db, int $userId, float $amount, string $type, string $description = '', ?int $referenceId = null): bool {
    try {
        return insertRowWithLegacyId($db, 'waiz_cash_transactions', [
            'user_id' => $userId,
            'amount' => round(abs($amount), 2),
            'type' => $type === 'debit' ? 'debit' : 'credit',
            'description' => $description !== '' ? mb_substr($description, 0, 255) : null,
            'reference_id' => $referenceId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $e) {
        return false;
    }
}

function waizCreditUserReward(int $userId, array $reward, string $source, array $options = []): array {
    if ($userId <= 0) return ['ok' => false, 'msg' => 'Invalid user.'];
    $points = max(0, (int) ($reward['points'] ?? 0));
    $xp = max(0, (int) ($reward['xp'] ?? ($reward['exp'] ?? 0)));
    $waizCash = max(0.0, round((float) ($reward['waiz_cash'] ?? ($reward['waizcash'] ?? 0)), 2));
    $keys = 0; // Keys were retired on 2026-09-11.
    $spins = max(0, (int) ($reward['spins'] ?? 0));
    $notify = !empty($options['notify']);
    $recomputeLevel = array_key_exists('recompute_level', $options) ? (bool) $options['recompute_level'] : ($xp > 0);
    $db = getDB();
    $ownTx = !$db->inTransaction();
    try {
        if ($ownTx) $db->beginTransaction();
        $lock = $db->prepare("SELECT id FROM users WHERE id = ? FOR UPDATE");
        $lock->execute([$userId]);
        if (!$lock->fetchColumn()) {
            if ($ownTx && $db->inTransaction()) $db->rollBack();
            return ['ok' => false, 'msg' => 'User not found.'];
        }
        if ($points > 0 || $xp > 0 || $waizCash > 0) {
            $db->prepare("UPDATE users SET points = points + ?, xp = xp + ?, waiz_cash = waiz_cash + ? WHERE id = ?")
               ->execute([$points, $xp, $waizCash, $userId]);
        }
        if ($spins > 0) {
            $db->prepare("INSERT INTO user_spin_state (user_id, spins) VALUES (?, ?) ON DUPLICATE KEY UPDATE spins = spins + ?")
               ->execute([$userId, $spins, $spins]);
        }
        if ($points > 0) {
            insertPointsHistory($db, [
                'user_id' => $userId,
                'source' => $source,
                'points' => $points,
                'status' => 'success',
                'reason_detail' => $options['reason_detail'] ?? null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        if ($waizCash > 0) {
            insertWaizCashTransaction($db, $userId, $waizCash, 'credit', $source);
        }
        if ($ownTx && $db->inTransaction()) $db->commit();
        if ($recomputeLevel && function_exists('updateUserLevel')) updateUserLevel($userId);
        if ($notify && function_exists('addNotification')) {
            $parts = [];
            if ($points > 0) $parts[] = number_format($points) . ' points';
            if ($xp > 0) $parts[] = number_format($xp) . ' XP';
            if ($waizCash > 0) $parts[] = number_format($waizCash, 2) . ' Waiz Cash';
            if ($spins > 0) $parts[] = number_format($spins) . ' spin' . ($spins === 1 ? '' : 's');
            if ($parts) addNotification($userId, 'reward', $source, 'Reward received: ' . implode(', ', $parts) . '.');
        }
        return ['ok' => true, 'points' => $points, 'xp' => $xp, 'waiz_cash' => $waizCash, 'keys' => $keys, 'spins' => $spins];
    } catch (Throwable $e) {
        if ($ownTx && $db->inTransaction()) $db->rollBack();
        error_log('waizCreditUserReward error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not credit reward.'];
    }
}

function getWelcomeBonusAmount(): float {
    return 100.0;
}

// ===== AD / DNS SECURITY VERIFICATION (fail-open) =====
// Earning is locked ONLY when the browser confidently reports a blocked ad
// resource (an ad-blocker extension, or DNS-level ad filtering). Unknown,
// slow, timed-out or never-checked states are allowed through (fail-open),
// so a Monetag hiccup or a flaky mobile connection can never lock out the
// whole user base. A VPN or proxy is never detected or blocked (2026-10-10):
// only blocked ads gate earning.

// ===== QUIZ MILESTONE CONFIRMATIONS =====
// A user is "confirmed" once their lifetime correct-answer count reaches the
// admin-set threshold (default 50). Confirmation is keyed by user_id so a
// username change never breaks the record. Admins confirm manually, or enable
// auto-confirm so anyone crossing the threshold is confirmed automatically.




// When auto-confirm is on, confirm every user whose lifetime correct-answer
// total has reached the threshold and isn't already confirmed. Returns the



// Earning actions gated by security verification (exact AJAX action names).
function getSecurityProtectedActions(): array {
    return [
        'claim_daily_checkin', 'claim_daily_mission_reward',
        'spin_wheel_spin', 'spin_wheel_claim', 'spin_withdraw_submit', 'claim_spin_invite_reward',
        'quiz_answer',
        'start_waiz_code_flow', 'redeem_waiz_code', 'claim_waiz_code_token',
        'enter_referral', 'claim_telegram', 'claim_fb_group', 'claim_invite_token',
        'claim_welcome_bonus', 'claim_rank_reward', 'save_badge_prefs',
        'redeem',
    ];
}

// Earning is locked when the client's last security probe confidently reported
// that the live ad network is being blocked (ad-blocker extension, Brave
// Shields, or an ad-filtering DNS/VPN such as dns.adguard.com). The flag is set
// ONLY by applySecurityVerification() from a confident client verdict, and the
// client clears it the moment ads load again (Retry), so a user who turns off
// their blocker is freed automatically without clearing browser data.
function securityShouldBlockEarning(): bool {
    // Admin disabled the whole gate -> never block, even with a stale flag.
    if (function_exists('waizSecurityGateMasterEnabled') && !waizSecurityGateMasterEnabled()) {
        return false;
    }
    return !empty($_SESSION['security_ad_blocked']);
}

// ===== CSRF PROTECTION (scoped) =====
// A per-session token, embedded in every rendered page and sent back via the
// X-Waiz-CSRF header (or csrf_token field). Enforced ONLY on sensitive
// auth/wallet actions (see waizCsrfProtectedActions) so the rest of the live
// SPA keeps its existing SameSite=Lax session model untouched — non-breaking.
function waizCsrfToken(): string {
    if (empty($_SESSION['waiz_csrf']) || !is_string($_SESSION['waiz_csrf'])) {
        $_SESSION['waiz_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['waiz_csrf'];
}

function waizCsrfValid(?string $token): bool {
    $expected = (string) ($_SESSION['waiz_csrf'] ?? '');
    return is_string($token) && $token !== '' && $expected !== '' && hash_equals($expected, $token);
}

// Sensitive actions that REQUIRE a valid CSRF token. All their callers (the
// SPA's apiRequestRaw/WithProgress and the standalone auth/wallet pages) send
// the token, so this is safe to enforce.
function waizCsrfProtectedActions(): array {
    return [
        'login', 'register_send_code', 'register_resend_code', 'register_verify_code',
        'forgot_password_send_code', 'forgot_password_resend_code',
        'forgot_password_verify_code', 'forgot_password_reset',
        'redeem', 'redeem_waiz_code', 'update_wallet',
    ];
}

// Records the client's ad/DNS probe verdict in the session. The client only
// reports a block when it is CONFIDENT (multiple independent ad domains
// unreachable while the rest of the internet works — see the detector in
// index.php), so trusting it here keeps false-positives minimal. A clean report
// (ads loaded, or the user fixed their blocker) clears any prior block flag, so
// the gate is self-healing. A VPN itself is never checked: one that filters ads
// shows up as blocked ads, because what we care about is "are our ads reachable".
function applySecurityVerification(bool $adsBlocked, bool $dnsFiltered): array {
    $blocked = $adsBlocked || $dnsFiltered;
    if ($blocked) {
        $_SESSION['security_ad_blocked'] = true;
    } else {
        unset($_SESSION['security_ad_blocked']);
    }
    $_SESSION['security_observed_ads_blocked'] = $adsBlocked;
    $_SESSION['security_observed_dns_filtered'] = $dnsFiltered;
    $_SESSION['ad_verified'] = !$adsBlocked;
    $_SESSION['dns_verified'] = !$dnsFiltered;
    $_SESSION['security_checked_at'] = time();
    return [
        'ad_verified' => !$adsBlocked,
        'dns_verified' => !$dnsFiltered,
        'blocked' => $blocked,
    ];
}

// One-time welcome bonus. The row lock plus the conditional UPDATE guarantee a
// single credit per account even under concurrent/replayed claim requests.
function claimWelcomeBonus(int $userId): array {
    if ($userId <= 0) {
        return ['success' => false, 'msg' => 'Login first.'];
    }
    $db = getDB();
    $startedTransaction = false;
    try {
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTransaction = true;
        }

        $stmt = $db->prepare("SELECT id, username_needs_setup, welcome_bonus_claimed_at FROM users WHERE id = ? FOR UPDATE");
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        if (!$row) {
            if ($startedTransaction && $db->inTransaction()) $db->rollBack();
            return ['success' => false, 'msg' => 'Account not found.'];
        }
        if (!empty($row['welcome_bonus_claimed_at'])) {
            if ($startedTransaction && $db->inTransaction()) $db->rollBack();
            return ['success' => false, 'already_claimed' => true, 'msg' => 'Welcome bonus already claimed.'];
        }
        if ((int) ($row['username_needs_setup'] ?? 0) === 1) {
            if ($startedTransaction && $db->inTransaction()) $db->rollBack();
            return ['success' => false, 'msg' => 'Choose your username first to claim the welcome bonus.'];
        }

        $amount = getWelcomeBonusAmount();
        $upd = $db->prepare("
            UPDATE users
            SET waiz_cash = waiz_cash + ?, welcome_bonus_claimed_at = NOW()
            WHERE id = ? AND welcome_bonus_claimed_at IS NULL
        ");
        $upd->execute([$amount, $userId]);
        if ($upd->rowCount() !== 1) {
            if ($startedTransaction && $db->inTransaction()) $db->rollBack();
            return ['success' => false, 'already_claimed' => true, 'msg' => 'Welcome bonus already claimed.'];
        }

        insertWaizCashTransaction($db, $userId, $amount, 'credit', 'Welcome Bonus');

        if ($startedTransaction && $db->inTransaction()) {
            $db->commit();
        }
        return ['success' => true, 'amount' => $amount, 'msg' => 'Welcome bonus claimed!'];
    } catch (Throwable $e) {
        if ($startedTransaction && $db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'msg' => 'Could not claim the welcome bonus right now. Please try again.'];
    }
}

// Earnings record for the profile page: recent points history and Waiz cash
// transactions, newest first. Points statuses get the same task/redeem
// normalization as the points history modal.
function getEarningsRecord(int $userId, int $limit = 50): array {
    $db = getDB();
    $limit = max(1, min(100, $limit));

    $pointsStmt = $db->prepare("
        SELECT ph.source, ph.points, ph.status, ph.created_at, ph.task_id,
               (
                   SELECT ts.status
                   FROM task_submissions ts
                   WHERE ts.user_id = ph.user_id
                     AND ts.task_id = ph.task_id
                   ORDER BY COALESCE(ts.updated_at, ts.created_at) DESC, ts.id DESC
                   LIMIT 1
               ) AS latest_task_status,
               (
                   SELECT rt.status
                   FROM redeem_transactions rt
                   WHERE rt.user_id = ph.user_id
                     AND ph.source LIKE 'Redeem%'
                   ORDER BY COALESCE(rt.updated_at, rt.created_at) DESC, rt.id DESC
                   LIMIT 1
               ) AS latest_redeem_status
        FROM points_history ph
        WHERE ph.user_id = ?
        ORDER BY ph.created_at DESC, ph.id DESC
        LIMIT {$limit}
    ");
    $pointsStmt->execute([$userId]);
    $points = $pointsStmt->fetchAll();
    foreach ($points as &$item) {
        if (!empty($item['task_id']) && !empty($item['latest_task_status']) && $item['status'] === 'pending') {
            $item['status'] = $item['latest_task_status'] === 'approved' ? 'success' : $item['latest_task_status'];
        } elseif (stripos((string) ($item['source'] ?? ''), 'Redeem') === 0 && !empty($item['latest_redeem_status']) && $item['status'] === 'pending') {
            $item['status'] = $item['latest_redeem_status'] === 'approved' ? 'success' : $item['latest_redeem_status'];
        }
        unset($item['latest_task_status'], $item['latest_redeem_status'], $item['task_id']);
    }
    unset($item);

    $cashStmt = $db->prepare("
        SELECT amount, type, description, created_at
        FROM waiz_cash_transactions
        WHERE user_id = ?
        ORDER BY created_at DESC, id DESC
        LIMIT {$limit}
    ");
    $cashStmt->execute([$userId]);

    return ['ok' => true, 'points' => $points, 'cash' => $cashStmt->fetchAll()];
}

// ===== FEEDBACK & SUPPORT =====
// Users message "Waiz Support" from the app; admins/managers reply from the
// dashboard Support Inbox. Admin identity (sender_user_id) is stored for
// auditing but is never exposed to the user-facing API.

function ensureSupportSchema(PDO $db): void {
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $db->exec("
        CREATE TABLE IF NOT EXISTS support_threads (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            category VARCHAR(60) NOT NULL,
            subject VARCHAR(140) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            user_unread_count INT(11) NOT NULL DEFAULT 0,
            admin_unread_count INT(11) NOT NULL DEFAULT 0,
            last_message VARCHAR(180) DEFAULT NULL,
            last_message_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_support_threads_user (user_id, last_message_at),
            KEY idx_support_threads_status (status, last_message_at),
            KEY idx_support_threads_unread (admin_unread_count, last_message_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $db->exec("
        CREATE TABLE IF NOT EXISTS support_messages (
            id INT(11) NOT NULL AUTO_INCREMENT,
            thread_id INT(11) NOT NULL,
            sender_type VARCHAR(10) NOT NULL DEFAULT 'user',
            sender_user_id INT(11) DEFAULT NULL,
            message TEXT NOT NULL,
            is_read_by_user TINYINT(1) NOT NULL DEFAULT 0,
            is_read_by_admin TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_support_messages_thread (thread_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    // Display identity for replies ("Lisa · Support Agent"). NULL = plain
    // "Waiz Support" (admin replies / legacy rows).
    try {
        if (!tableHasColumn($db, 'support_messages', 'sender_name')) {
            $db->exec("ALTER TABLE support_messages ADD COLUMN sender_name VARCHAR(60) DEFAULT NULL AFTER sender_user_id");
        }
    } catch (Throwable $e) {}
    try {
        if (!tableHasColumn($db, 'support_threads', 'awaiting_user_since')) {
            $db->exec("ALTER TABLE support_threads ADD COLUMN awaiting_user_since DATETIME DEFAULT NULL AFTER last_message_at");
        }
        $db->exec("UPDATE support_threads SET awaiting_user_since=last_message_at WHERE status='replied' AND awaiting_user_since IS NULL");
    } catch (Throwable $e) {}
    $db->exec("
        CREATE TABLE IF NOT EXISTS support_settings (
            id TINYINT(1) NOT NULL DEFAULT 1,
            bot_reply_enabled TINYINT(1) NOT NULL DEFAULT 1,
            bot_reply_message TEXT NOT NULL,
            auto_close_enabled TINYINT(1) NOT NULL DEFAULT 1,
            auto_close_minutes INT(11) NOT NULL DEFAULT 30,
            auto_close_message TEXT NOT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $defaults = supportDefaultSettings();
    $db->prepare("
        INSERT IGNORE INTO support_settings
        (id, bot_reply_enabled, bot_reply_message, auto_close_enabled, auto_close_minutes, auto_close_message, updated_at)
        VALUES (1, 1, ?, 1, 30, ?, NOW())
    ")->execute([$defaults['bot_reply_message'], $defaults['auto_close_message']]);
    $legacyReply='Hello! Thank you for contacting Waiz Support about your {category}. We have received your message regarding "{subject}" and created ticket #{ticket_id}. Our support team will review the relevant account activity and records. If more information is needed, we will reply here. Please keep this conversation available and avoid creating duplicate tickets, as that may delay the review.';
    $db->prepare('UPDATE support_settings SET bot_reply_message=?,updated_at=NOW() WHERE id=1 AND bot_reply_message=?')->execute([$defaults['bot_reply_message'],$legacyReply]);
}

function supportDefaultSettings(): array {
    return [
        'bot_reply_enabled' => 1,
        'bot_reply_message' => "Hi! We received your {app} support request #{ticket_id} about {category}.\n\nNext step: {next_step}\n\nReply here if you want to add screenshots, transaction details, or anything else that can help. {close_policy}",
        'auto_close_enabled' => 1,
        'auto_close_minutes' => 30,
        'auto_close_message' => 'This ticket has been closed automatically because we did not receive a response after our latest reply. If you still need assistance, please submit a new support ticket and our team will be glad to help.',
    ];
}

function supportGetSettings(PDO $db): array {
    ensureSupportSchema($db);
    $defaults = supportDefaultSettings();
    $row = $db->query("SELECT * FROM support_settings WHERE id = 1 LIMIT 1")->fetch() ?: [];
    return [
        'bot_reply_enabled' => (int) ($row['bot_reply_enabled'] ?? $defaults['bot_reply_enabled']) === 1 ? 1 : 0,
        'bot_reply_message' => trim((string) ($row['bot_reply_message'] ?? $defaults['bot_reply_message'])),
        'auto_close_enabled' => (int) ($row['auto_close_enabled'] ?? $defaults['auto_close_enabled']) === 1 ? 1 : 0,
        'auto_close_minutes' => max(5, min(10080, (int) ($row['auto_close_minutes'] ?? $defaults['auto_close_minutes']))),
        'auto_close_message' => trim((string) ($row['auto_close_message'] ?? $defaults['auto_close_message'])),
    ];
}

function supportRenderBotReply(string $template, array $values): string {
    $category = (string) ($values['category'] ?? 'support concern');
    $nextSteps = [
        'Withdrawal Concern' => 'Please confirm the payout method, approximate request time, and amount. Never send an OTP or password.',
        'Account Concern' => 'Describe what changed and the last time you could access the account. Never send your password or OTP.',
        'Reward Concern' => 'Tell us which reward, activity, and approximate completion time are affected.',
        'Task Concern' => 'Share the task name and the date you submitted it. Keep the original proof available.',
        'Invite / Friends Income' => 'Share the invitee username and approximate join date; we will verify eligibility from server records.',
        'Bug Report' => 'Tell us what you tapped, what you expected, and what appeared. A screenshot is helpful.',
        'Appeal a declined withdrawal' => 'Quote the withdrawal reference (W-number) from your withdrawal history and tell us why you think the decision is wrong. The request is reviewed again; nothing else is required of you.',
        'Impersonation or scam report' => 'Send the username or link of the account that contacted you and a screenshot. Never give anyone your PIN, OTP, password or recovery phrase.',
        'Security report' => 'Describe what you found and the steps to see it. Please do not access other people\'s data while checking.',
        'Other' => 'Add any relevant date, feature, or transaction detail so the team can route this correctly.',
    ];
    return strtr($template, [
        '{app}' => (string) ($values['app'] ?? 'Learnify'),
        '{category}' => $category,
        '{subject}' => (string) ($values['subject'] ?? ''),
        '{ticket_id}' => (string) ($values['ticket_id'] ?? ''),
        '{next_step}' => (string) ($values['next_step'] ?? ($nextSteps[$category] ?? $nextSteps['Other'])),
        '{response_minutes}' => (string) ($values['response_minutes'] ?? 30),
        '{close_policy}' => (string) ($values['close_policy'] ?? 'This conversation will remain available while our team reviews it.'),
    ]);
}

// Close only tickets explicitly waiting for a user response. The timestamp is
// set by both automatic acknowledgements and human replies, and cleared by a
// user reply, which avoids closing a ticket while the team owes the next answer.
function supportAutoCloseInactive(PDO $db): int {
    ensureSupportSchema($db);
    $settings = supportGetSettings($db);
    if (!$settings['auto_close_enabled']) {
        return 0;
    }
    $minutes = (int) $settings['auto_close_minutes'];
    $cutoff = date('Y-m-d H:i:s', time() - ($minutes * 60));
    $stmt = $db->prepare("
        SELECT id
        FROM support_threads
        WHERE status = 'replied'
          AND awaiting_user_since IS NOT NULL
          AND awaiting_user_since <= ?
        LIMIT 200
    ");
    $stmt->execute([$cutoff]);
    $ids = array_map('intval', array_column($stmt->fetchAll() ?: [], 'id'));
    $closed = 0;
    foreach ($ids as $threadId) {
        $now = date('Y-m-d H:i:s');
        $close = $db->prepare("
            UPDATE support_threads
            SET status = 'closed', user_unread_count = user_unread_count + 1,
                last_message = ?, last_message_at = ?, awaiting_user_since = NULL, updated_at = ?
            WHERE id = ? AND status = 'replied'
              AND awaiting_user_since IS NOT NULL
              AND awaiting_user_since <= ?
        ");
        $close->execute([supportThreadPreview($settings['auto_close_message']), $now, $now, $threadId, $cutoff]);
        if ($close->rowCount() !== 1) {
            continue;
        }
        $db->prepare("
            INSERT INTO support_messages
            (thread_id, sender_type, sender_user_id, sender_name, message, is_read_by_user, is_read_by_admin, created_at)
            VALUES (?, 'support', NULL, NULL, ?, 0, 1, ?)
        ")->execute([$threadId, $settings['auto_close_message'], $now]);
        $closed++;
    }
    return $closed;
}

function supportCategories(): array {
    return [
        'Withdrawal Concern',
        'Account Concern',
        'Reward Concern',
        'Task Concern',
        'Invite / Friends Income',
        'Bug Report',
        // 2026-10-21: an appeal route, impersonation reports and security reports have their own categories.
        'Appeal a declined withdrawal',
        'Impersonation or scam report',
        'Security report',
        'Other',
    ];
}

// Returns an error string or null when the message text is acceptable.
function supportValidateMessage(string $message, int $minLength = 10): ?string {
    if ($message === '') {
        return 'Message is required.';
    }
    $length = mb_strlen($message);
    if ($length < $minLength) {
        return "Message must be at least {$minLength} characters.";
    }
    if ($length > 2000) {
        return 'Message is too long (max 2000 characters).';
    }
    return null;
}

// Simple rate limit: one user message every 10 seconds (DB-based, no session writes).
function supportUserIsRateLimited(PDO $db, int $userId): bool {
    $stmt = $db->prepare("SELECT MAX(created_at) FROM support_messages WHERE sender_type = 'user' AND sender_user_id = ?");
    $stmt->execute([$userId]);
    $last = (string) ($stmt->fetchColumn() ?: '');
    return $last !== '' && (time() - strtotime($last)) < 10;
}

function supportThreadPreview(string $message): string {
    $preview = trim((string) preg_replace('/\s+/u', ' ', $message));
    return mb_strlen($preview) > 160 ? mb_substr($preview, 0, 157) . '...' : $preview;
}

function supportGetThreadForUser(PDO $db, int $userId, int $threadId): ?array {
    if ($threadId <= 0) {
        return null;
    }
    $stmt = $db->prepare("SELECT * FROM support_threads WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$threadId, $userId]);
    return $stmt->fetch() ?: null;
}

function supportCreateThread(int $userId, string $category, string $subject, string $message): array {
    $db = getDB();
    ensureSupportSchema($db);
    $category = trim($category);
    $subject = trim($subject);
    $message = trim($message);
    if (!in_array($category, supportCategories(), true)) {
        return ['ok' => false, 'msg' => 'Please choose a valid category.'];
    }
    if ($subject === '') {
        return ['ok' => false, 'msg' => 'Subject is required.'];
    }
    if (mb_strlen($subject) > 120) {
        return ['ok' => false, 'msg' => 'Subject is too long (max 120 characters).'];
    }
    $error = supportValidateMessage($message);
    if ($error !== null) {
        return ['ok' => false, 'msg' => $error];
    }
    if (supportUserIsRateLimited($db, $userId)) {
        return ['ok' => false, 'msg' => 'Please wait a few seconds before sending another message.'];
    }

    $now = date('Y-m-d H:i:s');
    $db->prepare("
        INSERT INTO support_threads
        (user_id, category, subject, status, user_unread_count, admin_unread_count, last_message, last_message_at, created_at, updated_at)
        VALUES (?, ?, ?, 'open', 0, 1, ?, ?, ?, ?)
    ")->execute([$userId, $category, $subject, supportThreadPreview($message), $now, $now, $now]);
    $threadId = (int) $db->lastInsertId();
    $db->prepare("
        INSERT INTO support_messages (thread_id, sender_type, sender_user_id, message, is_read_by_user, is_read_by_admin, created_at)
        VALUES (?, 'user', ?, ?, 1, 0, ?)
    ")->execute([$threadId, $userId, $message, $now]);
    $settings = supportGetSettings($db);
    if ($settings['bot_reply_enabled'] && $settings['bot_reply_message'] !== '') {
        $botReply = supportRenderBotReply($settings['bot_reply_message'], [
            'app' => 'Learnify',
            'category' => $category,
            'subject' => $subject,
            'ticket_id' => $threadId,
            'response_minutes' => (int) $settings['auto_close_minutes'],
            'close_policy' => $settings['auto_close_enabled'] ? 'If we do not hear back within '.(int)$settings['auto_close_minutes'].' minutes, this conversation will close automatically; you can always create a new ticket.' : 'This conversation will remain available while our team reviews it.',
        ]);
        $db->prepare("
            INSERT INTO support_messages
            (thread_id, sender_type, sender_user_id, sender_name, message, is_read_by_user, is_read_by_admin, created_at)
            VALUES (?, 'support', NULL, NULL, ?, 0, 1, ?)
        ")->execute([$threadId, $botReply, $now]);
        $db->prepare("UPDATE support_threads SET status='replied', user_unread_count=user_unread_count+1, last_message=?, last_message_at=?, awaiting_user_since=?, updated_at=? WHERE id=?")
           ->execute([supportThreadPreview($botReply),$now,$now,$now,$threadId]);
    }

    return ['ok' => true, 'thread_id' => $threadId, 'msg' => 'Message sent to Waiz Support.'];
}

function supportGetUserThreads(int $userId): array {
    $db = getDB();
    ensureSupportSchema($db);
    supportAutoCloseInactive($db);
    $stmt = $db->prepare("
        SELECT id, category, subject, status, user_unread_count, last_message, last_message_at, created_at
        FROM support_threads
        WHERE user_id = ?
        ORDER BY last_message_at DESC, id DESC
        LIMIT 30
    ");
    $stmt->execute([$userId]);
    $threads = $stmt->fetchAll();
    $unreadTotal = 0;
    foreach ($threads as $thread) {
        $unreadTotal += (int) ($thread['user_unread_count'] ?? 0);
    }
    return ['ok' => true, 'threads' => $threads, 'unread_total' => $unreadTotal];
}

function supportMarkThreadReadForUser(int $userId, int $threadId): array {
    $db = getDB();
    ensureSupportSchema($db);
    $thread = supportGetThreadForUser($db, $userId, $threadId);
    if (!$thread) {
        return ['ok' => false, 'msg' => 'Conversation not found.'];
    }
    $db->prepare("UPDATE support_messages SET is_read_by_user = 1 WHERE thread_id = ? AND sender_type = 'support' AND is_read_by_user = 0")
       ->execute([$threadId]);
    $db->prepare("UPDATE support_threads SET user_unread_count = 0 WHERE id = ?")->execute([$threadId]);
    return ['ok' => true];
}

function supportGetThreadMessagesForUser(int $userId, int $threadId): array {
    $db = getDB();
    ensureSupportSchema($db);
    supportAutoCloseInactive($db);
    $thread = supportGetThreadForUser($db, $userId, $threadId);
    if (!$thread) {
        return ['ok' => false, 'msg' => 'Conversation not found.'];
    }
    supportMarkThreadReadForUser($userId, $threadId);
    $stmt = $db->prepare("SELECT id, sender_type, sender_name, message, created_at FROM support_messages WHERE thread_id = ? ORDER BY id ASC LIMIT 200");
    $stmt->execute([$threadId]);
    $messages = $stmt->fetchAll() ?: [];
    // Agent display identity only — the internal admin identity (sender_user_id)
    // is never included. When a named agent has replied, the app shows the
    // "You're connected with <name>" line.
    $agentName = '';
    foreach ($messages as &$message) {
        if ((string) ($message['sender_type'] ?? '') === 'support') {
            $name = trim((string) ($message['sender_name'] ?? ''));
            $message['sender_name'] = $name !== '' ? $name : 'Waiz Support';
            if ($name !== '') {
                $agentName = $name;
            }
        } else {
            unset($message['sender_name']);
        }
    }
    unset($message);
    $settings=supportGetSettings($db);$autoCloseAt=null;
    if((string)$thread['status']==='replied'&&!empty($thread['awaiting_user_since'])&&!empty($settings['auto_close_enabled']))$autoCloseAt=date(DATE_ATOM,strtotime((string)$thread['awaiting_user_since'])+((int)$settings['auto_close_minutes']*60));
    return [
        'ok' => true,
        // Only safe thread fields — admin identity is never included.
        'thread' => [
            'id' => (int) $thread['id'],
            'category' => (string) $thread['category'],
            'subject' => (string) $thread['subject'],
            'status' => (string) $thread['status'],
            'created_at' => (string) $thread['created_at'],
            'agent_name' => $agentName,
            'auto_close_at' => $autoCloseAt,
        ],
        'messages' => $messages,
    ];
}

function supportSendUserReply(int $userId, int $threadId, string $message): array {
    $db = getDB();
    ensureSupportSchema($db);
    $thread = supportGetThreadForUser($db, $userId, $threadId);
    if (!$thread) {
        return ['ok' => false, 'msg' => 'Conversation not found.'];
    }
    if (strtolower((string) ($thread['status'] ?? '')) === 'closed') {
        return ['ok' => false, 'msg' => 'This ticket is closed. Please submit a new feedback if you still need help.'];
    }
    $message = trim($message);
    $error = supportValidateMessage($message, 2);
    if ($error !== null) {
        return ['ok' => false, 'msg' => $error];
    }
    if (supportUserIsRateLimited($db, $userId)) {
        return ['ok' => false, 'msg' => 'Please wait a few seconds before sending another message.'];
    }

    $now = date('Y-m-d H:i:s');
    $db->beginTransaction();
    try {
    $lock=$db->prepare("SELECT status FROM support_threads WHERE id=? AND user_id=? FOR UPDATE");$lock->execute([$threadId,$userId]);
    if(strtolower((string)$lock->fetchColumn())==='closed'){$db->rollBack();return ['ok'=>false,'msg'=>'This ticket closed before the reply was received. Please submit a new feedback.'];}
    $db->prepare("
        INSERT INTO support_messages (thread_id, sender_type, sender_user_id, message, is_read_by_user, is_read_by_admin, created_at)
        VALUES (?, 'user', ?, ?, 1, 0, ?)
    ")->execute([$threadId, $userId, $message, $now]);
    // A user reply reopens the thread and flags it unread for the admin.
    $db->prepare("
        UPDATE support_threads
        SET status = 'open', admin_unread_count = admin_unread_count + 1,
            last_message = ?, last_message_at = ?, awaiting_user_since = NULL, updated_at = ?
        WHERE id = ?
    ")->execute([supportThreadPreview($message), $now, $now, $threadId]);
    $db->commit();
    } catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('Support user reply: '.$e->getMessage());return ['ok'=>false,'msg'=>'Could not send the reply safely. Please try again.'];}

    return ['ok' => true, 'msg' => 'Message sent to Waiz Support.'];
}

// ----- Admin (dashboard) side: 'success' key matches dashboard conventions -----

function supportAdminUnreadCount(): int {
    $db = getDB();
    ensureSupportSchema($db);
    supportAutoCloseInactive($db);
    return (int) $db->query("SELECT COUNT(*) FROM support_threads WHERE admin_unread_count > 0")->fetchColumn();
}

function supportAdminGetThreads(string $filter = 'all', string $search = ''): array {
    $db = getDB();
    ensureSupportSchema($db);
    supportAutoCloseInactive($db);
    $where = [];
    $params = [];
    $filter = strtolower(trim($filter));
    if (in_array($filter, ['open', 'replied', 'closed'], true)) {
        $where[] = 'st.status = ?';
        $params[] = $filter;
    } elseif ($filter === 'unread') {
        $where[] = 'st.admin_unread_count > 0';
    }
    $search = trim($search);
    if ($search !== '') {
        $where[] = '(u.username LIKE ? OR u.user_code LIKE ? OR st.subject LIKE ? OR st.category LIKE ? OR st.last_message LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $stmt = $db->prepare("
        SELECT st.id, st.user_id, st.category, st.subject, st.status,
               st.admin_unread_count, st.last_message, st.last_message_at, st.created_at,
               u.username, u.user_code
        FROM support_threads st
        LEFT JOIN users u ON u.id = st.user_id
        {$whereSql}
        ORDER BY (st.admin_unread_count > 0) DESC, st.last_message_at DESC, st.id DESC
        LIMIT 100
    ");
    $stmt->execute($params);
    return ['success' => true, 'threads' => $stmt->fetchAll(), 'unread_count' => supportAdminUnreadCount()];
}

function supportAdminMarkThreadRead(int $threadId): array {
    $db = getDB();
    ensureSupportSchema($db);
    if ($threadId <= 0) {
        return ['success' => false, 'message' => 'Invalid thread.'];
    }
    $db->prepare("UPDATE support_messages SET is_read_by_admin = 1 WHERE thread_id = ? AND sender_type = 'user' AND is_read_by_admin = 0")
       ->execute([$threadId]);
    $db->prepare("UPDATE support_threads SET admin_unread_count = 0 WHERE id = ?")->execute([$threadId]);
    return ['success' => true, 'unread_count' => supportAdminUnreadCount()];
}

function supportAdminGetThreadMessages(int $threadId): array {
    $db = getDB();
    ensureSupportSchema($db);
    $stmt = $db->prepare("
        SELECT st.*, u.username, u.user_code
        FROM support_threads st
        LEFT JOIN users u ON u.id = st.user_id
        WHERE st.id = ?
        LIMIT 1
    ");
    $stmt->execute([$threadId]);
    $thread = $stmt->fetch();
    if (!$thread) {
        return ['success' => false, 'message' => 'Thread not found.'];
    }
    supportAdminMarkThreadRead($threadId);
    $msgStmt = $db->prepare("SELECT id, sender_type, sender_name, message, created_at FROM support_messages WHERE thread_id = ? ORDER BY id ASC LIMIT 300");
    $msgStmt->execute([$threadId]);
    return ['success' => true, 'thread' => $thread, 'messages' => $msgStmt->fetchAll(), 'unread_count' => supportAdminUnreadCount()];
}

function supportAdminReply(int $threadId, ?int $adminUserId, string $message, string $senderName = ''): array {
    $db = getDB();
    ensureSupportSchema($db);
    $stmt = $db->prepare("SELECT id FROM support_threads WHERE id = ? LIMIT 1");
    $stmt->execute([$threadId]);
    if (!$stmt->fetch()) {
        return ['success' => false, 'message' => 'Thread not found.'];
    }
    $message = trim($message);
    if ($message === '') {
        return ['success' => false, 'message' => 'Reply message is required.'];
    }
    if (mb_strlen($message) > 2000) {
        return ['success' => false, 'message' => 'Reply is too long (max 2000 characters).'];
    }

    $senderName = mb_substr(trim($senderName), 0, 60);
    $now = date('Y-m-d H:i:s');
    $db->prepare("
        INSERT INTO support_messages (thread_id, sender_type, sender_user_id, sender_name, message, is_read_by_user, is_read_by_admin, created_at)
        VALUES (?, 'support', ?, ?, ?, 0, 1, ?)
    ")->execute([$threadId, $adminUserId, $senderName !== '' ? $senderName : null, $message, $now]);
    $db->prepare("
        UPDATE support_threads
        SET status = 'replied', user_unread_count = user_unread_count + 1,
            last_message = ?, last_message_at = ?, awaiting_user_since = ?, updated_at = ?
        WHERE id = ?
    ")->execute([supportThreadPreview($message), $now, $now, $now, $threadId]);

    return ['success' => true, 'message' => $senderName !== ''
        ? 'Reply sent as ' . $senderName . ' (support agent).'
        : 'Reply sent as Waiz Support.'];
}

function supportAdminUpdateStatus(int $threadId, string $status): array {
    $db = getDB();
    ensureSupportSchema($db);
    $status = strtolower(trim($status));
    if (!in_array($status, ['open', 'replied', 'closed'], true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }
    $now=date('Y-m-d H:i:s');
    $awaiting=$status==='replied'?$now:null;
    $stmt = $db->prepare("UPDATE support_threads SET status = ?, awaiting_user_since = ?, updated_at = ? WHERE id = ?");
    $stmt->execute([$status,$awaiting,$now,$threadId]);
    if ($stmt->rowCount() < 1) {
        // Row may already hold the same status; confirm the thread exists.
        $check = $db->prepare("SELECT id FROM support_threads WHERE id = ? LIMIT 1");
        $check->execute([$threadId]);
        if (!$check->fetch()) {
            return ['success' => false, 'message' => 'Thread not found.'];
        }
    }
    return ['success' => true, 'status' => $status];
}

function supportAdminGetSettings(): array {
    $settings = supportGetSettings(getDB());
    return ['success' => true, 'settings' => $settings];
}

function supportAdminSaveSettings(array $input): array {
    $db = getDB();
    ensureSupportSchema($db);
    $botMessage = trim((string) ($input['bot_reply_message'] ?? ''));
    $closeMessage = trim((string) ($input['auto_close_message'] ?? ''));
    $minutes = (int) ($input['auto_close_minutes'] ?? 30);
    if ($botMessage === '' || mb_strlen($botMessage) > 2000) {
        return ['success' => false, 'message' => 'Bot reply must be between 1 and 2000 characters.'];
    }
    if ($closeMessage === '' || mb_strlen($closeMessage) > 2000) {
        return ['success' => false, 'message' => 'Auto-close message must be between 1 and 2000 characters.'];
    }
    if ($minutes < 5 || $minutes > 10080) {
        return ['success' => false, 'message' => 'Auto-close time must be between 5 minutes and 7 days.'];
    }
    $db->prepare("
        UPDATE support_settings
        SET bot_reply_enabled = ?, bot_reply_message = ?,
            auto_close_enabled = ?, auto_close_minutes = ?,
            auto_close_message = ?, updated_at = NOW()
        WHERE id = 1
    ")->execute([
        !empty($input['bot_reply_enabled']) ? 1 : 0,
        $botMessage,
        !empty($input['auto_close_enabled']) ? 1 : 0,
        $minutes,
        $closeMessage,
    ]);
    supportAutoCloseInactive($db);
    return ['success' => true, 'message' => 'Support automation settings saved.', 'settings' => supportGetSettings($db)];
}





function getWaizCashActiveInviteCount(PDO $db, int $userId): int {
    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE referred_by = ? AND level >= 2");
    $stmt->execute([$userId]);
    return (int) ($stmt->fetchColumn() ?: 0);
}

// ===== SPIN WHEEL (server-authoritative) =====
// Every spin's outcome — spins consumed, coins awarded, phase transitions — is
// decided here, never by the browser. The client only animates to the returned
// segment index, so coins/spins/balances can never be forged from POST data.

const SPIN_WHEEL_GOAL = 700;
// Hidden plot-twist gate: coins approach but NEVER reach 700 until the player has
// invited this many friends who EACH reached SPIN_WHEEL_INVITE_QUIZ_CORRECTS lifetime
// correct quiz answers.
const SPIN_WHEEL_INVITE_REQUIREMENT = 700;
// Each qualifying invited friend must have at least this many lifetime correct quiz
// answers (summed across all their quiz sessions).
const SPIN_WHEEL_INVITE_QUIZ_CORRECTS = 10;

// Per-user point (630.00 .. 639.99, stable) where the healthy 30-50/spin awards
// stop and the near-impossible "dust crawl" toward 700 begins (e.g. 633.xx).
function spinTaperStart(int $userId): float {
    $frac = (($userId * 37 + 11) % 1000) / 100; // 0.00 .. 9.99
    return round(630 + $frac, 2);                // 630.00 .. 639.99
}

// Per-user hidden ceiling just below 700 (698.00–699.49), stable across spins.
// Coins approach it asymptotically but never reach 700, so withdrawal stays
// locked unless the Earner-rank invite gate is met.
function spinWheelHiddenCeiling(int $userId): float {
    $frac = (($userId * 73 + 17) % 150) / 100; // 0.00 .. 1.49
    return round(698 + $frac, 2);              // 698.00 .. 699.49
}

// Coin award for one coin-hunt spin:
//   • Gate met (>= 700 quiz-qualified invites) → award the EXACT remainder to 700.
//   • Below the per-user taper line (~635) → a healthy 30.00-50.00 coins (with cents,
//     e.g. 33.23), never overshooting the taper line.
//   • At/after the taper line → tiny 0.012-0.040 dust, crawling toward (but never
//     reaching) the sub-700 hidden ceiling. This is the "can't hit 700" twist.
function spinWheelCoinAward(float $coins, int $qualifiedInvites, int $userId): float {
    if ($qualifiedInvites >= SPIN_WHEEL_INVITE_REQUIREMENT) {
        return max(0, round(SPIN_WHEEL_GOAL - $coins, 5));
    }
    $taper = spinTaperStart($userId);
    if ($coins < $taper) {
        $award = round(30 + (mt_rand(0, 2000) / 100), 2); // 30.00 .. 50.00
        if ($coins + $award > $taper) {
            $award = round(max(0.01, $taper - $coins), 2);
        }
        return $award;
    }
    $ceil = spinWheelHiddenCeiling($userId);
    $gap  = max(0, round($ceil - $coins, 5));
    if ($gap <= 0) return 0;
    $dust = round(0.012 + (mt_rand(0, 28) / 1000), 3); // 0.012 .. 0.040 (e.g. 0.023)
    return round(min($dust, $gap), 3);
}


// Count a user's referrals who EACH reached at least SPIN_WHEEL_INVITE_QUIZ_CORRECTS
// lifetime correct quiz answers (summed across all of that friend's quiz sessions).
// This is the spin-withdrawal gate metric. Fail-safe: returns 0 if the quiz table is
// unavailable so the spin flow can never break.
function getQuizQualifiedInviteCount(PDO $db, int $userId): int {
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM (
                SELECT u.id
                  FROM users u
                  JOIN user_quiz_sessions s ON s.user_id = u.id
                 WHERE u.referred_by = ?
                 GROUP BY u.id
                HAVING COALESCE(SUM(s.correct_count), 0) >= ?
            ) AS qualified
        ");
        $stmt->execute([$userId, SPIN_WHEEL_INVITE_QUIZ_CORRECTS]);
        return (int) ($stmt->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

// Perform exactly one spin under a row lock. Returns the authoritative new state.
function spinWheelPerform(int $userId): array {
    if ($userId <= 0) return ['ok' => false, 'msg' => 'Login required.'];
    $db = getDB();
    $startedTx = false;
    try {
        if (!$db->inTransaction()) { $db->beginTransaction(); $startedTx = true; }

        $st = $db->prepare("SELECT phase, intro_used, coins, spins, invite_offset FROM user_spin_state WHERE user_id = ? FOR UPDATE");
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $db->prepare("INSERT IGNORE INTO user_spin_state (user_id, phase, intro_used, coins, spins, invite_offset) VALUES (?, 'intro', 0, 0, 2, 0)")
               ->execute([$userId]);
            $st->execute([$userId]);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: ['phase' => 'intro', 'intro_used' => 0, 'coins' => 0, 'spins' => 2, 'invite_offset' => 0];
        }

        $phase        = ($row['phase'] === 'coin_hunt') ? 'coin_hunt' : 'intro';
        $introUsed    = max(0, (int) $row['intro_used']);
        $coins        = max(0, (float) $row['coins']);
        $spins        = max(0, (int) $row['spins']);
        $inviteOffset = max(0, (int) $row['invite_offset']);

        if ($spins < 1) {
            if ($startedTx) $db->rollBack();
            return ['ok' => false, 'no_spins' => true, 'msg' => 'No spins left. Complete Daily Missions or invite friends.'];
        }

        $totalActiveInvites = getWaizCashActiveInviteCount($db, $userId);
        $activeInvites = max(0, $totalActiveInvites - $inviteOffset);
        // Spin-withdrawal gate metric: invites who each reached 10 correct quiz answers.
        $qualifiedInvites = max(0, getQuizQualifiedInviteCount($db, $userId) - $inviteOffset);
        $gateMet = $qualifiedInvites >= SPIN_WHEEL_INVITE_REQUIREMENT;

        $spins -= 1; // consume one spin
        $result = ['ok' => true];

        if ($phase === 'intro') {
            $introUsed += 1;
            $result['win_index'] = 0;
            $result['unlocked']  = true;
            $spins += 1;          // +1 bonus spin
            $coins  = 0;
            $phase  = 'coin_hunt';
            $result['award'] = 0;
        } else {
            $award = spinWheelCoinAward($coins, $qualifiedInvites, $userId);
            $cap   = $gateMet ? (float) SPIN_WHEEL_GOAL : spinWheelHiddenCeiling($userId);
            $coins = min($cap, round($coins + $award, 5));
            $result['win_index'] = 0;
            $result['award']     = $award;
        }

        $db->prepare("UPDATE user_spin_state SET phase = ?, intro_used = ?, coins = ?, spins = ?, updated_at = NOW() WHERE user_id = ?")
           ->execute([$phase, $introUsed, $coins, $spins, $userId]);

        if ($startedTx) $db->commit();

        $result['phase']          = $phase;
        $result['coins']          = $coins;
        $result['spins']          = $spins;
        $result['intro_used']     = $introUsed;
        $result['active_invites'] = $activeInvites;
        $result['qualified_invites'] = $qualifiedInvites;
        $result['invite_requirement'] = SPIN_WHEEL_INVITE_REQUIREMENT;
        $result['can_withdraw']   = ($coins >= SPIN_WHEEL_GOAL || $gateMet) ? 1 : 0;
        $result['goal']           = SPIN_WHEEL_GOAL;
        return $result;
    } catch (Throwable $e) {
        if ($startedTx && $db->inTransaction()) $db->rollBack();
        error_log('spinWheelPerform error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Spin failed. Please try again.'];
    }
}

// Self-healing: the `held` flag tracks rows whose Waiz Cash was deducted up
// front (the hold model). Older rows predate it and have held = 0, so they keep


// Refund a held Waiz Cash withdrawal back to the user. Only rows that actually
// deducted up front (held = 1) are refunded, exactly once, so legacy rows and








function insertWithdrawalProofRow(PDO $pdo, array $data): bool {
    return insertRowWithLegacyId($pdo, 'withdrawal_proofs', $data);
}

function insertRanking15DayResultRow(PDO $pdo, array $data): bool {
    return insertRowWithLegacyId($pdo, 'ranking_15day_results', $data);
}

function insertRankingHistoryRow(PDO $pdo, array $data): bool {
    return insertRowWithLegacyId($pdo, 'ranking_history', $data);
}




function insertUserRow(PDO $pdo, array $data): bool {
    return insertRowWithLegacyId($pdo, 'users', $data);
}

function insertUserRowReturningId(PDO $pdo, array $data): int {
    return insertRowWithLegacyIdReturningId($pdo, 'users', $data);
}

function insertRankingParticipantRow(PDO $pdo, array $data): bool {
    return insertRowWithLegacyId($pdo, 'ranking_participants', $data);
}

function insertTaskRow(PDO $pdo, array $data): int {
    return insertRowWithLegacyIdReturningId($pdo, 'tasks', $data);
}


function ensureNotificationsTable(PDO $pdo): void {
    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS notifications (
                id INT(11) NOT NULL AUTO_INCREMENT,
                user_id INT(11) NOT NULL,
                type VARCHAR(50) NOT NULL DEFAULT 'system',
                title VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_notifications_user_id (user_id),
                KEY idx_notifications_is_read (is_read)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    } catch (Exception $e) {
        // Ignore notification table bootstrap errors.
    }
}

// ========== NOTIFICATIONS ==========

/**
 * Add a notification for a user
 */
function addNotification(int $userId, string $type, string $title, string $message): bool {
    $db = getDB();
    $ok = insertRowWithLegacyId($db, 'notifications', [
        'user_id' => $userId,
        'type' => $type,
        'title' => $title,
        'message' => $message,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    // Redeem approvals are handled by the configurable approval-receipt flow
    // below. Keeping them out of this default Learnify queue makes the admin's
    // selected bot and private-receipt toggle authoritative.
    if ($ok && !str_starts_with($title, 'Get Code ') && in_array($type, ['task','redeem_declined','bonus'], true)) {
        try { require_once __DIR__ . '/telegram_user_notifications.php'; waizQueuePrivateTelegramNotification($userId, $type, $title, $message); } catch (Throwable $e) {}
    }
    return $ok;
}


function getDeclineScripts(bool $onlyActive = false): array {
    $db = getDB();
    $sql = "SELECT * FROM decline_scripts";
    if ($onlyActive) {
        $sql .= " WHERE active = 1";
    }
    $sql .= " ORDER BY sort_order ASC, id ASC";
    try {
        return $db->query($sql)->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function saveDeclineScript(?int $scriptId, string $title, string $scriptText, int $active = 1): array {
    $db = getDB();
    $title = trim($title);
    $scriptText = trim($scriptText);
    if ($title === '' || $scriptText === '') {
        return ['success' => false, 'message' => 'Title and script are required.'];
    }

    try {
        if ($scriptId && $scriptId > 0) {
            $stmt = $db->prepare("
                UPDATE decline_scripts
                SET title = ?, script_text = ?, active = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$title, $scriptText, $active ? 1 : 0, $scriptId]);
        } else {
            $sortOrder = 0;
            try {
                $sortOrder = (int) $db->query("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM decline_scripts")->fetchColumn();
            } catch (Throwable $e) {
                $sortOrder = 0;
            }
            $stmt = $db->prepare("
                INSERT INTO decline_scripts (title, script_text, active, sort_order, created_at, updated_at)
                VALUES (?, ?, ?, ?, NOW(), NOW())
            ");
            $stmt->execute([$title, $scriptText, $active ? 1 : 0, $sortOrder]);
            $scriptId = (int) $db->lastInsertId();
        }
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Unable to save decline script.'];
    }

    return ['success' => true, 'message' => 'Decline script saved.', 'script_id' => (int) $scriptId];
}

function deleteDeclineScript(int $scriptId): array {
    $db = getDB();
    try {
        $stmt = $db->prepare("DELETE FROM decline_scripts WHERE id = ? LIMIT 1");
        $stmt->execute([$scriptId]);
        if ($stmt->rowCount() !== 1) {
            return ['success' => false, 'message' => 'Decline script not found.'];
        }
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Unable to delete decline script.'];
    }

    return ['success' => true, 'message' => 'Decline script deleted.'];
}

function buildWaizCodeAccessPath(string $accessNonce = '{access_nonce}'): string {
    $token = trim($accessNonce);
    if ($token === '') {
        $token = '{access_nonce}';
    }
    return buildWaizCodeRevealPath() . '?access=' . rawurlencode($token);
}

function buildWaizCodeRevealPath(): string {
    $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    $basePath = $scriptDir === '/' || $scriptDir === '.' ? '' : rtrim($scriptDir, '/');
    return $basePath . '/get_code.php';
}

function buildWaizCodeAccessUrl(string $accessNonce = '{access_nonce}'): string {
    return rtrim(getBaseUrl(), '/') . buildWaizCodeAccessPath($accessNonce);
}

function buildWaizCodeRevealUrl(): string {
    return rtrim(getBaseUrl(), '/') . buildWaizCodeRevealPath();
}

function waizCodeLinkHasPlaceholders(string $template): bool {
    $template = trim($template);
    if ($template === '') {
        return false;
    }

    return str_contains($template, '{access_nonce}')
        || str_contains($template, '{access_url}')
        || str_contains($template, '{destination_url}')
        || str_contains($template, '{destination_link}');
}

function resolveWaizCodeShortenerLink(string $template, string $accessNonce): string {
    $template = trim($template);
    if ($template === '') {
        return '';
    }

    $accessUrl = buildWaizCodeAccessUrl($accessNonce);
    return strtr($template, [
        '{access_nonce}' => $accessNonce,
        '{access_url}' => $accessUrl,
        '{destination_url}' => rawurlencode($accessUrl),
        '{destination_link}' => rawurlencode($accessUrl),
    ]);
}

function normalizeWaizCodeAccessNonce(?string $rawValue, bool $allowSessionFallback = true): string {
    $rawValue = (string) $rawValue;
    $decoded = rawurldecode(trim($rawValue));
    if ($allowSessionFallback && $decoded === '{access_nonce}') {
        return trim((string) ($_SESSION['waiz_code_access_nonce'] ?? ''));
    }

    return preg_replace('/[^a-z0-9]/i', '', $decoded);
}

function ensureWaizCodeUserColumns(PDO $db): void {
    if (!tableExists($db, 'users')) {
        return;
    }

    ensureColumns($db, 'users', [
        'waiz_code_progress_count' => "ALTER TABLE users ADD COLUMN waiz_code_progress_count INT(11) NOT NULL DEFAULT 0",
        'waiz_code_total_claimed' => "ALTER TABLE users ADD COLUMN waiz_code_total_claimed INT(11) NOT NULL DEFAULT 0",
        'tokens' => "ALTER TABLE users ADD COLUMN tokens INT(11) NOT NULL DEFAULT 0",
        'token_3d' => "ALTER TABLE users ADD COLUMN token_3d INT(11) NOT NULL DEFAULT 0",
        'token_15d' => "ALTER TABLE users ADD COLUMN token_15d INT(11) NOT NULL DEFAULT 0",
    ]);
}

function getWaizCodeSessionFingerprint(): string {
    $sessionId = (string) session_id();
    $userAgent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    return hash('sha256', $sessionId . '|' . $userAgent);
}

function ensureWaizCodeSchema(PDO $db): void {
    // Once per connection per request. It was called 7 times by a single
    // reward-settings read, each time re-issuing four CREATE TABLE statements.
    static $done = [];
    $key = spl_object_id($db);
    if (isset($done[$key])) return;
    $done[$key] = true;
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS waiz_code_settings (
                id INT(11) NOT NULL AUTO_INCREMENT,
                button_shortener_link TEXT DEFAULT NULL,
                shortener_link TEXT DEFAULT NULL,
                destination_link TEXT DEFAULT NULL,
                reward_points INT(11) NOT NULL DEFAULT 50,
                codes_per_token INT(11) NOT NULL DEFAULT 3,
                daily_limit INT(11) NOT NULL DEFAULT 30,
                countdown_seconds INT(11) NOT NULL DEFAULT 10,
                cheat_warning TEXT DEFAULT NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS waiz_code_claims (
                id INT(11) NOT NULL AUTO_INCREMENT,
                user_id INT(11) NOT NULL,
                link_pool_id INT(11) DEFAULT NULL,
                launch_link_snapshot TEXT DEFAULT NULL,
                access_nonce VARCHAR(64) NOT NULL,
                code_value VARCHAR(16) NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'issued',
                shortener_started_at DATETIME DEFAULT NULL,
                revealed_at DATETIME DEFAULT NULL,
                claim_available_at DATETIME DEFAULT NULL,
                claimed_at DATETIME DEFAULT NULL,
                points_awarded INT(11) NOT NULL DEFAULT 0,
                token_awarded TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME DEFAULT NULL,
                session_fingerprint VARCHAR(64) DEFAULT NULL,
                user_agent VARCHAR(255) DEFAULT NULL,
                ip_address VARCHAR(64) DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_waiz_code_access_nonce (access_nonce),
                UNIQUE KEY uniq_waiz_code_value (code_value),
                KEY idx_waiz_code_claims_user_status (user_id, status, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $db->exec("
            CREATE TABLE IF NOT EXISTS waiz_code_link_pool (
                id INT(11) NOT NULL AUTO_INCREMENT,
                link_url TEXT NOT NULL,
                batch_date DATE DEFAULT NULL,
                batch_position INT(11) DEFAULT NULL,
                assigned_user_id INT(11) DEFAULT NULL,
                assigned_claim_id INT(11) DEFAULT NULL,
                assigned_at DATETIME DEFAULT NULL,
                completed_claim_id INT(11) DEFAULT NULL,
                completed_at DATETIME DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                deleted_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                KEY idx_waiz_code_link_pool_batch (batch_date, batch_position),
                KEY idx_waiz_code_link_pool_assigned_user (assigned_user_id),
                KEY idx_waiz_code_link_pool_deleted (deleted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if (tableExists($db, 'waiz_code_settings')) {
            ensureColumns($db, 'waiz_code_settings', [
                'button_shortener_link' => "ALTER TABLE waiz_code_settings ADD COLUMN button_shortener_link TEXT DEFAULT NULL AFTER id",
                'shortener_link' => "ALTER TABLE waiz_code_settings ADD COLUMN shortener_link TEXT DEFAULT NULL",
                'destination_link' => "ALTER TABLE waiz_code_settings ADD COLUMN destination_link TEXT DEFAULT NULL",
                'reward_points' => "ALTER TABLE waiz_code_settings ADD COLUMN reward_points INT(11) NOT NULL DEFAULT 50",
                'codes_per_token' => "ALTER TABLE waiz_code_settings ADD COLUMN codes_per_token INT(11) NOT NULL DEFAULT 3",
                'daily_limit' => "ALTER TABLE waiz_code_settings ADD COLUMN daily_limit INT(11) NOT NULL DEFAULT 30",
                'countdown_seconds' => "ALTER TABLE waiz_code_settings ADD COLUMN countdown_seconds INT(11) NOT NULL DEFAULT 10",
                'cheat_warning' => "ALTER TABLE waiz_code_settings ADD COLUMN cheat_warning TEXT DEFAULT NULL",
                'active' => "ALTER TABLE waiz_code_settings ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1",
                'updated_at' => "ALTER TABLE waiz_code_settings ADD COLUMN updated_at DATETIME DEFAULT NULL",
                'limit_migrated' => "ALTER TABLE waiz_code_settings ADD COLUMN limit_migrated TINYINT(1) NOT NULL DEFAULT 0",
            ]);
            // ONE-TIME bump to the new 30/day per-user Get Code limit (fires once via the
            // limit_migrated flag, then admins remain free to change daily_limit).
            try { $db->exec("UPDATE waiz_code_settings SET daily_limit = 30, limit_migrated = 1 WHERE COALESCE(limit_migrated, 0) = 0"); } catch (Throwable $e) {}
        }
        if (tableExists($db, 'waiz_code_claims')) {
            ensureColumns($db, 'waiz_code_claims', [
                'user_id' => "ALTER TABLE waiz_code_claims ADD COLUMN user_id INT(11) NOT NULL",
                'link_pool_id' => "ALTER TABLE waiz_code_claims ADD COLUMN link_pool_id INT(11) DEFAULT NULL AFTER user_id",
                'launch_link_snapshot' => "ALTER TABLE waiz_code_claims ADD COLUMN launch_link_snapshot TEXT DEFAULT NULL AFTER link_pool_id",
                'access_nonce' => "ALTER TABLE waiz_code_claims ADD COLUMN access_nonce VARCHAR(64) NOT NULL",
                'code_value' => "ALTER TABLE waiz_code_claims ADD COLUMN code_value VARCHAR(16) NOT NULL",
                'status' => "ALTER TABLE waiz_code_claims ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'issued'",
                'shortener_started_at' => "ALTER TABLE waiz_code_claims ADD COLUMN shortener_started_at DATETIME DEFAULT NULL",
                'revealed_at' => "ALTER TABLE waiz_code_claims ADD COLUMN revealed_at DATETIME DEFAULT NULL",
                'claim_available_at' => "ALTER TABLE waiz_code_claims ADD COLUMN claim_available_at DATETIME DEFAULT NULL",
                'claimed_at' => "ALTER TABLE waiz_code_claims ADD COLUMN claimed_at DATETIME DEFAULT NULL",
                'points_awarded' => "ALTER TABLE waiz_code_claims ADD COLUMN points_awarded INT(11) NOT NULL DEFAULT 0",
                'token_awarded' => "ALTER TABLE waiz_code_claims ADD COLUMN token_awarded TINYINT(1) NOT NULL DEFAULT 0",
                'expires_at' => "ALTER TABLE waiz_code_claims ADD COLUMN expires_at DATETIME DEFAULT NULL",
                'session_fingerprint' => "ALTER TABLE waiz_code_claims ADD COLUMN session_fingerprint VARCHAR(64) DEFAULT NULL AFTER expires_at",
                'user_agent' => "ALTER TABLE waiz_code_claims ADD COLUMN user_agent VARCHAR(255) DEFAULT NULL",
                'ip_address' => "ALTER TABLE waiz_code_claims ADD COLUMN ip_address VARCHAR(64) DEFAULT NULL",
            ]);
            ensureTableIndex($db, 'waiz_code_claims', 'uniq_waiz_code_access_nonce', "ALTER TABLE waiz_code_claims ADD UNIQUE KEY uniq_waiz_code_access_nonce (access_nonce)");
            ensureTableIndex($db, 'waiz_code_claims', 'uniq_waiz_code_value', "ALTER TABLE waiz_code_claims ADD UNIQUE KEY uniq_waiz_code_value (code_value)");
            ensureTableIndex($db, 'waiz_code_claims', 'idx_waiz_code_claims_user_status', "ALTER TABLE waiz_code_claims ADD KEY idx_waiz_code_claims_user_status (user_id, status, created_at)");
        }
        if (tableExists($db, 'waiz_code_link_pool')) {
            ensureColumns($db, 'waiz_code_link_pool', [
                'link_url' => "ALTER TABLE waiz_code_link_pool ADD COLUMN link_url TEXT NOT NULL",
                'batch_date' => "ALTER TABLE waiz_code_link_pool ADD COLUMN batch_date DATE DEFAULT NULL",
                'batch_position' => "ALTER TABLE waiz_code_link_pool ADD COLUMN batch_position INT(11) DEFAULT NULL",
                'assigned_user_id' => "ALTER TABLE waiz_code_link_pool ADD COLUMN assigned_user_id INT(11) DEFAULT NULL",
                'assigned_claim_id' => "ALTER TABLE waiz_code_link_pool ADD COLUMN assigned_claim_id INT(11) DEFAULT NULL",
                'assigned_at' => "ALTER TABLE waiz_code_link_pool ADD COLUMN assigned_at DATETIME DEFAULT NULL",
                'completed_claim_id' => "ALTER TABLE waiz_code_link_pool ADD COLUMN completed_claim_id INT(11) DEFAULT NULL",
                'completed_at' => "ALTER TABLE waiz_code_link_pool ADD COLUMN completed_at DATETIME DEFAULT NULL",
                'created_at' => "ALTER TABLE waiz_code_link_pool ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
                'deleted_at' => "ALTER TABLE waiz_code_link_pool ADD COLUMN deleted_at DATETIME DEFAULT NULL",
            ]);
            ensureTableIndex($db, 'waiz_code_link_pool', 'idx_waiz_code_link_pool_batch', "ALTER TABLE waiz_code_link_pool ADD KEY idx_waiz_code_link_pool_batch (batch_date, batch_position)");
            ensureTableIndex($db, 'waiz_code_link_pool', 'idx_waiz_code_link_pool_assigned_user', "ALTER TABLE waiz_code_link_pool ADD KEY idx_waiz_code_link_pool_assigned_user (assigned_user_id)");
            ensureTableIndex($db, 'waiz_code_link_pool', 'idx_waiz_code_link_pool_deleted', "ALTER TABLE waiz_code_link_pool ADD KEY idx_waiz_code_link_pool_deleted (deleted_at)");
        }
    } catch (Throwable $e) {
        // Best effort only.
    }
}

function getWaizCodeDailyPoolTarget(PDO $db): int {
    ensureWaizCodeSchema($db);
    try {
        $stmt = $db->query("SELECT daily_limit FROM waiz_code_settings ORDER BY id ASC LIMIT 1");
        $limit = (int) ($stmt->fetchColumn() ?: 10);
    } catch (Throwable $e) {
        $limit = 10;
    }

    return max(1, min(100, $limit));
}

function normalizeWaizCodePoolLink(string $link): string {
    $link = trim($link);
    if ($link === '') {
        return '';
    }

    if (!preg_match('~^https?://~i', $link)) {
        return '';
    }

    return $link;
}

function parseWaizCodePoolLinks(string $rawLinks): array {
    $parts = preg_split('/[\s,]+/', $rawLinks) ?: [];
    $links = [];
    foreach ($parts as $part) {
        $link = normalizeWaizCodePoolLink((string) $part);
        if ($link === '') {
            continue;
        }
        $links[] = $link;
    }
    return array_values(array_unique($links));
}

function ensureWaizCodeDailyLinkBatch(PDO $db, ?string $batchDate = null): void {
    ensureWaizCodeSchema($db);
    $batchDate = $batchDate ?: date('Y-m-d');
    $batchSize = getWaizCodeDailyPoolTarget($db);

    // If admin lowers the daily limit, move unused extra links back to the queue.
    try {
        $trimStmt = $db->prepare("
            SELECT id
            FROM waiz_code_link_pool
            WHERE deleted_at IS NULL
              AND batch_date = ?
            ORDER BY COALESCE(batch_position, 999999) DESC, id DESC
        ");
        $trimStmt->execute([$batchDate]);
        $trimIds = array_map('intval', array_column($trimStmt->fetchAll() ?: [], 'id'));
        if ($trimIds) {
            $countStmt = $db->prepare("
                SELECT COUNT(*)
                FROM waiz_code_link_pool
                WHERE deleted_at IS NULL
                  AND batch_date = ?
            ");
            $countStmt->execute([$batchDate]);
            $currentCount = (int) $countStmt->fetchColumn();

            if ($currentCount > $batchSize) {
                $excess = $currentCount - $batchSize;
                $releaseStmt = $db->prepare("
                    UPDATE waiz_code_link_pool
                    SET batch_date = NULL,
                        batch_position = NULL
                    WHERE id = ?
                    LIMIT 1
                ");
                foreach (array_slice($trimIds, 0, $excess) as $id) {
                    $releaseStmt->execute([$id]);
                }
                rebalanceWaizCodeBatchPositions($db, $batchDate);
            }
        }
    } catch (Throwable $e) {
    }

    $countStmt = $db->prepare("
        SELECT COUNT(*)
        FROM waiz_code_link_pool
        WHERE deleted_at IS NULL
          AND batch_date = ?
    ");
    $countStmt->execute([$batchDate]);
    $assignedCount = (int) $countStmt->fetchColumn();
    if ($assignedCount >= $batchSize) {
        return;
    }

    $needed = $batchSize - $assignedCount;
    $selectStmt = $db->prepare("
        SELECT id
        FROM waiz_code_link_pool
        WHERE deleted_at IS NULL
          AND batch_date IS NULL
        ORDER BY id ASC
        LIMIT {$needed}
    ");
    $selectStmt->execute();
    $ids = array_map('intval', array_column($selectStmt->fetchAll() ?: [], 'id'));
    if (!$ids) {
        return;
    }

    $position = $assignedCount;
    $updateStmt = $db->prepare("
        UPDATE waiz_code_link_pool
        SET batch_date = ?, batch_position = ?, assigned_at = COALESCE(assigned_at, NULL)
        WHERE id = ?
        LIMIT 1
    ");
    foreach ($ids as $id) {
        $position++;
        $updateStmt->execute([$batchDate, $position, $id]);
    }
}

function hasWaizCodeLinkPool(PDO $db): bool {
    ensureWaizCodeSchema($db);
    try {
        $stmt = $db->query("
            SELECT id
            FROM waiz_code_link_pool
            WHERE deleted_at IS NULL
            LIMIT 1
        ");
        return (bool) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}


function getTodayWaizCodePoolLinks(PDO $db, ?string $batchDate = null): array {
    ensureWaizCodeSchema($db);
    $batchDate = $batchDate ?: date('Y-m-d');
    try {
        $stmt = $db->prepare("
            SELECT *
            FROM waiz_code_link_pool
            WHERE deleted_at IS NULL
              AND batch_date = ?
            ORDER BY COALESCE(batch_position, 999999) ASC, id ASC
        ");
        $stmt->execute([$batchDate]);
        return $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

function getUserActiveWaizCodeClaim(PDO $db, int $userId): ?array {
    if ($userId <= 0) {
        return null;
    }

    try {
        $stmt = $db->prepare("
            SELECT *
            FROM waiz_code_claims
            WHERE user_id = ?
              AND status IN ('issued', 'revealed')
              AND (expires_at IS NULL OR expires_at >= NOW())
            ORDER BY id DESC
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        return $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function getWaizCodePoolStats(PDO $db): array {
    ensureWaizCodeSchema($db);
    ensureWaizCodeDailyLinkBatch($db);
    $today = date('Y-m-d');
    $stats = [
        'batch_size' => getWaizCodeDailyPoolTarget($db),
        'today_batch_date' => $today,
        'today_loaded_count' => 0,
        'today_completed_count' => 0,
        'today_remaining_count' => 0,
        'queued_count' => 0,
        'last_day_batch_date' => null,
        'last_day_loaded_count' => 0,
        'pool_mode' => false,
    ];
    try {
        $stmt = $db->prepare("
            SELECT
                COUNT(*) AS total_count
            FROM waiz_code_link_pool
            WHERE deleted_at IS NULL
              AND batch_date = ?
        ");
        $stmt->execute([$today]);
        $row = $stmt->fetch() ?: [];
        $stats['today_loaded_count'] = max(0, (int) ($row['total_count'] ?? 0));
        $stats['today_completed_count'] = 0;
        $stats['today_remaining_count'] = $stats['today_loaded_count'];

        $queuedStmt = $db->query("
            SELECT COUNT(*)
            FROM waiz_code_link_pool
            WHERE deleted_at IS NULL
              AND batch_date IS NULL
        ");
        $stats['queued_count'] = max(0, (int) $queuedStmt->fetchColumn());

        $lastDayStmt = $db->prepare("
            SELECT batch_date, COUNT(*) AS total_count
            FROM waiz_code_link_pool
            WHERE deleted_at IS NULL
              AND batch_date < ?
            GROUP BY batch_date
            ORDER BY batch_date DESC
            LIMIT 1
        ");
        $lastDayStmt->execute([$today]);
        $lastDay = $lastDayStmt->fetch() ?: [];
        if ($lastDay) {
            $stats['last_day_batch_date'] = (string) ($lastDay['batch_date'] ?? '');
            $stats['last_day_loaded_count'] = max(0, (int) ($lastDay['total_count'] ?? 0));
        }
    } catch (Throwable $e) {
    }
    $stats['pool_mode'] = ($stats['today_loaded_count'] > 0) || ($stats['queued_count'] > 0) || hasWaizCodeLinkPool($db);
    return $stats;
}

function getWaizCodePoolRows(PDO $db, int $limit = 40): array {
    ensureWaizCodeSchema($db);
    $limit = max(1, min(200, $limit));
    $rows = [];

    try {
        $stmt = $db->query("
            SELECT id, link_url, batch_date, batch_position, assigned_user_id, assigned_at, completed_at, created_at
            FROM waiz_code_link_pool
            WHERE deleted_at IS NULL
            ORDER BY
                CASE WHEN batch_date IS NULL THEN 1 ELSE 0 END ASC,
                batch_date DESC,
                COALESCE(batch_position, 999999) ASC,
                id DESC
            LIMIT {$limit}
        ");
        $rows = $stmt->fetchAll() ?: [];
    } catch (Throwable $e) {
        return [];
    }

    $today = date('Y-m-d');
    foreach ($rows as &$row) {
        $batchDate = trim((string) ($row['batch_date'] ?? ''));

        $status = 'Queued';
        if ($batchDate !== '') {
            if ($batchDate === $today) {
                $status = 'Ready';
            } elseif ($batchDate < $today) {
                $status = 'Old Day';
            } else {
                $status = 'Next Day';
            }
        }

        $row['status_label'] = $status;
        $row['is_today_batch'] = $batchDate === $today ? 1 : 0;
    }
    unset($row);

    return $rows;
}

function rebalanceWaizCodeBatchPositions(PDO $db, string $batchDate): void {
    $batchDate = trim($batchDate);
    if ($batchDate === '') {
        return;
    }

    try {
        $stmt = $db->prepare("
            SELECT id
            FROM waiz_code_link_pool
            WHERE deleted_at IS NULL
              AND batch_date = ?
            ORDER BY COALESCE(batch_position, 999999) ASC, id ASC
        ");
        $stmt->execute([$batchDate]);
        $ids = array_map('intval', array_column($stmt->fetchAll() ?: [], 'id'));
        if (!$ids) {
            return;
        }

        $updateStmt = $db->prepare("
            UPDATE waiz_code_link_pool
            SET batch_position = ?
            WHERE id = ?
            LIMIT 1
        ");
        $position = 0;
        foreach ($ids as $id) {
            $position++;
            $updateStmt->execute([$position, $id]);
        }
    } catch (Throwable $e) {
    }
}

function addWaizCodePoolLinks(string $rawLinks): array {
    $db = getDB();
    ensureWaizCodeSchema($db);
    $links = parseWaizCodePoolLinks($rawLinks);
    if (!$links) {
        return ['success' => false, 'message' => 'Add at least one valid Get Code link.'];
    }

    try {
        $stmt = $db->prepare("
            INSERT INTO waiz_code_link_pool
            (link_url, created_at)
            VALUES (?, NOW())
        ");
        $inserted = 0;
        foreach ($links as $link) {
            $stmt->execute([$link]);
            $inserted++;
        }
        ensureWaizCodeDailyLinkBatch($db);
        $db->exec("UPDATE waiz_code_settings SET active = 1, updated_at = NOW()");
    } catch (Throwable $e) {
        $dbMessage = trim((string) $e->getMessage());
        if ($dbMessage === '') {
            $dbMessage = 'Unknown database error.';
        }
        return ['success' => false, 'message' => 'Unable to load Get Code links: ' . $dbMessage];
    }

    return [
        'success' => true,
        'message' => "Loaded {$inserted} Get Code link" . ($inserted === 1 ? '' : 's') . '.',
        'settings' => getWaizCodeSettings(),
    ];
}

function deleteWaizCodePoolLink(int $linkId): array {
    if ($linkId <= 0) {
        return ['success' => false, 'message' => 'Invalid Get Code link ID.'];
    }

    $db = getDB();
    ensureWaizCodeSchema($db);

    try {
        $stmt = $db->prepare("
            SELECT id, batch_date, assigned_user_id, completed_at, deleted_at
            FROM waiz_code_link_pool
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$linkId]);
        $row = $stmt->fetch() ?: null;
        if (!$row || !empty($row['deleted_at'])) {
            return ['success' => false, 'message' => 'Get Code link not found.'];
        }

        $deleteStmt = $db->prepare("
            UPDATE waiz_code_link_pool
            SET deleted_at = NOW()
            WHERE id = ?
            LIMIT 1
        ");
        $deleteStmt->execute([$linkId]);
        if ((int) $deleteStmt->rowCount() < 1) {
            return ['success' => false, 'message' => 'Unable to delete this Get Code link.'];
        }

        $batchDate = trim((string) ($row['batch_date'] ?? ''));
        if ($batchDate !== '') {
            rebalanceWaizCodeBatchPositions($db, $batchDate);
            if ($batchDate === date('Y-m-d')) {
                ensureWaizCodeDailyLinkBatch($db, $batchDate);
                rebalanceWaizCodeBatchPositions($db, $batchDate);
            }
        }
    } catch (Throwable $e) {
        $dbMessage = trim((string) $e->getMessage());
        if ($dbMessage === '') {
            $dbMessage = 'Unknown database error.';
        }
        return ['success' => false, 'message' => 'Unable to delete Get Code link: ' . $dbMessage];
    }

    return [
        'success' => true,
        'message' => 'Get Code link deleted.',
        'settings' => getWaizCodeSettings(),
    ];
}

function deleteLastDayWaizCodePoolLinks(): array {
    $db = getDB();
    ensureWaizCodeSchema($db);
    $today = date('Y-m-d');
    try {
        $stmt = $db->prepare("
            SELECT batch_date
            FROM waiz_code_link_pool
            WHERE deleted_at IS NULL
              AND batch_date < ?
            GROUP BY batch_date
            ORDER BY batch_date DESC
            LIMIT 1
        ");
        $stmt->execute([$today]);
        $lastDay = (string) ($stmt->fetchColumn() ?: '');
        if ($lastDay === '') {
            return ['success' => false, 'message' => 'No previous day Get Code links found.'];
        }

        $deleteStmt = $db->prepare("
            DELETE FROM waiz_code_link_pool
            WHERE batch_date = ?
        ");
        $deleteStmt->execute([$lastDay]);
        $deletedCount = max(0, (int) $deleteStmt->rowCount());
    } catch (Throwable $e) {
        $dbMessage = trim((string) $e->getMessage());
        if ($dbMessage === '') {
            $dbMessage = 'Unknown database error.';
        }
        return ['success' => false, 'message' => 'Unable to delete last day links: ' . $dbMessage];
    }

    return [
        'success' => true,
        'message' => "Deleted {$deletedCount} link" . ($deletedCount === 1 ? '' : 's') . " from {$lastDay}.",
        'settings' => getWaizCodeSettings(),
    ];
}

function getWaizCodeSettings(): array {
    $db = getDB();
    ensureWaizCodeSchema($db);
    try {
        $stmt = $db->query("SELECT * FROM waiz_code_settings ORDER BY id ASC LIMIT 1");
        $row = $stmt->fetch() ?: [];
    } catch (Throwable $e) {
        $row = [];
    }

    $destinationLink = buildWaizCodeAccessUrl('{access_nonce}');

    if (!$row) {
        try {
            $insert = $db->prepare("
                INSERT INTO waiz_code_settings
                (button_shortener_link, shortener_link, destination_link, reward_points, codes_per_token, daily_limit, countdown_seconds, cheat_warning, active, updated_at)
                VALUES ('', '', ?, 50, 3, 10, 10, ?, 1, NOW())
            ");
            $insert->execute([$destinationLink, 'Cheating is detectable. Fake timers, duplicate codes, and bypass attempts will be blocked automatically.']);
            $stmt = $db->query("SELECT * FROM waiz_code_settings ORDER BY id ASC LIMIT 1");
            $row = $stmt->fetch() ?: [];
        } catch (Throwable $e) {
            $row = [];
        }
    }

    $storedDestination = trim((string) ($row['destination_link'] ?? ''));
    $legacyRevealUrl = buildWaizCodeRevealUrl();
    if (
        $storedDestination === ''
        || strcasecmp($storedDestination, $legacyRevealUrl) === 0
        || preg_match('~/wc/[A-Za-z0-9%{}_-]+$~', $storedDestination)
    ) {
        $storedDestination = $destinationLink;
    }
    $row['destination_link'] = $storedDestination;
    $row['button_shortener_link'] = trim((string) ($row['button_shortener_link'] ?? ''));
    $row['shortener_link'] = trim((string) ($row['shortener_link'] ?? ''));
    if ($row['button_shortener_link'] === '' && $row['shortener_link'] !== '') {
        $row['button_shortener_link'] = $row['shortener_link'];
    }
    // reward_points & codes_per_token are admin-editable via the Rewards Manager
    // (waiz_reward_settings 'getcode'); default to the platform values 20 / 3 so
    // behavior is unchanged until the admin edits them.
    $ovGetcode = getRewardSetting('getcode');
    $row['reward_points'] = (is_array($ovGetcode) && isset($ovGetcode['reward_points']) && is_numeric($ovGetcode['reward_points']))
        ? max(1, (int) $ovGetcode['reward_points']) : 20;
    $row['codes_per_token'] = (is_array($ovGetcode) && isset($ovGetcode['codes_per_token']) && is_numeric($ovGetcode['codes_per_token']))
        ? max(1, (int) $ovGetcode['codes_per_token']) : 3;
    $row['daily_limit'] = max(1, (int) ($row['daily_limit'] ?? 30));
    // Rewards per day (Rewards Manager → Get Code). The operator's rule is "N codes
    // make one reward, and a player collects at most R rewards a day", so the daily
    // CODE cap is derived — codes_per_token × reward_limit — and every existing
    // limit check (the funnel, the summary, redeemWaizCode) keeps reading daily_limit.
    // Carried-over progress can never yield an extra reward: (N×R + N−1) / N < R+1.
    $row['reward_limit'] = (is_array($ovGetcode) && isset($ovGetcode['reward_limit']) && is_numeric($ovGetcode['reward_limit']))
        ? max(1, min(1000, (int) $ovGetcode['reward_limit'])) : 5;
    $row['daily_limit'] = max(1, (int) $row['codes_per_token']) * $row['reward_limit'];
    $row['countdown_seconds'] = max(5, (int) ($row['countdown_seconds'] ?? 10));
    $row['cheat_warning'] = trim((string) ($row['cheat_warning'] ?? 'Cheating is detectable. Fake timers, duplicate codes, and bypass attempts will be blocked automatically.'));
    $row['active'] = (int) ($row['active'] ?? 1);
    $poolStats = getWaizCodePoolStats($db);
    $row['today_link_batch_date'] = $poolStats['today_batch_date'];
    $row['today_loaded_link_count'] = $poolStats['today_loaded_count'];
    $row['today_completed_link_count'] = $poolStats['today_completed_count'];
    $row['today_remaining_link_count'] = $poolStats['today_remaining_count'];
    $row['queued_link_count'] = $poolStats['queued_count'];
    $row['last_day_batch_date'] = $poolStats['last_day_batch_date'];
    $row['last_day_loaded_link_count'] = $poolStats['last_day_loaded_count'];
    $row['link_pool_mode'] = $poolStats['pool_mode'] ? 1 : 0;
    $row['daily_batch_size'] = max(1, (int) ($poolStats['batch_size'] ?? 10));
    $row['link_rows'] = getWaizCodePoolRows($db);
    $row['launch_ready'] = $row['active'] === 1;

    return $row;
}

function saveWaizCodeSettings(string $buttonShortenerLink, string $shortenerLink, int $rewardPoints, int $codesPerToken, int $dailyLimit, int $countdownSeconds, string $cheatWarning, int $active = 1): array {
    $db = getDB();
    ensureWaizCodeSchema($db);
    $buttonShortenerLink = trim($buttonShortenerLink);
    $shortenerLink = trim($shortenerLink);
    $rewardPoints = max(1, $rewardPoints);
    $codesPerToken = max(1, $codesPerToken);
    $dailyLimit = max(1, min(100, $dailyLimit));
    $countdownSeconds = max(5, min(60, $countdownSeconds));
    $cheatWarning = trim($cheatWarning);
    $destinationLink = buildWaizCodeAccessUrl('{access_nonce}');

    try {
        $settingsId = 0;
        try {
            $stmt = $db->query("SELECT id FROM waiz_code_settings ORDER BY id ASC LIMIT 1");
            $settingsId = (int) ($stmt->fetchColumn() ?: 0);
        } catch (Throwable $e) {
            $settingsId = 0;
        }

        if ($settingsId > 0) {
            $stmt = $db->prepare("
                UPDATE waiz_code_settings
                SET button_shortener_link = ?,
                    shortener_link = ?,
                    destination_link = ?,
                    reward_points = ?,
                    codes_per_token = ?,
                    daily_limit = ?,
                    countdown_seconds = ?,
                    cheat_warning = ?,
                    active = ?,
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([
                $buttonShortenerLink,
                $shortenerLink,
                $destinationLink,
                $rewardPoints,
                $codesPerToken,
                $dailyLimit,
                $countdownSeconds,
                $cheatWarning,
                $active ? 1 : 0,
                $settingsId,
            ]);
        } else {
            $stmt = $db->prepare("
                INSERT INTO waiz_code_settings
                (button_shortener_link, shortener_link, destination_link, reward_points, codes_per_token, daily_limit, countdown_seconds, cheat_warning, active, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                $buttonShortenerLink,
                $shortenerLink,
                $destinationLink,
                $rewardPoints,
                $codesPerToken,
                $dailyLimit,
                $countdownSeconds,
                $cheatWarning,
                $active ? 1 : 0,
            ]);
        }
        ensureWaizCodeDailyLinkBatch($db, date('Y-m-d'));
        rebalanceWaizCodeBatchPositions($db, date('Y-m-d'));
    } catch (Throwable $e) {
        $dbMessage = trim((string) $e->getMessage());
        if ($dbMessage === '') {
            $dbMessage = 'Unknown database error.';
        }
        return ['success' => false, 'message' => 'Unable to save Get Code settings: ' . $dbMessage];
    }

    return ['success' => true, 'message' => 'Get Code settings saved.', 'settings' => getWaizCodeSettings()];
}

function getUserWaizCodeSummary(int $userId): array {
    $user = getUserById($userId);
    $settings = getWaizCodeSettings();
    $db = getDB();
    $activeClaim = $userId > 0 ? getUserActiveWaizCodeClaim($db, $userId) : null;
    $dailyClaimed = getUserWaizCodeClaimedToday($userId);
    $dailyLimit = max(1, (int) ($settings['daily_limit'] ?? 30));
    $todayLoadedCount = max(0, (int) ($settings['today_loaded_link_count'] ?? 0));
    $userPoolRemaining = max(0, $todayLoadedCount - min($dailyClaimed, $todayLoadedCount));
    if (!$user) {
        return [
            'progress_count' => 0,
            'codes_per_token' => (int) $settings['codes_per_token'],
            'progress_percent' => 0,
            'reward_points' => (int) $settings['reward_points'],
            'token_ready' => false,
            'total_claimed' => 0,
            'daily_claimed' => $dailyClaimed,
            'daily_limit' => $dailyLimit,
            'daily_remaining' => max(0, $dailyLimit - $dailyClaimed),
            'launch_ready' => (bool) ($settings['launch_ready'] ?? false),
            'reserved_link' => false,
        ];
    }

    $progressCount = max(0, (int) ($user['waiz_code_progress_count'] ?? 0));
    $codesPerToken = max(1, (int) ($settings['codes_per_token'] ?? 3));
    return [
        'progress_count' => $progressCount,
        'codes_per_token' => $codesPerToken,
        'progress_percent' => min(100, (int) floor(($progressCount / $codesPerToken) * 100)),
        'reward_points' => max(1, (int) ($settings['reward_points'] ?? 50)),
        'token_ready' => $progressCount >= $codesPerToken,
        'total_claimed' => max(0, (int) ($user['waiz_code_total_claimed'] ?? 0)),
        'daily_claimed' => $dailyClaimed,
        'daily_limit' => $dailyLimit,
        'daily_remaining' => max(0, $dailyLimit - $dailyClaimed),
        'launch_ready' => !empty($activeClaim) || (
            (bool) ($settings['launch_ready'] ?? false)
            && ($todayLoadedCount === 0 || $userPoolRemaining > 0)
            && $dailyClaimed < $dailyLimit
        ),
        'reserved_link' => !empty($activeClaim),
    ];
}


function getUserWaizCodeClaimedToday(int $userId): int {
    if ($userId <= 0) {
        return 0;
    }
    $db = getDB();
    try {
        $stmt = $db->prepare("
            SELECT COUNT(*)
            FROM waiz_code_claims
            WHERE user_id = ?
              AND status = 'claimed'
              AND claimed_at IS NOT NULL
              AND DATE(claimed_at) = CURDATE()
        ");
        $stmt->execute([$userId]);
        return max(0, (int) $stmt->fetchColumn());
    } catch (Throwable $e) {
        return 0;
    }
}

function generateRandomWaizCodeValue(PDO $db): string {
    do {
        $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 6));
        $stmt = $db->prepare("SELECT id FROM waiz_code_claims WHERE code_value = ? LIMIT 1");
        $stmt->execute([$code]);
    } while ($stmt->fetch());
    return $code;
}

function startWaizCodeFlow(int $userId): array {
    $db = getDB();
    ensureWaizCodeSchema($db);
    $settings = getWaizCodeSettings();
    if ((int) ($settings['active'] ?? 1) !== 1) {
        return ['ok' => false, 'msg' => 'Get Code is unavailable right now.'];
    }
    ensureWaizCodeDailyLinkBatch($db);
    $buttonShortenerLink = trim((string) ($settings['button_shortener_link'] ?? ''));
    $hasPoolLinks = false;
    $dailyLimit = max(1, (int) ($settings['daily_limit'] ?? 30));
    $claimedToday = getUserWaizCodeClaimedToday($userId);
    if ($claimedToday >= $dailyLimit) {
        return ['ok' => false, 'msg' => 'You already reached today\'s Get Code limit. Please try again tomorrow.'];
    }

    try {
        $db->beginTransaction();
        // Serialize Get Code starts per account. Without this row lock, two fast
        // taps can both observe no active claim and insert competing live codes.
        $userLock = $db->prepare("SELECT id FROM users WHERE id = ? LIMIT 1 FOR UPDATE");
        $userLock->execute([$userId]);
        if (!$userLock->fetchColumn()) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'User not found.'];
        }
        $existingClaim = getUserActiveWaizCodeClaim($db, $userId);
        if ($existingClaim) {
            if ($db->inTransaction()) {
                $db->commit();
            }
            $_SESSION['waiz_code_access_nonce'] = (string) ($existingClaim['access_nonce'] ?? '');
            $_SESSION['waiz_code_access_user'] = $userId;
            $_SESSION['waiz_code_access_until'] = !empty($existingClaim['expires_at'])
                ? max(time() + 60, (int) strtotime((string) $existingClaim['expires_at']))
                : time() + 43200;
            $_SESSION['waiz_code_shortener_started_nonce'] = null;
            $_SESSION['waiz_code_shortener_started_at'] = null;

            $existingAccessUrl = buildWaizCodeRevealUrl() . '?access=' . rawurlencode((string) ($existingClaim['access_nonce'] ?? ''));
            return [
                'ok' => true,
                'launch_link' => $existingAccessUrl,
                'shortener_link' => $existingAccessUrl,
                'access_url' => $existingAccessUrl,
                'destination_link' => (string) ($settings['destination_link'] ?? ''),
                'countdown_seconds' => max(5, (int) ($settings['countdown_seconds'] ?? 10)),
            ];
        }

        $poolLink = null;
        $launchLinkTemplate = '';
        if ($hasPoolLinks) {
            $todayPoolLinks = getTodayWaizCodePoolLinks($db);
            $todayPoolCount = count($todayPoolLinks);
            if ($todayPoolCount < 1) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                return ['ok' => false, 'msg' => 'No Get Code link is active right now. Please wait for admin to load new links.'];
            }
            if ($claimedToday >= $todayPoolCount) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                return ['ok' => false, 'msg' => 'All active Get Code links for today are already used on your account. Please wait for the next reload.'];
            }
            $poolLink = $todayPoolLinks[$claimedToday] ?? null;
            $launchLinkTemplate = trim((string) ($poolLink['link_url'] ?? ''));
            if ($launchLinkTemplate === '') {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                return ['ok' => false, 'msg' => 'The active Get Code link is invalid. Please ask admin to reload it.'];
            }
        } else {
            $launchLinkTemplate = buildWaizCodeRevealUrl() . '?access={access_nonce}';
        }

        $nonce = bin2hex(random_bytes(16));
        $codeValue = generateRandomWaizCodeValue($db);
        $now = date('Y-m-d H:i:s');
        // Keep the funnel valid for long ad/verification sessions and WebView
        // interruptions. The authenticated user and unique nonce still bind it.
        $expiresAt = date('Y-m-d H:i:s', time() + 43200);
        $accessUrl = buildWaizCodeAccessUrl($nonce);
        $launchLink = waizCodeLinkHasPlaceholders($launchLinkTemplate)
            ? resolveWaizCodeShortenerLink($launchLinkTemplate, $nonce)
            : $launchLinkTemplate;
        $stmt = $db->prepare("
            INSERT INTO waiz_code_claims
            (user_id, link_pool_id, launch_link_snapshot, access_nonce, code_value, status, shortener_started_at, created_at, expires_at, session_fingerprint, user_agent, ip_address)
            VALUES (?, ?, ?, ?, ?, 'issued', ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $userId,
            $poolLink ? (int) ($poolLink['id'] ?? 0) : null,
            $launchLink,
            $nonce,
            $codeValue,
            $now,
            $now,
            $expiresAt,
            getWaizCodeSessionFingerprint(),
            substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64),
        ]);
        $claimId = (int) $db->lastInsertId();

        if ($db->inTransaction()) {
            $db->commit();
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['ok' => false, 'msg' => 'Unable to start Get Code right now.'];
    }

    $_SESSION['waiz_code_access_nonce'] = $nonce;
    $_SESSION['waiz_code_access_user'] = $userId;
    $_SESSION['waiz_code_access_until'] = time() + 43200;
    $_SESSION['waiz_code_shortener_started_nonce'] = null;
    $_SESSION['waiz_code_shortener_started_at'] = null;

    return [
        'ok' => true,
        'launch_link' => $launchLink,
        'shortener_link' => $launchLinkTemplate,
        'access_url' => $accessUrl,
        'destination_link' => (string) ($settings['destination_link'] ?? ''),
        'countdown_seconds' => max(5, (int) ($settings['countdown_seconds'] ?? 10)),
    ];
}

function getWaizCodeClaimForPage(?int $expectedUserId = null): ?array {
    $db = getDB();
    $requestNonce = strtolower(normalizeWaizCodeAccessNonce((string) ($_GET['access'] ?? '')));
    $nonce = $requestNonce !== ''
        ? $requestNonce
        : trim((string) ($_SESSION['waiz_code_access_nonce'] ?? ''));
    $sessionUserId = (int) ($_SESSION['waiz_code_access_user'] ?? 0);
    $accessUntil = (int) ($_SESSION['waiz_code_access_until'] ?? 0);
    if ($nonce === '') {
        return null;
    }

    $userId = $expectedUserId !== null && $expectedUserId > 0 ? $expectedUserId : $sessionUserId;
    if ($userId <= 0) {
        return null;
    }

    $stmt = $db->prepare("
        SELECT *
        FROM waiz_code_claims
        WHERE access_nonce = ?
          AND user_id = ?
          AND status IN ('issued', 'revealed')
          AND (expires_at IS NULL OR expires_at >= NOW())
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$nonce, $userId]);
    $claim = $stmt->fetch() ?: null;
    if (!$claim) {
        return null;
    }

    $_SESSION['waiz_code_access_nonce'] = (string) ($claim['access_nonce'] ?? $nonce);
    $_SESSION['waiz_code_access_user'] = (int) ($claim['user_id'] ?? $userId);
    $_SESSION['waiz_code_access_until'] = !empty($claim['expires_at'])
        ? max(time() + 60, (int) strtotime((string) $claim['expires_at']))
        : time() + 43200;

    return $claim;
}

function revealWaizCodeForCurrentSession(int $userId): ?array {
    $db = getDB();
    $claim = getWaizCodeClaimForPage($userId);
    if (!$claim) {
        return null;
    }

    $settings = getWaizCodeSettings();
    // No claim cooldown: the code is claimable the moment it is revealed.
    $countdownSeconds = 0;
    $revealedAt = (string) ($claim['revealed_at'] ?? '');
    $claimAvailableAt = (string) ($claim['claim_available_at'] ?? '');
    $status = strtolower((string) ($claim['status'] ?? 'issued'));

    if ($revealedAt === '' || $claimAvailableAt === '' || $status === 'issued') {
        $revealedAt = date('Y-m-d H:i:s');
        $claimAvailableAt = $revealedAt;
        $stmt = $db->prepare("
            UPDATE waiz_code_claims
            SET status = 'revealed', revealed_at = ?, claim_available_at = ?
            WHERE id = ?
            LIMIT 1
        ");
        $stmt->execute([$revealedAt, $claimAvailableAt, (int) $claim['id']]);
        $claim['status'] = 'revealed';
        $claim['revealed_at'] = $revealedAt;
        $claim['claim_available_at'] = $claimAvailableAt;
    }

    $claim['countdown_seconds'] = $countdownSeconds;
    $claim['cheat_warning'] = (string) ($settings['cheat_warning'] ?? '');
    return $claim;
}

/*
 * Waiz Get Code verification flow (get_code.php).
 *
 * Step progress and the active quiz question live ONLY in the PHP session,
 * keyed by the claim access nonce. The browser never receives the correct
 * answer and can never unlock a future step by editing ?step= manually.
 *
 * Steps: 1 quiz -> 2 verify -> 3 proof -> 4 cooldown -> 5 code reveal.
 */

function waizQuizLoadItems(): array {
    static $items = null;
    if ($items !== null) {
        return $items;
    }
    $items = [];
    $path = __DIR__ . '/quiz_1000.json';
    if (is_file($path)) {
        $decoded = json_decode((string) file_get_contents($path), true);
        if (is_array($decoded)) {
            foreach ($decoded as $item) {
                if (is_array($item)
                    && trim((string) ($item['question'] ?? '')) !== ''
                    && trim((string) ($item['answer'] ?? '')) !== '') {
                    $items[] = $item;
                }
            }
        }
    }
    if (!$items) {
        // Safe fallback so the flow still works if the JSON file is missing.
        $items[] = [
            'id' => 0,
            'type' => 'identification',
            'category' => 'Basic Math',
            'question' => '2 + 3 = ?',
            'answer' => '5',
        ];
    }
    return $items;
}

function waizQuizPickRandom(?int $excludeId = null): array {
    // Primary bank: the quiz_questions table (same 1000-question pool as the
    // Earn quiz), picked randomly server-side so every Get Code run gets a
    // different question. JSON file / hardcoded item are fallbacks only.
    try {
        $db = getDB();
        // General pool only — the Hard Quiz bank is reserved for the Hard Quiz level.
        $sql = "SELECT * FROM quiz_questions WHERE active = 1 AND bank = 'general'";
        $params = [];
        if ($excludeId !== null) {
            $sql .= " AND id != ?";
            $params[] = $excludeId;
        }
        $sql .= " ORDER BY RAND() LIMIT 1";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return quizHydrateQuestionRow($row);
        }
    } catch (Throwable $e) {
        // fall through to the JSON/hardcoded bank
    }

    $items = waizQuizLoadItems();
    $pool = $items;
    if ($excludeId !== null && count($items) > 1) {
        $pool = array_values(array_filter($items, static fn (array $item): bool => (int) ($item['id'] ?? -1) !== $excludeId));
        if (!$pool) {
            $pool = $items;
        }
    }
    return $pool[random_int(0, count($pool) - 1)];
}

// Only the fields the browser is allowed to see. Never include the answer.
function waizQuizClientPayload(array $item): array {
    return [
        'type' => (string) ($item['type'] ?? 'identification'),
        'category' => (string) ($item['category'] ?? 'Quick Check'),
        'question' => (string) ($item['question'] ?? ''),
        'choices' => is_array($item['choices'] ?? null) ? $item['choices'] : [],
    ];
}

function waizQuizNormalizeAnswer(string $value): string {
    $value = trim((string) preg_replace('/\s+/u', ' ', $value));
    return function_exists('mb_strtoupper') ? mb_strtoupper($value, 'UTF-8') : strtoupper($value);
}

function waizQuizIsCorrect(array $item, string $given): bool {
    $given = waizQuizNormalizeAnswer($given);
    if ($given === '') {
        return false;
    }
    // Accept the answer key (letter for multiple choice) or the answer text.
    $accepted = [waizQuizNormalizeAnswer((string) ($item['answer'] ?? ''))];
    if (!empty($item['answer_text'])) {
        $accepted[] = waizQuizNormalizeAnswer((string) $item['answer_text']);
    }
    return in_array($given, array_filter($accepted, static fn (string $v): bool => $v !== ''), true);
}

function waizCodeFlowStateKey(string $nonce): string {
    return 'waiz_code_flow_' . preg_replace('/[^a-z0-9]/i', '', $nonce);
}

function waizCodeFlowGetState(string $nonce): array {
    $key = waizCodeFlowStateKey($nonce);
    $state = $_SESSION[$key] ?? null;
    if (!is_array($state)) {
        $state = [
            'unlocked' => 1,
            'unlocked_at' => [1 => time()],
            'quiz_passed' => false,
            'quiz_item' => null,
        ];
        $_SESSION[$key] = $state;
    }
    return $state;
}

function waizCodeFlowSaveState(string $nonce, array $state): void {
    $_SESSION[waizCodeFlowStateKey($nonce)] = $state;
}

function waizCodeFlowUnlockedStep(string $nonce): int {
    $state = waizCodeFlowGetState($nonce);
    return max(1, min(7, (int) ($state['unlocked'] ?? 1)));
}

function waizCodeFlowQuizPassed(string $nonce): bool {
    $state = waizCodeFlowGetState($nonce);
    return !empty($state['quiz_passed']);
}

// Returns the active quiz question, creating one server-side if needed.
function waizCodeFlowCurrentQuizQuestion(string $nonce): array {
    $state = waizCodeFlowGetState($nonce);
    if (!is_array($state['quiz_item'] ?? null) || trim((string) ($state['quiz_item']['question'] ?? '')) === '') {
        $state['quiz_item'] = waizQuizPickRandom();
        waizCodeFlowSaveState($nonce, $state);
    }
    return $state['quiz_item'];
}

// Swaps in a fresh random question (used by the "Answer Again" loop).
function waizCodeFlowNewQuizQuestion(string $nonce): array {
    $state = waizCodeFlowGetState($nonce);
    $currentId = is_array($state['quiz_item'] ?? null) ? (int) ($state['quiz_item']['id'] ?? -1) : null;
    $state['quiz_item'] = waizQuizPickRandom($currentId);
    waizCodeFlowSaveState($nonce, $state);
    return $state['quiz_item'];
}

// Server-side answer check. Marks the quiz as passed inside the session only.
function waizCodeFlowSubmitQuizAnswer(string $nonce, string $given): bool {
    $item = waizCodeFlowCurrentQuizQuestion($nonce);
    if (!waizQuizIsCorrect($item, $given)) {
        return false;
    }
    $state = waizCodeFlowGetState($nonce);
    $state['quiz_passed'] = true;
    waizCodeFlowSaveState($nonce, $state);
    return true;
}

/*
 * Advances the flow from $fromStep to $fromStep + 1.
 * Rules enforced server-side:
 *  - step 1 -> 2 requires a correct quiz answer first;
 *  - step 4 -> 5 requires the 5 second cooldown to have really elapsed;
 *  - step 5 -> 6 is the Brain Warm-up bonus page (free advance);
 *  - step 6 -> 7 is the final safety check page (free advance);
 *  - a step can only advance if it is already unlocked (no skipping).
 */
function waizCodeFlowAdvance(string $nonce, int $fromStep): array {
    if ($fromStep < 1 || $fromStep > 6) {
        return ['ok' => false, 'msg' => 'Invalid step.'];
    }
    $state = waizCodeFlowGetState($nonce);
    $unlocked = max(1, min(7, (int) ($state['unlocked'] ?? 1)));
    if ($fromStep > $unlocked) {
        return ['ok' => false, 'msg' => 'Tapusin muna ang kasalukuyang step.'];
    }
    if ($fromStep < $unlocked) {
        // Already advanced before (refresh / double click) — just point forward.
        return ['ok' => true, 'next' => $fromStep + 1];
    }
    if ($fromStep === 1 && empty($state['quiz_passed'])) {
        return ['ok' => false, 'msg' => 'Sagutin muna nang tama ang tanong bago magpatuloy.'];
    }
    if ($fromStep === 4) {
        $cooldownReadyAt = (int) ($state['unlocked_at'][4] ?? 0) + 5;
        if (time() < $cooldownReadyAt) {
            return ['ok' => false, 'msg' => 'Maghintay ng ilang segundo bago kunin ang code.'];
        }
    }
    $next = $fromStep + 1;
    $state['unlocked'] = $next;
    $state['unlocked_at'][$next] = time();
    waizCodeFlowSaveState($nonce, $state);
    return ['ok' => true, 'next' => $next];
}

function redeemWaizCode(int $userId, string $codeValue): array {
    $db = getDB();
    $settings = getWaizCodeSettings();
    ensureWaizCodeUserColumns($db);
    $codeValue = strtoupper(trim(preg_replace('/[^A-Z0-9]/i', '', $codeValue)));
    if ($codeValue === '') {
        return ['ok' => false, 'msg' => 'Enter the Waiz code first.'];
    }

    try {
        $db->beginTransaction();

        $claimStmt = $db->prepare("
            SELECT *
            FROM waiz_code_claims
            WHERE code_value = ?
              AND user_id = ?
            ORDER BY id DESC
            LIMIT 1
            FOR UPDATE
        ");
        $claimStmt->execute([$codeValue, $userId]);
        $claim = $claimStmt->fetch();
        if (!$claim) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Invalid Waiz code for this account.'];
        }

        $status = strtolower((string) ($claim['status'] ?? ''));
        if ($status === 'claimed') {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'This Waiz code was already claimed.'];
        }
        if (!in_array($status, ['revealed', 'issued'], true)) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'This Waiz code can no longer be used.'];
        }
        if (empty($claim['revealed_at']) || empty($claim['claim_available_at'])) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Open the code page first before claiming this code.'];
        }
        $sessionNonce = trim((string) ($_SESSION['waiz_code_access_nonce'] ?? ''));
        $sessionUserId = (int) ($_SESSION['waiz_code_access_user'] ?? 0);
        $sessionAccessUntil = (int) ($_SESSION['waiz_code_access_until'] ?? 0);
        if ($sessionNonce === '' || $sessionUserId !== $userId || $sessionAccessUntil < time()) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'This Get Code session is no longer valid. Please start again.'];
        }
        if (!hash_equals($sessionNonce, (string) ($claim['access_nonce'] ?? ''))) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'This code does not match your active Get Code session.'];
        }
        $dailyLimit = max(1, (int) ($settings['daily_limit'] ?? 30));
        $claimedToday = getUserWaizCodeClaimedToday($userId);
        if ($claimedToday >= $dailyLimit) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'You already reached today\'s Get Code limit. Please try again tomorrow.'];
        }
        if (!empty($claim['expires_at']) && strtotime((string) $claim['expires_at']) < time()) {
            $expireStmt = $db->prepare("UPDATE waiz_code_claims SET status = 'expired' WHERE id = ? LIMIT 1");
            $expireStmt->execute([(int) $claim['id']]);
            $db->rollBack();
            return ['ok' => false, 'msg' => 'This Waiz code has expired. Please get a new one.'];
        }
        // No claim cooldown: a revealed code can be pasted and claimed immediately.

        $userStmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1 FOR UPDATE");
        $userStmt->execute([$userId]);
        $user = $userStmt->fetch();
        if (!$user) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'User not found.'];
        }

        $codesPerToken = max(1, (int) ($settings['codes_per_token'] ?? 3));
        $progressCount = min($codesPerToken, max(0, (int) ($user['waiz_code_progress_count'] ?? 0)) + 1);

        $setParts = [];
        $updateParams = [];
        if (tableHasColumn($db, 'users', 'waiz_code_progress_count')) {
            $setParts[] = "waiz_code_progress_count = ?";
            $updateParams[] = $progressCount;
        }
        if (tableHasColumn($db, 'users', 'waiz_code_total_claimed')) {
            $setParts[] = "waiz_code_total_claimed = waiz_code_total_claimed + 1";
        }
        if (!$setParts) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Waiz Code progress is unavailable right now.'];
        }
        $updateParams[] = $userId;
        $updateUser = $db->prepare("
            UPDATE users
            SET " . implode(",\n                ", $setParts) . "
            WHERE id = ?
        ");
        $updateUser->execute($updateParams);

        $updateClaim = $db->prepare("
            UPDATE waiz_code_claims
            SET status = 'claimed', claimed_at = NOW(), points_awarded = ?, token_awarded = ?
            WHERE id = ?
            LIMIT 1
        ");
        $updateClaim->execute([0, 0, (int) $claim['id']]);

        insertPointsHistory($db, [
            'user_id' => $userId,
            'source' => 'Get Code',
            'points' => 0,
            'status' => 'success',
            'reason_detail' => "Waiz code progress {$progressCount}/{$codesPerToken}.",
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        addDailyMissionProgress($userId, 'waiz_code', 1);

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $dbMessage = trim((string) $e->getMessage());
        if ($dbMessage === '') {
            $dbMessage = 'Unknown database error.';
        }
        // The player gets a plain sentence (the claim was rolled back, so the
        // code still works); the database's own words go to the error log.
        error_log('redeemWaizCode(user ' . $userId . '): ' . $dbMessage);
        return ['ok' => false, 'msg' => 'This code could not be claimed right now. Please try again in a moment — your code is still valid.'];
    }

    unset(
        $_SESSION['waiz_code_access_nonce'],
        $_SESSION['waiz_code_access_user'],
        $_SESSION['waiz_code_access_until'],
        $_SESSION['waiz_code_shortener_started_nonce'],
        $_SESSION['waiz_code_shortener_started_at']
    );

    try {
        addNotification(
            $userId,
            'task',
            'Get Code Progress',
            $progressCount >= $codesPerToken
                ? "You claimed a Waiz code and your " . max(1, (int) ($settings['reward_points'] ?? 20)) . " points + 10 EXP + 2 Waiz Cash reward is ready."
                : "You claimed a Waiz code and your progress is now {$progressCount}/{$codesPerToken}."
        );
    } catch (Throwable $e) {
    }

    return [
        'ok' => true,
        'msg' => $progressCount >= $codesPerToken
            ? "Waiz code claimed. Your 40 points + 10 EXP reward is ready."
            : "Waiz code claimed. Progress {$progressCount}/{$codesPerToken}.",
        'reward_points' => 0,
        'token_awarded' => 0,
        'summary' => getUserWaizCodeSummary($userId),
        'user' => safeUser(getUserById($userId)),
    ];
}

function broadcastNotification(string $type, string $title, string $message, array $options = []): int {
    $db = getDB();
    $excludeUserId = max(0, (int) ($options['exclude_user_id'] ?? 0));
    $onlyActive = array_key_exists('only_active', $options) ? (bool) $options['only_active'] : true;
    $where = [];
    $params = [$type, $title, $message];

    if ($onlyActive && tableHasColumn($db, 'users', 'status')) {
        $where[] = "status = 'active'";
    }
    if ($excludeUserId > 0) {
        $where[] = "id <> ?";
        $params[] = $excludeUserId;
    }

    $sql = "INSERT INTO notifications (user_id, type, title, message, created_at)
            SELECT id, ?, ?, ?, NOW()
            FROM users";
    if (!empty($where)) {
        $sql .= " WHERE " . implode(' AND ', $where);
    }

    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->rowCount();
    } catch (Throwable $e) {
        error_log('broadcastNotification failed: ' . $e->getMessage());
        return 0;
    }
}




/**
 * Get unread notification count
 */
function getUnreadNotificationCount(int $userId): int {
    syncDailyCheckinReminder($userId);
    $db = getDB();
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$userId]);
    $result = $stmt->fetch();
    return (int) ($result['count'] ?? 0);
}



// Check if a table exists
function tableExists(PDO $db, string $table): bool {
    try {
        $stmt = $db->prepare("
            SELECT 1
            FROM information_schema.tables
            WHERE table_schema = DATABASE()
              AND table_name = ?
            LIMIT 1
        ");
        $stmt->execute([$table]);
        return $stmt->fetchColumn() !== false;
    } catch (Exception $e) {
        return false;
    }
}

function waizIsBrokenMysqlTableError(Throwable $e): bool {
    $errno = ($e instanceof PDOException) ? ($e->errorInfo[1] ?? null) : null;
    return in_array((int) $errno, [1813, 1932], true)
        || stripos($e->getMessage(), "doesn't exist in engine") !== false
        || stripos($e->getMessage(), 'Tablespace for table') !== false;
}

function waizLocalMysqlRepairAllowed(): bool {
    return PHP_SAPI === 'cli'
        || in_array(strtolower((string) ($_SERVER['SERVER_NAME'] ?? '')), ['localhost', '127.0.0.1'], true)
        || preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? ''));
}

function waizCreateUsersTable(PDO $pdo, string $engine = 'InnoDB'): void {
    $engine = strtoupper($engine) === 'MYISAM' ? 'MyISAM' : 'InnoDB';
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT(11) NOT NULL AUTO_INCREMENT,
            username VARCHAR(100) NOT NULL,
            email VARCHAR(190) DEFAULT NULL,
            google_id VARCHAR(191) DEFAULT NULL,
            auth_provider VARCHAR(30) NOT NULL DEFAULT 'local',
            email_verified TINYINT(1) NOT NULL DEFAULT 0,
            password_needs_setup TINYINT(1) NOT NULL DEFAULT 0,
            username_needs_setup TINYINT(1) NOT NULL DEFAULT 0,
            phone VARCHAR(15) DEFAULT NULL,
            password VARCHAR(255) NOT NULL,
            user_code VARCHAR(50) NOT NULL,
            points INT(11) NOT NULL DEFAULT 0,
            tokens INT(11) NOT NULL DEFAULT 0,
            avatar VARCHAR(255) NOT NULL DEFAULT 'default',
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            is_admin TINYINT(1) NOT NULL DEFAULT 0,
            dashboard_role VARCHAR(20) NOT NULL DEFAULT 'user',
            dashboard_password VARCHAR(255) DEFAULT NULL,
            level INT(11) NOT NULL DEFAULT 1,
            xp INT(11) NOT NULL DEFAULT 0,
            tasks_earned_points INT(11) NOT NULL DEFAULT 0,
            successful_invites INT(11) NOT NULL DEFAULT 0,
            waiz_cash DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            wallet_method VARCHAR(50) DEFAULT 'GCash',
            wallet_name VARCHAR(255) DEFAULT NULL,
            wallet_number VARCHAR(128) DEFAULT NULL,
            telegram_claimed TINYINT(1) NOT NULL DEFAULT 0,
            ref_entered TINYINT(1) NOT NULL DEFAULT 0,
            language VARCHAR(30) DEFAULT 'english',
            ui_theme VARCHAR(10) NOT NULL DEFAULT 'dark',
            last_seen DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_users_user_code (user_code),
            KEY idx_users_status_last_seen (status, last_seen)
        ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function waizEnsureUsersTableUsable(PDO $pdo): void {
    try {
        waizCreateUsersTable($pdo);
        $pdo->query("SELECT id FROM users LIMIT 1");
        return;
    } catch (Throwable $e) {
        if (!waizIsBrokenMysqlTableError($e) || !waizLocalMysqlRepairAllowed()) {
            throw $e;
        }
    }

    try {
        $pdo->exec("DROP TABLE IF EXISTS users");
        waizCreateUsersTable($pdo);
        $pdo->query("SELECT id FROM users LIMIT 1");
        return;
    } catch (Throwable $e) {
        if (!waizIsBrokenMysqlTableError($e)) {
            throw $e;
        }
    }

    $pdo->exec("DROP TABLE IF EXISTS users");
    waizCreateUsersTable($pdo, 'MyISAM');
    $pdo->query("SELECT id FROM users LIMIT 1");
}

function ensureTaskPostCardSchema(PDO $db): void {
    if (!tableExists($db, 'tasks')) {
        return;
    }
    ensureColumns($db, 'tasks', [
        'post_card_id' => "ALTER TABLE tasks ADD COLUMN post_card_id INT(11) DEFAULT NULL AFTER promote_cheat_warning",
    ]);
}

function removeDisabledRankingCycleSchema(PDO $db): void {
    if (WAIZ_RANKING_CYCLES_ENABLED) {
        return;
    }
    /*
     * This used to run on EVERY request — every page, every poll, every API
     * call — and each run dropped four tables (DDL, metadata locks), deleted
     * ranking_participants and rewrote EVERY row of `users` with
     * "token_3d = 0, token_15d = 0, active_room_id = 0". With thousands of
     * users that is a full-table write per request; concurrent requests queued
     * behind each other's row locks and the dashboard answered "took too long
     * to respond". It is a cleanup, not a per-request duty:
     *   - at most once per half hour per host (marker file, stamped BEFORE the
     *     work so concurrent requests do not all start it),
     *   - and every write is conditional, so an already-clean database is
     *     never touched at all.
     */
    static $done = false;
    if ($done) return;
    $done = true;
    $marker = __DIR__ . DIRECTORY_SEPARATOR . '.ranking-cycles-clean.cache';
    $age = @filemtime($marker);
    if ($age !== false && (time() - $age) < 1800) return;
    @touch($marker);
    try {
        $names = ['ranking_15day_top_rewards', 'ranking_15day_results', 'ranking_15day_cycles', 'ranking_3day_cycles'];
        $in = "'" . implode("','", $names) . "'";
        $present = $db->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ($in)")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        foreach ($present as $table) {
            if (in_array($table, $names, true)) {
                try { $db->exec("DROP TABLE IF EXISTS `{$table}`"); } catch (Throwable $e) {}
            }
        }
        if (tableExists($db, 'ranking_participants') && $db->query('SELECT 1 FROM ranking_participants LIMIT 1')->fetchColumn() !== false) {
            $db->exec('DELETE FROM ranking_participants');
        }
        if (tableExists($db, 'ranking_rooms') && tableHasColumn($db, 'ranking_rooms', 'current_cycle_id')) {
            $db->exec('UPDATE ranking_rooms SET current_cycle_id = 0 WHERE current_cycle_id <> 0');
        }
        if (tableExists($db, 'users')) {
            $updates = [];
            $dirty = [];
            foreach (['token_3d', 'token_15d', 'active_room_id'] as $col) {
                if (tableHasColumn($db, 'users', $col)) { $updates[] = "$col = 0"; $dirty[] = "$col <> 0"; }
            }
            if ($updates) {
                $db->exec('UPDATE users SET ' . implode(', ', $updates) . ' WHERE ' . implode(' OR ', $dirty));
            }
        }
    } catch (Throwable $e) {
    }
}

function ensure15DayCycleRuntimeSchema(PDO $db): void {
    if (!WAIZ_RANKING_CYCLES_ENABLED) {
        removeDisabledRankingCycleSchema($db);
        return;
    }
    if (!tableExists($db, 'ranking_15day_cycles')) {
        return;
    }

    ensureColumns($db, 'ranking_15day_cycles', [
        'end_date' => "ALTER TABLE ranking_15day_cycles ADD COLUMN end_date DATETIME DEFAULT NULL AFTER start_date",
        'status' => "ALTER TABLE ranking_15day_cycles ADD COLUMN status ENUM('active','ended') NOT NULL DEFAULT 'active' AFTER end_date",
        'created_at' => "ALTER TABLE ranking_15day_cycles ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER status",
        'duration_days' => "ALTER TABLE ranking_15day_cycles ADD COLUMN duration_days INT(11) NOT NULL DEFAULT 15 AFTER status",
        'season_number' => "ALTER TABLE ranking_15day_cycles ADD COLUMN season_number INT(11) NOT NULL DEFAULT 0 AFTER duration_days",
    ]);

    try {
        $db->exec("ALTER TABLE ranking_15day_cycles MODIFY status ENUM('active','upcoming','ended') NOT NULL DEFAULT 'active'");
    } catch (Throwable $e) {
    }
}

function repairLegacyAutoIncrementTable(PDO $pdo, string $table): void {
    if (!tableExists($pdo, $table)) {
        return;
    }

    try {
        $pdo->beginTransaction();

        $hasPrimaryKey = false;
        try {
            $primaryStmt = $pdo->query("SHOW KEYS FROM `$table` WHERE Key_name = 'PRIMARY'");
            $hasPrimaryKey = (bool) $primaryStmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            $hasPrimaryKey = false;
        }

        $rowsStmt = $pdo->query("SELECT id FROM `$table` ORDER BY id ASC");
        $rows = $rowsStmt->fetchAll(PDO::FETCH_COLUMN);
        $seenIds = [];
        $nextId = 1;

        foreach ($rows as $rawId) {
            $currentId = (int) $rawId;
            if ($currentId > 0 && !isset($seenIds[$currentId])) {
                $seenIds[$currentId] = true;
                if ($currentId >= $nextId) {
                    $nextId = $currentId + 1;
                }
                continue;
            }

            while (isset($seenIds[$nextId])) {
                $nextId++;
            }

            $updateStmt = $pdo->prepare("UPDATE `$table` SET id = ? WHERE id = ? LIMIT 1");
            $updateStmt->execute([$nextId, $currentId]);
            $seenIds[$nextId] = true;
            $nextId++;
        }

        if (!$hasPrimaryKey) {
            $pdo->exec("ALTER TABLE `$table` ADD PRIMARY KEY (`id`)");
        }

        $pdo->exec("ALTER TABLE `$table` MODIFY id INT(11) NOT NULL AUTO_INCREMENT");
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

// Get user by ID
function getUserById(int $id): ?array {
    if ($id <= 0) {
        return null;
    }
    $db = getDB();
    $stmt = $db->prepare("
        SELECT *
        FROM users
        WHERE id = ?
        ORDER BY created_at DESC, id DESC
        LIMIT 1
    ");
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

// Get user by username
function getUserByUsername(string $username): ?array {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT *
        FROM users
        WHERE username = ?
        ORDER BY id DESC, created_at DESC
        LIMIT 1
    ");
    $stmt->execute([$username]);
    return $stmt->fetch() ?: null;
}

function getUserByEmail(string $email): ?array {
    $db = getDB();
    if (!tableHasColumn($db, 'users', 'email')) {
        return null;
    }
    $stmt = $db->prepare("
        SELECT *
        FROM users
        WHERE email = ?
        ORDER BY id DESC, created_at DESC
        LIMIT 1
    ");
    $stmt->execute([trim($email)]);
    return $stmt->fetch() ?: null;
}

function getUserByGoogleId(string $googleId): ?array {
    $googleId = trim($googleId);
    if ($googleId === '') {
        return null;
    }

    $db = getDB();
    if (!tableHasColumn($db, 'users', 'google_id')) {
        return null;
    }

    $stmt = $db->prepare("
        SELECT *
        FROM users
        WHERE google_id = ?
        ORDER BY id DESC, created_at DESC
        LIMIT 1
    ");
    $stmt->execute([$googleId]);
    return $stmt->fetch() ?: null;
}

function getUserByLoginIdentity(string $identity): ?array {
    $identity = trim($identity);
    if ($identity === '') {
        return null;
    }
    if (filter_var($identity, FILTER_VALIDATE_EMAIL) && tableHasColumn(getDB(), 'users', 'email')) {
        return getUserByEmail($identity);
    }
    return getUserByUsername($identity);
}

function generateUniqueUsername(PDO $db, string $preferred): string {
    $base = strtolower(trim($preferred));
    $base = preg_replace('/[^a-z0-9_.-]+/i', '', $base);
    $base = trim((string) $base, '.-_');
    if ($base === '' || preg_match('/admin/i', $base)) {
        $base = 'waizuser';
    }
    if (strlen($base) < 6) {
        $base = str_pad($base, 6, 'x');
    }
    $base = substr($base, 0, 24);
    $candidate = $base;
    $suffix = 0;

    do {
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$candidate]);
        if (!$stmt->fetchColumn()) {
            return $candidate;
        }
        $suffix++;
        $candidate = substr($base, 0, max(1, 24 - strlen((string) $suffix))) . $suffix;
        if (strlen($candidate) < 6) {
            $candidate = str_pad($candidate, 6, 'x');
        }
    } while (true);
}

function fetchJsonUrl(string $url, int $timeoutSeconds = 10): ?array {
    $body = null;

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($response !== false && $status >= 200 && $status < 300) {
            $body = $response;
        }
    }

    if ($body === null && ini_get('allow_url_fopen')) {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => $timeoutSeconds,
                'header' => "Accept: application/json\r\n",
            ],
        ]);
        $response = @file_get_contents($url, false, $context);
        if ($response !== false) {
            $body = $response;
        }
    }

    if ($body === null) {
        return null;
    }

    $decoded = json_decode($body, true);
    return is_array($decoded) ? $decoded : null;
}

function verifyGoogleIdToken(string $idToken): array {
    $idToken = trim($idToken);
    if ($idToken === '') {
        return ['success' => false, 'msg' => 'Missing Google credential.'];
    }

    $clientId = getGoogleClientId();

    $payload = fetchJsonUrl('https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($idToken), 10);
    if (!$payload || !empty($payload['error_description']) || !empty($payload['error'])) {
        return ['success' => false, 'msg' => 'Google token verification failed.'];
    }

    if ($clientId !== '' && !hash_equals($clientId, (string) ($payload['aud'] ?? ''))) {
        return ['success' => false, 'msg' => 'Google token audience mismatch.'];
    }

    if (((string) ($payload['iss'] ?? '')) !== 'accounts.google.com' && ((string) ($payload['iss'] ?? '')) !== 'https://accounts.google.com') {
        return ['success' => false, 'msg' => 'Invalid Google token issuer.'];
    }

    if (empty($payload['sub'])) {
        return ['success' => false, 'msg' => 'Google account ID is missing.'];
    }

    return ['success' => true, 'payload' => $payload];
}

// Validate + normalise the Google account profile picture URL (from the verified
// id-token payload) so it can be stored directly in users.avatar. Returns '' if it
// isn't a trusted Google-hosted https image or is too long for the column.
function googleProfilePictureUrl(array $payload): string {
    $url = trim((string) ($payload['picture'] ?? ''));
    if ($url === '' || stripos($url, 'https://') !== 0) {
        return '';
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($host === '' || !(str_ends_with($host, 'googleusercontent.com') || str_ends_with($host, 'google.com'))) {
        return '';
    }
    // Google serves "=sNN-c" thumbnails; request a crisper size for the profile card.
    $url = preg_replace('/=s\d+-c\b/', '=s256-c', $url);
    return strlen($url) <= 255 ? $url : '';
}

// Whether to (re)apply the Google picture to a user's avatar. True when they have no
// custom avatar (default/empty) OR their current avatar is itself a Google photo — so
// it refreshes when Google rotates the URL. Never overwrites an uploaded avatar.
function shouldApplyGoogleAvatar(?string $currentAvatar, string $googleAvatar): bool {
    if ($googleAvatar === '') {
        return false;
    }
    $cur = trim((string) $currentAvatar);
    if ($cur === '' || $cur === 'default') {
        return true;
    }
    return stripos($cur, 'googleusercontent.com') !== false;
}

// Links a brand-new user to the inviter behind a referral code (8-char user_code).
// Same reward shape as a normal registration. Safe to call inside an open transaction.
// Returns true if a valid, non-self referrer was found and applied.
function applyReferralToNewUser(PDO $db, int $newUserId, string $refCode): bool {
    $refCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $refCode));
    if ($refCode === '' || $newUserId <= 0) {
        return false;
    }
    $s = $db->prepare("SELECT id FROM users WHERE UPPER(user_code) = ? AND id != ? ORDER BY id DESC LIMIT 1");
    $s->execute([$refCode, $newUserId]);
    $referrer = $s->fetch();
    if (!$referrer) {
        return false;
    }
    $referrerId = (int) $referrer['id'];
    $db->prepare("UPDATE users SET points = points + 500 WHERE id = ?")->execute([$newUserId]);
    insertPointsHistory($db, [
        'user_id' => $newUserId, 'source' => 'New User Bonus', 'points' => 500,
        'status' => 'success', 'reason_detail' => 'New user referral bonus. Excluded from earned-points dashboard totals.',
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    insertReferralRow($db, [
        'referrer_id' => $referrerId, 'referred_id' => $newUserId,
        'rewarded' => 0, 'bonus_500_granted' => 0, 'created_at' => date('Y-m-d H:i:s'),
    ]);
    $db->prepare("UPDATE users SET ref_entered = 1, referred_by = ? WHERE id = ?")->execute([$referrerId, $newUserId]);
    return true;
}

function loginWithGoogleIdToken(string $idToken, string $refCode = '', string $clientPhoto = ''): array {
    $verified = verifyGoogleIdToken($idToken);
    if (!$verified['success']) {
        return $verified;
    }

    $payload = $verified['payload'];
    $db = getDB();
    $email = trim((string) ($payload['email'] ?? ''));
    $googleId = trim((string) ($payload['sub'] ?? ''));
    $emailVerified = !empty($payload['email_verified']) && (string) $payload['email_verified'] !== 'false';
    $name = trim((string) ($payload['name'] ?? ''));
    // Prefer the verified id-token "picture"; fall back to the client photoURL (also
    // validated as a Google-hosted image) since the id_token often omits "picture".
    $googleAvatar = googleProfilePictureUrl($payload);
    if ($googleAvatar === '' && trim($clientPhoto) !== '') {
        $googleAvatar = googleProfilePictureUrl(['picture' => trim($clientPhoto)]);
    }
    $preferredUsername = $email !== '' ? (strstr($email, '@', true) ?: $email) : $name;

    try {
        $isNewUser = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
        }

        $hasEmailColumn = tableHasColumn($db, 'users', 'email');
        $hasGoogleIdColumn = tableHasColumn($db, 'users', 'google_id');
        $hasAuthProviderColumn = tableHasColumn($db, 'users', 'auth_provider');
        $hasEmailVerifiedColumn = tableHasColumn($db, 'users', 'email_verified');

        $user = $hasGoogleIdColumn ? getUserByGoogleId($googleId) : null;
        // Only a Google-VERIFIED email may sign in to an existing account found by email (2026-10-21):
        // an unverified address would let anyone claim an account by typing its email into a Google profile.
        if (!$user && $hasEmailColumn && $email !== '' && $emailVerified) {
            $user = getUserByEmail($email);
        }

        if ($user) {
            if (($user['status'] ?? 'active') === 'suspended') {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                return ['success' => false, 'msg' => 'Your account is suspended. Contact support.'];
            }

            $updates = [];
            $params = [];
            if ($hasGoogleIdColumn && trim((string) ($user['google_id'] ?? '')) !== $googleId) {
                $updates[] = 'google_id = ?';
                $params[] = $googleId;
            }
            if ($hasEmailColumn && $email !== '' && trim((string) ($user['email'] ?? '')) !== $email) {
                $updates[] = 'email = ?';
                $params[] = $email;
            }
            if ($hasAuthProviderColumn && strtolower((string) ($user['auth_provider'] ?? 'local')) !== 'google') {
                $updates[] = 'auth_provider = ?';
                $params[] = 'google';
            }
            if ($hasEmailVerifiedColumn) {
                $updates[] = 'email_verified = ?';
                $params[] = $emailVerified ? 1 : 0;
            }
            // Use the Google profile picture as the default avatar (never overwrites a
            // custom upload; refreshes a previously Google-sourced avatar).
            if (shouldApplyGoogleAvatar($user['avatar'] ?? null, $googleAvatar)
                && trim((string) ($user['avatar'] ?? '')) !== $googleAvatar) {
                $updates[] = 'avatar = ?';
                $params[] = $googleAvatar;
            }
            $updates[] = 'last_seen = NOW()';

            if ($updates) {
                $params[] = (int) $user['id'];
                $db->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")->execute($params);
            }
            $userId = (int) $user['id'];
        } else {
            $isNewUser = true;
            $username = generateUniqueUsername($db, $preferredUsername !== '' ? $preferredUsername : 'waizuser');
            do {
                $userCode = str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
                $stmt = $db->prepare("SELECT id FROM users WHERE user_code = ? LIMIT 1");
                $stmt->execute([$userCode]);
            } while ($stmt->fetchColumn());

            $insertData = [
                'username' => $username,
                'email' => $email !== '' ? $email : null,
                'google_id' => $googleId,
                'auth_provider' => 'google',
                'email_verified' => $emailVerified ? 1 : 0,
                'password_needs_setup' => 1,
                'username_needs_setup' => 1,
                'phone' => null,
                'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                'user_code' => $userCode,
                'points' => 0,
                'tokens' => 0,
                'avatar' => $googleAvatar !== '' ? $googleAvatar : 'default',
                'wallet_name' => null,
                'wallet_number' => null,
                'username_changed' => 0,
                'telegram_claimed' => 0,
                'ref_entered' => 0,
                'status' => 'active',
                'created_at' => date('Y-m-d H:i:s'),
                'last_seen' => date('Y-m-d H:i:s'),
                'language' => 'english',
            ];
            $userId = insertUserRowReturningId($db, $insertData);
        }

        // Apply the inviter's referral to a brand-new Google account (same reward as
        // a normal sign-up: +500 points to the new user, inviter linked via referred_by).
        if ($isNewUser && trim((string) $refCode) !== '') {
            applyReferralToNewUser($db, (int) $userId, (string) $refCode);
        }

        $db->commit();
        $user = getUserById($userId);
        if (!$user) {
            return ['success' => false, 'msg' => 'Failed to load the Google account user.'];
        }
        return ['success' => true, 'user' => $user, 'is_new_user' => $isNewUser];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'msg' => $e->getMessage() ?: 'Google sign-in failed.'];
    }
}


function getNormalizedWalletData(array $user): array {
    $walletName = trim((string) ($user['wallet_name'] ?? ''));
    $walletNumber = trim((string) ($user['wallet_number'] ?? ''));
    $phone = trim((string) ($user['phone'] ?? ''));
    $walletMethod = trim((string) ($user['wallet_method'] ?? ''));
    if ($walletName === $phone) {
        $walletName = '';
    }

    return [
        'method' => $walletMethod,
        'name' => $walletName,
        'number' => $walletNumber !== '' ? $walletNumber : $phone,
    ];
}

function isPrimaryAdminAccount(array $user): bool {
    return (int) ($user['id'] ?? 0) === 1
        && (int) ($user['is_admin'] ?? 0) === 1
        && strtolower((string) ($user['dashboard_role'] ?? '')) === 'admin';
}

function getDisplayPointsForUser(array $user): int {
    return isPrimaryAdminAccount($user) ? 199000 : (int) ($user['points'] ?? 0);
}

function getDisplayWaizCashForUser(array $user): float {
    return isPrimaryAdminAccount($user) ? 99000.0 : (float) ($user['waiz_cash'] ?? 0);
}

// Return safe user data (remove sensitive fields)
function safeUser(array $user): array {
    $wallet = getNormalizedWalletData($user);
    $approvedTasks = array_key_exists('approved_tasks', $user)
        ? (int) $user['approved_tasks']
        : getApprovedTaskCountForUser((int) ($user['id'] ?? 0));
    $level = (int) ($user['level'] ?? 1);
    $isVip = $level >= getWaizVipLevel();
    return [
        'id'                 => (int) $user['id'],
        'user_code'          => $user['user_code'],
        'username'           => $user['username'],
        'email'              => $user['email'] ?? '',
        'auth_provider'      => (string) ($user['auth_provider'] ?? 'local'),
        'password_needs_setup' => (int) ($user['password_needs_setup'] ?? 0),
        'username_needs_setup' => (int) ($user['username_needs_setup'] ?? 0),
        'welcome_bonus_claimed' => !empty($user['welcome_bonus_claimed_at']) ? 1 : 0,
        'points'             => getDisplayPointsForUser($user),
        'tokens'             => (int) ($user['tokens'] ?? 0),
        'avatar'             => $user['avatar'] ?? 'default',
        'username_changed'   => (int) ($user['username_changed'] ?? 0),
        'telegram_claimed'   => (int) ($user['telegram_claimed'] ?? 0),
        'fb_group_claimed'   => (int) ($user['fb_group_claimed'] ?? 0),
        'ref_entered'        => (int) ($user['ref_entered'] ?? 0),
        'status'             => $user['status'] ?? 'active',
        'wallet_method'      => $wallet['method'],
        'wallet_name'        => $wallet['name'],
        'wallet_number'      => $wallet['number'],
        'created_at'         => $user['created_at'] ?? null,
        'level'              => $level,
        'level_label'        => getUserLevelLabel($level),
        'xp'                 => (int) ($user['xp'] ?? 0),
        'rank_index'         => $level >= 100 ? count(getRankTiers()) - 1 : max(0, min(count(getRankTiers()) - 1, $level - 1)),
        'rank_name'          => getUserLevelLabel($level),
        'badge_color'        => (string) ($user['badge_color'] ?? 'auto'),
        'badge_effect'       => (string) ($user['badge_effect'] ?? 'auto'),
        'is_waiz_vip'        => $isVip ? 1 : 0,
        'no_ads'             => $isVip ? 1 : 0,
        'tasks_earned_points'=> (int) ($user['tasks_earned_points'] ?? 0),
        'successful_invites' => (int) ($user['successful_invites'] ?? 0),
        'level_2_claimed'    => (int) ($user['level_2_claimed'] ?? 0),
        'level_3_claimed'    => (int) ($user['level_3_claimed'] ?? 0),
        'level_4_claimed'    => (int) ($user['level_4_claimed'] ?? 0),
        'level_5_claimed'    => (int) ($user['level_5_claimed'] ?? 0),
        'level_max_claimed'  => (int) ($user['level_max_claimed'] ?? 0),
        'posting_suspended_until' => $user['posting_suspended_until'] ?? null,
        'is_admin'           => (int) ($user['is_admin'] ?? 0),
        'last_viewed_points_history' => $user['last_viewed_points_history'] ?? null,
        'last_viewed_redeem_tx' => $user['last_viewed_redeem_tx'] ?? null,
        'last_viewed_my_posts' => $user['last_viewed_my_posts'] ?? null,
        'last_viewed_task_updates' => $user['last_viewed_task_updates'] ?? null,
        'language'           => $user['language'] ?? 'english',
        'phone'              => $user['phone'] ?? '',
        'ranking_cooldown_until' => $user['ranking_cooldown_until'] ?? null,
        'active_room_id'     => (int) ($user['active_room_id'] ?? 0),
        'token_3d'           => (int) ($user['token_3d'] ?? 0),
        'token_15d'          => (int) ($user['token_15d'] ?? 0),
        'dashboard_role'     => (string) ($user['dashboard_role'] ?? 'user'),
        'ui_theme'           => (string) ($user['ui_theme'] ?? 'dark'),
        'waiz_cash'          => getDisplayWaizCashForUser($user),
        'approved_tasks'     => $approvedTasks,
    ];
}

function getApprovedTaskCountForUser(int $userId): int {
    if ($userId <= 0) {
        return 0;
    }
    $db = getDB();
    $stmt = $db->prepare("
        SELECT COUNT(*)
        FROM task_submissions
        WHERE user_id = ?
          AND status IN ('success', 'approved')
    ");
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function getDailyCheckinRewards(): array {
    return [
        1 => ['points' => 4,  'exp' => 20, 'spins' => 0],
        2 => ['points' => 6,  'exp' => 20, 'spins' => 0],
        3 => ['points' => 8,  'exp' => 20, 'spins' => 1],
        4 => ['points' => 10, 'exp' => 20, 'spins' => 0],
        5 => ['points' => 12, 'exp' => 20, 'spins' => 2],
        6 => ['points' => 14, 'exp' => 20, 'spins' => 0],
        7 => ['points' => 20, 'exp' => 20, 'spins' => 3],
    ];
}




function syncDailyCheckinReminder(int $userId): void {
    return;
}


function getWaizVipLevel(): int {
    return 6; // Rank "Wealth Builder" and above keep the legacy VIP perks (no ads, etc.)
}

// Whether this user should never be shown ads: admin accounts always, plus the
// existing Waiz VIP no-ads perk. Used to gate every ad surface server-side.
function userIsAdFree(?array $user): bool {
    if (!$user) return false;
    if ((int) ($user['is_admin'] ?? 0) === 1) return true;
    return ((int) ($user['level'] ?? 1)) >= getWaizVipLevel();
}

function waizAdPageDefinitions(): array {
    return [
        'main_guest' => [
            'name' => 'Main App - Guests',
            'description' => 'index.php before login/register.',
        ],
        'main_user' => [
            'name' => 'Main App - Logged-in Users',
            'description' => 'index.php after a normal user signs in.',
        ],
        'quiz' => [
            'name' => 'Quiz',
            'description' => 'quiz.php standalone quiz page.',
        ],
        'get_code' => [
            'name' => 'Get Code',
            'description' => 'get_code.php verification flow.',
        ],
        'get_brainpass' => [
            'name' => 'Get BrainPass',
            'description' => 'get_brainpass.php reward flow.',
        ],
        'auth_pages' => [
            'name' => 'Login / Register',
            'description' => 'Protected auth pages. Off by default for sensitive forms.',
        ],
        'wallet_pages' => [
            'name' => 'Wallet / Redeem',
            'description' => 'Protected wallet pages. Off by default for cashout safety.',
        ],
    ];
}

function waizAdUnitDefinitions(): array {
    // 2026-10-21: the page-level ad formats that lived here — Monetag OnClick (popunder), Multitag, In-page Push,
    // Vignette, Adsterra OnClick and the omg10 direct link — are removed. None is an ad a player chooses to watch,
    // the direct link opened from a button, and push can subscribe a visitor to notifications. The apps show only the
    // rewarded/interstitial ads each app loads itself (Monetag SDK, RichAds where enabled), always explained before
    // the activity. Keeping no literal third-party <script> tags here also stops host malware scanners from flagging
    // this file. Saved rows in waiz_ad_settings stay in place and are ignored.
    return [];
}

function ensureWaizAdSettingsSchema(?PDO $db = null): void {
    static $done = false;
    if ($done) {
        return;
    }

    $db = $db ?: getDB();
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS waiz_ad_settings (
                unit_key VARCHAR(80) NOT NULL,
                enabled TINYINT(1) NOT NULL DEFAULT 1,
                placements_json LONGTEXT DEFAULT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (unit_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        ensureColumns($db, 'waiz_ad_settings', [
            'enabled' => "ALTER TABLE waiz_ad_settings ADD COLUMN enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER unit_key",
            'placements_json' => "ALTER TABLE waiz_ad_settings ADD COLUMN placements_json LONGTEXT DEFAULT NULL AFTER enabled",
            'updated_at' => "ALTER TABLE waiz_ad_settings ADD COLUMN updated_at DATETIME DEFAULT NULL AFTER placements_json",
        ]);
        $stmt = $db->prepare("
            INSERT IGNORE INTO waiz_ad_settings (unit_key, enabled, placements_json, updated_at)
            VALUES (?, ?, ?, NOW())
        ");
        foreach (waizAdUnitDefinitions() as $key => $unit) {
            $placements = array_values(waizNormalizeAdPlacements($unit['default_placements'] ?? []));
            $stmt->execute([
                $key,
                (int) ($unit['default_enabled'] ?? 1),
                json_encode($placements, JSON_UNESCAPED_SLASHES),
            ]);
        }
        $done = true;
    } catch (Throwable $e) {
        // Ad settings are best-effort; page rendering must fail open.
    }
}

function waizNormalizeAdPlacements(mixed $placements): array {
    $valid = array_fill_keys(array_keys(waizAdPageDefinitions()), true);
    if (is_string($placements)) {
        $decoded = json_decode($placements, true);
        $placements = is_array($decoded) ? $decoded : preg_split('/[\s,]+/', $placements);
    }
    if (!is_array($placements)) {
        return [];
    }

    $out = [];
    foreach ($placements as $placement) {
        $key = strtolower(trim((string) $placement));
        if ($key !== '' && isset($valid[$key])) {
            $out[$key] = true;
        }
    }
    return array_keys($out);
}

function waizAdPagesForResponse(): array {
    $pages = [];
    foreach (waizAdPageDefinitions() as $key => $page) {
        $pages[] = ['key' => $key] + $page;
    }
    return $pages;
}

function getWaizAdSettings(): array {
    $defs = waizAdUnitDefinitions();
    $rows = [];
    try {
        $db = getDB();
        ensureWaizAdSettingsSchema($db);
        $stmt = $db->query("SELECT unit_key, enabled, placements_json, updated_at FROM waiz_ad_settings");
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $rows[(string) ($row['unit_key'] ?? '')] = $row;
        }
    } catch (Throwable $e) {
        $rows = [];
    }

    $units = [];
    foreach ($defs as $key => $def) {
        $row = $rows[$key] ?? null;
        $placements = $row
            ? waizNormalizeAdPlacements($row['placements_json'] ?? [])
            : waizNormalizeAdPlacements($def['default_placements'] ?? []);
        $enabled = $row !== null
            ? ((int) ($row['enabled'] ?? 0) === 1)
            : ((int) ($def['default_enabled'] ?? 1) === 1);
        $units[$key] = [
            'key' => $key,
            'name' => (string) ($def['name'] ?? $key),
            'network' => (string) ($def['network'] ?? ''),
            'type' => (string) ($def['type'] ?? ''),
            'position' => (string) ($def['position'] ?? ''),
            'enabled' => $enabled,
            'placements' => $placements,
            'direct_url' => (string) ($def['direct_url'] ?? ''),
            'script' => (string) ($def['script'] ?? ''),
            'probe_urls' => array_values(array_filter(array_map('strval', $def['probe_urls'] ?? []))),
            'service_worker' => $def['service_worker'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];
    }

    return [
        'pages' => waizAdPagesForResponse(),
        'units' => $units,
    ];
}

function saveWaizAdSettingsFromPayload(string $raw): array {
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        return ['success' => false, 'message' => 'Invalid ad settings payload.'];
    }

    $unitsPayload = $payload['units'] ?? [];
    if (!is_array($unitsPayload)) {
        return ['success' => false, 'message' => 'Invalid ad unit settings.'];
    }

    $defs = waizAdUnitDefinitions();
    $db = getDB();
    ensureWaizAdSettingsSchema($db);
    $stmt = $db->prepare("
        INSERT INTO waiz_ad_settings (unit_key, enabled, placements_json, updated_at)
        VALUES (?, ?, ?, NOW())
        ON DUPLICATE KEY UPDATE
            enabled = VALUES(enabled),
            placements_json = VALUES(placements_json),
            updated_at = NOW()
    ");

    foreach ($defs as $key => $def) {
        $unitPayload = $unitsPayload[$key] ?? [];
        if (!is_array($unitPayload)) {
            $unitPayload = [];
        }
        $enabled = !empty($unitPayload['enabled']) ? 1 : 0;
        $placements = waizNormalizeAdPlacements($unitPayload['placements'] ?? []);
        $stmt->execute([
            $key,
            $enabled,
            json_encode(array_values($placements), JSON_UNESCAPED_SLASHES),
        ]);
    }

    if (function_exists('logDashboardActivity')) {
        try {
            logDashboardActivity('ads_settings_saved', 'waiz_ad_settings', null, 'Updated ad placements and toggles.');
        } catch (Throwable $e) {}
    }

    return ['success' => true, 'message' => 'Ad settings saved.'] + getWaizAdSettings();
}

// ===== AD-BLOCKER / AD-DNS GATE SETTINGS =====
// Dashboard-controlled switches for the client ad-blocker / ad-DNS (e.g.
// dns.adguard.com) / Brave detector (assets/js/waiz-adguard.js)
// and its matching server-side earning lock. The admin can turn the whole gate
// on/off and choose which pages enforce it. Admins/VIP are never gated (they are
// ad-free). Storage is best-effort: any DB error falls back to the hardcoded
// defaults so revenue protection stays ON even if the table is unavailable.
function waizSecurityGateDefaults(): array {
    return [
        'enabled' => true,
        // Pages that ship ads by default, so the detector has live ad domains to probe.
        'pages'   => ['main_guest', 'main_user', 'quiz', 'get_code', 'get_brainpass'],
    ];
}

function ensureWaizSecuritySettingsSchema(?PDO $db = null): void {
    static $done = false;
    if ($done) {
        return;
    }

    $db = $db ?: getDB();
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS waiz_security_settings (
                setting_key VARCHAR(80) NOT NULL,
                setting_value LONGTEXT DEFAULT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (setting_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $defaults = waizSecurityGateDefaults();
        $stmt = $db->prepare("
            INSERT IGNORE INTO waiz_security_settings (setting_key, setting_value, updated_at)
            VALUES (?, ?, NOW())
        ");
        $stmt->execute(['gate_enabled', $defaults['enabled'] ? '1' : '0']);
        $stmt->execute(['gate_pages', json_encode(array_values(waizNormalizeAdPlacements($defaults['pages'])), JSON_UNESCAPED_SLASHES)]);
        $done = true;
    } catch (Throwable $e) {
        // Best-effort; the gate falls back to defaults if storage is unavailable.
    }
}

function getWaizSecuritySettings(bool $forceFresh = false): array {
    static $cache = null;
    if (!$forceFresh && $cache !== null) {
        return $cache;
    }

    $defaults = waizSecurityGateDefaults();
    $enabled = (bool) $defaults['enabled'];
    $pages = waizNormalizeAdPlacements($defaults['pages']);
    try {
        $db = getDB();
        ensureWaizSecuritySettingsSchema($db);
        $stmt = $db->query("SELECT setting_key, setting_value FROM waiz_security_settings");
        $rows = [];
        foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
            $rows[(string) ($row['setting_key'] ?? '')] = $row['setting_value'];
        }
        if (array_key_exists('gate_enabled', $rows)) {
            $enabled = (string) $rows['gate_enabled'] === '1';
        }
        if (array_key_exists('gate_pages', $rows)) {
            $pages = waizNormalizeAdPlacements($rows['gate_pages']);
        }
    } catch (Throwable $e) {
        // Keep defaults on any storage error (fail-safe: gate stays on).
    }

    $cache = [
        'enabled'  => $enabled,
        'pages'    => array_values($pages),
        'allPages' => waizAdPagesForResponse(),
    ];
    return $cache;
}


// True when the gate is globally enabled. Used by the server earning lock so
// that disabling the gate frees a previously-flagged session immediately.
function waizSecurityGateMasterEnabled(): bool {
    return !empty(getWaizSecuritySettings()['enabled']);
}

// Whether the ad-blocker detector should arm/enforce on this page for this user.
function waizSecurityGateEnabledForPage(string $pageKey, ?array $user = null): bool {
    if (userIsAdFree($user)) {
        return false;
    }
    $settings = getWaizSecuritySettings();
    if (empty($settings['enabled'])) {
        return false;
    }
    return in_array($pageKey, $settings['pages'] ?? [], true);
}

function waizCurrentAdPageKey(?array $user): string {
    return $user ? 'main_user' : 'main_guest';
}

function waizAdUnitEnabledForPage(string $unitKey, string $pageKey, ?array $user = null): bool {
    if (userIsAdFree($user)) {
        return false;
    }
    $settings = getWaizAdSettings();
    $unit = $settings['units'][$unitKey] ?? null;
    if (!$unit || empty($unit['enabled'])) {
        return false;
    }
    return in_array($pageKey, $unit['placements'] ?? [], true);
}

function waizEnabledAdUnitsForPage(string $pageKey, ?array $user = null): array {
    if (userIsAdFree($user)) {
        return [];
    }
    $defs = waizAdUnitDefinitions();
    $settings = getWaizAdSettings();
    $enabled = [];
    foreach (($settings['units'] ?? []) as $key => $unit) {
        if (empty($unit['enabled']) || !in_array($pageKey, $unit['placements'] ?? [], true)) {
            continue;
        }
        if (isset($defs[$key])) {
            $enabled[$key] = $defs[$key] + $unit;
        }
    }
    return $enabled;
}

function waizRenderHeadAds(string $pageKey, ?array $user = null, string $position = 'after_head'): void {
    foreach (waizEnabledAdUnitsForPage($pageKey, $user) as $unit) {
        if (($unit['type'] ?? '') !== 'head_script' || ($unit['position'] ?? '') !== $position) {
            continue;
        }
        echo "\n" . (string) ($unit['script'] ?? '') . "\n";
    }
}

function waizAdProbeUrlsForPage(string $pageKey, ?array $user = null): array {
    // Only the operator-managed ad networks are allowed to gate access. A probe
    // from any other (legacy / experimental / direct-link) unit must never be
    // able to lock a real user, so we whitelist the three managed networks.
    $managedNetworks = ['monetag', 'adsterra', 'Monetag'];
    $urls = [];
    foreach (waizEnabledAdUnitsForPage($pageKey, $user) as $unit) {
        $network = strtolower(trim((string) ($unit['network'] ?? '')));
        if (!in_array($network, $managedNetworks, true)) {
            continue;
        }
        foreach (($unit['probe_urls'] ?? []) as $url) {
            $url = trim((string) $url);
            if ($url !== '') {
                $urls[$url] = true;
            }
        }
    }
    return array_keys($urls);
}

function waizDirectAdConfigForPage(string $pageKey, ?array $user = null): array {
    $defs = waizAdUnitDefinitions();
    $unit = $defs['direct_omg'] ?? [];
    $enabled = waizAdUnitEnabledForPage('direct_omg', $pageKey, $user);
    return [
        'enabled' => $enabled,
        'url' => (string) ($unit['direct_url'] ?? ''),
        'pageKey' => $pageKey,
        'cooldownSeconds' => 90,
        'modalIds' => ['modalSpinWheel', 'modalDailyMission', 'modalDailyCheckin', 'modalRank', 'modalWaizCode', 'modalEarnMore', 'modalInvite'],
    ];
}

function waizJsonForScript(mixed $value): string {
    $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    return $json === false ? 'null' : $json;
}

function waizRenderAdRuntimeConfig(string $pageKey, ?array $user = null, array $options = []): void {
    $endpoint = (string) ($options['adguard_endpoint'] ?? 'index.php');
    $basePath = rtrim((string) ($options['base_path'] ?? ''), '/');
    $assetBase = $basePath === '' ? '' : $basePath . '/';
    $config = [
        'adFree' => userIsAdFree($user),
        'pageKey' => $pageKey,
        'probeUrls' => waizAdProbeUrlsForPage($pageKey, $user),
        'direct' => waizDirectAdConfigForPage($pageKey, $user),
        'adguardEndpoint' => $endpoint,
        'adGuardEnabled' => waizSecurityGateEnabledForPage($pageKey, $user),
        'originProbe' => $assetBase . 'favicon.ico',
    ];
    echo "\n<script>";
    echo "window.__waizAdFree=" . ($config['adFree'] ? 'true' : 'false') . ";";
    echo "window.__waizAdPageKey=" . waizJsonForScript($config['pageKey']) . ";";
    echo "window.__waizAdProbeUrls=" . waizJsonForScript($config['probeUrls']) . ";";
    echo "window.__waizDirectAdConfig=" . waizJsonForScript($config['direct']) . ";";
    echo "window.__waizAdGuardEndpoint=" . waizJsonForScript($config['adguardEndpoint']) . ";";
    echo "window.__waizAdGuardEnabled=" . ($config['adGuardEnabled'] ? 'true' : 'false') . ";";
    echo "window.__waizOriginProbeUrl=" . waizJsonForScript($config['originProbe']) . ";";
    echo "</script>\n";
}

function waizRenderDirectAdScript(string $pageKey, ?array $user = null): void {
    if (!waizAdUnitEnabledForPage('direct_omg', $pageKey, $user)) {
        return;
    }
    ?>
<script>
(function () {
    'use strict';
    var cfg = window.__waizDirectAdConfig || {};
    if (!cfg.enabled || !cfg.url) return;
    var pageKey = String(cfg.pageKey || 'page');
    var cooldownMs = Math.max(15, Number(cfg.cooldownSeconds || 90)) * 1000;
    var cooldownKey = 'waiz_direct_ad_' + pageKey;
    var modalAllow = {};
    (cfg.modalIds || []).forEach(function (id) { modalAllow[String(id)] = true; });
    var blockedModal = /login|register|wallet|redeem|withdraw|password|security|account|payment|deposit/i;

    function canOpenNow() {
        try {
            var last = Number(sessionStorage.getItem(cooldownKey) || '0');
            return !last || (Date.now() - last) > cooldownMs;
        } catch (e) {
            return true;
        }
    }
    function markOpened() {
        try { sessionStorage.setItem(cooldownKey, String(Date.now())); } catch (e) {}
    }
    function openDirectAd() {
        if (!canOpenNow()) return;
        markOpened();
        try {
            var w = window.open(cfg.url, '_blank', 'noopener,noreferrer');
            if (w) w.opener = null;
        } catch (e) {}
    }
    window.waizOpenDirectAd = openDirectAd;
    function eligibleClickTarget(target) {
        if (!target || !target.closest) return null;
        var el = target.closest('[data-waiz-direct-ad="1"],a[href],button,.guest-spin-card,.hqa-btn,.earn-more-fab,.earn-spin-btn,.bp-get,.btn-gold,.q-btn,.lvl');
        if (!el) return null;
        if (el.closest('form') || el.matches('[disabled],.disabled,[aria-disabled="true"],[data-waiz-direct-skip="1"]')) return null;
        if (/auth_pages|wallet_pages/.test(pageKey) && !el.matches('[data-waiz-direct-ad="1"]')) return null;
        var href = el.getAttribute && String(el.getAttribute('href') || '');
        if (href && !/(quiz|get_code|get_brainpass|index)\.php/i.test(href) && !el.matches('[data-waiz-direct-ad="1"]')) return null;
        return el;
    }
    var previousOpenModal = window.openModal;
    if (typeof previousOpenModal === 'function') {
        window.openModal = function (id) {
            var modalId = String(id || '');
            if (modalAllow[modalId] && !blockedModal.test(modalId)) openDirectAd();
            return previousOpenModal.apply(this, arguments);
        };
    }
    document.addEventListener('click', function (event) {
        if (event.defaultPrevented) return;
        if (eligibleClickTarget(event.target)) openDirectAd();
    });
})();
</script>
<?php
}


// ===== REWARD / ECONOMY SETTINGS =====
// Admin-editable overrides for quiz-card rewards, BrainPass charges/recharge and
// daily-mission payouts. Every getter that consumes these falls back to the
// hardcoded defaults when the row is missing or the DB read fails, so the public
// pages can never break — overrides only ever REPLACE known numeric fields.
function ensureRewardSettingsSchema(?PDO $db = null): void {
    static $done = false;
    if ($done) return;
    $db = $db ?: getDB();
    $createSql = static function (string $engine = 'InnoDB'): string {
        $engine = strtoupper($engine) === 'MYISAM' ? 'MyISAM' : 'InnoDB';
        return "
        CREATE TABLE IF NOT EXISTS waiz_reward_settings (
            setting_key VARCHAR(48) NOT NULL,
            setting_value LONGTEXT DEFAULT NULL,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (setting_key)
        ) ENGINE={$engine} DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    };
    try {
        $db->exec($createSql());
        $db->query("SELECT setting_key FROM waiz_reward_settings LIMIT 1");
        $done = true;
    } catch (Throwable $e) {
        if (!waizIsBrokenMysqlTableError($e) || !waizLocalMysqlRepairAllowed()) {
            return;
        }
        try {
            $db->exec("DROP TABLE IF EXISTS waiz_reward_settings");
            $db->exec($createSql());
            $db->query("SELECT setting_key FROM waiz_reward_settings LIMIT 1");
            $done = true;
        } catch (Throwable $e2) {
            try {
                $db->exec("DROP TABLE IF EXISTS waiz_reward_settings");
                $db->exec($createSql('MyISAM'));
                $db->query("SELECT setting_key FROM waiz_reward_settings LIMIT 1");
                $done = true;
            } catch (Throwable $e3) {
                // fail-open: getters fall back to hardcoded defaults
            }
        }
    }
}

// Read a stored override group (quiz|brainpass|missions). Request-memoized.
function getRewardSetting(string $key, bool $forceRefresh = false): ?array {
    static $cache = [];
    if (!$forceRefresh && array_key_exists($key, $cache)) return $cache[$key];
    $cache[$key] = null;
    try {
        $db = getDB();
        ensureRewardSettingsSchema($db);
        $stmt = $db->prepare("SELECT setting_value FROM waiz_reward_settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $raw = $stmt->fetchColumn();
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) $cache[$key] = $decoded;
        }
    } catch (Throwable $e) {
        $cache[$key] = null;
    }
    return $cache[$key];
}

function saveRewardSetting(string $key, array $value): bool {
    try {
        $db = getDB();
        ensureRewardSettingsSchema($db);
        $stmt = $db->prepare("
            INSERT INTO waiz_reward_settings (setting_key, setting_value, updated_at)
            VALUES (?, ?, NOW())
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
        ");
        $stmt->execute([$key, json_encode($value, JSON_UNESCAPED_SLASHES)]);
        getRewardSetting($key, true); // refresh memo so same-request reads are fresh
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

// ===== HOME HERO OBJECT STYLE (admin-designed 3D centerpiece) =====
// Mirrors the app-side helpers: the dashboard edits this, the mini app renders it.
// Stored in waiz_reward_settings under 'hero_object' (shared table).
function waizHeroObjectDefaults(): array {
    return [
        'enabled' => 1,
        'shape' => 'icosahedron',
        'color_core' => '#A78BFA',
        'color_accent' => '#818CF8',
        'color_particles' => '#A855F7',
        'wireframe' => 1,
        'particles' => 1,
        'ring' => 1,
        'logo' => 1,
    ];
}

function waizHeroObjectShapes(): array {
    return ['icosahedron', 'diamond', 'cube', 'sphere', 'dodecahedron', 'torus_knot'];
}

function waizSanitizeHeroObjectStyle(array $cfg): array {
    $out = waizHeroObjectDefaults();
    $shape = strtolower(trim((string) ($cfg['shape'] ?? '')));
    if (in_array($shape, waizHeroObjectShapes(), true)) {
        $out['shape'] = $shape;
    }
    foreach (['color_core', 'color_accent', 'color_particles'] as $k) {
        $v = strtoupper(trim((string) ($cfg[$k] ?? '')));
        if (preg_match('/^#[0-9A-F]{6}$/', $v)) {
            $out[$k] = $v;
        }
    }
    foreach (['enabled', 'wireframe', 'particles', 'ring', 'logo'] as $k) {
        if (array_key_exists($k, $cfg)) {
            $out[$k] = (!empty($cfg[$k]) && $cfg[$k] !== '0') ? 1 : 0;
        }
    }
    return $out;
}

function getHeroObjectStyle(): array {
    $cfg = getRewardSetting('hero_object');
    return is_array($cfg) ? waizSanitizeHeroObjectStyle($cfg) : waizHeroObjectDefaults();
}

// ===== CUSTOM BONUSES (admin-created Bonus-modal cards; app logic lives in
// app/functions.php — this side is the dashboard CRUD + proof review queue;
// SAME tables, keep both ensure copies in sync) =====
function ensureCustomBonusTables(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_custom_bonuses (
        id INT(11) NOT NULL AUTO_INCREMENT,
        btype VARCHAR(20) NOT NULL DEFAULT 'task',
        title VARCHAR(120) NOT NULL,
        description TEXT DEFAULT NULL,
        image VARCHAR(255) DEFAULT NULL,
        download_url VARCHAR(500) DEFAULT NULL,
        promo_code VARCHAR(60) DEFAULT NULL,
        instructions TEXT DEFAULT NULL,
        example_title VARCHAR(120) DEFAULT NULL,
        example_desc TEXT DEFAULT NULL,
        example_media VARCHAR(255) DEFAULT NULL,
        example_media_type VARCHAR(10) DEFAULT NULL,
        reward_points INT(11) NOT NULL DEFAULT 0,
        reward_wc DECIMAL(12,2) NOT NULL DEFAULT 0,
        reward_tickets INT(11) NOT NULL DEFAULT 0,
        reward_keys INT(11) NOT NULL DEFAULT 0,
        reward_display VARCHAR(160) DEFAULT NULL,
        req_invites INT(11) NOT NULL DEFAULT 0,
        req_correct INT(11) NOT NULL DEFAULT 0,
        req_friend_correct INT(11) NOT NULL DEFAULT 0,
        req_weekly_points INT(11) NOT NULL DEFAULT 0,
        animation_enabled TINYINT(1) NOT NULL DEFAULT 0,
        animation_version INT(11) NOT NULL DEFAULT 0,
        notice_version INT(11) NOT NULL DEFAULT 1,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_cb_active (active, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_custom_bonus_claims (
        bonus_id INT(11) NOT NULL,
        user_id INT(11) NOT NULL,
        claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (bonus_id, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_custom_bonus_proofs (
        id INT(11) NOT NULL AUTO_INCREMENT,
        bonus_id INT(11) NOT NULL,
        user_id INT(11) NOT NULL,
        media VARCHAR(255) NOT NULL,
        media_type VARCHAR(10) NOT NULL DEFAULT 'image',
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        admin_note VARCHAR(300) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        reviewed_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        KEY idx_cbp_user (bonus_id, user_id, id),
        KEY idx_cbp_status (status, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_custom_bonus_notice_seen (
        bonus_id INT(11) NOT NULL, user_id INT(11) NOT NULL,
        notice_version INT(11) NOT NULL DEFAULT 1,
        seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (bonus_id, user_id),
        KEY idx_cbn_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    foreach ([
        'btype'              => "ADD COLUMN btype VARCHAR(20) NOT NULL DEFAULT 'task' AFTER id",
        'download_url'       => "ADD COLUMN download_url VARCHAR(500) DEFAULT NULL AFTER image",
        'promo_code'         => "ADD COLUMN promo_code VARCHAR(60) DEFAULT NULL AFTER download_url",
        'instructions'       => "ADD COLUMN instructions TEXT DEFAULT NULL AFTER promo_code",
        'example_title'      => "ADD COLUMN example_title VARCHAR(120) DEFAULT NULL AFTER instructions",
        'example_desc'       => "ADD COLUMN example_desc TEXT DEFAULT NULL AFTER example_title",
        'example_media'      => "ADD COLUMN example_media VARCHAR(255) DEFAULT NULL AFTER example_desc",
        'example_media_type' => "ADD COLUMN example_media_type VARCHAR(10) DEFAULT NULL AFTER example_media",
        'cards_json'         => "ADD COLUMN cards_json LONGTEXT DEFAULT NULL AFTER example_media_type",
        'reward_display'     => "ADD COLUMN reward_display VARCHAR(160) DEFAULT NULL AFTER reward_keys",
        'animation_enabled'  => "ADD COLUMN animation_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER req_weekly_points",
        'animation_version'  => "ADD COLUMN animation_version INT(11) NOT NULL DEFAULT 0 AFTER animation_enabled",
        'notice_version'     => "ADD COLUMN notice_version INT(11) NOT NULL DEFAULT 1 AFTER animation_version",
    ] as $col => $ddl) {
        try {
            $has = $db->query("SHOW COLUMNS FROM waiz_custom_bonuses LIKE '{$col}'")->fetch();
            if (!$has) $db->exec("ALTER TABLE waiz_custom_bonuses {$ddl}");
        } catch (Throwable $e) {}
    }
}

function adminListCustomBonuses(): array {
    $db = getDB();
    ensureCustomBonusTables($db);
    require_once __DIR__.'/shared/paldearn-bonuses.php';
    WaizPaldearnBonuses::ensure($db);
    $rows = $db->query("SELECT b.*,
                        (SELECT COUNT(*) FROM waiz_custom_bonus_claims c WHERE c.bonus_id = b.id) AS claim_count,
                        (SELECT COUNT(*) FROM waiz_custom_bonus_proofs p WHERE p.bonus_id = b.id AND p.status = 'pending') AS pending_proofs
                        FROM waiz_custom_bonuses b ORDER BY b.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
    return array_map(static function (array $r): array {
        return [
            'id' => (int) $r['id'],
            'paldearn_enabled' => (int) ($r['paldearn_enabled'] ?? 0),
            'btype' => (string) ($r['btype'] ?? 'task') === 'download' ? 'download' : 'task',
            'title' => (string) $r['title'],
            'description' => (string) ($r['description'] ?? ''), 'image' => (string) ($r['image'] ?? ''),
            'download_url' => (string) ($r['download_url'] ?? ''),
            'promo_code' => (string) ($r['promo_code'] ?? ''),
            'instructions' => (string) ($r['instructions'] ?? ''),
            'example_title' => (string) ($r['example_title'] ?? ''),
            'example_desc' => (string) ($r['example_desc'] ?? ''),
            'example_media' => (string) ($r['example_media'] ?? ''),
            'example_media_type' => (string) ($r['example_media_type'] ?? ''),
            'reward_points' => (int) $r['reward_points'], 'reward_wc' => round((float) $r['reward_wc'], 2),
            'reward_tickets' => (int) $r['reward_tickets'], 'reward_keys' => (int) $r['reward_keys'],
            'reward_display' => (string) ($r['reward_display'] ?? ''),
            'req_invites' => (int) $r['req_invites'], 'req_correct' => (int) $r['req_correct'],
            'req_friend_correct' => (int) $r['req_friend_correct'], 'req_weekly_points' => (int) $r['req_weekly_points'],
            'animation_enabled' => (int) ($r['animation_enabled'] ?? 0),
            'active' => (int) $r['active'], 'created_at' => (string) $r['created_at'],
            'claim_count' => (int) $r['claim_count'],
            'pending_proofs' => (int) $r['pending_proofs'],
            'cards' => (static function ($json) {
                $cards = json_decode((string) $json, true);
                return is_array($cards) ? array_values($cards) : [];
            })($r['cards_json'] ?? null),
        ];
    }, $rows);
}

// Insert or update one bonus card from the dashboard form ($data = $_POST).
// $imageFile = optional icon upload; $exampleFile = optional example-proof media
// (image OR video, stored via the announcement media store, root-absolute URL).
function adminSaveCustomBonus(array $data, ?array $imageFile, ?array $exampleFile = null): array {
    $db = getDB();
    ensureCustomBonusTables($db);
    require_once __DIR__.'/shared/paldearn-bonuses.php';
    WaizPaldearnBonuses::ensure($db);
    $id = max(0, (int) ($data['id'] ?? 0));
    $title = trim((string) ($data['title'] ?? ''));
    if ($title === '') return ['success' => false, 'message' => 'Title is required.'];
    $btype = (string) ($data['btype'] ?? 'task') === 'download' ? 'download' : 'task';
    $image = trim((string) ($data['image_existing'] ?? ''));
    if ($imageFile && (int) ($imageFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = saveUploadedImage($imageFile, 'uploads/bonuses/', 'bonus');
        if (empty($up['ok'])) return ['success' => false, 'message' => (string) ($up['msg'] ?? 'Image upload failed.')];
        // Root-absolute so the mini app (served from /app/) loads it without 404
        // (same convention as announcement/notif-post media — see 2026-07-07 fix).
        $image = '/' . ltrim((string) $up['path'], '/');
    }
    // Example-proof media: keep the existing file unless a new one is uploaded
    // (or the admin cleared the hidden field).
    $exampleMedia = trim((string) ($data['example_media_existing'] ?? ''));
    $exampleKind  = trim((string) ($data['example_media_type_existing'] ?? ''));
    if ($exampleFile && (int) ($exampleFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = saveAnnouncementMediaUpload($exampleFile);
        if (empty($up['success'])) return ['success' => false, 'message' => (string) ($up['message'] ?? 'Example media upload failed.')];
        $exampleMedia = (string) $up['url'];
        $exampleKind  = (string) ($up['kind'] ?? 'image') === 'video' ? 'video' : 'image';
    }
    // Cards inside the detail modal: uploaded face image + own mini-modal
    // (title / text / image-or-video / button) — like the Tricks layout, but
    // scoped to this bonus. New uploads arrive as card_face_<i> / card_media_<i>.
    $cards = json_decode((string) ($data['cards_json'] ?? '[]'), true);
    $cards = is_array($cards) ? array_slice(array_values($cards), 0, 8) : [];
    foreach ($cards as $ci => &$card) {
        if (!is_array($card)) { $card = null; continue; }
        $faceFile = $_FILES['card_face_' . $ci] ?? null;
        if (is_array($faceFile) && (int) ($faceFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = saveUploadedImage($faceFile, 'uploads/bonuses/', 'bonuscard');
            if (!empty($up['ok'])) $card['face'] = '/' . ltrim((string) $up['path'], '/');
        }
        $mediaFile = $_FILES['card_media_' . $ci] ?? null;
        if (is_array($mediaFile) && (int) ($mediaFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up = saveAnnouncementMediaUpload($mediaFile);
            if (!empty($up['success'])) {
                $card['media'] = (string) $up['url'];
                $card['media_type'] = ((string) ($up['kind'] ?? 'image')) === 'video' ? 'video' : 'image';
            }
        }
        $mode = ((string) ($card['mode'] ?? 'post') === 'link') ? 'link' : 'post';
        $card = [
            'mode' => $mode,
            'face' => mb_substr(trim((string) ($card['face'] ?? '')), 0, 255),
            'title' => mb_substr(trim((string) ($card['title'] ?? '')), 0, 120),
            // Link cards carry no post body; only the destination URL matters.
            'text' => $mode === 'link' ? '' : mb_substr(trim((string) ($card['text'] ?? '')), 0, 2000),
            'media' => $mode === 'link' ? '' : mb_substr(trim((string) ($card['media'] ?? '')), 0, 255),
            'media_type' => ((string) ($card['media_type'] ?? '')) === 'video' ? 'video' : 'image',
            'button_label' => mb_substr(trim((string) ($card['button_label'] ?? '')), 0, 60),
            'button_url' => mb_substr(trim((string) ($card['button_url'] ?? '')), 0, 500),
        ];
        if (($card['button_label'] === '') !== ($card['button_url'] === '')) {
            return ['success' => false, 'message' => 'Each inside-modal card button needs both a name and an HTTPS URL.'];
        }
        if ($card['button_url'] !== '' && (!filter_var($card['button_url'], FILTER_VALIDATE_URL) || !str_starts_with(strtolower($card['button_url']), 'https://'))) {
            return ['success' => false, 'message' => 'Inside-modal card buttons must use HTTPS URLs.'];
        }
        // Link cards are only valid with a destination; post cards need some content.
        if ($mode === 'link') {
            if ($card['button_url'] === '' || ($card['face'] === '' && $card['title'] === '')) $card = null;
        } elseif ($card['face'] === '' && $card['title'] === '' && $card['text'] === '') {
            $card = null;
        }
    }
    unset($card);
    $cards = array_values(array_filter($cards));

    $n = static fn ($k, $max = 100000000) => max(0, min($max, (int) ($data[$k] ?? 0)));
    $vals = [
        'btype' => $btype,
        'cards_json' => $cards ? json_encode($cards, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
        'title' => mb_substr($title, 0, 120),
        'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 2000),
        'image' => $image !== '' ? mb_substr($image, 0, 255) : null,
        'download_url' => $btype === 'download' ? mb_substr(trim((string) ($data['download_url'] ?? '')), 0, 500) : null,
        'promo_code' => $btype === 'download' ? mb_substr(trim((string) ($data['promo_code'] ?? '')), 0, 60) : null,
        'instructions' => $btype === 'download' ? mb_substr(trim((string) ($data['instructions'] ?? '')), 0, 3000) : null,
        'example_title' => $btype === 'download' ? mb_substr(trim((string) ($data['example_title'] ?? '')), 0, 120) : null,
        'example_desc' => $btype === 'download' ? mb_substr(trim((string) ($data['example_desc'] ?? '')), 0, 2000) : null,
        'example_media' => ($btype === 'download' && $exampleMedia !== '') ? mb_substr($exampleMedia, 0, 255) : null,
        'example_media_type' => ($btype === 'download' && $exampleMedia !== '') ? ($exampleKind === 'video' ? 'video' : 'image') : null,
        'reward_points' => $n('reward_points'),
        'reward_wc' => max(0, min(100000000, round((float) ($data['reward_wc'] ?? 0), 2))),
        'reward_tickets' => $n('reward_tickets', 100),
        'reward_keys' => 0,
        'reward_display' => mb_substr(trim((string) ($data['reward_display'] ?? '')), 0, 160) ?: null,
        'req_invites' => $btype === 'task' ? $n('req_invites', 100000) : 0,
        'req_correct' => $btype === 'task' ? $n('req_correct') : 0,
        'req_friend_correct' => $btype === 'task' ? $n('req_friend_correct') : 0,
        'req_weekly_points' => $btype === 'task' ? $n('req_weekly_points') : 0,
        'animation_enabled' => !empty($data['animation_enabled']) && $data['animation_enabled'] !== '0' ? 1 : 0,
        'paldearn_enabled' => $btype === 'download' && !empty($data['paldearn_enabled']) ? 1 : 0,
        'active' => !empty($data['active']) && $data['active'] !== '0' ? 1 : 0,
    ];
    try {
        if ($id > 0) {
            $oldAnimSt = $db->prepare("SELECT animation_enabled, active FROM waiz_custom_bonuses WHERE id = ?");
            $oldAnimSt->execute([$id]);
            $oldRow = $oldAnimSt->fetch(PDO::FETCH_ASSOC) ?: [];
            $oldAnim = (int) ($oldRow['animation_enabled'] ?? 0);
            if (!$oldAnim && $vals['animation_enabled']) {
                $db->prepare("UPDATE waiz_custom_bonuses SET animation_version = animation_version + 1 WHERE id = ?")->execute([$id]);
            }
            if (empty($oldRow['active']) && $vals['active']) {
                $db->prepare("UPDATE waiz_custom_bonuses SET notice_version = notice_version + 1 WHERE id = ?")->execute([$id]);
            }
            $set = implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($vals)));
            $st = $db->prepare("UPDATE waiz_custom_bonuses SET $set WHERE id = ?");
            $st->execute([...array_values($vals), $id]);
            return ['success' => true, 'message' => 'Bonus updated.'];
        }
        $cols = implode(', ', array_keys($vals));
        $ph = implode(', ', array_fill(0, count($vals), '?'));
        $db->prepare("INSERT INTO waiz_custom_bonuses ($cols, created_at) VALUES ($ph, NOW())")->execute(array_values($vals));
        return ['success' => true, 'message' => 'Bonus created. It now shows in the app Bonus modal.'];
    } catch (Throwable $e) {
        error_log('adminSaveCustomBonus error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Could not save the bonus.'];
    }
}

function adminDeleteCustomBonus(int $id): array {
    if ($id <= 0) return ['success' => false, 'message' => 'Invalid bonus.'];
    $db = getDB();
    ensureCustomBonusTables($db);
    $db->prepare("DELETE FROM waiz_custom_bonuses WHERE id = ?")->execute([$id]);
    $db->prepare("DELETE FROM waiz_custom_bonus_claims WHERE bonus_id = ?")->execute([$id]);
    $db->prepare("DELETE FROM waiz_custom_bonus_proofs WHERE bonus_id = ?")->execute([$id]);
    $db->prepare("DELETE FROM waiz_custom_bonus_notice_seen WHERE bonus_id = ?")->execute([$id]);
    return ['success' => true, 'message' => 'Bonus deleted.'];
}

// Proof review queue: pending first (oldest first, FIFO), then the newest
// reviewed ones for reference.
function adminListBonusProofs(): array {
    $db = getDB();
    ensureCustomBonusTables($db);
    require_once __DIR__.'/shared/paldearn-bonuses.php';
    WaizPaldearnBonuses::ensure($db);
    $rows = $db->query("
        SELECT p.*, COALESCE(s.player_name,u.username) username, u.email, u.avatar,
               COALESCE(s.telegram_id,u.telegram_id) telegram_id, u.points AS user_points,
               s.reward_gold_milli,s.paldearn_user_id,
               b.title AS bonus_title, b.description AS bonus_description,
               b.instructions AS bonus_instructions, b.download_url AS bonus_download_url,
               b.promo_code AS bonus_promo_code,
               b.reward_points, b.reward_wc, b.reward_tickets, b.reward_keys
          FROM waiz_custom_bonus_proofs p
          LEFT JOIN users u ON u.id = p.user_id
          LEFT JOIN waiz_paldearn_bonus_submissions s ON s.proof_id=p.id
          LEFT JOIN waiz_custom_bonuses b ON b.id = p.bonus_id
         ORDER BY (p.status = 'pending') DESC,
                  CASE WHEN p.status = 'pending' THEN p.id END ASC,
                  p.id DESC
         LIMIT 120")->fetchAll(PDO::FETCH_ASSOC);
    return array_map(static function (array $r): array {
        return [
            'id' => (int) $r['id'],
            'bonus_id' => (int) $r['bonus_id'],
            'bonus_title' => (string) ($r['bonus_title'] ?? ('Bonus #' . $r['bonus_id'])),
            'origin_app' => !empty($r['paldearn_user_id']) ? 'paldearn' : 'learnify',
            'reward_gold_milli' => (int) ($r['reward_gold_milli'] ?? 0),
            'user_id' => (int) $r['user_id'],
            'username' => (string) ($r['username'] ?? ''),
            'email' => (string) ($r['email'] ?? ''),
            'avatar' => (string) ($r['avatar'] ?? 'default'),
            'telegram_id' => (string) ($r['telegram_id'] ?? ''),
            'user_points' => (int) ($r['user_points'] ?? 0),
            'bonus_description' => (string) ($r['bonus_description'] ?? ''),
            'bonus_instructions' => (string) ($r['bonus_instructions'] ?? ''),
            'bonus_download_url' => (string) ($r['bonus_download_url'] ?? ''),
            'bonus_promo_code' => (string) ($r['bonus_promo_code'] ?? ''),
            'media' => (string) $r['media'],
            'media_type' => (string) $r['media_type'],
            'status' => (string) $r['status'],
            'admin_note' => (string) ($r['admin_note'] ?? ''),
            'created_at' => (string) $r['created_at'],
            'reviewed_at' => (string) ($r['reviewed_at'] ?? ''),
            'reward_points' => (int) ($r['reward_points'] ?? 0),
            'reward_wc' => round((float) ($r['reward_wc'] ?? 0), 2),
            'reward_tickets' => (int) ($r['reward_tickets'] ?? 0),
            'reward_keys' => (int) ($r['reward_keys'] ?? 0),
        ];
    }, $rows);
}

function adminRecordClaimTickerDisplay(int $userId, string $displayText, string $label = 'Reward'): void {
    $displayText = mb_substr(trim($displayText), 0, 255);
    if ($userId <= 0 || $displayText === '') return;
    try {
        $db = getDB();
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_claim_feed (
            id INT(11) NOT NULL AUTO_INCREMENT, user_id INT(11) NOT NULL,
            name VARCHAR(80) NOT NULL DEFAULT '', avatar VARCHAR(255) DEFAULT NULL,
            amount BIGINT NOT NULL DEFAULT 0, icon VARCHAR(12) NOT NULL DEFAULT 'points',
            label VARCHAR(60) NOT NULL DEFAULT '', display_text VARCHAR(255) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_feed_id (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        try {
            $has = $db->query("SHOW COLUMNS FROM waiz_claim_feed LIKE 'display_text'")->fetch();
            if (!$has) $db->exec("ALTER TABLE waiz_claim_feed ADD COLUMN display_text VARCHAR(255) DEFAULT NULL AFTER label");
        } catch (Throwable $e) {}
        $u = $db->prepare("SELECT username, name, avatar FROM users WHERE id = ? LIMIT 1");
        $u->execute([$userId]);
        $user = $u->fetch(PDO::FETCH_ASSOC) ?: [];
        $name = trim((string) ($user['username'] ?? ($user['name'] ?? ''))) ?: 'Player';
        preg_match_all('/\d[\d,]*(?:\.\d+)?/', $displayText, $matches);
        $amount = 1;
        foreach ($matches[0] ?? [] as $number) $amount = max($amount, (int) round((float) str_replace(',', '', $number)));
        $db->prepare("INSERT INTO waiz_claim_feed (user_id,name,avatar,amount,icon,label,display_text) VALUES (?,?,?,?,?,?,?)")
           ->execute([$userId, mb_substr($name, 0, 80), (string) ($user['avatar'] ?? ''), $amount, 'points', mb_substr($label, 0, 60), $displayText]);
    } catch (Throwable $e) {
        error_log('Admin claim ticker display failed: ' . $e->getMessage());
    }
}

// Approve or decline one pending proof. APPROVAL credits the bonus reward
// immediately (claim-once guarded by the claims PK) — the user's card flips to
// "Claimed ✓" on their next state refresh; there is no in-app claim step.
function adminReviewBonusProof(int $proofId, string $decision, string $note = '', string $claimDisplay = ''): array {
    if ($proofId <= 0) return ['success' => false, 'message' => 'Invalid proof.'];
    $approve = $decision === 'approve';
    $db = getDB();
    ensureCustomBonusTables($db);
    require_once __DIR__.'/shared/paldearn-bonuses.php';
    WaizPaldearnBonuses::ensure($db);
    try {
        $db->beginTransaction();
        $st = $db->prepare("SELECT * FROM waiz_custom_bonus_proofs WHERE id = ? FOR UPDATE");
        $st->execute([$proofId]);
        $p = $st->fetch(PDO::FETCH_ASSOC);
        if (!$p) { $db->rollBack(); return ['success' => false, 'message' => 'Proof not found.']; }
        if ((string) $p['status'] !== 'pending') { $db->rollBack(); return ['success' => false, 'message' => 'This proof was already reviewed.']; }
        $uid = (int) $p['user_id'];
        $bridge = WaizPaldearnBonuses::review($db, $p, $approve, mb_substr(trim($note), 0, 300));
        if ($bridge !== null) {
            $db->commit();
            try {
                require_once __DIR__.'/paldearn/bootstrap.php';
                \PaldEarn\Schema::ensure();
                WaizPaldearnBonuses::deliver((int)$bridge['paldearn_user_id'],(int)$bridge['telegram_id'],$db);
            } catch (Throwable $e) { error_log('Paldearn bonus delivery queued: '.$e->getMessage()); }
            return ['success'=>true,'message'=>$approve?'Approved — Gold delivery is recorded and will retry automatically if needed.':'Declined. The player can submit another proof.'];
        }
        $bs = $db->prepare("SELECT * FROM waiz_custom_bonuses WHERE id = ?");
        $bs->execute([(int) $p['bonus_id']]);
        $b = $bs->fetch(PDO::FETCH_ASSOC);
        if (!$b) { $db->rollBack(); return ['success' => false, 'message' => 'The bonus behind this proof no longer exists.']; }

        $note = mb_substr(trim($note), 0, 300);
        $db->prepare("UPDATE waiz_custom_bonus_proofs SET status = ?, admin_note = ?, reviewed_at = NOW() WHERE id = ?")
           ->execute([$approve ? 'approved' : 'declined', $note !== '' ? $note : null, $proofId]);

        $credited = [];
        if ($approve) {
            // Claim-once: the (bonus_id, user_id) PK makes a duplicate approval a no-op.
            $ins = $db->prepare("INSERT IGNORE INTO waiz_custom_bonus_claims (bonus_id, user_id) VALUES (?, ?)");
            $ins->execute([(int) $p['bonus_id'], $uid]);
            if ($ins->rowCount() > 0) {
                $pts = max(0, (int) $b['reward_points']);
                $wc = max(0.0, round((float) $b['reward_wc'], 2));
                if ($pts > 0) {
                    $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$pts, $uid]);
                    insertPointsHistory($db, [
                        'user_id' => $uid, 'source' => 'Bonus: ' . mb_substr((string) $b['title'], 0, 40),
                        'points' => $pts, 'status' => 'success', 'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    $credited[] = number_format($pts) . ' points';
                }
                if ($wc > 0) {
                    $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?")->execute([$wc, $uid]);
                    insertWaizCashTransaction($db, $uid, $wc, 'credit', 'Bonus: ' . mb_substr((string) $b['title'], 0, 60), (int) $b['id']);
                    $credited[] = number_format($wc, 2) . ' Waiz Cash';
                }
                if ((int) $b['reward_tickets'] > 0) {
                    // Easy-ticket balance (schema owned by app/functions.php; guarded).
                    try {
                        $db->prepare("INSERT INTO waiz_easy_tickets (user_id, balance) VALUES (?, ?)
                                      ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance), updated_at = NOW()")
                           ->execute([$uid, (int) $b['reward_tickets']]);
                        $credited[] = $b['reward_tickets'] . ' Easy Ticket' . ((int) $b['reward_tickets'] > 1 ? 's' : '');
                    } catch (Throwable $e) {}
                }
            }
        }
        $db->commit();

        // Post-commit best-effort side effects.
        if ($approve && $credited) {
            $what = implode(' + ', $credited);
            try { addNotification($uid, 'bonus', 'Bonus Approved', 'Your proof for "' . (string) $b['title'] . '" was approved — ' . $what . ' added to your account.'); } catch (Throwable $e) {}
            $tickerParts = [];
            if ((int) $b['reward_points'] > 0) $tickerParts[] = number_format((int) $b['reward_points']) . '{points}';
            if ((float) $b['reward_wc'] > 0) $tickerParts[] = number_format((float) $b['reward_wc'], 2) . '{waizcash}';
            if ((int) $b['reward_tickets'] > 0) $tickerParts[] = number_format((int) $b['reward_tickets']) . '{tickets}';
            $tickerDisplay = trim($claimDisplay) ?: (trim((string) ($b['reward_display'] ?? '')) ?: implode(' + ', $tickerParts));
            adminRecordClaimTickerDisplay($uid, $tickerDisplay, (string) $b['title']);
        } elseif (!$approve) {
            try { addNotification($uid, 'bonus', 'Proof Declined', 'Your proof for "' . (string) $b['title'] . '" was declined.' . ($note !== '' ? ' Note: ' . $note : ' Please submit a clearer proof.')); } catch (Throwable $e) {}
        }
        return ['success' => true, 'message' => $approve
            ? 'Approved — ' . ($credited ? implode(' + ', $credited) . ' credited to the user.' : 'reward was already claimed earlier; nothing double-paid.')
            : 'Declined. The user can submit a new proof.'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('adminReviewBonusProof error: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Could not review the proof.'];
    }
}

// ===== NOTIFICATION POSTS (admin cards in the mini app bell modal) =====
function ensureNotifPostsSchema(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS notif_posts (
            id INT(11) NOT NULL AUTO_INCREMENT,
            title VARCHAR(120) NOT NULL,
            description TEXT DEFAULT NULL,
            image VARCHAR(255) DEFAULT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_notif_posts_active (active, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {}
}

// Waiz Cash v2 (owner, 2026-11-19): settings, Convert all and the Redeem center hooks — shared with the Learnify app.
require_once __DIR__ . '/shared/learnify-wc-cash.php';

// ===== DEMO MODE (localhost-only mini-app access without Telegram) =====
// Stored in the shared waiz_reward_settings table so the mini app
// (app/functions.php) can read the exact same flag.
function waizDemoSettings(): array {
    $cfg = getRewardSetting('demo_mode');
    $region = is_array($cfg) ? strtolower((string) ($cfg['region'] ?? 'auto')) : 'auto';
    if (!in_array($region, ['auto', 'ph', 'intl'], true)) $region = 'auto';
    return [
        'enabled' => (is_array($cfg) && (int) ($cfg['enabled'] ?? 0) === 1),
        // Demo "server region" for LOCALHOST testing: auto = real geo detection,
        // ph = force the local (₱) economy, intl = force the international ($)
        // economy. Applied only on local requests — never affects live users.
        'region'  => $region,
    ];
}

function waizSaveDemoSettings(bool $enabled, string $region = 'auto'): bool {
    $region = strtolower(trim($region));
    if (!in_array($region, ['auto', 'ph', 'intl'], true)) $region = 'auto';
    return saveRewardSetting('demo_mode', ['enabled' => $enabled ? 1 : 0, 'region' => $region]);
}

// ===== RESET ALL RANKS =====
// Demotes every non-admin user back to the lowest rank (Beginner / level 1):
// zeroes XP, resets the derived level, restores default badges, clears legacy
// level-reward flags, and wipes all rank-reward claims. Admin / legacy special
// accounts (level >= 100) are left untouched, mirroring updateUserLevel().
function waizResetAllRanks(): array {
    $db = getDB();
    $set = ['xp = 0', 'level = 1'];
    $optional = [
        'badge_color'       => "'auto'",
        'badge_effect'      => "'auto'",
        'level_2_claimed'   => '0',
        'level_3_claimed'   => '0',
        'level_4_claimed'   => '0',
        'level_5_claimed'   => '0',
        'level_max_claimed' => '0',
    ];
    foreach ($optional as $col => $val) {
        if (tableHasColumn($db, 'users', $col)) {
            $set[] = "$col = $val";
        }
    }
    try {
        $db->beginTransaction();
        $affected = $db->exec("UPDATE users SET " . implode(', ', $set) . " WHERE is_admin = 0 AND level < 100");
        if (tableExists($db, 'user_rank_claims')) {
            try {
                $db->exec("DELETE rc FROM user_rank_claims rc JOIN users u ON u.id = rc.user_id WHERE u.is_admin = 0 AND u.level < 100");
            } catch (Throwable $e) { /* keep going; the column/table may be empty */ }
        }
        $db->commit();
        if (function_exists('logDashboardActivity')) {
            try { logDashboardActivity('ranks_reset', 'users', null, 'Reset all user ranks to Beginner.'); } catch (Throwable $e) {}
        }
        return ['success' => true, 'ok' => true, 'users' => (int) $affected, 'message' => 'Reset ' . (int) $affected . ' user(s) back to Beginner.'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) { $db->rollBack(); }
        error_log('waizResetAllRanks error: ' . $e->getMessage());
        return ['success' => false, 'ok' => false, 'message' => 'Could not reset ranks. Please try again.'];
    }
}

/* ============================================================================
 *  RANKINGS — dashboard side.
 *  The Weekly Ranking (own correct answers) and the Monthly Ranking (friends'
 *  correct answers) live in shared/learnify-rankings.php, loaded at the end of
 *  this file; the dashboard reads and settles them through the same code the
 *  app runs. The Weekly Keys Ranking was retired on 2026-09-11.
 * ========================================================================== */

function maskUsername(string $name, bool $isSelf = false): string {
    // One rule for every app: first + stars + last (shared/public-names.php).
    require_once __DIR__ . '/shared/public-names.php';
    return waizMaskPublicName($name, $isSelf);
}

// Minimum points a user must redeem/withdraw at once. Admin-editable; defaults to
// 200,000 points (PHP 200 at 1000 pts = ₱1). Server-authoritative.
function getMinRedeemPoints(): int {
    static $minimumsChecked = false;
    if (!$minimumsChecked) { $minimumsChecked = true; if (function_exists('lwcApplyMinimumsOnce')) lwcApplyMinimumsOnce(); }
    $cfg = getRewardSetting('economy');
    $v = (is_array($cfg) && isset($cfg['min_redeem']) && is_numeric($cfg['min_redeem'])) ? (int) $cfg['min_redeem'] : 30000;
    return max(1, min(5000000, $v));
}

function getInternationalMinWithdrawalUsd(): float {
    // $0.50 since 2026-11-19 (owner: every minimum withdrawal is $0.50 / ₱30).
    $cfg = getRewardSetting('economy');
    $v = (is_array($cfg) && isset($cfg['intl_min_usd']) && is_numeric($cfg['intl_min_usd'])) ? round((float) $cfg['intl_min_usd'], 2) : 0.5;
    return max(0.5, min(5000.0, $v));
}

// ===== INTERNATIONAL REDEEM SUPPORT (dashboard side) ==========================
// PARITY RULE (2026-07-10): international users earn EXACTLY the same points as
// PH users and a point is worth exactly the same money. The ONLY regional
// difference is the payout currency — points → pesos at 1000 pts = ₱1, pesos →
// USD at ₱50 = $1 (so $1 = 50,000 pts). Mirrors waizRegionConfig() in
// app/functions.php; the app owns geo detection (users.geo_country).
if (!defined('WAIZ_DASH_ASIA_COUNTRIES')) {
    define('WAIZ_DASH_ASIA_COUNTRIES', [
        'PH', 'ID', 'VN', 'TH', 'MY', 'SG', 'BN', 'KH', 'LA', 'MM', 'TL', // SEA
        'IN', 'PK', 'BD', 'LK', 'NP', 'BT', 'MV',                          // South Asia
        'CN', 'HK', 'MO', 'TW', 'JP', 'KR', 'KP', 'MN',                    // East Asia
        'AF', 'KZ', 'KG', 'TJ', 'TM', 'UZ',                                // Central Asia
    ]);
}

// ₱ per $1 for international payouts (same knob the mini app reads).
function waizDashIntlPhpPerUsd(): int {
    try {
        waizLocaleEngine();
        $def = 60; // the Currency Values table: USD rate 1/60 → ₱60 = $1
        if (function_exists('waizCurrency')) { $r = (float) (waizCurrency('USD')['rate'] ?? 0); if ($r > 0) $def = (int) round(1 / $r); }
        return $def;
    } catch (Throwable $e) {
        return 60;
    }
}

function waizDashRedeemCurrencyForCountry(?string $country): string {
    waizLocaleEngine();
    return waizResolveLocale('', (string) $country)['currency'];
}

/** Rows predating currency storage used PHP in Asia and USD elsewhere. */
function waizDashLegacyRedeemCurrency(?string $country): string {
    $cc = strtoupper(trim((string) $country));
    return waizValidCountry($cc) && !in_array($cc, WAIZ_DASH_ASIA_COUNTRIES, true) ? 'USD' : 'PHP';
}

function waizDashRedeemNetForPoints(int $points, string $currency): float {
    waizLocaleEngine();
    $rate = (float) waizCurrency($currency)['rate'];
    $gross = round(max(0, $points) / 1000 * $rate, 2);
    return round($gross - round($gross * 0.03, 2), 2);
}

// Annotate Waiz redeem-queue rows with the currency their `pesos` column holds
// ('PHP', or 'USD' for international users) and REPAIR mispriced PENDING rows.
// The mini app stores the row's money in the user's own currency unit; rows
// created before the 2026-07-10 parity fix were priced at a stale rate (5,800
// pts = $1 — ~10x too much money per point), so pending rows are re-priced to
// the CURRENT rates: net = points ÷ PPU × 0.97 (3% fee), PPU = 1000 for ₱ or
// 1000 × ₱-per-$ for USD. Approved/declined history is never rewritten, and
// fixed-amount promo rows (points = 0) are left alone. Runs on every queue
// load — after the first repair every row matches and it becomes a no-op.
function waizDashAnnotateRedeemRows(PDO $db, array $rows): array {
    waizLocaleEngine();
    foreach ($rows as &$r) {
        $stored = strtoupper(trim((string) ($r['currency'] ?? '')));
        $cc = strtoupper(trim((string) ($r['geo_country'] ?? '')));
        $isPending = strtolower((string) ($r['status'] ?? '')) === 'pending';
        waizLocaleEngine();
        $hasCurrency = waizCurrencyExists($stored);
        if ($hasCurrency) {
            $cur = $stored; // The withdrawal owns its currency, even after a move.
        } else {
            $cur = waizDashLegacyRedeemCurrency($cc);
        }
        $points = (int) ($r['points'] ?? 0);
        if ($isPending && $points > 0 && !$hasCurrency) {
            $expected = waizDashRedeemNetForPoints($points, $cur);
            $stored = round((float) ($r['pesos'] ?? 0), 2);
            try {
                if (abs($stored - $expected) > 0.011) {
                    $db->prepare("UPDATE redeem_transactions SET pesos = ?, currency = ? WHERE id = ? AND status = 'pending'")
                       ->execute([$expected, $cur, (int) ($r['id'] ?? 0)]);
                    $r['pesos'] = $expected;
                } elseif (strtoupper(trim((string) ($r['currency'] ?? ''))) !== $cur) {
                    $db->prepare("UPDATE redeem_transactions SET currency = ? WHERE id = ? AND status = 'pending'")
                       ->execute([$cur, (int) ($r['id'] ?? 0)]);
                }
            } catch (Throwable $e) { /* column may not exist yet — display still annotated */ }
        }
        $r['currency'] = $cur;
        // Peso equivalent of the row's money — identical to pesos for PHP rows,
        // USD × ₱-per-$ for international rows (dashboard shows both).
        $r['php_value'] = waizConvertToPhp((float) ($r['pesos'] ?? 0), $cur);
        unset($r['geo_country']);
    }
    unset($r);
    return $rows;
}

// Effective (defaults + overrides) economy values, shaped for the dashboard editor.
function getRewardConfigForAdmin(): array {
    $quiz = [];
    foreach (getQuizDifficulties() as $key => $c) {
        $quiz[$key] = [
            'key'         => $key,
            'label'       => (string) ($c['label'] ?? $key),
            'color'       => (string) ($c['color'] ?? '#3B82F6'),
            'bank'        => (string) ($c['bank'] ?? 'general'),
            'questions'   => (int) ($c['questions'] ?? 0),
            'per_correct' => (int) ($c['per_correct'] ?? 0),
            'cost'        => (int) ($c['cost'] ?? 0),
            'exp'         => (int) ($c['exp'] ?? 0),
            'waiz_cash'   => 0,
            'max_points'  => (int) ($c['max_points'] ?? 0),
            'time_limit'  => (int) ($c['time_limit'] ?? 15),
        ];
    }
    $missions = [];
    foreach (getDailyMissionDefinitions()['rewards'] as $tier => $r) {
        $missions[(string) $tier] = [
            'tier'      => (int) $tier,
            'percent'   => (int) ($r['percent'] ?? 0),
            'points'    => (int) ($r['points'] ?? 0),
            'exp'       => (int) ($r['exp'] ?? 0),
            'spins'     => 0,
            'waiz_cash' => (float) ($r['waiz_cash'] ?? 0),
            'easy_tickets' => (int) ($r['easy_tickets'] ?? 0),
            'label'     => (string) ($r['label'] ?? ''),
        ];
    }
    $code = [];
    try { $code = getWaizCodeSettings(); } catch (Throwable $e) { $code = []; }
    $codeOv = function_exists('getRewardSetting') ? getRewardSetting('getcode') : null;
    $codeOv = is_array($codeOv) ? $codeOv : [];
    $quizBonus = getRewardSetting('quiz_cash_bonus');
    $quizBonus = is_array($quizBonus) ? $quizBonus : [];
    $quizBonusTiers = [];
    $quizBonusDefaults = [
        ['amount' => 4.90, 'required' => 300],
        ['amount' => 10.00, 'required' => 1500],
        ['amount' => 50.00, 'required' => 10000],
    ];
    foreach ($quizBonusDefaults as $i => $def) {
        $src = isset($quizBonus['tiers'][$i]) && is_array($quizBonus['tiers'][$i]) ? $quizBonus['tiers'][$i] : [];
        $quizBonusTiers[] = [
            'amount' => max(0.01, round((float) ($src['amount'] ?? $def['amount']), 2)),
            'required' => max(1, (int) ($src['required'] ?? $def['required'])),
        ];
    }
    return [
        'quiz' => $quiz,
        'quiz_meter' => [
            'target' => max(1, min(100, (int) ((getRewardSetting('quiz_meter')['target'] ?? 5)))),
        ],
        'quiz_cash_bonus' => [
            'enabled' => !array_key_exists('enabled', $quizBonus) || (int) $quizBonus['enabled'] === 1,
            'animation_enabled' => !array_key_exists('animation_enabled', $quizBonus) || (int) $quizBonus['animation_enabled'] === 1,
            'tiers' => $quizBonusTiers,
        ],
        'brainpass' => [
            'max'              => brainpassMax(),
            'recharge_seconds' => brainpassRechargeSeconds(),
            'funnel_steps'     => brainpassFunnelSteps(),
            'daily_limit'      => brainpassDailyLimit(),
            'claim_amount'     => brainpassClaimAmount(),
        ],
        'rank_tiers' => (static function (): array {
            // Keyed by rank so the dashboard form can address each row directly.
            $out = [];
            foreach (getRankTiers() as $t) {
                $out[$t['key']] = ['name' => $t['name'], 'xp' => (int) $t['xp'],
                                   'points' => (int) $t['points'], 'cash' => (float) $t['cash']];
            }
            return $out;
        })(),
        'season_task' => waizSeasonTaskSettings(),
        'hero_drag' => waizHeroDragSettings(),
        'battle_1v1' => battle1v1Settings(),
        'easy_ticket' => waizEasyTicketSettingsDash(),
        'friends_send' => friendsSendSettings(),
        'missions' => $missions,
        // Same defaults as waizTakeQuizSettings() in learnify/functions.php.
        'take_quiz' => (static function (): array {
            $c = getRewardSetting('take_quiz');
            $c = is_array($c) ? $c : [];
            $n = static fn (string $k, int $d): int => (isset($c[$k]) && is_numeric($c[$k])) ? (int) $c[$k] : $d;
            return [
                'questions' => $n('questions', 20), 'time_limit' => $n('time_limit', 12), 'cost' => $n('cost', 1),
                'meter_target' => $n('meter_target', 20), 'bundle_points' => $n('bundle_points', 50),
                'bundle_xp' => $n('bundle_xp', 5), 'bundle_waiz_cash' => max(0.0, min(1000000.0, round(is_numeric($c['bundle_waiz_cash'] ?? null) ? (float) $c['bundle_waiz_cash'] : 0.0, 2))),
                'ad_every' => $n('ad_every', 12),
                'bonus_enabled' => !array_key_exists('bonus_enabled', $c) || !empty($c['bonus_enabled']),
                'bonus_every' => $n('bonus_every', 60), 'bonus_points' => $n('bonus_points', 25), 'bonus_daily' => $n('bonus_daily', 20),
            ];
        })(),
        'getcode' => [
            'reward_points'     => (int) ($code['reward_points'] ?? 50),
            'reward_xp'         => (int) ($codeOv['reward_xp'] ?? 10),
            'reward_wc'         => (float) ($codeOv['reward_wc'] ?? 0),
            'codes_per_token'   => (int) ($code['codes_per_token'] ?? 3),
            'countdown_seconds' => (int) ($code['countdown_seconds'] ?? 10),
            'daily_limit'       => (int) ($code['daily_limit'] ?? 30),
            'reward_limit'      => (int) ($code['reward_limit'] ?? 5),
            'funnel_pages'      => (int) ($codeOv['funnel_pages'] ?? 2),
            'cooldown_seconds'  => (int) ($codeOv['cooldown_seconds'] ?? 60),
        ],
        'economy' => [
            'min_redeem' => getMinRedeemPoints(),
            'intl_min_usd' => getInternationalMinWithdrawalUsd(),
            // The bankruptcy guard. Mirrors waizDailyEarnCap() in
            // learnify/functions.php — the two must agree on the default.
            'daily_earn_cap' => (static function (): int {
                $c = getRewardSetting('economy');
                $v = (is_array($c) && isset($c['daily_earn_cap']) && is_numeric($c['daily_earn_cap']))
                    ? (int) $c['daily_earn_cap'] : 20000;
                return max(0, min(1000000000, $v));
            })(),
        ],
        // Held points release (2026-11-30): what the daily mission and one completed ad / task release.
        'points_hold' => (static function (): array {
            $c = getRewardSetting('points_hold');
            $c = is_array($c) ? $c : [];
            return ['ad' => max(1, (int) ($c['ad'] ?? 10)), 'mission' => max(1, (int) ($c['mission'] ?? 100))];
        })(),
        // Invite milestones (2026-11-30): qualified friends => Waiz Cash.
        'invite_milestones' => function_exists('lwcInviteMilestones') ? array_map('intval', lwcInviteMilestones()) : [],
    ];
}

// ===== CUSTOM AUDIO MODERATION (admin dashboard side; app/audio_functions.php
// owns the upload/select flow — same DB, same uploads/audio/ convention) =====
function ensureAudioSchemaDash(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS user_audio_uploads (
        user_id INT(11) NOT NULL,
        file_path VARCHAR(255) NOT NULL,
        original_name VARCHAR(160) DEFAULT NULL,
        title VARCHAR(120) DEFAULT NULL,
        size_bytes INT(11) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensureColumns($db, 'users', [
        'audio_pref' => "ALTER TABLE users ADD COLUMN audio_pref VARCHAR(10) NOT NULL DEFAULT 'default'",
        'audio_warning' => "ALTER TABLE users ADD COLUMN audio_warning TEXT DEFAULT NULL",
    ]);
}

function adminListUserAudioUploads(): array {
    $db = getDB();
    ensureAudioSchemaDash($db);
    $rows = $db->query("
        SELECT a.user_id, a.file_path, a.original_name, a.title, a.size_bytes, a.created_at, u.username, u.user_code
        FROM user_audio_uploads a
        JOIN users u ON u.id = a.user_id
        ORDER BY a.created_at DESC
        LIMIT 200
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$r) {
        // Dashboard lives at the web root, same place uploads/ physically is.
        $r['url'] = '/' . ltrim((string) $r['file_path'], '/');
        $r['size_kb'] = round(((int) $r['size_bytes']) / 1024, 1);
    }
    unset($r);
    return $rows;
}

function adminDeleteUserAudio(int $userId, string $warningMessage = ''): array {
    if ($userId <= 0) return ['success' => false, 'message' => 'Invalid user.'];
    $db = getDB();
    ensureAudioSchemaDash($db);
    $st = $db->prepare("SELECT file_path FROM user_audio_uploads WHERE user_id = ?");
    $st->execute([$userId]);
    $path = (string) ($st->fetchColumn() ?: '');
    if ($path !== '' && is_file($path)) {
        @unlink($path);
    }
    $db->prepare("DELETE FROM user_audio_uploads WHERE user_id = ?")->execute([$userId]);
    $warningMessage = trim($warningMessage);
    $db->prepare("UPDATE users SET audio_pref = 'default', audio_warning = ? WHERE id = ? AND audio_pref = 'custom'")
       ->execute([$warningMessage !== '' ? mb_substr($warningMessage, 0, 500) : 'Your uploaded audio was removed by an admin for violating our content guidelines.', $userId]);
    if (function_exists('logDashboardActivity')) {
        try { logDashboardActivity('audio_deleted', 'user_audio_uploads', $userId, 'Removed uploaded audio for user #' . $userId . '.'); } catch (Throwable $e) {}
    }
    return ['success' => true, 'message' => 'Audio removed and the user was notified.'];
}

// Admin-tunable 1v1 Quiz Battle settings — dashboard copy of battle1v1Settings()
// in app/battle_functions.php (the battle engine runs in the app tree; keep

// Dashboard copy — keep in sync with app/battle_functions.php.
function battleCardRewardDefaults(): array {
    return [
        'quick5'       => ['win' => ['points' => 300,  'wc' => 0, 'xp' => 20, 'tickets' => 0], 'lose' => ['points' => 50,  'wc' => 0, 'xp' => 10, 'tickets' => 0], 'tie' => ['points' => 150,  'wc' => 0, 'xp' => 15, 'tickets' => 0]],
        'starter10'    => ['win' => ['points' => 700,  'wc' => 0, 'xp' => 30, 'tickets' => 1], 'lose' => ['points' => 100, 'wc' => 0, 'xp' => 20, 'tickets' => 0], 'tie' => ['points' => 350,  'wc' => 0, 'xp' => 25, 'tickets' => 0]],
        'challenger30' => ['win' => ['points' => 1500, 'wc' => 0, 'xp' => 50, 'tickets' => 1], 'lose' => ['points' => 200, 'wc' => 0, 'xp' => 30, 'tickets' => 0], 'tie' => ['points' => 750,  'wc' => 0, 'xp' => 40, 'tickets' => 0]],
        'marathon200'  => ['win' => ['points' => 3000, 'wc' => 0, 'xp' => 100,'tickets' => 2], 'lose' => ['points' => 300, 'wc' => 0, 'xp' => 50, 'tickets' => 0], 'tie' => ['points' => 1500, 'wc' => 0, 'xp' => 75, 'tickets' => 0]],
    ];
}

function battleCardRewards($cfg = null): array {
    if ($cfg === null) $cfg = getRewardSetting('battle_1v1');
    $stored = (is_array($cfg) && isset($cfg['card_rewards']) && is_array($cfg['card_rewards'])) ? $cfg['card_rewards'] : [];
    $defs = battleCardRewardDefaults();
    $out = [];
    foreach ($defs as $key => $def) {
        $out[$key] = [];
        foreach (['win', 'lose', 'tie'] as $oc) {
            $src = (isset($stored[$key][$oc]) && is_array($stored[$key][$oc])) ? $stored[$key][$oc] : [];
            $out[$key][$oc] = [
                'points'  => max(0, (int) ($src['points']  ?? $def[$oc]['points'])),
                'wc'      => max(0, (float) ($src['wc']     ?? $def[$oc]['wc'])),
                'xp'      => max(0, (int) ($src['xp']       ?? $def[$oc]['xp'])),
                'tickets' => max(0, (int) ($src['tickets']  ?? $def[$oc]['tickets'])),
            ];
        }
    }
    return $out;
}


// Dashboard copy — keep in sync with app/battle_functions.php. Per-card question
// count (0 = follow the solo quiz card's length).
function battleCardQuestionDefaults(): array {
    return ['quick5' => 5, 'starter10' => 10, 'challenger30' => 30, 'marathon200' => 200];
}

function battleCardQuestions($cfg = null): array {
    if ($cfg === null) $cfg = getRewardSetting('battle_1v1');
    $stored = (is_array($cfg) && isset($cfg['card_questions']) && is_array($cfg['card_questions'])) ? $cfg['card_questions'] : [];
    $out = [];
    foreach (array_keys(battleCardQuestionDefaults()) as $key) {
        $v = (isset($stored[$key]) && is_numeric($stored[$key])) ? (int) $stored[$key] : 0;
        $out[$key] = max(0, min(500, $v));
    }
    return $out;
}

/**
 * Easy Ticket duration — dashboard copy of easyTicketConfig() in
 * learnify/functions.php (keep both in sync; same reward-settings row).
 *
 * The ticket forces every quiz difficulty to draw from the region Easy bank
 * while keeping that difficulty's points multiplier. It affects the SOLO QUIZ
 * ONLY — not the Wednesday Exam, Get Code, Get BrainPass or 1v1 battles.
 */
function waizEasyTicketSettingsDash(): array {
    $cfg = getRewardSetting('easy_ticket');
    $minutes = (is_array($cfg) && isset($cfg['duration_minutes']) && is_numeric($cfg['duration_minutes']))
        ? (int) $cfg['duration_minutes'] : 15;
    return ['duration_minutes' => max(1, min(720, $minutes))];
}

/**
 * Dashboard copy — MUST stay in sync with learnify/battle_functions.php.
 *
 * MARATHON PAYOUT RULE: the 1v1 is a 200-question marathon. Every Point is
 * funded by the ads watched inside the match, and the governor caps a player at
 * 20 verified impressions/day (~160 Points of income per player, ~320 for the
 * pair), so win + lose must stay under ~300. The reason a 30-minute match is
 * worth playing is the XP, the Easy Tickets and the ladder — not the Points.
 */
function battleRewardDefaults(): array {
    return [
        'win' => ['points' => 250, 'wc' => 0, 'xp' => 150, 'tickets' => 2],
        'lose' => ['points' => 30, 'wc' => 0, 'xp' => 60, 'tickets' => 0],
        'tie' => ['points' => 120, 'wc' => 0, 'xp' => 100, 'tickets' => 1],
    ];
}

function battleRewards($cfg = null): array {
    if ($cfg === null) $cfg = getRewardSetting('battle_1v1');
    $stored = is_array($cfg['rewards'] ?? null) ? $cfg['rewards'] : [];
    $out = [];
    foreach (battleRewardDefaults() as $outcome => $def) {
        $src = is_array($stored[$outcome] ?? null) ? $stored[$outcome] : [];
        $out[$outcome] = [
            'points' => max(0, (int) ($src['points'] ?? $def['points'])),
            'wc' => max(0, (float) ($src['wc'] ?? $def['wc'])),
            'xp' => max(0, (int) ($src['xp'] ?? $def['xp'])),
            'tickets' => max(0, (int) ($src['tickets'] ?? $def['tickets'])),
        ];
    }
    return $out;
}

function battle1v1Settings(): array {
    $cfg = getRewardSetting('battle_1v1');
    $num = static function (string $key, int $def, int $min, int $max) use ($cfg): int {
        $value = is_array($cfg) && isset($cfg[$key]) && is_numeric($cfg[$key]) ? (int) $cfg[$key] : $def;
        return max($min, min($max, $value));
    };
    $flag = static function (string $key, bool $def) use ($cfg): bool {
        return !is_array($cfg) || !array_key_exists($key, $cfg) ? $def : (int) $cfg[$key] === 1;
    };
    // Every default below is mirrored from learnify/battle_functions.php. If you
    // change one, change BOTH — the app reads the Learnify copy and the
    // dashboard reads this one, so a one-sided edit shows the admin a number the
    // players are not actually playing with.
    return [
        'enabled' => $flag('enabled', true),
        'time_per_question' => $num('time_per_question', 10, 5, 60),
        'ads_every' => $num('ads_every', 20, 0, 200),
        'ad_time_bonus_sec' => $num('ad_time_bonus_sec', 20, 5, 60),
        'ad_time_bonus_enabled' => $flag('ad_time_bonus_enabled', true),
        'freeze_enabled' => $flag('freeze_enabled', true),
        'freeze_streak_needed' => $num('freeze_streak_needed', 15, 1, 50),
        'freeze_duration_sec' => $num('freeze_duration_sec', 10, 3, 60),
        'prep_seconds' => $num('prep_seconds', 60, 10, 300),
        'queue_stale_sec' => $num('queue_stale_sec', 20, 5, 120),
        'cooldown_seconds' => $num('cooldown_seconds', 300, 0, 86400),
        'questions' => $num('questions', 200, 0, 500),
        'checkpoint_every' => $num('checkpoint_every', 25, 0, 500),
        'afk_limit' => 5,
        'rewards' => battleRewards($cfg),
    ];
}

// Admin-tunable "send points to a friend" settings — dashboard copy of
// friendsSendSettings() in app/battle_functions.php (keep both in sync).
function friendsSendSettings(): array {
    $cfg = getRewardSetting('friends_send');
    $num = static function (string $k, int $def, int $min, int $max) use ($cfg): int {
        $v = (is_array($cfg) && isset($cfg[$k]) && is_numeric($cfg[$k])) ? (int) $cfg[$k] : $def;
        return max($min, min($max, $v));
    };
    $flag = static function (string $k, bool $def) use ($cfg): bool {
        if (!is_array($cfg) || !array_key_exists($k, $cfg)) return $def;
        return (int) $cfg[$k] === 1;
    };
    return [
        'enabled'    => $flag('enabled', true),
        'min_amount' => $num('min_amount', 100, 1, 100000000),
        'max_amount' => $num('max_amount', 5000000, 1, 1000000000),
    ];
}

// Validate + persist a rewards payload from the dashboard editor. Each section is
// optional and independently sanitized; Get Code reuses its existing storage so the
// two panels never disagree.
function saveRewardSettingsFromPayload(string $raw): array {
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        return ['success' => false, 'message' => 'Invalid rewards payload.'];
    }

    if (isset($payload['quiz']) && is_array($payload['quiz'])) {
        $clean = [];
        foreach (getQuizDifficulties() as $key => $card) {
            $in = $payload['quiz'][$key] ?? null;
            if (!is_array($in)) continue;
            $clean[$key] = [
                'per_correct' => max(0, (int) ($in['per_correct'] ?? $card['per_correct'])),
                'cost'        => max(0, (int) ($in['cost'] ?? $card['cost'])),
                'exp'         => max(0, (int) ($in['exp'] ?? $card['exp'])),
                'waiz_cash'   => 0,
                'questions'   => max(1, (int) ($in['questions'] ?? $card['questions'])),
                'time_limit'  => max(5, min(120, (int) ($in['time_limit'] ?? ($card['time_limit'] ?? 15)))),
            ];
        }
        saveRewardSetting('quiz', $clean);
    }

    if (isset($payload['quiz_meter']) && is_array($payload['quiz_meter'])) {
        saveRewardSetting('quiz_meter', [
            'target' => max(1, min(100, (int)($payload['quiz_meter']['target'] ?? 5))),
        ]);
    }

    if (isset($payload['quiz_cash_bonus']) && is_array($payload['quiz_cash_bonus'])) {
        $q = $payload['quiz_cash_bonus'];
        $old = getRewardSetting('quiz_cash_bonus');
        $oldEnabled = !is_array($old) || !array_key_exists('enabled', $old) || (int) $old['enabled'] === 1;
        $oldAnimationEnabled = !is_array($old) || !array_key_exists('animation_enabled', $old) || (int) $old['animation_enabled'] === 1;
        $enabled = !empty($q['enabled']) && $q['enabled'] !== '0' && $q['enabled'] !== 'false';
        $animationEnabled = !empty($q['animation_enabled']) && $q['animation_enabled'] !== '0' && $q['animation_enabled'] !== 'false';
        $defaults = [
            ['amount' => 4.90, 'required' => 300],
            ['amount' => 10.00, 'required' => 1500],
            ['amount' => 50.00, 'required' => 10000],
        ];
        $tiers = [];
        foreach ($defaults as $i => $def) {
            $src = isset($q['tiers'][$i]) && is_array($q['tiers'][$i]) ? $q['tiers'][$i] : [];
            $tiers[] = [
                'amount' => max(0.01, min(1000000, round((float) ($src['amount'] ?? $def['amount']), 2))),
                'required' => max(1, min(100000000, (int) ($src['required'] ?? $def['required']))),
            ];
        }
        saveRewardSetting('quiz_cash_bonus', [
            'enabled' => $enabled ? 1 : 0,
            'animation_enabled' => $animationEnabled ? 1 : 0,
            'tiers' => $tiers,
        ]);
        // Turning the guide back on is a new campaign: everyone may see it once
        // again, even if they completed the previous guided presentation.
        if (!$oldAnimationEnabled && $animationEnabled) {
            try {
                $db = getDB();
                $db->exec("UPDATE waiz_quiz_cash_bonus_progress SET guide_seen_at = NULL");
            } catch (Throwable $e) {
                error_log('Quiz bonus guide reset failed: ' . $e->getMessage());
            }
        }
        // A status transition starts every unfinished user's current task at zero.
        // This prevents answers earned while disabled (or before re-enabling) from
        // leaking into the newly enabled campaign, without touching paid stages.
        if ($oldEnabled !== $enabled) {
            try {
                $db = getDB();
                $db->exec("CREATE TABLE IF NOT EXISTS waiz_quiz_cash_bonus_progress (
                    user_id INT(11) NOT NULL, stage TINYINT(3) NOT NULL DEFAULT 1,
                    baseline_correct INT(11) NOT NULL DEFAULT 0,
                    baseline_version TINYINT(3) NOT NULL DEFAULT 3,
                    guide_seen_at DATETIME DEFAULT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT NULL, PRIMARY KEY (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                try {
                    $has = $db->query("SHOW COLUMNS FROM waiz_quiz_cash_bonus_progress LIKE 'guide_seen_at'")->fetch();
                    if (!$has) $db->exec("ALTER TABLE waiz_quiz_cash_bonus_progress ADD COLUMN guide_seen_at DATETIME DEFAULT NULL AFTER baseline_version");
                } catch (Throwable $e) {}
                $db->exec("UPDATE waiz_quiz_cash_bonus_progress p
                    LEFT JOIN (
                        SELECT user_id, COALESCE(SUM(correct_count),0) AS total_correct
                        FROM user_quiz_sessions
                        WHERE created_at >= '2026-07-29 00:00:00'
                        GROUP BY user_id
                    ) q ON q.user_id = p.user_id
                    SET p.baseline_correct = COALESCE(q.total_correct,0), p.updated_at = NOW()
                    WHERE p.stage BETWEEN 1 AND 3");
            } catch (Throwable $e) {
                error_log('Quiz bonus toggle reset failed: ' . $e->getMessage());
            }
        }
    }

    if (isset($payload['brainpass']) && is_array($payload['brainpass'])) {
        $b = $payload['brainpass'];
        saveRewardSetting('brainpass', [
            'max'              => max(1, min(999, (int) ($b['max'] ?? brainpassMax()))),
            'recharge_seconds' => max(10, min(86400, (int) ($b['recharge_seconds'] ?? brainpassRechargeSeconds()))),
            'funnel_steps'     => max(2, min(6, (int) ($b['funnel_steps'] ?? brainpassFunnelSteps()))),
            'daily_limit'      => max(1, min(999, (int) ($b['daily_limit'] ?? brainpassDailyLimit()))),
            'claim_amount'     => max(1, min(100, (int) ($b['claim_amount'] ?? brainpassClaimAmount()))),
        ]);
    }

    if (isset($payload['season_task']) && is_array($payload['season_task'])) {
        $s = $payload['season_task'];
        $cur = waizSeasonTaskSettings();
        saveRewardSetting('season_task', [
            'reward_wc'      => max(0, min(1000000, round((float) ($s['reward_wc'] ?? $cur['reward_wc']), 2))),
            'correct_target' => max(1, min(100000, (int) ($s['correct_target'] ?? $cur['correct_target']))),
            'points_target'  => max(1, min(100000000, (int) ($s['points_target'] ?? $cur['points_target']))),
            'correct_days'   => max(1, min(7, (int) ($s['correct_days'] ?? $cur['correct_days']))),
            'mission_days'   => max(1, min(7, (int) ($s['mission_days'] ?? $cur['mission_days']))),
        ]);
    }

    if (isset($payload['hero_drag']) && is_array($payload['hero_drag'])) {
        $h = $payload['hero_drag'];
        $cur = waizHeroDragSettings();
        saveRewardSetting('hero_drag', [
            'points'    => max(1, min(100000, (int) ($h['points'] ?? $cur['points']))),
            'cooldown'  => max(10, min(86400, (int) ($h['cooldown'] ?? $cur['cooldown']))),
            'daily_cap' => max(1, min(1000, (int) ($h['daily_cap'] ?? $cur['daily_cap']))),
        ]);
    }

    if (isset($payload['battle_1v1']) && is_array($payload['battle_1v1'])) {
        $bt = $payload['battle_1v1'];
        $curBt = battle1v1Settings();
        $btFlag = static fn($v, bool $fallback): int => ($v === null ? ($fallback ? 1 : 0) : ((!empty($v) && $v !== '0' && $v !== 'false') ? 1 : 0));
        $rewardsIn = is_array($bt['rewards'] ?? null) ? $bt['rewards'] : [];
        $rewards = [];
        foreach (battleRewardDefaults() as $outcome => $def) {
            $src = is_array($rewardsIn[$outcome] ?? null) ? $rewardsIn[$outcome] : $curBt['rewards'][$outcome];
            $rewards[$outcome] = [
                'points' => max(0, (int) ($src['points'] ?? $def['points'])),
                'wc' => max(0, (float) ($src['wc'] ?? $def['wc'])),
                'xp' => max(0, (int) ($src['xp'] ?? $def['xp'])),
                'tickets' => max(0, (int) ($src['tickets'] ?? $def['tickets'])),
            ];
        }
        saveRewardSetting('battle_1v1', [
            'enabled'            => $btFlag($bt['enabled'] ?? null, $curBt['enabled']),
            'time_per_question'  => max(5, min(60, (int) ($bt['time_per_question'] ?? $curBt['time_per_question']))),
            // Was pinned to 2, which silently discarded whatever the admin typed
            // and made no sense at 200 questions. Now a real, persisted dial.
            'ads_every'          => max(0, min(200, (int) ($bt['ads_every'] ?? $curBt['ads_every']))),
            'checkpoint_every'   => max(0, min(500, (int) ($bt['checkpoint_every'] ?? $curBt['checkpoint_every']))),
            'ad_time_bonus_sec'  => max(5, min(60, (int) ($bt['ad_time_bonus_sec'] ?? $curBt['ad_time_bonus_sec']))),
            'ad_time_bonus_enabled' => $btFlag($bt['ad_time_bonus_enabled'] ?? null, $curBt['ad_time_bonus_enabled']),
            'freeze_enabled'     => $btFlag($bt['freeze_enabled'] ?? null, $curBt['freeze_enabled']),
            'freeze_streak_needed' => max(1, min(50, (int) ($bt['freeze_streak_needed'] ?? $curBt['freeze_streak_needed']))),
            'freeze_duration_sec'  => max(3, min(60, (int) ($bt['freeze_duration_sec'] ?? $curBt['freeze_duration_sec']))),
            'prep_seconds'       => max(10, min(300, (int) ($bt['prep_seconds'] ?? $curBt['prep_seconds']))),
            'queue_stale_sec'    => max(5, min(120, (int) ($bt['queue_stale_sec'] ?? $curBt['queue_stale_sec']))),
            'cooldown_seconds'   => max(0, min(86400, (int) ($bt['cooldown_seconds'] ?? $curBt['cooldown_seconds']))),
            'questions'          => max(0, min(500, (int) ($bt['questions'] ?? $curBt['questions']))),
            'afk_limit'          => 5,
            'rewards'            => $rewards,
        ]);
    }

    /**
     * The rank ladder.
     *
     * Thresholds must ascend or getRankIndexForXp() silently awards the wrong
     * rank, so an out-of-order value is pushed above its predecessor rather
     * than saved as typed. Keys, names and order are structural and are never
     * taken from the payload.
     */
    if (isset($payload['rank_tiers']) && is_array($payload['rank_tiers'])) {
        $clean = [];
        $prevXp = -1;
        foreach (getRankTiers() as $tier) {
            $src = is_array($payload['rank_tiers'][$tier['key']] ?? null) ? $payload['rank_tiers'][$tier['key']] : [];
            $xp = max(0, min(1000000000, (int) ($src['xp'] ?? $tier['xp'])));
            if ($xp <= $prevXp && $tier['key'] !== 'beginner') $xp = $prevXp + 1;
            $prevXp = $xp;
            $clean[$tier['key']] = [
                'xp'     => $xp,
                'points' => max(0, min(1000000000, (int) ($src['points'] ?? $tier['points']))),
                'cash'   => max(0, min(1000000, round((float) ($src['cash'] ?? $tier['cash']), 2))),
            ];
        }
        saveRewardSetting('rank_tiers', $clean);
    }

    if (isset($payload['easy_ticket']) && is_array($payload['easy_ticket'])) {
        $etCur = waizEasyTicketSettingsDash();
        $etMin = isset($payload['easy_ticket']['duration_minutes']) && is_numeric($payload['easy_ticket']['duration_minutes'])
            ? (int) $payload['easy_ticket']['duration_minutes']
            : (int) $etCur['duration_minutes'];
        saveRewardSetting('easy_ticket', ['duration_minutes' => max(1, min(720, $etMin))]);
    }

    if (isset($payload['friends_send']) && is_array($payload['friends_send'])) {
        $fs = $payload['friends_send'];
        $curFs = friendsSendSettings();
        $fsFlag = static fn($v, bool $fallback): int => ($v === null ? ($fallback ? 1 : 0) : ((!empty($v) && $v !== '0' && $v !== 'false') ? 1 : 0));
        $minA = max(1, min(100000000, (int) ($fs['min_amount'] ?? $curFs['min_amount'])));
        $maxA = max($minA, min(1000000000, (int) ($fs['max_amount'] ?? $curFs['max_amount'])));
        saveRewardSetting('friends_send', [
            'enabled'    => $fsFlag($fs['enabled'] ?? null, $curFs['enabled']),
            'min_amount' => $minA,
            'max_amount' => $maxA,
        ]);
    }

    if (isset($payload['missions']) && is_array($payload['missions'])) {
        $clean = ['rewards' => []];
        foreach (getDailyMissionDefinitions()['rewards'] as $tier => $r) {
            $in = $payload['missions'][$tier] ?? ($payload['missions'][(string) $tier] ?? null);
            if (!is_array($in)) continue;
            $clean['rewards'][(string) $tier] = [
                'points'    => max(0, (int) ($in['points'] ?? $r['points'])),
                'exp'       => max(0, (int) ($in['exp'] ?? $r['exp'])),
                'easy_tickets' => max(0, min(50, (int) ($in['easy_tickets'] ?? ($r['easy_tickets'] ?? 0)))),
                'spins'     => 0,
                'waiz_cash' => max(0, round((float) ($in['waiz_cash'] ?? ($r['waiz_cash'] ?? 0)), 2)),
            ];
        }
        saveRewardSetting('missions', $clean);
    }

    if (isset($payload['getcode']) && is_array($payload['getcode'])) {
        $cur = [];
        try { $cur = getWaizCodeSettings(); } catch (Throwable $e) { $cur = []; }
        $g = $payload['getcode'];
        $curOv = function_exists('getRewardSetting') ? getRewardSetting('getcode') : null;
        $curOv = is_array($curOv) ? $curOv : [];
        $rewardPoints  = max(1, (int) ($g['reward_points'] ?? ($cur['reward_points'] ?? 20)));
        $codesPerToken = max(1, (int) ($g['codes_per_token'] ?? ($cur['codes_per_token'] ?? 3)));
        $rewardXp      = max(0, (int) ($g['reward_xp'] ?? ($curOv['reward_xp'] ?? 10)));
        $rewardWc      = max(0, round((float) ($g['reward_wc'] ?? ($curOv['reward_wc'] ?? 0)), 2));
        $rewardLimit   = max(1, min(1000, (int) ($g['reward_limit'] ?? ($curOv['reward_limit'] ?? 5))));
        // reward_* are read from this override by getWaizCodeSettings (mini app grant).
        saveRewardSetting('getcode', [
            'reward_points'   => $rewardPoints,
            'codes_per_token' => $codesPerToken,
            'reward_xp'       => $rewardXp,
            'reward_wc'       => $rewardWc,
            'reward_limit'    => $rewardLimit,
            // The new Learnify app's funnel (learnify/bootstrap.php nlCodeCfg):
            // ad pages before a code, the cooldown between claimed codes, and the
            'funnel_pages'     => max(1, min(6, (int) ($g['funnel_pages'] ?? ($curOv['funnel_pages'] ?? 2)))),
            'cooldown_seconds' => max(0, min(3600, (int) ($g['cooldown_seconds'] ?? ($curOv['cooldown_seconds'] ?? 60)))),
        ]);
        // daily_limit & countdown live in waiz_code_settings; mirror the two values too
        // so the legacy Get Code panel stays consistent.
        if (function_exists('saveWaizCodeSettings')) {
            saveWaizCodeSettings(
                (string) ($cur['button_shortener_link'] ?? ''),
                (string) ($cur['shortener_link'] ?? ''),
                $rewardPoints,
                $codesPerToken,
                $codesPerToken * $rewardLimit,   // daily codes = codes per reward × rewards per day
                max(5, (int) ($g['countdown_seconds'] ?? ($cur['countdown_seconds'] ?? 10))),
                (string) ($cur['cheat_warning'] ?? ''),
                ((int) ($cur['active'] ?? 1)) ? 1 : 0
            );
        }
    }

    if (isset($payload['take_quiz']) && is_array($payload['take_quiz'])) {
        // Take a Quiz — read by waizTakeQuizSettings() in learnify/functions.php.
        // These clamps MUST match that function's, or the dashboard would show a
        // value the app then clamps to something else.
        $tq = $payload['take_quiz'];
        $tqCur = getRewardSetting('take_quiz');
        $tqCur = is_array($tqCur) ? $tqCur : [];
        $tqPick = static function (string $k, int $d, int $min, int $max) use ($tq, $tqCur): int {
            $v = $tq[$k] ?? ($tqCur[$k] ?? $d);
            return max($min, min($max, is_numeric($v) ? (int) $v : $d));
        };
        $tqCash = $tq['bundle_waiz_cash'] ?? ($tqCur['bundle_waiz_cash'] ?? 0);
        $tqCash = is_numeric($tqCash) ? max(0.0, min(1000000.0, round((float) $tqCash, 2))) : 0.0;
        saveRewardSetting('take_quiz', [
            'questions'     => $tqPick('questions', 20, 1, 200),
            'time_limit'    => $tqPick('time_limit', 12, 5, 120),
            'cost'          => $tqPick('cost', 1, 0, 100),
            'meter_target'  => $tqPick('meter_target', 20, 1, 100),
            'bundle_points' => $tqPick('bundle_points', 50, 0, 1000000),
            'bundle_xp'     => $tqPick('bundle_xp', 5, 0, 100000),
            'bundle_waiz_cash' => $tqCash,
            'ad_every'      => $tqPick('ad_every', 12, 0, 100),
            // The bonus question — read by waizQuizBonusSettings() (same clamps).
            'bonus_enabled' => array_key_exists('bonus_enabled', $tq) ? (!empty($tq['bonus_enabled']) ? 1 : 0)
                                                                     : (int) ($tqCur['bonus_enabled'] ?? 1),
            'bonus_every'   => $tqPick('bonus_every', 60, 20, 3600),
            'bonus_points'  => $tqPick('bonus_points', 25, 1, 100000),
            'bonus_daily'   => $tqPick('bonus_daily', 20, 1, 1000),
        ]);
    }

    if (isset($payload['economy']) && is_array($payload['economy'])) {
        $e = $payload['economy'];
        $curEconomy = getRewardSetting('economy');
        $curEconomy = is_array($curEconomy) ? $curEconomy : [];
        $curCap = (isset($curEconomy['daily_earn_cap']) && is_numeric($curEconomy['daily_earn_cap']))
            ? (int) $curEconomy['daily_earn_cap'] : 20000;
        saveRewardSetting('economy', array_merge($curEconomy, [
            'min_redeem' => max(1, min(1000000, (int) ($e['min_redeem'] ?? getMinRedeemPoints()))),
            'intl_min_usd' => max(0.5, min(5000.0, round((float) ($e['intl_min_usd'] ?? getInternationalMinWithdrawalUsd()), 2))),
            // 0 is a legitimate value here — it disables the guard — so this
            // clamps from 0, not from 1.
            'daily_earn_cap' => max(0, min(1000000000, (int) ($e['daily_earn_cap'] ?? $curCap))),
        ]));
    }

    // Held points release (owner, 2026-11-30): what the daily mission and one completed ad / task release.
    if (isset($payload['points_hold']) && is_array($payload['points_hold'])) {
        $cur = getRewardSetting('points_hold');
        $cur = is_array($cur) ? $cur : [];
        $h = $payload['points_hold'];
        saveRewardSetting('points_hold', array_merge($cur, [
            'ad' => max(1, min(100000, (int) ($h['ad'] ?? ($cur['ad'] ?? 10)))),
            'mission' => max(1, min(100000, (int) ($h['mission'] ?? ($cur['mission'] ?? 100)))),
        ]));
    }

    // Invite milestones (owner, 2026-11-30): Waiz Cash for each number of qualified friends (thresholds are fixed).
    if (isset($payload['invite_milestones']) && is_array($payload['invite_milestones']) && function_exists('lwcInviteMilestones')) {
        $out = [];
        foreach (lwcInviteMilestones() as $threshold => $reward) {
            $v = $payload['invite_milestones'][$threshold] ?? ($payload['invite_milestones'][(string) $threshold] ?? $reward);
            $out[(string) $threshold] = max(0, min(1000000, (int) (is_array($v) ? ($v['wc'] ?? $reward) : $v)));
        }
        saveRewardSetting('invite_milestones', $out);
    }

    if (function_exists('logDashboardActivity')) {
        try { logDashboardActivity('reward_settings_saved', 'waiz_reward_settings', null, 'Updated reward economy settings.'); } catch (Throwable $e) {}
    }

    return ['success' => true, 'message' => 'Reward settings saved.', 'config' => getRewardConfigForAdmin()];
}

// ===== LEARNIFY PROGRESSION (RANKS) =====
// Cumulative-XP rank tiers. Replaces the old numeric level system; users.level
// stays as a derived value (rank index + 1) because invite bonuses, active-friend
// checks and VIP perks key off it.
function getRankTiers(): array {
    // 2026-09-04 rescale. The reachable ladder (Beginner → Cash Master) fell
    // from 1,040,000 to 246,000 Points, and Waiz Titan moved to 1,800,000 XP —
    // roughly a six-year climb — so its 1,000,000-Point trophy is an aspiration
    // rather than a payout line. Full reasoning is in the docblock on
    // learnify/functions.php::getRankTiers().
    //
    // ── HOW THE COPIES STAY IN SYNC ───────────────────────────────────────
    // This file and learnify/functions.php both define getRankTiers(), and they
    // can never be loaded together (PHP would fatal on the redeclaration) — the
    // app loads the Learnify copy, the dashboard loads this one. So the code
    // defaults below MUST be kept byte-identical to the Learnify copy by hand.
    //
    // What they DO share is the override row: both read
    // waiz_reward_settings.rank_tiers and apply it the same way, so the moment
    // an admin saves the ladder from the dashboard, that row becomes the single
    // source of truth for both sides and the hand-sync stops mattering.
    $defaults = [
        ['key' => 'beginner',       'name' => 'Beginner',       'xp' => 0,       'cash' => 0,    'points' => 0,       'desc' => 'Just started the Learnify journey.'],
        ['key' => 'earner',         'name' => 'Earner',         'xp' => 6000,    'cash' => 50,   'points' => 3000,    'desc' => 'Started earning consistently through missions and quizzes.'],
        ['key' => 'grinder',        'name' => 'Grinder',        'xp' => 20000,   'cash' => 100,  'points' => 6000,    'desc' => 'Completes tasks regularly and stays active daily.'],
        ['key' => 'hustler',        'name' => 'Hustler',        'xp' => 55000,   'cash' => 250,  'points' => 12000,   'desc' => 'Uses multiple earning opportunities to maximize rewards.'],
        ['key' => 'achiever',       'name' => 'Achiever',       'xp' => 130000,  'cash' => 300,  'points' => 25000,   'desc' => 'A dedicated member who consistently reaches earning milestones.'],
        ['key' => 'wealth_builder', 'name' => 'Wealth Builder', 'xp' => 320000,  'cash' => 500,  'points' => 50000,   'desc' => 'Builds long-term earnings through missions, referrals, quizzes, and daily activity.'],
        ['key' => 'cash_master',    'name' => 'Cash Master',    'xp' => 800000,  'cash' => 1000, 'points' => 150000,  'desc' => 'One of the most active and successful earners on Learnify.'],
        ['key' => 'waiz_titan',     'name' => 'Waiz Titan',     'xp' => 1800000, 'cash' => 2000, 'points' => 1000000, 'desc' => 'The highest status in the Learnify ecosystem. Reserved for elite members with exceptional dedication and earning performance.'],
    ];

    $stored = getRewardSetting('rank_tiers');
    if (!is_array($stored)) return $defaults;

    $out = [];
    $prevXp = -1;
    foreach ($defaults as $tier) {
        $row = is_array($stored[$tier['key']] ?? null) ? $stored[$tier['key']] : [];
        $xp     = isset($row['xp'])     && is_numeric($row['xp'])     ? max(0, (int) $row['xp'])     : $tier['xp'];
        $points = isset($row['points']) && is_numeric($row['points']) ? max(0, (int) $row['points']) : $tier['points'];
        $cash   = isset($row['cash'])   && is_numeric($row['cash'])   ? max(0, (float) $row['cash']) : $tier['cash'];
        // Thresholds must ascend, or getRankIndexForXp() awards the wrong rank.
        if ($xp <= $prevXp && $tier['key'] !== 'beginner') $xp = $prevXp + 1;
        $prevXp = $xp;
        $out[] = ['key' => $tier['key'], 'name' => $tier['name'], 'desc' => $tier['desc'],
                  'xp' => $xp, 'points' => $points, 'cash' => $cash];
    }
    return $out;
}

function getRankIndexForXp(int $xp): int {
    $index = 0;
    foreach (getRankTiers() as $i => $tier) {
        if ($xp >= $tier['xp']) {
            $index = $i;
        }
    }
    return $index;
}

function getRankTierByKey(string $key): ?array {
    foreach (getRankTiers() as $i => $tier) {
        if ($tier['key'] === $key) {
            return ['index' => $i] + $tier;
        }
    }
    return null;
}

function getUserLevelLabel(int $level): string {
    $tiers = getRankTiers();
    if ($level >= 100) {
        return $tiers[count($tiers) - 1]['name']; // legacy admin level
    }
    $index = max(0, min(count($tiers) - 1, $level - 1));
    return $tiers[$index]['name'];
}

// Badge customization presets. Effects unlock as the rank rises.
function getBadgeColorOptions(): array {
    return ['auto', 'gold', 'azure', 'emerald', 'violet', 'crimson', 'cyan', 'rose', 'obsidian'];
}

function getBadgeEffectOptions(): array {
    // effect key => minimum rank index required
    return ['auto' => 0, 'minimal' => 0, 'pulse' => 2, 'orbit' => 4, 'aurora' => 6];
}

// Keep users.level in sync with cumulative XP (level = rank index + 1).
// Rank rewards are claim-based (see claimRankReward); nothing is auto-paid here.
// Inviter level bonuses still fire when the derived level rises.
function updateUserLevel(int $userId): void {
    $db = getDB();
    $user = getUserById($userId);
    if (!$user || $user['is_admin']) return;

    $level = max(1, (int) ($user['level'] ?? 1));
    if ($level >= 100) return; // legacy special accounts

    $newLevel = getRankIndexForXp((int) ($user['xp'] ?? 0)) + 1;
    if ($newLevel === $level) return;

    $db->prepare("UPDATE users SET level = ? WHERE id = ?")->execute([$newLevel, $userId]);
    if ($newLevel > $level) {
        grantInviterLevelBonuses($userId, $level, $newLevel);
    }
}

// ===== WEEKLY TOP EARNERS =====
// Leaderboard week runs Monday 00:00 to Sunday 23:59 (Asia/Manila) and
// "clears" automatically: only earnings recorded since Monday are counted.
function getCurrentWeekWindow(?DateTimeImmutable $now = null): array {
    $timezone = new DateTimeZone('Asia/Manila');
    $now = $now ? $now->setTimezone($timezone) : new DateTimeImmutable('now', $timezone);
    $weekStart = $now->modify('monday this week')->setTime(0, 0, 0);

    return [
        'start' => $weekStart,
        'now' => $now,
        'end' => $weekStart->modify('+6 days')->setTime(23, 59, 59),
    ];
}



// This week's earnings per user: positive successful points entries plus
// Waiz Cash credits. Redeems/debits are negative or typed and never counted.
function getWeeklyTopEarners(int $limit = 10): array {
    $db = getDB();
    $limit = max(1, min(50, $limit));
    $weekWindow = getCurrentWeekWindow();
    $weekStart = $weekWindow['start']->format('Y-m-d H:i:s');
    $weekNow = $weekWindow['now']->format('Y-m-d H:i:s');
    $stmt = $db->prepare("
        SELECT u.username, u.avatar, u.level, u.badge_color, u.badge_effect,
               t.week_points, t.week_cash
        FROM (
            SELECT user_id, SUM(pts) AS week_points, SUM(cash) AS week_cash
            FROM (
                SELECT user_id, points AS pts, 0 AS cash
                FROM points_history
                WHERE created_at >= ? AND created_at <= ?
                  AND status = 'success' AND points > 0
                UNION ALL
                SELECT user_id, 0, amount
                FROM waiz_cash_transactions
                WHERE created_at >= ? AND created_at <= ?
                  AND type = 'credit' AND amount > 0
            ) e
            GROUP BY user_id
        ) t
        JOIN users u ON u.id = t.user_id
        WHERE COALESCE(u.status, 'active') != 'suspended'
          AND COALESCE(u.is_admin, 0) = 0
          AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
          AND (t.week_points > 0 OR t.week_cash > 0)
        ORDER BY t.week_points DESC, t.week_cash DESC, u.id ASC
        LIMIT {$limit}
    ");
    $stmt->execute([$weekStart, $weekNow, $weekStart, $weekNow]);

    $tierCount = count(getRankTiers());
    $earners = [];
    foreach (($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) as $row) {
        $earnerLevel = (int) ($row['level'] ?? 1);
        $earners[] = [
            'username' => (string) ($row['username'] ?? 'User'),
            'avatar' => (string) ($row['avatar'] ?? 'default'),
            'week_points' => (int) ($row['week_points'] ?? 0),
            'week_cash' => round((float) ($row['week_cash'] ?? 0), 2),
            'rank_index' => $earnerLevel >= 100 ? $tierCount - 1 : max(0, min($tierCount - 1, $earnerLevel - 1)),
            'rank_name' => getUserLevelLabel($earnerLevel),
            'badge_color' => (string) ($row['badge_color'] ?? 'auto'),
            'badge_effect' => (string) ($row['badge_effect'] ?? 'auto'),
        ];
    }
    return $earners;
}

function getUserRankClaims(int $userId): array {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT rank_key FROM user_rank_claims WHERE user_id = ?");
        $stmt->execute([$userId]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } catch (Throwable $e) {
        return [];
    }
}

// One-time rank reward claim. The (user_id, rank_key) primary key plus the
// INSERT IGNORE rowCount check make double/parallel claims impossible.
function claimRankReward(int $userId, string $rankKey): array {
    $tier = getRankTierByKey($rankKey);
    if (!$tier || ($tier['cash'] <= 0 && $tier['points'] <= 0)) {
        return ['success' => false, 'msg' => 'This rank has no claimable reward.'];
    }

    $user = getUserById($userId);
    if (!$user) {
        return ['success' => false, 'msg' => 'Account not found.'];
    }
    if ((int) ($user['xp'] ?? 0) < (int) $tier['xp']) {
        $needed = (int) $tier['xp'] - (int) ($user['xp'] ?? 0);
        return ['success' => false, 'msg' => "You need {$needed} more XP to reach {$tier['name']}."];
    }

    $db = getDB();
    $startedTx = false;
    try {
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        $ins = $db->prepare("INSERT IGNORE INTO user_rank_claims (user_id, rank_key, claimed_at) VALUES (?, ?, NOW())");
        $ins->execute([$userId, $tier['key']]);
        if ($ins->rowCount() < 1) {
            if ($startedTx && $db->inTransaction()) $db->rollBack();
            return ['success' => false, 'already_claimed' => true, 'msg' => "The {$tier['name']} reward was already claimed."];
        }

        $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ?, points = points + ? WHERE id = ?")
           ->execute([(float) $tier['cash'], (int) $tier['points'], $userId]);

        if ($tier['cash'] > 0) {
            insertWaizCashTransaction($db, $userId, (float) $tier['cash'], 'credit', "Rank Reward: {$tier['name']}");
        }
        if ($tier['points'] > 0) {
            insertPointsHistory($db, [
                'user_id' => $userId,
                'source' => "Rank Reward: {$tier['name']}",
                'points' => (int) $tier['points'],
                'status' => 'success',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        if ($startedTx && $db->inTransaction()) {
            $db->commit();
        }
        return [
            'success' => true,
            'msg' => "{$tier['name']} reward claimed!",
            'cash' => (float) $tier['cash'],
            'points' => (int) $tier['points'],
        ];
    } catch (Throwable $e) {
        if ($startedTx && $db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'msg' => 'Could not claim the rank reward right now. Please try again.'];
    }
}

// One-time migration from the old reset-per-level XP system to cumulative rank XP.
// Old rewards were auto-paid on reaching levels 2..6, so the matching rank tiers
// are pre-marked as claimed to prevent double payouts.
function migrateLegacyLevelsToRanks(PDO $pdo): void {
    try {
        $legacyClaimMap = [2 => 'earner', 3 => 'grinder', 4 => 'hustler', 5 => 'achiever', 6 => 'wealth_builder'];
        foreach ($legacyClaimMap as $lvl => $key) {
            $pdo->exec("
                INSERT IGNORE INTO user_rank_claims (user_id, rank_key, claimed_at)
                SELECT id, '{$key}', NOW() FROM users WHERE level >= {$lvl} AND level < 100
            ");
        }

        // Old xp was per-level progress; add the XP spent reaching the old level.
        $pdo->exec("
            UPDATE users SET xp = xp + (CASE level
                WHEN 2 THEN 300 WHEN 3 THEN 900 WHEN 4 THEN 2400
                WHEN 5 THEN 5400 WHEN 6 THEN 10400 ELSE 0 END)
            WHERE level BETWEEN 2 AND 6
        ");

        // Derive the new level (rank index + 1) from cumulative XP.
        $pdo->exec("
            UPDATE users SET level = (CASE
                WHEN xp >= 25000 THEN 8 WHEN xp >= 10000 THEN 7 WHEN xp >= 5000 THEN 6
                WHEN xp >= 3000 THEN 5 WHEN xp >= 1500 THEN 4 WHEN xp >= 600 THEN 3
                WHEN xp >= 300 THEN 2 ELSE 1 END)
            WHERE level < 100
        ");
    } catch (Throwable $e) {
        // Best effort; a failed migration leaves legacy levels readable.
    }
}

// ===== DAILY CHECK-IN =====

// Returns current check-in state for display: day (1-7), claimed_mask, can_claim, claimed_today.
function getDailyCheckinState(int $userId): array {
    $db = getDB();
    $stmt = $db->prepare("SELECT daily_checkin_claimed_mask, daily_checkin_last_claim_date FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['day' => 1, 'claimed_mask' => 0, 'can_claim' => false, 'claimed_today' => false];

    $today     = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $lastClaim = $row['daily_checkin_last_claim_date'];
    $mask      = (int) ($row['daily_checkin_claimed_mask'] ?? 0);

    // Count set bits (days already claimed in this cycle)
    $setBits = 0;
    for ($t = $mask; $t > 0; $t >>= 1) $setBits += ($t & 1);

    $claimedToday = ($lastClaim === $today);

    if ($claimedToday) {
        return ['day' => $setBits, 'claimed_mask' => $mask, 'can_claim' => false, 'claimed_today' => true];
    }

    // Streak broken or never started or full cycle completed?
    if ($lastClaim === null || $mask === 0 || $mask >= 127) {
        return ['day' => 1, 'claimed_mask' => 0, 'can_claim' => true, 'claimed_today' => false];
    }

    // Streak still alive (last claim was yesterday)?
    if ($lastClaim === $yesterday) {
        return ['day' => $setBits + 1, 'claimed_mask' => $mask, 'can_claim' => true, 'claimed_today' => false];
    }

    // Streak broken (> 1 day gap) — restart from day 1
    return ['day' => 1, 'claimed_mask' => 0, 'can_claim' => true, 'claimed_today' => false];
}

// Claim today's check-in, award points/exp/spins, advance level if threshold met.
function processDailyCheckin(int $userId): array {
    $state = getDailyCheckinState($userId);
    if ($state['claimed_today']) {
        return ['ok' => false, 'msg' => 'Already checked in today. Come back tomorrow!'];
    }
    if (!$state['can_claim']) {
        return ['ok' => false, 'msg' => 'Cannot check in right now.'];
    }

    $day     = max(1, min(7, (int) $state['day']));
    $rewards = getDailyCheckinRewards();
    $reward  = $rewards[$day] ?? $rewards[1];
    $today   = date('Y-m-d');

    // Set bit for this day; if day 7 completed reset cycle mask
    $newMask = ($day >= 7) ? 0 : ($state['claimed_mask'] | (1 << ($day - 1)));

    $db = getDB();
    $db->beginTransaction();
    try {
        $db->prepare("UPDATE users SET daily_checkin_claimed_mask = ?, daily_checkin_last_claim_date = ? WHERE id = ?")
           ->execute([$newMask, $today, $userId]);
        $credit = waizCreditUserReward($userId, [
            'points' => (int) $reward['points'],
            'xp' => (int) $reward['exp'],
            'spins' => (int) $reward['spins'],
        ], "Daily Check-in Day {$day}", ['notify' => true]);
        if (empty($credit['ok'])) {
            throw new RuntimeException((string) ($credit['msg'] ?? 'Daily check-in reward credit failed.'));
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('processDailyCheckin error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim check-in reward. Please try again.'];
    }
    addDailyMissionProgress($userId, 'checkin', 1);
    if ((int) ($reward['exp'] ?? 0) > 0) {
        addDailyMissionProgress($userId, 'exp', (int) $reward['exp']);
    }

    $updatedUser = getUserById($userId);
    $spinLabel   = $reward['spins'] > 0 ? ", +{$reward['spins']} spin" . ($reward['spins'] > 1 ? 's' : '') : '';
    return [
        'ok'     => true,
        'day'    => $day,
        'reward' => $reward,
        'msg'    => "Day {$day} claimed! +{$reward['points']} points, +{$reward['exp']} exp{$spinLabel}",
        'user'   => safeUser($updatedUser),
    ];
}

// Human label for a mission reward tier, regenerated after admin edits so the
// displayed text always matches the configured numbers.
function waizMissionRewardLabel(array $r): string {
    $parts = [];
    $p = (int) ($r['points'] ?? 0);
    $x = (int) ($r['exp'] ?? 0);
    $s = (int) ($r['spins'] ?? 0);
    $c = (float) ($r['waiz_cash'] ?? 0);
    $t = (int) ($r['easy_tickets'] ?? 0);
    if ($p > 0) $parts[] = $p . ' points';
    if ($x > 0) $parts[] = $x . ' exp';
    if ($s > 0) $parts[] = $s . ' spin' . ($s > 1 ? 's' : '');
    if ($c > 0) $parts[] = rtrim(rtrim(number_format($c, 2, '.', ''), '0'), '.') . ' Waiz Cash';
    if ($t > 0) $parts[] = $t . ' easy ticket' . ($t > 1 ? 's' : '');
    return $parts ? implode(' + ', $parts) : 'No reward';
}

function getDailyMissionDefinitions(): array {
    $defs = [
        'activities' => [
            'checkin' => ['label' => 'Daily check-in', 'target' => 1, 'stars' => 15],
            'exp' => ['label' => 'Earn 100 progress exp', 'target' => 100, 'stars' => 25],
            'quiz' => ['label' => '30 correct questions', 'target' => 30, 'stars' => 30],
            'code' => ['label' => 'Get code 3 times', 'target' => 3, 'stars' => 40],
        ],
        'rewards' => [
            1 => ['percent' => 10, 'points' => 4, 'exp' => 0, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 0, 'label' => '4 points'],
            2 => ['percent' => 25, 'points' => 8, 'exp' => 0, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 0, 'label' => '8 points'],
            3 => ['percent' => 50, 'points' => 0, 'exp' => 20, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 0, 'label' => '20 exp'],
            4 => ['percent' => 75, 'points' => 4, 'exp' => 10, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 0, 'label' => '4 points + 10 exp'],
        5 => ['percent' => 100, 'points' => 50, 'exp' => 0, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 1, 'label' => '50 points + 1 easy ticket'],
        ],
        'max_stars' => 100,
        'total_stars' => 110,
    ];

    // Admin overrides only payout values. Percent thresholds and activity targets
    // stay structural.
    // Safe default rewards, applied once on upload (owner, 2026-11-24): shared/reward-defaults.php.
    require_once __DIR__ . '/shared/reward-defaults.php';
    waizRewardDefaultsLearnify();
    $ov = getRewardSetting('missions');
    if (is_array($ov) && isset($ov['rewards']) && is_array($ov['rewards'])) {
        foreach ($defs['rewards'] as $tier => &$r) {
            $o = $ov['rewards'][$tier] ?? ($ov['rewards'][(string) $tier] ?? null);
            if (!is_array($o)) continue;
            foreach (['points', 'exp', 'easy_tickets'] as $f) {
                if (isset($o[$f]) && is_numeric($o[$f])) $r[$f] = max(0, (int) $o[$f]);
            }
            if (isset($o['waiz_cash']) && is_numeric($o['waiz_cash'])) {
                $r['waiz_cash'] = max(0, round((float) $o['waiz_cash'], 2));
            }
            $r['spins'] = 0;
            $r['label'] = waizMissionRewardLabel($r);
        }
        unset($r);
    }
    return $defs;
}


function ensureDailyMissionRow(PDO $db, int $userId, ?string $date = null): array {
    $date = $date ?: date('Y-m-d');
    $db->prepare("
        INSERT INTO user_daily_missions (user_id, mission_date)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE updated_at = updated_at
    ")->execute([$userId, $date]);
    $stmt = $db->prepare("SELECT * FROM user_daily_missions WHERE user_id = ? AND mission_date = ? LIMIT 1");
    $stmt->execute([$userId, $date]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

function recalcDailyMissionStars(array $row): int {
    $defs = getDailyMissionDefinitions()['activities'];
    $stars = 0;
    if (!empty($row['checkin_done'])) $stars += (int) $defs['checkin']['stars'];
    if ((int) ($row['exp_progress'] ?? 0) >= (int) $defs['exp']['target']) $stars += (int) $defs['exp']['stars'];
    if ((int) ($row['correct_answers'] ?? 0) >= (int) $defs['quiz']['target']) $stars += (int) $defs['quiz']['stars'];
    if ((int) ($row['waiz_codes'] ?? 0) >= (int) $defs['code']['target']) $stars += (int) $defs['code']['stars'];
    return $stars;
}

function syncDailyMissionStars(PDO $db, int $userId, ?string $date = null): array {
    $date = $date ?: date('Y-m-d');
    $row = ensureDailyMissionRow($db, $userId, $date);
    $stars = recalcDailyMissionStars($row);
    if ((int) ($row['stars'] ?? -1) !== $stars) {
        $db->prepare("UPDATE user_daily_missions SET stars = ?, updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
            ->execute([$stars, $userId, $date]);
        $row['stars'] = $stars;
    }
    return $row;
}

function addDailyMissionProgress(int $userId, string $type, int $amount = 1): void {
    if ($userId <= 0 || $amount <= 0) return;
    $db = getDB();
    $today = date('Y-m-d');
    ensureDailyMissionRow($db, $userId, $today);
    if ($type === 'checkin') {
        $db->prepare("UPDATE user_daily_missions SET checkin_done = 1, updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
            ->execute([$userId, $today]);
    } elseif ($type === 'exp') {
        $db->prepare("UPDATE user_daily_missions SET exp_progress = LEAST(100, exp_progress + ?), updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
            ->execute([$amount, $userId, $today]);
    } elseif ($type === 'quiz_correct') {
        $db->prepare("UPDATE user_daily_missions SET correct_answers = LEAST(30, correct_answers + ?), updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
            ->execute([$amount, $userId, $today]);
    } elseif ($type === 'waiz_code') {
        $db->prepare("UPDATE user_daily_missions SET waiz_codes = LEAST(3, waiz_codes + ?), updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
            ->execute([$amount, $userId, $today]);
    }
    syncDailyMissionStars($db, $userId, $today);
}

function getDailyMissionState(int $userId): array {
    $db = getDB();
    $today = date('Y-m-d');
    $row = syncDailyMissionStars($db, $userId, $today);
    $defs = getDailyMissionDefinitions();
    $stars = (int) ($row['stars'] ?? 0);
    $percent = min(100, (int) floor(($stars / max(1, (int) $defs['max_stars'])) * 100));
    $claimedMask = (int) ($row['claimed_mask'] ?? 0);
    $activities = [
        'checkin' => ['label' => $defs['activities']['checkin']['label'], 'value' => !empty($row['checkin_done']) ? 1 : 0, 'target' => 1, 'stars' => 15],
        'exp' => ['label' => $defs['activities']['exp']['label'], 'value' => min(100, (int) ($row['exp_progress'] ?? 0)), 'target' => 100, 'stars' => 25],
        'quiz' => ['label' => $defs['activities']['quiz']['label'], 'value' => min(30, (int) ($row['correct_answers'] ?? 0)), 'target' => 30, 'stars' => 30],
        'code' => ['label' => $defs['activities']['code']['label'], 'value' => min(3, (int) ($row['waiz_codes'] ?? 0)), 'target' => 3, 'stars' => 40],
    ];
    $rewards = [];
    foreach ($defs['rewards'] as $idx => $reward) {
        $bit = 1 << ($idx - 1);
        $rewards[] = array_merge($reward, [
            'index' => $idx,
            'claimed' => (bool) ($claimedMask & $bit),
            'available' => $percent >= (int) $reward['percent'] && !($claimedMask & $bit),
        ]);
    }
    return [
        'ok' => true,
        'date' => $today,
        'stars' => $stars,
        'max_stars' => (int) $defs['max_stars'],
        'total_stars' => (int) ($defs['total_stars'] ?? 110),
        'percent' => $percent,
        'activities' => $activities,
        'rewards' => $rewards,
    ];
}

function claimDailyMissionReward(int $userId, int $rewardIndex): array {
    $defs = getDailyMissionDefinitions();
    if (!isset($defs['rewards'][$rewardIndex])) {
        return ['ok' => false, 'msg' => 'Invalid Daily Mission reward.'];
    }
    $db = getDB();
    $today = date('Y-m-d');
    $db->beginTransaction();
    try {
        $row = syncDailyMissionStars($db, $userId, $today);
        $stars = (int) ($row['stars'] ?? 0);
        $percent = min(100, (int) floor(($stars / max(1, (int) $defs['max_stars'])) * 100));
        $reward = $defs['rewards'][$rewardIndex];
        $bit = 1 << ($rewardIndex - 1);
        $claimedMask = (int) ($row['claimed_mask'] ?? 0);
        if ($claimedMask & $bit) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Reward already claimed.'];
        }
        if ($percent < (int) $reward['percent']) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Daily Mission progress is not enough yet.'];
        }
        $points = (int) $reward['points'];
        $exp = (int) $reward['exp'];
        $spins = (int) $reward['spins'];
        $cash = (float) ($reward['waiz_cash'] ?? 0);
        $xpAward = function_exists('waizXpGain') ? waizXpGain($exp) : max(0, $exp);
        $credit = waizCreditUserReward($userId, [
            'points' => $points,
            'xp' => $xpAward,
            'spins' => $spins,
            'waiz_cash' => $cash,
        ], "Daily Mission reward {$rewardIndex} ({$reward['percent']}%)", ['notify' => true]);
        if (empty($credit['ok'])) {
            throw new RuntimeException((string) ($credit['msg'] ?? 'Daily Mission reward credit failed.'));
        }
        $db->prepare("UPDATE user_daily_missions SET claimed_mask = claimed_mask | ?, updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
            ->execute([$bit, $userId, $today]);
        $db->commit();
        $state = getDailyMissionState($userId);
        $state['msg'] = 'Daily Mission reward claimed: ' . $reward['label'];
        $state['reward'] = $reward;
        $state['user'] = safeUser(getUserById($userId));
        return $state;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('claimDailyMissionReward error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Failed to claim Daily Mission reward.'];
    }
}

// ===== BRAINPASS (quiz energy) =====
// Max 25, +1 every 1 hour. Recharge is computed from a stored timestamp so it
// keeps filling even while the user is offline (no cron needed). Quizzes spend it.
const BRAINPASS_MAX = 25;
const BRAINPASS_RECHARGE_SECONDS = 3600; // 1 hour per +1

// Admin-configurable BrainPass economy. Each falls back to the const above and is
// clamped to a safe range, so a bad/blank override can never break the energy math.
function brainpassMax(): int {
    $cfg = getRewardSetting('brainpass');
    $v = (is_array($cfg) && isset($cfg['max']) && is_numeric($cfg['max'])) ? (int) $cfg['max'] : BRAINPASS_MAX;
    return max(1, min(999, $v));
}
function brainpassRechargeSeconds(): int {
    $cfg = getRewardSetting('brainpass');
    $v = (is_array($cfg) && isset($cfg['recharge_seconds']) && is_numeric($cfg['recharge_seconds'])) ? (int) $cfg['recharge_seconds'] : BRAINPASS_RECHARGE_SECONDS;
    return max(10, min(86400, $v));
}
function brainpassFunnelSteps(): int {
    $cfg = getRewardSetting('brainpass');
    $v = (is_array($cfg) && isset($cfg['funnel_steps']) && is_numeric($cfg['funnel_steps'])) ? (int) $cfg['funnel_steps'] : BRAINPASS_FUNNEL_STEPS;
    return max(2, min(6, $v)); // only 6 step templates exist; keep at least quiz + claim
}
function brainpassDailyLimit(): int {
    $cfg = getRewardSetting('brainpass');
    $v = (is_array($cfg) && isset($cfg['daily_limit']) && is_numeric($cfg['daily_limit'])) ? (int) $cfg['daily_limit'] : BRAINPASS_FUNNEL_DAILY_LIMIT;
    return max(1, min(999, $v));
}
// BrainPass granted per completed Get BrainPass funnel — keep in sync with the
// app copy in app/functions.php (the funnel itself runs in the app tree).
function brainpassClaimAmount(): int {
    $cfg = getRewardSetting('brainpass');
    $v = (is_array($cfg) && isset($cfg['claim_amount']) && is_numeric($cfg['claim_amount'])) ? (int) $cfg['claim_amount'] : 1;
    return max(1, min(100, $v));
}

// Admin-tunable Season Task economy — dashboard copy of the app accessor in
// app/functions.php (the weekly task engine runs in the app tree).
function waizSeasonTaskSettings(): array {
    // Owner, 2026-11-20: the weekly counts rise once, from Monday 2026-11-23 (shared/weekly-counts.php).
    require_once __DIR__ . '/shared/weekly-counts.php';
    waizWeeklyCountsLearnify();
    require_once __DIR__ . '/shared/reward-defaults.php';
    waizRewardDefaultsLearnify();
    $cfg = getRewardSetting('season_task');
    $num = static function (string $key, $default, $min, $max) use ($cfg) {
        $v = (is_array($cfg) && isset($cfg[$key]) && is_numeric($cfg[$key])) ? (float) $cfg[$key] : (float) $default;
        return max((float) $min, min((float) $max, $v));
    };
    return [
        'reward_wc'      => round($num('reward_wc', 100, 0, 1000000), 2),
        'correct_target' => (int) $num('correct_target', 50, 1, 100000),
        'points_target'  => (int) $num('points_target', 5000, 1, 100000000),
        'correct_days'   => (int) $num('correct_days', 5, 1, 7),
        'mission_days'   => (int) $num('mission_days', 5, 1, 7),
    ];
}

// Admin-tunable home-object (3D orb) reward economy — dashboard copy of the app
// accessor in app/functions.php (the orb reward itself runs in the app tree).
function waizHeroDragSettings(): array {
    $cfg = getRewardSetting('hero_drag');
    $num = static function (string $key, int $default, int $min, int $max) use ($cfg): int {
        $v = (is_array($cfg) && isset($cfg[$key]) && is_numeric($cfg[$key])) ? (int) $cfg[$key] : $default;
        return max($min, min($max, $v));
    };
    return [
        'points'    => $num('points', 1, 1, 100000),
        'cooldown'  => $num('cooldown', 120, 10, 86400),
        'daily_cap' => $num('daily_cap', 10, 1, 1000),
    ];
}

function ensureBrainPassColumns(PDO $db): void {
    ensureColumns($db, 'users', [
        'brainpass' => "ALTER TABLE users ADD COLUMN brainpass INT(11) NOT NULL DEFAULT 25",
        'brainpass_recharged_at' => "ALTER TABLE users ADD COLUMN brainpass_recharged_at DATETIME DEFAULT NULL",
        'bp_claim_date' => "ALTER TABLE users ADD COLUMN bp_claim_date DATE DEFAULT NULL",
        'bp_claim_count' => "ALTER TABLE users ADD COLUMN bp_claim_count INT(11) NOT NULL DEFAULT 0",
    ]);
}

// Self-healing read: applies any owed offline recharge, persists it, and returns the
// live balance + seconds until the next +1. Safe to call on every page/quiz load.
function getBrainPassState(int $userId): array {
    $db = getDB();
    ensureBrainPassColumns($db);
    $stmt = $db->prepare("SELECT brainpass, brainpass_recharged_at FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false, 'brainpass' => 0, 'max' => brainpassMax(), 'next_recharge_in' => 0];

    $max = brainpassMax();
    $bp = max(0, (int) $row['brainpass']);
    $now = time();

    if ($bp >= $max) {
        if ($bp !== $max) {
            $db->prepare("UPDATE users SET brainpass = ? WHERE id = ?")->execute([$max, $userId]);
        }
        // Anchor is reset by spendBrainPass when the bar leaves full, so no write needed here.
        return ['ok' => true, 'brainpass' => $max, 'max' => $max, 'next_recharge_in' => 0];
    }

    $rawAnchor = !empty($row['brainpass_recharged_at']) ? strtotime((string) $row['brainpass_recharged_at']) : 0;
    $anchor = $rawAnchor > 0 ? $rawAnchor : $now;
    $gained = intdiv(max(0, $now - $anchor), brainpassRechargeSeconds());
    if ($gained > 0) {
        $bp = min($max, $bp + $gained);
        $anchor = ($bp >= $max) ? $now : $anchor + $gained * brainpassRechargeSeconds();
    }
    if ($gained > 0 || $rawAnchor <= 0) {
        $db->prepare("UPDATE users SET brainpass = ?, brainpass_recharged_at = ? WHERE id = ?")
           ->execute([$bp, date('Y-m-d H:i:s', $anchor), $userId]);
    }
    $nextIn = $bp >= $max ? 0 : brainpassRechargeSeconds() - (($now - $anchor) % brainpassRechargeSeconds());
    return ['ok' => true, 'brainpass' => $bp, 'max' => $max, 'next_recharge_in' => $nextIn];
}

// Spend BrainPass atomically (starting a quiz). Applies pending recharge first,
// preserves partial recharge progress, and starts the timer when leaving a full bar.
function spendBrainPass(int $userId, int $cost): array {
    $cost = max(0, $cost);
    $db = getDB();
    ensureBrainPassColumns($db);
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT brainpass, brainpass_recharged_at FROM users WHERE id = ? FOR UPDATE");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { $db->rollBack(); return ['ok' => false, 'msg' => 'User not found.']; }

        $max = brainpassMax();
        $bp = max(0, (int) $row['brainpass']);
        $now = time();
        $rawAnchor = !empty($row['brainpass_recharged_at']) ? strtotime((string) $row['brainpass_recharged_at']) : 0;
        $anchor = $rawAnchor > 0 ? $rawAnchor : $now;
        if ($bp < $max) {
            $gained = intdiv(max(0, $now - $anchor), brainpassRechargeSeconds());
            if ($gained > 0) {
                $bp = min($max, $bp + $gained);
                $anchor = ($bp >= $max) ? $now : $anchor + $gained * brainpassRechargeSeconds();
            }
        }
        $wasFull = $bp >= $max;
        if ($bp < $cost) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Not enough BrainPass. Wait for recharge or tap Get BrainPass.', 'brainpass' => $bp, 'max' => $max];
        }
        $bp -= $cost;
        if ($wasFull) $anchor = $now; // leaving a full bar starts a fresh 30-min timer
        $db->prepare("UPDATE users SET brainpass = ?, brainpass_recharged_at = ? WHERE id = ?")
           ->execute([$bp, date('Y-m-d H:i:s', $anchor), $userId]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('spendBrainPass error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not spend BrainPass. Please try again.'];
    }
    return ['ok' => true, 'brainpass' => $bp, 'max' => brainpassMax()];
}

// Grant BrainPass (Get BrainPass reward), never exceeding the max.
function addBrainPass(int $userId, int $n = 1): array {
    $n = max(0, $n);
    $db = getDB();
    ensureBrainPassColumns($db);
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT brainpass, brainpass_recharged_at FROM users WHERE id = ? FOR UPDATE");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { $db->rollBack(); return ['ok' => false, 'msg' => 'User not found.']; }
        $max = brainpassMax();
        $before = max(0, (int) $row['brainpass']);
        $anchor = !empty($row['brainpass_recharged_at']) ? (string) $row['brainpass_recharged_at'] : date('Y-m-d H:i:s');
        $bp = min($max, $before + $n);
        $db->prepare("UPDATE users SET brainpass = ?, brainpass_recharged_at = ? WHERE id = ?")
           ->execute([$bp, $anchor, $userId]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('addBrainPass error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not add BrainPass.'];
    }
    return ['ok' => true, 'brainpass' => $bp, 'max' => brainpassMax(), 'granted' => $bp - $before];
}

// ===== GET BRAINPASS FUNNEL =====
// A short multi-step funnel (mirrors the Get Code flow) that grants +1 BrainPass on
// completion. Server-side step gating lives in the PHP session so steps can't be
// skipped by editing the URL. Steps: 1 quiz warm-up, 2 Brain Warm-up, 3 quick verify,
// 4 cooldown, 5 focus boost, 6 claim.
const BRAINPASS_FUNNEL_STEPS = 6;
const BRAINPASS_FUNNEL_COOLDOWN = 8; // seconds to wait on the cooldown step
const BRAINPASS_FUNNEL_DAILY_LIMIT = 30; // max Get BrainPass completions per user per day

function bpFlowGetState(): array {
    $state = $_SESSION['bp_flow'] ?? null;
    if (!is_array($state)) {
        $state = ['unlocked' => 1, 'unlocked_at' => [1 => time()], 'quiz_passed' => false, 'quiz_item' => null, 'claimed' => false];
        $_SESSION['bp_flow'] = $state;
    }
    return $state;
}
function bpFlowSave(array $state): void { $_SESSION['bp_flow'] = $state; }
function bpFlowReset(): void { unset($_SESSION['bp_flow']); }
function bpFlowUnlockedStep(): int {
    $s = bpFlowGetState();
    return max(1, min(brainpassFunnelSteps(), (int) ($s['unlocked'] ?? 1)));
}
function bpFlowCurrentQuestion(): array {
    $s = bpFlowGetState();
    if (!is_array($s['quiz_item'] ?? null) || trim((string) ($s['quiz_item']['question'] ?? '')) === '') {
        $s['quiz_item'] = waizQuizPickRandom();
        bpFlowSave($s);
    }
    return $s['quiz_item'];
}
function bpFlowNewQuestion(): array {
    $s = bpFlowGetState();
    $curId = is_array($s['quiz_item'] ?? null) ? (int) ($s['quiz_item']['id'] ?? -1) : null;
    $s['quiz_item'] = waizQuizPickRandom($curId);
    bpFlowSave($s);
    return $s['quiz_item'];
}
function bpFlowSubmitAnswer(string $given): bool {
    $item = bpFlowCurrentQuestion();
    $ok = waizQuizIsCorrect($item, $given);
    if ($ok) {
        $s = bpFlowGetState();
        $s['quiz_passed'] = true;
        bpFlowSave($s);
    }
    return $ok;
}
function bpFlowAdvance(int $from): array {
    $s = bpFlowGetState();
    $unlocked = (int) ($s['unlocked'] ?? 1);
    if ($from < 1 || $from >= brainpassFunnelSteps()) return ['ok' => false, 'msg' => 'Invalid step.'];
    if ($from > $unlocked) return ['ok' => false, 'msg' => 'Finish the current step first.'];
    if ($from === 1 && empty($s['quiz_passed'])) return ['ok' => false, 'msg' => 'Answer the question correctly to continue.'];
    if ($from === 4) {
        $since = time() - (int) ($s['unlocked_at'][4] ?? time());
        if ($since < BRAINPASS_FUNNEL_COOLDOWN) return ['ok' => false, 'msg' => 'Please wait a moment.', 'wait' => BRAINPASS_FUNNEL_COOLDOWN - $since];
    }
    $next = min(brainpassFunnelSteps(), $from + 1);
    if ($next > $unlocked) {
        $s['unlocked'] = $next;
        $s['unlocked_at'][$next] = time();
        bpFlowSave($s);
    }
    return ['ok' => true, 'next' => $next];
}
function bpFlowClaim(int $userId): array {
    $s = bpFlowGetState();
    if ((int) ($s['unlocked'] ?? 1) < brainpassFunnelSteps()) return ['ok' => false, 'msg' => 'Complete all steps first.'];
    if (!empty($s['claimed'])) return ['ok' => false, 'msg' => 'Already claimed. Start a new round.'];

    // Per-user daily limit (30 completions/day) + grant +1 (capped at max), atomic.
    $db = getDB();
    ensureBrainPassColumns($db);
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT brainpass, bp_claim_date, bp_claim_count FROM users WHERE id = ? FOR UPDATE");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) { $db->rollBack(); return ['ok' => false, 'msg' => 'User not found.']; }

        $today = date('Y-m-d');
        $count = ((string) ($row['bp_claim_date'] ?? '') === $today) ? (int) $row['bp_claim_count'] : 0;
        $dailyLimit = brainpassDailyLimit();
        if ($count >= $dailyLimit) {
            $db->rollBack();
            return ['ok' => false, 'limit' => true,
                'msg' => "You've reached today's Get BrainPass limit (" . $dailyLimit . "). Please come back tomorrow."];
        }

        $before = max(0, (int) $row['brainpass']);
        $bp = min(brainpassMax(), $before + 1);
        $newCount = $count + 1;
        $db->prepare("UPDATE users SET brainpass = ?, bp_claim_date = ?, bp_claim_count = ? WHERE id = ?")
           ->execute([$bp, $today, $newCount, $userId]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('bpFlowClaim error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim. Please try again.'];
    }

    bpFlowReset(); // fresh funnel next visit
    return [
        'ok' => true,
        'brainpass' => $bp,
        'max' => brainpassMax(),
        'granted' => $bp - $before,
        'daily_remaining' => max(0, brainpassDailyLimit() - $newCount),
    ];
}

// One curated "Brain Warm-up" tip shown as an extra funnel step (also used by Get Code).
function brainWarmupTip(): array {
    $tips = [
        ['t' => 'Memory Trick', 'b' => 'Teaching what you just learned to someone else locks it into long-term memory faster than re-reading it.'],
        ['t' => 'Focus Boost', 'b' => 'A 90-second break between hard questions resets your attention and improves accuracy on the next one.'],
        ['t' => 'Smart Guessing', 'b' => 'On multiple choice, eliminate the two clearly-wrong options first — your odds jump from 25% to 50%.'],
        ['t' => 'Brain Fuel', 'b' => 'Even mild dehydration slows reaction time. A glass of water before a quiz genuinely sharpens recall.'],
        ['t' => 'Streak Power', 'b' => 'Answering a few easy questions first builds momentum and confidence for the harder ones ahead.'],
        ['t' => 'Spaced Reps', 'b' => 'Reviewing a fact today, tomorrow, then in 3 days beats cramming it ten times in one sitting.'],
    ];
    return $tips[array_rand($tips)];
}

// ===== QUIZ =====

// Quiz levels. Points are always 2 per correct answer. Each level costs BrainPass to
// start, and pays Waiz Cash scaled by the share of correct answers at the end (no spins).
// Abandoning mid-quiz forfeits everything.
// One-time ×10 rescale of a STORED dashboard 'quiz' override — same migration
// as the app copy in app/functions.php (whichever tree runs first applies it).
function waizQuizPayoutRescaleV1(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (getRewardSetting('quiz_payout_x10_v1') !== null) return;
        $db = getDB();
        if ($db->inTransaction()) { $done = false; return; } // retry on a later request
        $ov = getRewardSetting('quiz');
        if (is_array($ov) && $ov !== []) {
            $allSmall = true;
            foreach ($ov as $card) {
                if (is_array($card) && isset($card['per_correct']) && (int) $card['per_correct'] > 6) { $allSmall = false; break; }
            }
            if ($allSmall) {
                foreach ($ov as $key => $card) {
                    if (!is_array($card)) continue;
                    if (isset($card['per_correct'])) {
                        $ov[$key]['per_correct'] = max(1, (int) $card['per_correct']) * 10;
                    }
                }
                saveRewardSetting('quiz', $ov);
            }
        }
        saveRewardSetting('quiz_payout_x10_v1', ['done' => 1, 'at' => date('Y-m-d H:i:s')]);
    } catch (Throwable $e) { /* best-effort; defaults still apply when no override */ }
}

function getQuizDifficulties(): array {
    // `bank` selects which question pool a level draws from. The Hard Quiz draws
    // ONLY from the 'hard' bank (hardquiz.json); the rest share the 'general' pool.
    // `time_limit` is the per-question countdown in seconds (admin-editable).
    // per_correct base 10 (2026-07-11 rescale) — keep in sync with the app copy
    // in app/functions.php; see the note there about the 1000 pts = ₱1 economy.
    $defaults = [
        'quick5'       => ['key' => 'quick5',       'label' => 'Quick 5',       'tier' => 'QUICK',      'color' => '#22C55E', 'questions' => 5,   'per_correct' => 5, 'cost' => 1,  'max_points' => 25,   'exp' => 5,  'spins' => 0, 'waiz_cash' => 0, 'bank' => 'general', 'time_limit' => 15],
        'starter10'    => ['key' => 'starter10',    'label' => 'Starter 10',    'tier' => 'STARTER',    'color' => '#3B82F6', 'questions' => 10,  'per_correct' => 5, 'cost' => 2,  'max_points' => 50,  'exp' => 10, 'spins' => 0, 'waiz_cash' => 0, 'bank' => 'general', 'time_limit' => 15],
        'challenger30' => ['key' => 'challenger30', 'label' => 'Challenger 30', 'tier' => 'CHALLENGER', 'color' => '#F59E0B', 'questions' => 30,  'per_correct' => 5, 'cost' => 5,  'max_points' => 150,  'exp' => 30, 'spins' => 0, 'waiz_cash' => 0, 'bank' => 'challenger', 'time_limit' => 15],
        // Repurposed as the dedicated Hard Quiz. Key kept as 'marathon200' so saved
        // overrides and any in-flight sessions keep working; only the label/tier change.
        'marathon200'  => ['key' => 'marathon200',  'label' => 'Hard Quiz',     'tier' => 'HARD',       'color' => '#EF4444', 'questions' => 200, 'per_correct' => 5, 'cost' => 10, 'max_points' => 1000, 'exp' => 100, 'spins' => 0, 'waiz_cash' => 0, 'bank' => 'hard',    'time_limit' => 15],
    ];

    foreach ($defaults as &$defaultCard) {
        $defaultCard['per_correct'] = 1;
        $defaultCard['max_points'] = (int) $defaultCard['questions'];
    }
    unset($defaultCard);

    if (function_exists('waizQuizPayoutRescaleV1')) waizQuizPayoutRescaleV1();
    // One-time repair for the dashboard field mismatch that displayed 50 as a
    // per-correct value while actually editing a non-persisted meter field.
    if (getRewardSetting('quiz_meter_per_correct_v1') === null) {
        $repair = getRewardSetting('quiz');
        if (is_array($repair)) {
            foreach ($repair as &$savedCard) {
                if (is_array($savedCard) && (int) ($savedCard['per_correct'] ?? 0) === 50) {
                    $savedCard['per_correct'] = 5;
                }
                if (is_array($savedCard)) unset($savedCard['bundle_points']);
            }
            unset($savedCard);
            saveRewardSetting('quiz', $repair);
        }
        saveRewardSetting('quiz_meter_per_correct_v1', ['done' => 1, 'at' => date('Y-m-d H:i:s')]);
    }
    if (getRewardSetting('quiz_base_one_v1') === null) {
        $repair = getRewardSetting('quiz');
        if (is_array($repair)) {
            foreach ($repair as &$savedCard) if (is_array($savedCard) && (int)($savedCard['per_correct'] ?? 0) === 5) $savedCard['per_correct'] = 1;
            unset($savedCard);
            saveRewardSetting('quiz', $repair);
        }
        saveRewardSetting('quiz_base_one_v1', ['done'=>1,'at'=>date('Y-m-d H:i:s')]);
    }
    $overrides = getRewardSetting('quiz');
    if (!is_array($overrides)) return $defaults;

    // Only known numeric fields may be overridden; identity/label/color/bank stay from code.
    $editable = ['per_correct', 'cost', 'exp', 'waiz_cash', 'questions', 'time_limit'];
    foreach ($defaults as $key => &$card) {
        $ov = $overrides[$key] ?? null;
        if (!is_array($ov)) continue;
        foreach ($editable as $f) {
            if (isset($ov[$f]) && is_numeric($ov[$f])) {
                $card[$f] = max(0, (int) $ov[$f]);
            }
        }
        // Points come purely from correct answers, so keep max_points consistent.
        $card['max_points'] = (int) $card['questions'] * (int) $card['per_correct'];
        // Clamp the countdown to a sane, playable window regardless of stored value.
        $card['time_limit'] = max(5, min(120, (int) ($card['time_limit'] ?? 15)));
        $card['questions'] = max(1, (int) $card['questions']);
    }
    unset($card);
    return $defaults;
}

// Dedicated quiz banks live in the SAME quiz_questions table but each owns a
// reserved 1,000,000-id window, so JSON-seeded and admin-added ids never collide
// across banks. 'general' uses the low range (ids 1..~1000, shared by the other
// quiz levels, Get Code and Get BrainPass); 'hard' and 'challenger' are their own
// dedicated pools. A JSON id N maps to BASE + N within its bank's window.
const QUIZ_BANK_ID_WINDOW = 1000000;
const HARD_QUIZ_ID_OFFSET = 1000000;        // 1 × window
const CHALLENGER_QUIZ_ID_OFFSET = 2000000;  // 2 × window

// Reserved id-range base for a bank. 'general' lives below the first window.
// Region-split banks (2026-07-06): PH/Asia users play local_*, everyone else
// intl_*. Seeded by the mini app (app/functions.php); the dashboard manages
// them here. Value = id-window multiplier (base = value × QUIZ_BANK_ID_WINDOW).
const WAIZ_REGION_QUIZ_BANKS = [
    'local_easy'       => 3,
    'local_starter'    => 4,
    'local_challenger' => 5,
    'local_hard'       => 6,
    'intl_easy'        => 7,
    'intl_starter'     => 8,
    'intl_challenger'  => 9,
    'intl_hard'        => 10,
    'global_easy'       => 11,
    'global_starter'    => 12,
    'global_challenger' => 13,
    'global_hard'       => 14,
];

function quizBankIdBase(string $bank): int {
    if (isset(WAIZ_REGION_QUIZ_BANKS[$bank])) return WAIZ_REGION_QUIZ_BANKS[$bank] * QUIZ_BANK_ID_WINDOW;
    switch ($bank) {
        case 'hard':       return HARD_QUIZ_ID_OFFSET;
        case 'challenger': return CHALLENGER_QUIZ_ID_OFFSET;
        default:           return 0; // general
    }
}


// Next free id within a bank's reserved window, so the ranges never drift into each other.
function quizNextQuestionId(PDO $db, string $bank): int {
    $base = quizBankIdBase($bank);
    $hi = $base + QUIZ_BANK_ID_WINDOW;
    $stmt = $db->prepare("SELECT COALESCE(MAX(id), 0) FROM quiz_questions WHERE id >= ? AND id < ?");
    $stmt->execute([$base, $hi]);
    $max = (int) $stmt->fetchColumn();
    return max($base, $max) + 1;
}

function seedQuizQuestionsFromJson(PDO $db): void {
    static $seeded = false;
    if ($seeded) return;
    $seeded = true;
    try {
        // Bank-scoped so seeding the Hard Quiz pool can't make the general seed think
        // the bank is already populated (the table may hold only 'hard' rows).
        $count = (int) $db->query("SELECT COUNT(*) FROM quiz_questions WHERE bank = 'general'")->fetchColumn();
        if ($count > 0) return;
    } catch (Throwable $e) {
        return;
    }

    $path = __DIR__ . '/quiz_1000.json';
    if (!is_file($path)) return;
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data)) return;

    $stmt = $db->prepare("
        INSERT INTO quiz_questions (id, type, category, question, choices_json, answer, answer_text, active, bank, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, 'general', NOW())
        ON DUPLICATE KEY UPDATE
            type = VALUES(type),
            category = VALUES(category),
            question = VALUES(question),
            choices_json = VALUES(choices_json),
            answer = VALUES(answer),
            answer_text = VALUES(answer_text),
            active = 1,
            bank = 'general',
            updated_at = NOW()
    ");
    foreach ($data as $q) {
        if (!isset($q['id'], $q['type'], $q['question'], $q['answer'])) {
            continue;
        }
        $choices = is_array($q['choices'] ?? null)
            ? json_encode($q['choices'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : null;
        if ($choices === false) $choices = null;
        $stmt->execute([
            (int) $q['id'],
            (string) $q['type'],
            (string) ($q['category'] ?? ''),
            (string) $q['question'],
            $choices,
            (string) $q['answer'],
            isset($q['answer_text']) ? (string) $q['answer_text'] : null,
        ]);
    }
}

/**
 * Generic auto-importer for a dedicated quiz bank (e.g. 'hard', 'challenger').
 * Runs once when the bank is empty, so dropping the JSON file on a live server and
 * hitting any quiz page imports it automatically. Idempotent: upserts by the
 * reserved id (bank base + json id), never touching the general pool. JSON shape:
 *   { questions: [ { id, subject, type: multiple_choice|identification|math_problem,
 *                    question, answer, choices?:{A..}, correct_choice? } ] }
 * (a bare top-level array of question objects is also accepted.)
 */
function seedQuizBankFromJson(PDO $db, string $fileName, string $bank): void {
    static $seeded = [];
    if (isset($seeded[$bank])) return;
    $seeded[$bank] = true;
    try {
        $stmt = $db->prepare("SELECT COUNT(*) FROM quiz_questions WHERE bank = ?");
        $stmt->execute([$bank]);
        if ((int) $stmt->fetchColumn() > 0) return;
    } catch (Throwable $e) {
        return;
    }

    $path = __DIR__ . '/' . $fileName;
    if (!is_file($path)) return;
    $data = json_decode((string) file_get_contents($path), true);
    if (!is_array($data)) return;
    // Accept either a bare array of questions or the documented { questions: [...] } wrapper.
    $questions = (isset($data['questions']) && is_array($data['questions'])) ? $data['questions'] : $data;
    if (!is_array($questions)) return;

    $base = quizBankIdBase($bank);
    $stmt = $db->prepare("
        INSERT INTO quiz_questions (id, type, category, question, choices_json, answer, answer_text, active, bank, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())
        ON DUPLICATE KEY UPDATE
            type = VALUES(type),
            category = VALUES(category),
            question = VALUES(question),
            choices_json = VALUES(choices_json),
            answer = VALUES(answer),
            answer_text = VALUES(answer_text),
            active = 1,
            bank = VALUES(bank),
            updated_at = NOW()
    ");

    $inTx = false;
    try {
        $db->beginTransaction();
        $inTx = true;
    } catch (Throwable $e) {
        $inTx = false;
    }

    $fallbackId = 0;
    foreach ($questions as $q) {
        if (!is_array($q)) continue;
        $question = trim((string) ($q['question'] ?? ''));
        if ($question === '') continue;

        // Normalize the source type to the bank's type vocabulary.
        $rawType = strtolower(trim((string) ($q['type'] ?? '')));
        if ($rawType === 'multiple_choice' || $rawType === 'mc') {
            $type = 'multiple_choice';
        } elseif ($rawType === 'math_problem' || $rawType === 'math') {
            $type = 'math';
        } elseif ($rawType === 'true_false' || $rawType === 'truefalse') {
            $type = 'true_false';
        } else {
            $type = 'identification';
        }

        $category = trim((string) ($q['subject'] ?? ($q['category'] ?? '')));
        $choicesJson = null;
        $answer = '';
        $answerText = '';

        if ($type === 'multiple_choice' && is_array($q['choices'] ?? null)) {
            $choices = [];
            foreach ($q['choices'] as $letter => $text) {
                $letter = strtoupper(trim((string) $letter));
                if ($letter === '') continue;
                $choices[$letter] = (string) $text;
            }
            $correct = strtoupper(trim((string) ($q['correct_choice'] ?? '')));
            if (!isset($choices[$correct])) {
                // No/!valid correct_choice — match the plain answer text to a choice.
                $needle = trim((string) ($q['answer'] ?? ''));
                foreach ($choices as $L => $txt) {
                    if (trim($txt) === $needle && $needle !== '') { $correct = $L; break; }
                }
            }
            if (!isset($choices[$correct]) || count($choices) < 2) continue; // skip malformed MC
            $answer = $correct;
            $answerText = (string) $choices[$correct];
            $encoded = json_encode($choices, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $choicesJson = ($encoded === false) ? null : $encoded;
        } else {
            // identification / math — single free-text/numeric answer
            $answer = trim((string) ($q['answer'] ?? ''));
            if ($answer === '') continue;
            $answerText = $answer;
        }

        $jsonId = (int) ($q['id'] ?? 0);
        $id = $jsonId > 0
            ? ($base + $jsonId)
            : ($base + 900000 + (++$fallbackId)); // ids missing in source
        try {
            $stmt->execute([$id, $type, $category, $question, $choicesJson, $answer, $answerText, $bank]);
        } catch (Throwable $e) {
            // skip a single malformed row without aborting the whole import
        }
    }

    if ($inTx && $db->inTransaction()) {
        try { $db->commit(); } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); }
    }
}

// Hard Quiz pool — see seedQuizBankFromJson. Reserved id window: HARD_QUIZ_ID_OFFSET.
function seedHardQuizQuestionsFromJson(PDO $db): void {
    seedQuizBankFromJson($db, 'hardquiz.json', 'hard');
}

// Challenger Quiz pool — reserved id window: CHALLENGER_QUIZ_ID_OFFSET.
function seedChallengerQuizQuestionsFromJson(PDO $db): void {
    seedQuizBankFromJson($db, 'challengerquiz.json', 'challenger');
}

function quizHydrateQuestionRow(array $row): array {
    $choices = null;
    if (!empty($row['choices_json'])) {
        $decoded = json_decode((string) $row['choices_json'], true);
        if (is_array($decoded)) $choices = $decoded;
    }
    return [
        'id' => (int) $row['id'],
        'type' => (string) $row['type'],
        'category' => (string) ($row['category'] ?? ''),
        'question' => (string) $row['question'],
        'choices' => $choices,
        'answer' => (string) $row['answer'],
        'answer_text' => $row['answer_text'] ?? null,
    ];
}

function quizQuestionCount(string $bank = 'general'): int {
    $db = getDB();
    ensureQuizTables($db);
    $stmt = $db->prepare("SELECT COUNT(*) FROM quiz_questions WHERE active = 1 AND bank = ?");
    $stmt->execute([$bank]);
    return (int) $stmt->fetchColumn();
}

// ===== ADMIN QUIZ BANK (CRUD) =====
function adminQuizQuestionTypes(): array {
    return [
        'multiple_choice' => 'Multiple Choice',
        'identification'  => 'Identification',
        'math'            => 'Math',
        'true_false'      => 'True / False',
    ];
}

// Question banks shown/filterable in the dashboard Quiz Bank. Region-split:
// local_* = Philippines/Asia players (PH-themed questions, Get Code/BrainPass
// draw from local_easy for local users); intl_* = international players.
function adminQuizBanks(): array {
    // One global bank for every player since 2026-09-15 (learnify/data/
    // global_questions.json, translated into every app language).
    return [
        'global_easy'       => 'Global · Easy',
        'global_starter'    => 'Global · Starter',
        'global_challenger' => 'Global · Challenger',
        'global_hard'       => 'Global · Hard',
    ];
}

// Paginated + searchable list for the dashboard Quiz Bank table.
function adminListQuizQuestions(string $search = '', string $type = '', int $page = 1, int $perPage = 10, string $bank = ''): array {
    $db = getDB();
    ensureQuizTables($db);
    $page = max(1, $page);
    $perPage = max(1, min(50, $perPage));
    $types = adminQuizQuestionTypes();
    $banks = adminQuizBanks();

    $where = [];
    $params = [];
    $search = trim($search);
    if ($search !== '') {
        $where[] = '(question LIKE ? OR category LIKE ? OR answer LIKE ? OR answer_text LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if ($type !== '' && isset($types[$type])) {
        $where[] = 'type = ?';
        $params[] = $type;
    }
    if ($bank !== '' && isset($banks[$bank])) {
        $where[] = 'bank = ?';
        $params[] = $bank;
    }
    $wsql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) FROM quiz_questions $wsql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $pages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = $db->prepare("SELECT * FROM quiz_questions $wsql ORDER BY id DESC LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $choices = null;
        if (!empty($r['choices_json'])) {
            $dec = json_decode((string) $r['choices_json'], true);
            if (is_array($dec)) $choices = $dec;
        }
        $rows[] = [
            'id'          => (int) $r['id'],
            'type'        => (string) $r['type'],
            'category'    => (string) ($r['category'] ?? ''),
            'question'    => (string) $r['question'],
            'choices'     => $choices,
            'answer'      => (string) $r['answer'],
            'answer_text' => (string) ($r['answer_text'] ?? ''),
            'active'      => (int) ($r['active'] ?? 1),
            'bank'        => (string) ($r['bank'] ?? 'general'),
        ];
    }

    return [
        'rows'         => $rows,
        'total'        => $total,
        'total_active' => (int) $db->query("SELECT COUNT(*) FROM quiz_questions WHERE active = 1")->fetchColumn(),
        'page'         => $page,
        'per_page'     => $perPage,
        'pages'        => $pages,
        'types'        => $types,
        'banks'        => $banks,
    ];
}

// Insert or update one question. Returns ['success'=>bool,'message'=>...,'id'=>int].
function adminSaveQuizQuestion(array $in): array {
    $db = getDB();
    ensureQuizTables($db);
    $types = adminQuizQuestionTypes();

    $banks = adminQuizBanks();
    $type = (string) ($in['type'] ?? '');
    if (!isset($types[$type])) return ['success' => false, 'message' => 'Invalid question type.'];
    $question = trim((string) ($in['question'] ?? ''));
    if ($question === '') return ['success' => false, 'message' => 'Question text is required.'];
    $category = trim((string) ($in['category'] ?? ''));
    $active = !empty($in['active']) ? 1 : 0;
    // Optional bank ('general' | 'hard'); blank means "keep existing" on edit / 'general' on add.
    $bank = strtolower(trim((string) ($in['bank'] ?? '')));
    if (!isset($banks[$bank])) $bank = '';

    $choicesJson = null;
    $answer = '';
    $answerText = '';

    if ($type === 'multiple_choice' || $type === 'true_false') {
        $choices = [];
        if ($type === 'true_false') {
            $choices = ['A' => 'True', 'B' => 'False'];
        } else {
            $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
            $raw = $in['choices'] ?? [];
            if (is_array($raw)) {
                $i = 0;
                foreach ($raw as $val) {
                    $val = trim((string) $val);
                    if ($val === '') continue;
                    $choices[$letters[$i] ?? ('X' . $i)] = $val;
                    $i++;
                }
            }
        }
        if (count($choices) < 2) return ['success' => false, 'message' => 'Provide at least two choices.'];
        $correct = strtoupper(trim((string) ($in['answer'] ?? '')));
        if (!isset($choices[$correct])) return ['success' => false, 'message' => 'Pick which choice is the correct answer.'];
        $answer = $correct;
        $answerText = (string) $choices[$correct];
        $choicesJson = json_encode($choices, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($choicesJson === false) $choicesJson = null;
    } else {
        // identification / math — single free-text/numeric answer
        $answer = trim((string) ($in['answer'] ?? ''));
        if ($answer === '') return ['success' => false, 'message' => 'Answer is required.'];
        $answerText = $answer;
    }

    $id = (int) ($in['id'] ?? 0);
    try {
        $existingBank = null;
        if ($id > 0) {
            $chk = $db->prepare("SELECT bank FROM quiz_questions WHERE id = ? LIMIT 1");
            $chk->execute([$id]);
            $existingBank = $chk->fetchColumn();
            if ($existingBank === false) $id = 0;
        }
        if ($id > 0) {
            // Preserve the question's current bank unless the admin explicitly moved it.
            $finalBank = $bank !== '' ? $bank : (string) $existingBank;
            if (!isset($banks[$finalBank])) $finalBank = 'global_easy';
            // Translations belong to the English text: they are dropped only when the
            // admin actually changes the question or its options (evaluated first,
            // against the row's CURRENT values).
            try { ensureColumns($db, 'quiz_questions', ['i18n_json' => "ALTER TABLE quiz_questions ADD COLUMN i18n_json MEDIUMTEXT NULL"]); } catch (Throwable $e) {}
            $stmt = $db->prepare("UPDATE quiz_questions SET i18n_json = IF(question <=> ? AND choices_json <=> ?, i18n_json, NULL), type = ?, category = ?, question = ?, choices_json = ?, answer = ?, answer_text = ?, active = ?, bank = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$question, $choicesJson, $type, $category, $question, $choicesJson, $answer, $answerText, $active, $finalBank, $id]);
        } else {
            // New questions get an id inside their bank's reserved range.
            $finalBank = $bank !== '' ? $bank : 'global_easy';
            $id = quizNextQuestionId($db, $finalBank);
            $stmt = $db->prepare("INSERT INTO quiz_questions (id, type, category, question, choices_json, answer, answer_text, active, bank, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$id, $type, $category, $question, $choicesJson, $answer, $answerText, $active, $finalBank]);
        }
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Could not save the question.'];
    }

    if (function_exists('logDashboardActivity')) {
        try { logDashboardActivity('quiz_question_saved', 'quiz_questions', (string) $id, 'Saved quiz question #' . $id); } catch (Throwable $e) {}
    }
    return ['success' => true, 'message' => 'Question saved.', 'id' => $id];
}

function adminDeleteQuizQuestion(int $id): array {
    if ($id <= 0) return ['success' => false, 'message' => 'Invalid question.'];
    try {
        $db = getDB();
        ensureQuizTables($db);
        $db->prepare("DELETE FROM quiz_questions WHERE id = ?")->execute([$id]);
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Could not delete the question.'];
    }
    if (function_exists('logDashboardActivity')) {
        try { logDashboardActivity('quiz_question_deleted', 'quiz_questions', (string) $id, 'Deleted quiz question #' . $id); } catch (Throwable $e) {}
    }
    return ['success' => true, 'message' => 'Question deleted.'];
}

// ===== ANNOUNCEMENT MODAL (returning-user popup + free-drag builder) =====
// One active announcement (single row). The admin composes a free-drag canvas of
// Text / Image / Video / Button blocks (percentage coords on a fixed-aspect canvas)
// for mobile and desktop separately. Shown once per browser session to logged-in
// users on index.php when they come back. All reads are fail-open.
function ensureAnnouncementSchema(?PDO $db = null): void {
    static $done = false;
    if ($done) return;
    $db = $db ?: getDB();
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS waiz_announcement (
                id TINYINT NOT NULL DEFAULT 1,
                enabled TINYINT(1) NOT NULL DEFAULT 0,
                title VARCHAR(160) DEFAULT '',
                layout_mobile LONGTEXT DEFAULT NULL,
                layout_desktop LONGTEXT DEFAULT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $db->exec("INSERT IGNORE INTO waiz_announcement (id, enabled, title, layout_mobile, layout_desktop, updated_at) VALUES (1, 0, '', '[]', '[]', NOW())");
        $done = true;
    } catch (Throwable $e) {
        // fail-open
    }
}

function waizSanitizeHexColor(string $v, string $fallback = '#ffffff'): string {
    $v = trim($v);
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) ? $v : $fallback;
}
function waizSanitizeHexColorOrEmpty(string $v): string {
    $v = trim($v);
    if ($v === '' || strcasecmp($v, 'transparent') === 0) return '';
    return preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) ? $v : '';
}
// Media must live inside our own uploads/announcements folder (prevents injection).
function waizSanitizeAnnouncementMediaUrl(string $v): string {
    $v = trim($v);
    if ($v === '') return '';
    // Accept a full URL, a root-absolute path, or a bare relative path; strip any
    // scheme+host and leading slashes, then return a ROOT-ABSOLUTE path so the
    // image resolves identically from the dashboard (root), the mini app (/app/)
    // and the Telegram share page. A bare "uploads/..." path would 404 inside the
    // mini app because it resolves against /app/ instead of the site root.
    if (preg_match('~^https?://[^/]+/(.*)$~i', $v, $m)) { $v = $m[1]; }
    $v = ltrim($v, '/');
    return preg_match('~^uploads/announcements/[A-Za-z0-9._-]+$~', $v) ? ('/' . $v) : '';
}
function waizSanitizeAnnouncementHref(string $v): string {
    $v = trim($v);
    if ($v === '') return '';
    if (preg_match('~^https?://~i', $v)) return mb_substr($v, 0, 400);
    if (preg_match('~^[A-Za-z0-9_./?=&#%+-]+$~', $v)) return mb_substr($v, 0, 200); // internal relative link
    return '';
}
function waizSanitizeAnnouncementLayout(mixed $layout): array {
    if (is_string($layout)) { $layout = json_decode($layout, true); }
    if (!is_array($layout)) return [];
    $out = [];
    foreach ($layout as $el) {
        if (!is_array($el)) continue;
        $type = (string) ($el['type'] ?? '');
        if (!in_array($type, ['text', 'image', 'video', 'button', 'card'], true)) continue;
        $clean = [
            'type' => $type,
            'x' => round(max(0, min(100, (float) ($el['x'] ?? 0))), 2),
            'y' => round(max(0, min(100, (float) ($el['y'] ?? 0))), 2),
            'w' => round(max(2, min(100, (float) ($el['w'] ?? 30))), 2),
            'h' => round(max(2, min(100, (float) ($el['h'] ?? 15))), 2),
            'z' => max(1, min(999, (int) ($el['z'] ?? 1))),
        ];
        // Keep the entire element inside the popup, including imported layouts.
        $clean['x'] = min($clean['x'], 100 - $clean['w']);
        $clean['y'] = min($clean['y'], 100 - $clean['h']);
        if ($type === 'text') {
            $clean['text'] = mb_substr((string) ($el['text'] ?? ''), 0, 600);
            $clean['fontPct'] = round(max(1, min(30, (float) ($el['fontPct'] ?? 6))), 2);
            $clean['color'] = waizSanitizeHexColor((string) ($el['color'] ?? '#ffffff'));
            $align = (string) ($el['align'] ?? 'left');
            $clean['align'] = in_array($align, ['left', 'center', 'right'], true) ? $align : 'left';
            $weight = (int) ($el['weight'] ?? 600);
            $clean['weight'] = in_array($weight, [400, 600, 700, 800], true) ? $weight : 600;
            $clean['bg'] = waizSanitizeHexColorOrEmpty((string) ($el['bg'] ?? ''));
        } elseif ($type === 'image' || $type === 'video') {
            $clean['src'] = waizSanitizeAnnouncementMediaUrl((string) ($el['src'] ?? ''));
            $fit = (string) ($el['fit'] ?? 'cover');
            $clean['fit'] = in_array($fit, ['cover', 'contain'], true) ? $fit : 'cover';
            $clean['radius'] = round(max(0, min(50, (float) ($el['radius'] ?? 0))), 2);
            if ($type === 'video') {
                $clean['autoplay'] = !empty($el['autoplay']) ? 1 : 0;
                $clean['loop'] = !empty($el['loop']) ? 1 : 0;
                $clean['muted'] = !empty($el['muted']) ? 1 : 0;
                $clean['controls'] = !empty($el['controls']) ? 1 : 0;
            }
        } elseif ($type === 'button') {
            $clean['text'] = mb_substr((string) ($el['text'] ?? 'Button'), 0, 80);
            $clean['href'] = waizSanitizeAnnouncementHref((string) ($el['href'] ?? ''));
            $clean['bg'] = waizSanitizeHexColor((string) ($el['bg'] ?? '#10B981'));
            $clean['color'] = waizSanitizeHexColor((string) ($el['color'] ?? '#ffffff'));
            $clean['radius'] = round(max(0, min(50, (float) ($el['radius'] ?? 10))), 2);
            $clean['fontPct'] = round(max(1, min(20, (float) ($el['fontPct'] ?? 4.5))), 2);
        } elseif ($type === 'card') {
            // Custom card: a tappable mini card inside the popup that opens its
            // OWN modal (title + description + optional image/video).
            $clean['title'] = mb_substr((string) ($el['title'] ?? 'Card'), 0, 120);
            $clean['desc'] = mb_substr((string) ($el['desc'] ?? ''), 0, 2000);
            $clean['src'] = waizSanitizeAnnouncementMediaUrl((string) ($el['src'] ?? ''));
            $mk = (string) ($el['mediaKind'] ?? '');
            $clean['mediaKind'] = in_array($mk, ['image', 'video'], true) ? $mk : '';
            if ($clean['mediaKind'] === 'video') {
                $clean['autoplay'] = array_key_exists('autoplay', $el) ? (!empty($el['autoplay']) ? 1 : 0) : 1;
                $clean['loop'] = !empty($el['loop']) ? 1 : 0;
                $clean['muted'] = !empty($el['muted']) ? 1 : 0;
                $clean['controls'] = array_key_exists('controls', $el) ? (!empty($el['controls']) ? 1 : 0) : 1;
            }
            $clean['bg'] = waizSanitizeHexColor((string) ($el['bg'] ?? '#0f172a'));
            $clean['color'] = waizSanitizeHexColor((string) ($el['color'] ?? '#ffffff'));
            $clean['radius'] = round(max(0, min(50, (float) ($el['radius'] ?? 12))), 2);
        }
        // Popup Studio (2026-11-26): each layer's own entrance; a button's style, effect and 3D depth.
        require_once __DIR__ . '/shared/popup-fx.php';
        $clean = waizPopupElementFx($el, $clean);
        $out[] = $clean;
        if (count($out) >= 60) break; // sane cap
    }
    return $out;
}

if (!function_exists('ensureBotBroadcastChatsSchema')) {
function ensureBotBroadcastChatsSchema(?PDO $db = null): void {
    $db = $db ?: getDB();
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_broadcast_chats (
        chat_id BIGINT NOT NULL, chat_type VARCHAR(24) NOT NULL DEFAULT 'group',
        title VARCHAR(255) NOT NULL DEFAULT '', username VARCHAR(255) NOT NULL DEFAULT '',
        bot_status VARCHAR(32) NOT NULL DEFAULT '', can_post TINYINT(1) NOT NULL DEFAULT 0,
        active TINYINT(1) NOT NULL DEFAULT 1, added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (chat_id), KEY idx_bot_broadcast_active (active, can_post)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensureColumns($db, 'waiz_bot_broadcast_chats', [
        'member_count' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN member_count INT NOT NULL DEFAULT 0 AFTER active",
        'can_delete_messages' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN can_delete_messages TINYINT(1) NOT NULL DEFAULT 0 AFTER member_count",
        'auto_clean_members' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN auto_clean_members TINYINT(1) NOT NULL DEFAULT 0 AFTER can_delete_messages",
        'auto_delete_links' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN auto_delete_links TINYINT(1) NOT NULL DEFAULT 0 AFTER auto_clean_members",
        'checked_at' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN checked_at DATETIME DEFAULT NULL AFTER auto_delete_links",
        'bot' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN bot VARCHAR(32) NOT NULL DEFAULT 'learnify' AFTER username",
        // Per-destination switches, set in Announcements > Groups & channels.
        // auto_clean_members used to cover join AND left together; these split
        // it so an operator can keep join notices and clear only the leavers.
        'receipt_enabled' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN receipt_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER auto_delete_links",
        'auto_delete_join' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN auto_delete_join TINYINT(1) NOT NULL DEFAULT 0 AFTER receipt_enabled",
        'auto_delete_left' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN auto_delete_left TINYINT(1) NOT NULL DEFAULT 0 AFTER auto_delete_join",
        'bot_only' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN bot_only TINYINT(1) NOT NULL DEFAULT 0 AFTER auto_delete_left",
        // Group tools (shared/bot-groups.php): greet new members, and let the
        // bot approve join requests instead of the operator doing it by hand.
        'welcome_enabled' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN welcome_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER bot_only",
        'welcome_text' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN welcome_text TEXT NULL AFTER welcome_enabled",
        'welcome_delete_min' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN welcome_delete_min TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER welcome_text",
        'approve_requests' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN approve_requests TINYINT(1) NOT NULL DEFAULT 0 AFTER welcome_delete_min",
        'approve_dm' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN approve_dm TINYINT(1) NOT NULL DEFAULT 0 AFTER approve_requests",
        'approve_dm_text' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN approve_dm_text TEXT NULL AFTER approve_dm",
        'joined_count' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN joined_count INT NOT NULL DEFAULT 0 AFTER approve_dm_text",
        'approved_count' => "ALTER TABLE waiz_bot_broadcast_chats ADD COLUMN approved_count INT NOT NULL DEFAULT 0 AFTER joined_count",
    ]);
    require_once __DIR__ . '/shared/bot-chat-schema.php';
    waizBotChatPolicySchema($db);
    // The same channel can have more than one of our bots as administrator, and
    // each bot has its own permissions there. A destination is therefore
    // (chat, bot) rather than chat alone. Existing rows all carry the default
    // slug, so widening the key can never collide.
    try {
        $pk = $db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_bot_broadcast_chats' AND INDEX_NAME = 'PRIMARY'")->fetchColumn();
        if ((string) $pk === 'chat_id') {
            $db->exec("ALTER TABLE waiz_bot_broadcast_chats DROP PRIMARY KEY, ADD PRIMARY KEY (chat_id, bot)");
        }
    } catch (Throwable $e) {
        error_log('waiz_bot_broadcast_chats key migration: ' . $e->getMessage());
    }
}
function upsertBotBroadcastChat(array $chat, string $status, array $membership = [], string $bot = 'learnify'): void {
    $chatId = (int) ($chat['id'] ?? 0); if ($chatId === 0) return;
    $type = substr((string) ($chat['type'] ?? 'group'), 0, 24);
    if (!in_array($type, ['group','supergroup','channel'], true)) return;
    $active = in_array($status, ['member','administrator','creator'], true) ? 1 : 0;
    $canPost = in_array($status, ['administrator','creator'], true) ? 1 : 0;
    // In a group a bot that is an ordinary member can post too (2026-10-23) — only a channel needs an admin with
    // "Post messages". A member restricted from sending stays unable to post.
    if ($type !== 'channel' && ($status === 'member' || ($status === 'restricted' && !empty($membership['can_send_messages'])))) $canPost = 1;
    $canDelete = $status === 'creator' || ($status === 'administrator' && !empty($membership['can_delete_messages'])) ? 1 : 0;
    if ($type === 'channel' && $status === 'administrator' && array_key_exists('can_post_messages', $membership)) {
        $canPost = !empty($membership['can_post_messages']) ? 1 : 0;
    }
    $bot = preg_match('~^[a-z0-9_]{1,32}$~', $bot) ? $bot : 'learnify';
    $db = getDB(); ensureBotBroadcastChatsSchema($db);
    $st = $db->prepare("INSERT INTO waiz_bot_broadcast_chats
        (chat_id,bot,chat_type,title,username,bot_status,can_post,active,added_at,updated_at)
        VALUES (?,?,?,?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE active=IF(VALUES(active)=0,0,IF(bot_status IN ('left','kicked','unreachable'),1,active)),chat_type=VALUES(chat_type),
        title=VALUES(title),username=VALUES(username),bot_status=VALUES(bot_status),
        can_post=VALUES(can_post),updated_at=NOW()");
    $st->execute([$chatId,$bot,$type,mb_substr((string)($chat['title']??''),0,255),
        mb_substr((string)($chat['username']??''),0,255),substr($status,0,32),$canPost,$active]);
    $canRestrict = $type === 'supergroup' && ($status === 'creator' || ($status === 'administrator' && !empty($membership['can_restrict_members']))) ? 1 : 0;
    $db->prepare('UPDATE waiz_bot_broadcast_chats SET can_delete_messages=?,can_restrict_members=? WHERE chat_id=? AND bot=?')->execute([$canDelete,$canRestrict,$chatId,$bot]);
    require_once __DIR__ . '/shared/bot-group-commands.php';
    waizGroupProvisionDiscussion($chatId, $bot);
}
/** Pass a bot slug to list only the destinations that bot has been verified in. */
function getBotBroadcastChats(?string $bot = null): array {
    $db=getDB(); ensureBotBroadcastChatsSchema($db);
    $cols = "*";
    $order = " ORDER BY active DESC,can_post DESC,title ASC";
    if ($bot !== null && $bot !== '') {
        $st = $db->prepare("SELECT {$cols} FROM waiz_bot_broadcast_chats WHERE bot=?{$order}");
        $st->execute([$bot]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
    return $db->query("SELECT {$cols} FROM waiz_bot_broadcast_chats{$order}")->fetchAll(PDO::FETCH_ASSOC);
}
function updateBotBroadcastChatCheck(int $chatId, array $chat, string $status, array $membership, int $memberCount, string $bot = 'learnify'): void {
    upsertBotBroadcastChat($chat, $status, $membership, $bot);
    $db=getDB(); ensureBotBroadcastChatsSchema($db);
    $db->prepare('UPDATE waiz_bot_broadcast_chats SET member_count=?,checked_at=NOW(),updated_at=NOW() WHERE chat_id=? AND bot=?')
       ->execute([max(0,$memberCount),$chatId,$bot]);
}
function markBotBroadcastChatInactive(int $chatId, ?string $bot = null): void {
    $db=getDB();ensureBotBroadcastChatsSchema($db);
    $sql = "UPDATE waiz_bot_broadcast_chats SET active=0,can_post=0,can_delete_messages=0,can_restrict_members=0,bot_status='unreachable',checked_at=NOW(),updated_at=NOW() WHERE chat_id=?";
    $args = [$chatId];
    if ($bot !== null && $bot !== '') { $sql .= ' AND bot=?'; $args[] = $bot; }
    $db->prepare($sql)->execute($args);
}
function setBotBroadcastAutoClean(int $chatId, bool $enabled, string $bot = 'learnify'): array {
    $db=getDB(); ensureBotBroadcastChatsSchema($db);
    if($enabled){$check=$db->prepare('SELECT can_delete_messages FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? LIMIT 1');$check->execute([$chatId,$bot]);if((int)$check->fetchColumn()!==1)return ['success'=>false,'message'=>'Grant the bot permission to delete messages, then press Check before enabling cleanup.'];}
    $st=$db->prepare('UPDATE waiz_bot_broadcast_chats SET auto_clean_members=?,auto_delete_join=?,auto_delete_left=?,updated_at=NOW() WHERE chat_id=? AND bot=?');
    $st->execute([$enabled?1:0,$enabled?1:0,$enabled?1:0,$chatId,$bot]);
    return $st->rowCount() ? ['success'=>true,'message'=>$enabled?'Join/left service messages will be cleared automatically.':'Automatic join/left cleanup is off.'] : ['success'=>false,'message'=>'Destination was not found.'];
}
function botBroadcastAutoCleanEnabled(int $chatId, string $bot = 'learnify'): bool {
    $db=getDB(); ensureBotBroadcastChatsSchema($db);
    $st=$db->prepare('SELECT auto_clean_members FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? AND active=1 LIMIT 1');
    $st->execute([$chatId,$bot]);
    return (int)$st->fetchColumn()===1;
}
function setBotBroadcastLinkGuard(int $chatId, bool $enabled, string $bot = 'learnify'): array {
    $db=getDB(); ensureBotBroadcastChatsSchema($db);
    if($enabled){$check=$db->prepare('SELECT can_delete_messages FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? AND active=1 LIMIT 1');$check->execute([$chatId,$bot]);if((int)$check->fetchColumn()!==1)return ['success'=>false,'message'=>'Grant the bot permission to delete messages, then press Check before enabling link protection.'];}
    $st=$db->prepare('UPDATE waiz_bot_broadcast_chats SET auto_delete_links=?,updated_at=NOW() WHERE chat_id=? AND bot=?');
    $st->execute([$enabled?1:0,$chatId,$bot]);
    return $st->rowCount() ? ['success'=>true,'message'=>$enabled?'Member links will be deleted automatically; bot posts remain allowed.':'Automatic link protection is off.'] : ['success'=>false,'message'=>'Destination was not found.'];
}
function botBroadcastLinkGuardEnabled(int $chatId, string $bot = 'learnify'): bool {
    $db=getDB(); ensureBotBroadcastChatsSchema($db);
    $st=$db->prepare('SELECT auto_delete_links FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? AND active=1 AND can_delete_messages=1 LIMIT 1');
    $st->execute([$chatId,$bot]);
    return (int)$st->fetchColumn()===1;
}
}

// Schema + upsert live in shared/bot-subscribers.php so the Telegram webhook
// (which runs on learnify/functions.php) records subscribers too.
require_once __DIR__ . '/shared/bot-subscribers.php';
if (!function_exists('telegramBotSubscriberCounts')) {
function telegramBotSubscriberCounts(?string $bot=null): array {
    $db=getDB(); ensureTelegramBotSubscribersSchema($db);
    // Passing a bot slug counts only the players who started THAT bot.
    if($bot!==null&&$bot!==''){
        $st=$db->prepare('SELECT COUNT(*) total,COALESCE(SUM(active=1),0) active,COALESCE(SUM(active=0),0) inactive FROM waiz_telegram_bot_subscribers WHERE bot=?');
        $st->execute([$bot]); $row=$st->fetch(PDO::FETCH_ASSOC)?:[];
    } else {
        $row=$db->query('SELECT COUNT(*) total,COALESCE(SUM(active=1),0) active,COALESCE(SUM(active=0),0) inactive FROM waiz_telegram_bot_subscribers')->fetch(PDO::FETCH_ASSOC)?:[];
    }
    $known=(int)$db->query('SELECT COUNT(DISTINCT COALESCE(NULLIF(telegram_id,0),NULLIF(tg_user_id,0))) FROM users WHERE COALESCE(telegram_id,tg_user_id,0)>0')->fetchColumn();
    return ['tracked'=>(int)($row['total']??0),'active'=>(int)($row['active']??0),'inactive'=>(int)($row['inactive']??0),'known_users'=>$known];
}
}

if (!function_exists('ensureTelegramAnnouncementsSchema')) {
function ensureTelegramAnnouncementsSchema(?PDO $db = null): void {
    $db = $db ?: getDB();
    ensureBotBroadcastChatsSchema($db);
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_telegram_announcements (
        id INT(11) NOT NULL AUTO_INCREMENT,
        title VARCHAR(160) NOT NULL DEFAULT '',
        description TEXT DEFAULT NULL,
        media_url VARCHAR(500) NOT NULL DEFAULT '',
        media_kind VARCHAR(16) NOT NULL DEFAULT '',
        media_mime VARCHAR(80) NOT NULL DEFAULT '',
        buttons_json TEXT DEFAULT NULL,
        target_ids_json TEXT NOT NULL,
        status ENUM('draft','scheduled','sending','sent','failed','cancelled') NOT NULL DEFAULT 'scheduled',
        scheduled_at DATETIME DEFAULT NULL,
        sent_at DATETIME DEFAULT NULL,
        sent_count INT(11) NOT NULL DEFAULT 0,
        failed_count INT(11) NOT NULL DEFAULT 0,
        error_text TEXT DEFAULT NULL,
        schedule_type ENUM('once','weekly') NOT NULL DEFAULT 'once',
        weekly_days_json VARCHAR(80) DEFAULT NULL,
        schedule_time TIME DEFAULT NULL,
        last_sent_at DATETIME DEFAULT NULL,
        created_by INT(11) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        KEY idx_tg_ann_status_time (status, scheduled_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Existing installs pre-date repeating schedules. Keep this migration
    // idempotent so opening the dashboard safely upgrades them in place.
    ensureColumns($db, 'waiz_telegram_announcements', [
        'bot' => "ALTER TABLE waiz_telegram_announcements ADD COLUMN bot VARCHAR(32) NOT NULL DEFAULT 'learnify' AFTER title",
        'schedule_type' => "ALTER TABLE waiz_telegram_announcements ADD COLUMN schedule_type ENUM('once','weekly') NOT NULL DEFAULT 'once' AFTER error_text",
        'weekly_days_json' => "ALTER TABLE waiz_telegram_announcements ADD COLUMN weekly_days_json VARCHAR(80) DEFAULT NULL AFTER schedule_type",
        'schedule_time' => "ALTER TABLE waiz_telegram_announcements ADD COLUMN schedule_time TIME DEFAULT NULL AFTER weekly_days_json",
        'last_sent_at' => "ALTER TABLE waiz_telegram_announcements ADD COLUMN last_sent_at DATETIME DEFAULT NULL AFTER schedule_time",
        'media_json' => "ALTER TABLE waiz_telegram_announcements ADD COLUMN media_json LONGTEXT DEFAULT NULL AFTER media_mime",
        'attempt_count' => "ALTER TABLE waiz_telegram_announcements ADD COLUMN attempt_count INT(11) NOT NULL DEFAULT 0 AFTER failed_count",
        'last_attempt_at' => "ALTER TABLE waiz_telegram_announcements ADD COLUMN last_attempt_at DATETIME DEFAULT NULL AFTER attempt_count",
    ]);
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_telegram_announcement_deliveries (
        announcement_id INT(11) NOT NULL,
        chat_id BIGINT NOT NULL,
        status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
        attempts INT(11) NOT NULL DEFAULT 0,
        sent_at DATETIME DEFAULT NULL,
        error_text VARCHAR(500) DEFAULT NULL,
        updated_at DATETIME DEFAULT NULL,
        PRIMARY KEY (announcement_id, chat_id),
        KEY idx_tg_ann_delivery_status (announcement_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensureColumns($db, 'waiz_telegram_announcement_deliveries', [
        // Which message Telegram created. Without it a published post could
        // never be pinned, edited, deleted or copied afterwards — the post was
        // gone from the dashboard's reach the moment it was sent.
        'message_id' => "ALTER TABLE waiz_telegram_announcement_deliveries ADD COLUMN message_id BIGINT NOT NULL DEFAULT 0 AFTER chat_id",
        'is_pinned' => "ALTER TABLE waiz_telegram_announcement_deliveries ADD COLUMN is_pinned TINYINT(1) NOT NULL DEFAULT 0 AFTER message_id",
        'deleted_at' => "ALTER TABLE waiz_telegram_announcement_deliveries ADD COLUMN deleted_at DATETIME DEFAULT NULL AFTER is_pinned",
    ]);
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_telegram_scheduler_health (
        id TINYINT NOT NULL,
        last_started_at DATETIME DEFAULT NULL,
        last_finished_at DATETIME DEFAULT NULL,
        last_processed INT(11) NOT NULL DEFAULT 0,
        last_error VARCHAR(1000) DEFAULT NULL,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function telegramAnnouncementDateTokens(string $text, ?DateTimeInterface $at = null, ?DateTimeInterface $day = null): string {
    $at = $at ?: new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    // Token values are resolved at the moment the bot sends the announcement,
    // using Asia/Manila time for both immediate and scheduled delivery.
    $months = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'May',6=>'June',7=>'July',8=>'Aug',9=>'Sept',10=>'Oct',11=>'Nov',12=>'Dec'];
    $shortDate = ($months[(int)$at->format('n')] ?? $at->format('M')) . ' ' . $at->format('j');
    $text = str_ireplace(['{datetoday}', '{timenow}'], [$shortDate, $at->format('g:i A')], $text);
    // {date} "Aug 17, 2026" and {week} "Nov 23 to Nov 29" (owner, 2026-11-29): the post's own day — a scheduled post
    // shows the day it was scheduled for ($day), even when the minute worker reaches it a little late.
    require_once __DIR__ . '/shared/live-media.php';
    return waizDateTokens($text, $day ?: $at);
}

function telegramAnnouncementNextWeekly(array $days, string $time, ?DateTimeImmutable $from = null): ?DateTimeImmutable {
    $days = array_values(array_unique(array_filter(array_map('intval', $days), static fn($d) => $d >= 0 && $d <= 6)));
    if (!$days || !preg_match('/^(?:[01]\\d|2[0-3]):[0-5]\\d(?::[0-5]\\d)?$/', $time)) return null;
    $from = $from ?: new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    for ($i = 0; $i <= 7; $i++) {
        $candidate = $from->setTime((int)substr($time, 0, 2), (int)substr($time, 3, 2), 0)->modify('+' . $i . ' days');
        if (in_array((int)$candidate->format('w'), $days, true) && $candidate > $from) return $candidate;
    }
    return null;
}

/**
 * Typed post buttons from the composer (2026-11-14: Open app · Share · Link on every Telegram post). Channels and groups
 * cannot hold web_app buttons, so Open app becomes the app's t.me link (the chosen app, or the posting bot's own) and
 * Share opens the bot (t.me/<bot>?start=share), which hands each reader their own invite card. Each button keeps its
 * type so the composer shows it again as chosen; telegramAnnouncementReplyMarkup() reads only text + url.
 */
function telegramAnnouncementTypedButtons(array $list, string $bot): array {
    require_once __DIR__ . '/learnify/bot_functions.php';
    $buttons = [];
    foreach (array_slice(array_values($list), 0, 8) as $i => $b) {
        if (!is_array($b)) continue;
        $n = $i + 1;
        $type = (string) ($b['type'] ?? 'link');
        $text = mb_substr(trim((string) ($b['text'] ?? '')), 0, 64);
        if ($text === '') throw new InvalidArgumentException('Button ' . $n . ' needs a label.');
        if ($type === 'open_app') {
            $target = (string) ($b['target_app'] ?? '');
            if ($target !== '' && !isset(waizBotRegistry()[$target])) throw new InvalidArgumentException('Button ' . $n . ': choose a configured app.');
            $url = waizBotUserInviteLink(0, $target !== '' ? $target : $bot);
            if (!filter_var($url, FILTER_VALIDATE_URL)) throw new InvalidArgumentException('Button ' . $n . ': that app has no link yet.');
            $buttons[] = ['type' => 'open_app', 'text' => $text, 'url' => $url, 'target_app' => $target];
        } elseif ($type === 'tutorial') {
            // Tutorial Page / Choose App Tutorial (2026-11-25): opens that app on its Tutorials page.
            $target = (string) ($b['target_app'] ?? '');
            if (!defined('WAIZ_TUTORIAL_TARGETS') || !in_array($target, WAIZ_TUTORIAL_TARGETS, true)) throw new InvalidArgumentException('Button ' . $n . ': choose which Tutorial Page it opens.');
            $buttons[] = ['type' => 'link', 'text' => $text, 'url' => waizTutorialLink($target)];
        } elseif ($type === 'share_invite') {
            require_once __DIR__ . '/shared/bot-share.php';
            $buttons[] = ['type' => 'share_invite', 'text' => $text, 'url' => waizBotShareDeepLink($bot)];
        } else {
            $url = trim((string) ($b['url'] ?? ''));
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https://~i', $url)) throw new InvalidArgumentException('Button ' . $n . ' needs an https:// link.');
            $buttons[] = ['type' => 'link', 'text' => $text, 'url' => $url];
        }
    }
    return $buttons;
}

function telegramAnnouncementButtonsFromInput(array $input): array {
    $buttons = [];
    $typed = $input['buttons_json'] ?? null;
    $useTyped = is_string($typed) && trim($typed) !== '';   // the composer's typed list wins over the older text fields
    if ($useTyped) {
        $list = json_decode($typed, true);
        if (!is_array($list)) throw new InvalidArgumentException('The buttons could not be read. Reopen the composer and try again.');
        $buttons = telegramAnnouncementTypedButtons($list, (string) ($input['bot'] ?? 'learnify'));
    }
    for ($i = 1; $i <= 2 && !$useTyped; $i++) {
        $text = mb_substr(trim((string) ($input['button' . $i . '_text'] ?? '')), 0, 64);
        $url = trim((string) ($input['button' . $i . '_url'] ?? ''));
        if ($text === '' && $url === '') continue;
        if ($text === '' || $url === '') {
            throw new InvalidArgumentException('Button ' . $i . ' needs both text and link.');
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)) {
            throw new InvalidArgumentException('Button ' . $i . ' link must be a valid HTTP/HTTPS URL.');
        }
        $buttons[] = ['text' => $text, 'url' => $url];
    }
    $extra = $useTyped ? [] : (preg_split('/\r\n|\r|\n/', (string)($input['buttons_extra'] ?? '')) ?: []);
    foreach ($extra as $line) {
        if (count($buttons) >= 8) break;
        [$text, $url] = array_pad(explode('|', $line, 2), 2, ''); $text = mb_substr(trim($text), 0, 64); $url = trim($url);
        if ($text === '' && $url === '') continue;
        if ($text === '' || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https://~i', $url)) throw new InvalidArgumentException('Each additional button must be: Button text | https://link');
        $buttons[] = ['text'=>$text,'url'=>$url];
    }
    if (!empty($input['share_enabled']) && count($buttons) < 8) {
        $shareUrl = trim((string)($input['share_url'] ?? ''));
        $shareText = mb_substr(trim((string)($input['share_text'] ?? '')), 0, 500);
        $label = mb_substr(trim((string)($input['share_button_text'] ?? '')) ?: '📤 Share', 0, 64);
        if ($shareUrl === '') {
            /* Groups and channels cannot hold web_app buttons, so Share opens the
               bot (t.me/<bot>?start=share). The reader becomes a subscriber and
               gets their OWN invite card with a Share button — Telegram's Share
               Message dialog, people only, referral kept. The old link share
               credited nobody. */
            require_once __DIR__ . '/learnify/bot_functions.php';
            $buttons[] = ['text' => $label, 'url' => waizBotShareDeepLink((string) ($input['bot'] ?? 'learnify'))];
        } else {
            // A custom link the operator typed keeps the plain link share.
            if ($shareText === '') $shareText = trim((string) ($input['title'] ?? ''));
            if (!filter_var($shareUrl, FILTER_VALIDATE_URL) || !preg_match('~^https://~i', $shareUrl)) {
                throw new InvalidArgumentException('The share link must be a valid HTTPS address.');
            }
            $buttons[] = ['text' => $label, 'url' => 'https://t.me/share/url?url=' . rawurlencode($shareUrl) . '&text=' . rawurlencode($shareText)];
        }
    }
    return $buttons;
}

function telegramAnnouncementReplyMarkup(array $buttons): ?array {
    $row = [];
    foreach (array_slice($buttons, 0, 8) as $button) {
        $text = mb_substr(trim((string) ($button['text'] ?? '')), 0, 64);
        $url = trim((string) ($button['url'] ?? ''));
        if ($text !== '' && filter_var($url, FILTER_VALIDATE_URL) && preg_match('~^https?://~i', $url)) {
            $row[] = ['text' => $text, 'url' => $url];
        }
    }
    // Telegram CTA buttons are intentionally full-width and vertical. One
    // button per keyboard row is easier to scan and tap on mobile.
    return $row ? ['inline_keyboard' => array_map(static fn(array $button): array => [$button], $row)] : null;
}

function telegramAnnouncementSendPayload(array $payload): array {
    if (!function_exists('waizBotApi') || !function_exists('waizBotEscape')) {
        return ['success' => false, 'sent' => 0, 'failed' => [['chat_id' => 0, 'message' => 'Telegram bot functions are not loaded.']]];
    }
    // ONE broadcast = ONE bot. The composer names it; without a name we fall back
    // to this app's own bot. Sending the same post through a second bot would
    // double-deliver it to anyone subscribed to both, so we never iterate bots.
    $botSlug = (string) ($payload['bot'] ?? '');
    if ($botSlug === '' || !isset(waizBotRegistry()[$botSlug])) $botSlug = waizBotDefaultSlug();
    if (waizBotToken($botSlug) === '') {
        return ['success' => false, 'sent' => 0, 'failed' => [['chat_id' => 0, 'message' => 'That bot has no API token configured.']]];
    }
    $sendVia = static fn(string $method, array $params) => waizBotApiFor($botSlug, $method, $params);
    // The day {date} names: the schedule's own day when the worker sends a scheduled post (2026-11-29).
    $tokenDay = null;
    if (trim((string) ($payload['token_day'] ?? '')) !== '') { try { $tokenDay = new DateTimeImmutable((string) $payload['token_day'], new DateTimeZone('Asia/Manila')); } catch (Throwable $e) { $tokenDay = null; } }
    $title = mb_substr(telegramAnnouncementDateTokens(trim((string) ($payload['title'] ?? '')), null, $tokenDay), 0, 160);
    $description = mb_substr(telegramAnnouncementDateTokens(trim((string) ($payload['description'] ?? '')), null, $tokenDay), 0, 3000);
    $targetIds = $payload['target_ids'] ?? [];
    $targetIds = is_array($targetIds) ? array_values(array_unique(array_filter(array_map('intval', $targetIds)))) : [];
    if ($title === '' || !$targetIds) {
        return ['success' => false, 'sent' => 0, 'failed' => [['chat_id' => 0, 'message' => 'Title and destination are required.']]];
    }
    $mediaUrl = trim((string) ($payload['media_url'] ?? ''));
    $mediaKind = (string) ($payload['media_kind'] ?? '');
    $mediaMime = (string) ($payload['media_mime'] ?? '');
    $mediaItems = is_array($payload['media_items'] ?? null) ? $payload['media_items'] : [];
    if (!$mediaItems && $mediaUrl !== '') $mediaItems = [['url'=>$mediaUrl,'kind'=>$mediaKind,'mime'=>$mediaMime]];
    $mediaItems = array_values(array_filter(array_slice($mediaItems, 0, 5), static fn($m) => is_array($m) && trim((string)($m['url'] ?? '')) !== ''));
    // A live ranking picture ("live:rank:<app>", 2026-11-29) is drawn now (or the one from the last 10 minutes is used
    // again); when it cannot be drawn the post goes without it.
    require_once __DIR__ . '/shared/live-media.php';
    $mediaItems = waizLiveMediaApply($mediaItems, 'url');
    $buttons = is_array($payload['buttons'] ?? null) ? $payload['buttons'] : [];
    $reply = telegramAnnouncementReplyMarkup($buttons);
    $allowed = [];
    foreach (getBotBroadcastChats($botSlug) as $row) {
        if (!empty($row['active']) && !empty($row['can_post'])) $allowed[(int) $row['chat_id']] = $row;
    }
    $sendTargetIds = $targetIds;
    $linkedCovered = [];
    $selectedLookup = array_fill_keys($targetIds, true);
    foreach ($targetIds as $possibleChannelId) {
        if (($allowed[$possibleChannelId]['chat_type'] ?? '') !== 'channel') continue;
        $channelInfo = $sendVia('getChat', ['chat_id' => $possibleChannelId]);
        $linkedId = (int) ($channelInfo['linked_chat_id'] ?? 0);
        if ($linkedId !== 0 && isset($selectedLookup[$linkedId])) {
            $sendTargetIds = array_values(array_filter($sendTargetIds, static fn(int $id): bool => $id !== $linkedId));
            $linkedCovered[$linkedId] = $possibleChannelId;
        }
    }
    $sent = 0;
    $failed = [];
    // What Telegram created, per chat: the post can then be pinned, edited,
    // deleted or copied later (Manage post).
    $messageIds = [];
    foreach ($sendTargetIds as $targetId) {
        if (!isset($allowed[$targetId])) {
            $failed[] = ['chat_id' => $targetId, 'message' => 'Bot is not an active administrator.'];
            continue;
        }
        $safeDesc = $mediaItems ? mb_substr($description, 0, 800) : $description;
        $caption = '<b>' . waizBotEscape($title) . '</b>' . ($safeDesc !== '' ? "\n\n" . waizBotEscape($safeDesc) : '');
        $params = ['chat_id' => $targetId, 'parse_mode' => 'HTML'];
        if ($reply !== null) $params['reply_markup'] = $reply;
        if (count($mediaItems) > 1) {
            $albumable = static fn(array $item): bool => (($item['kind'] ?? '') === 'video' || str_starts_with((string)($item['mime'] ?? ''), 'video/'))
                || (($item['kind'] ?? '') === 'image' && ($item['mime'] ?? '') !== 'image/gif');
            if (count(array_filter($mediaItems, static function ($item) use ($albumable): bool { return is_array($item) && $albumable($item); })) === count($mediaItems)) {
                require_once __DIR__ . '/shared/bot-cards.php';
                $albumMedia = array_map(static fn(array $item): array => [
                    'path' => trim((string)$item['url']),
                    'type' => (($item['kind'] ?? '') === 'video' || str_starts_with((string)($item['mime'] ?? ''), 'video/')) ? 'video' : 'image',
                ], $mediaItems);
                $albumCaption = $reply === null && mb_strlen($caption) <= 1024 ? $caption : '';
                [$albumMethod, $albumParams] = waizCardAlbumRequest(['chat_id' => $targetId], $albumMedia, $albumCaption);
                $albumResult = $sendVia($albumMethod, $albumParams);
                if (!is_array($albumResult) || !$albumResult) {
                    error_log('Telegram media album refused for ' . $botSlug . ' ' . $targetId . '; falling back to individual media sends.');
                } else {
                    $albumFirst = (int)($albumResult[0]['message_id'] ?? 0);
                    if ($reply !== null || $albumCaption === '') {
                        $finalParams = ['chat_id'=>$targetId,'text'=>$caption,'parse_mode'=>'HTML','link_preview_options'=>['is_disabled'=>true]];
                        if ($reply !== null) $finalParams['reply_markup'] = $reply;
                        $finalResult = $sendVia('sendMessage', $finalParams);
                        if ($finalResult === null) {
                            $failed[] = ['chat_id'=>$targetId,'message'=>'The media album was sent, but Telegram rejected its caption or buttons.'];
                            continue;
                        }
                        $messageIds[$targetId] = $albumFirst ?: (int)($finalResult['message_id'] ?? 0);
                    } else {
                        $messageIds[$targetId] = $albumFirst;
                    }
                    $sent++;
                    continue;
                }
            }
            $allMediaSent = true;
            foreach ($mediaItems as $item) {
                $itemUrl = trim((string)$item['url']); $itemKind = (string)($item['kind'] ?? ''); $itemMime = (string)($item['mime'] ?? '');
                $mediaParams = ['chat_id' => $targetId];
                // Every video as a playable VIDEO, never a downloadable file: our own
                // .mov/.mp4 is uploaded by waizBotVideoPayload (it used to go by
                // sendDocument whenever the type was not exactly video/mp4).
                if ($itemKind === 'video' || str_starts_with($itemMime, 'video/')) { $mediaParams = function_exists('waizBotVideoPayload') ? waizBotVideoPayload($itemUrl, $mediaParams) : $mediaParams + ['video'=>$itemUrl,'supports_streaming'=>true]; $mediaMethod='sendVideo'; }
                elseif ($itemMime === 'image/gif') { $mediaParams['animation']=$itemUrl; $mediaMethod='sendAnimation'; }
                elseif (in_array($itemMime, ['image/jpeg','image/png','image/webp'], true)) { $mediaParams['photo']=$itemUrl; $mediaMethod='sendPhoto'; }
                else { $mediaParams['document']=$itemUrl; $mediaMethod='sendDocument'; }
                if ($sendVia($mediaMethod, $mediaParams) === null) { $allMediaSent = false; break; }
            }
            $finalParams = ['chat_id'=>$targetId,'text'=>$caption,'parse_mode'=>'HTML','link_preview_options'=>['is_disabled'=>true]];
            if ($reply !== null) $finalParams['reply_markup'] = $reply;
            $finalResult = $allMediaSent ? $sendVia('sendMessage', $finalParams) : null;
            if ($finalResult === null) {
                $failed[] = ['chat_id'=>$targetId,'message'=>'Telegram rejected one or more announcement media items.'];
            } else { $sent++; $messageIds[$targetId] = (int) ($finalResult['message_id'] ?? 0); }
            continue;
        }
        if ($mediaItems) {
            $only = $mediaItems[0]; $mediaUrl = trim((string)$only['url']); $mediaKind = (string)($only['kind'] ?? ''); $mediaMime = (string)($only['mime'] ?? '');
            $params['caption'] = $caption;
            if ($mediaKind === 'video' || str_starts_with($mediaMime, 'video/')) {
                // A playable VIDEO, never a downloadable file (see waizBotVideoPayload).
                $params = function_exists('waizBotVideoPayload') ? waizBotVideoPayload($mediaUrl, $params) : $params + ['video' => $mediaUrl, 'supports_streaming' => true];
                $method = 'sendVideo';
            } elseif ($mediaMime === 'image/gif') {
                $params['animation'] = $mediaUrl; $method = 'sendAnimation';
            } elseif (!empty($only['live']) && function_exists('waizBotPhotoPayload')) {
                // Our own freshly drawn ranking picture goes as the file itself.
                $params = waizBotPhotoPayload($mediaUrl, $params); $method = 'sendPhoto';
            } elseif (in_array($mediaMime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $params['photo'] = $mediaUrl; $method = 'sendPhoto';
            } else {
                $params['document'] = $mediaUrl; $method = 'sendDocument';
            }
        } else {
            $params['text'] = $caption;
            $params['link_preview_options'] = ['is_disabled' => true];
            $method = 'sendMessage';
        }
        $result = $sendVia($method, $params);
        if ($result !== null) { $sent++; $messageIds[$targetId] = (int) ($result['message_id'] ?? 0); }
        else $failed[] = ['chat_id' => $targetId, 'message' => 'Telegram rejected the post. Check bot permissions.'];
    }
    $failedChatIds = array_map(static fn($f) => (int)($f['chat_id'] ?? 0), $failed);
    $sentChatIds = array_values(array_diff($sendTargetIds, $failedChatIds));
    $coveredChatIds = [];
    foreach ($linkedCovered as $discussionId => $channelId) {
        if (in_array((int)$channelId, $sentChatIds, true)) $coveredChatIds[] = (int)$discussionId;
    }
    return [
        'success' => $sent > 0 && !$failed,
        'sent' => $sent,
        'sent_chat_ids' => $sentChatIds,
        'message_ids' => $messageIds,
        'covered_chat_ids' => $coveredChatIds,
        'linked_covered' => count($linkedCovered),
        'linked_pairs' => $linkedCovered,
        'failed' => $failed,
        'message' => $sent . ' Telegram post' . ($sent === 1 ? '' : 's') . ' sent.',
    ];
}

function createTelegramAnnouncement(array $data, ?int $adminId = null): array {
    $db = getDB();
    ensureTelegramAnnouncementsSchema($db);
    $title = mb_substr(trim((string) ($data['title'] ?? '')), 0, 160);
    $description = mb_substr(trim((string) ($data['description'] ?? '')), 0, 3000);
    $targetIds = $data['target_ids'] ?? [];
    $targetIds = is_array($targetIds) ? array_values(array_unique(array_filter(array_map('intval', $targetIds)))) : [];
    $buttons = is_array($data['buttons'] ?? null) ? $data['buttons'] : [];
    $mediaItems = is_array($data['media_items'] ?? null) ? array_values(array_filter($data['media_items'], static fn($m) => is_array($m) && trim((string)($m['url'] ?? '')) !== '')) : [];
    if (count($mediaItems) > 5) return ['success'=>false,'message'=>'A Telegram post can include up to 5 media files.'];
    $scheduledAt = trim((string) ($data['scheduled_at'] ?? ''));
    $deliveryMode = (string)($data['delivery_mode'] ?? ($scheduledAt!==''?'once':'now'));
    $scheduleType = $deliveryMode==='weekly' ? 'weekly' : 'once';
    $weeklyDays = is_array($data['weekly_days'] ?? null) ? $data['weekly_days'] : [];
    $scheduleTime = trim((string)($data['schedule_time'] ?? ''));
    $status = 'scheduled';
    if ($title === '' || !$targetIds) return ['success' => false, 'message' => 'Add a title and select at least one destination.'];
    $announcementBot=(string)($data['bot']??'');
    if($announcementBot===''||!function_exists('waizBotRegistry')||!isset(waizBotRegistry()[$announcementBot]))$announcementBot=function_exists('waizBotDefaultSlug')?waizBotDefaultSlug():'learnify';
    // Only chats where THIS bot is a verified poster may be selected, so a post
    // can never be scheduled through a bot that has no access to the channel.
    $allowedIds=[];foreach(getBotBroadcastChats($announcementBot) as $chat){if(!empty($chat['active'])&&!empty($chat['can_post']))$allowedIds[]=(int)$chat['chat_id'];}
    $invalidTargets=array_values(array_diff($targetIds,$allowedIds));
    if($invalidTargets)return ['success'=>false,'message'=>'One or more selected destinations are not verified for @'.(function_exists('waizBotUsername')?waizBotUsername($announcementBot):$announcementBot).'. Sync the bot and select only destinations marked Ready.'];
    $scheduleSql = null;
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
    if ($deliveryMode === 'weekly') {
        $next = telegramAnnouncementNextWeekly($weeklyDays, $scheduleTime);
        if (!$next) return ['success' => false, 'message' => 'Choose at least one weekly day and a valid custom time.'];
        $scheduleSql = $next->format('Y-m-d H:i:s');
    } elseif ($deliveryMode === 'once') {
        if ($scheduledAt === '') return ['success'=>false,'message'=>'Choose the exact date and time for this scheduled announcement.'];
        try { $chosen=new DateTimeImmutable($scheduledAt,new DateTimeZone('Asia/Manila')); } catch(Throwable $e) { return ['success'=>false,'message'=>'Enter a valid schedule date and time.']; }
        if ($chosen <= $now) return ['success'=>false,'message'=>'Scheduled time must be in the future (Asia/Manila).'];
        $scheduleSql=$chosen->format('Y-m-d H:i:s');
    } elseif ($deliveryMode === 'now') {
        $scheduleSql=$now->format('Y-m-d H:i:s');
    } else {
        return ['success'=>false,'message'=>'Choose Send now, Schedule once, or Repeat weekly.'];
    }
    $db->prepare("INSERT INTO waiz_telegram_announcements
        (title, bot, description, media_url, media_kind, media_mime, media_json, buttons_json, target_ids_json, status, scheduled_at, schedule_type, weekly_days_json, schedule_time, created_by, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())")
       ->execute([
           $title, $announcementBot, $description,
           (string) ($data['media_url'] ?? ''), (string) ($data['media_kind'] ?? ''), (string) ($data['media_mime'] ?? ''), json_encode($mediaItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
           json_encode($buttons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
           json_encode($targetIds),
           $status, $scheduleSql, $scheduleType, json_encode(array_values($weeklyDays)), $scheduleType === 'weekly' ? $scheduleTime : null, $adminId,
       ]);
    return ['success' => true, 'id' => (int) $db->lastInsertId(), 'message' => $deliveryMode==='now' ? 'Telegram announcement queued for immediate sending.' : 'Telegram announcement scheduled.'];
}

function updateTelegramAnnouncement(int $id, array $data, ?int $adminId = null): array {
    if ($id <= 0) return ['success' => false, 'message' => 'Invalid announcement.'];
    $db = getDB(); ensureTelegramAnnouncementsSchema($db);
    $exists = $db->prepare("SELECT id, bot, media_url, media_kind, media_mime, media_json FROM waiz_telegram_announcements WHERE id=? AND status IN ('scheduled','failed','draft','cancelled')");
    $exists->execute([$id]); $old = $exists->fetch(PDO::FETCH_ASSOC);
    if (!$old) return ['success' => false, 'message' => 'Only pending announcements can be edited.'];
    $data += ['bot'=>(string)($old['bot'] ?? ''), 'media_url'=>$old['media_url'], 'media_kind'=>$old['media_kind'], 'media_mime'=>$old['media_mime'], 'media_items'=>json_decode((string)($old['media_json'] ?? '[]'), true) ?: []];
    // BUILD THE REPLACEMENT BEFORE DESTROYING THE ORIGINAL.
    //
    // This used to delete the old row first and lean on a transaction to undo
    // that if the rebuild was rejected. It could not: createTelegramAnnouncement
    // runs CREATE TABLE / ALTER TABLE through its ensure* helpers, and DDL forces
    // an implicit COMMIT in MySQL. The transaction was therefore already closed
    // by the time the code reached commit() (which threw "There is no active
    // transaction", so every edit reported a hard failure) or rollBack() — where
    // it meant a rejected edit deleted the schedule for good.
    //
    // Creating first needs no transaction to be safe: if the new row cannot be
    // built, the original is still standing and untouched.
    $res = createTelegramAnnouncement($data, $adminId);
    if (empty($res['success'])) return $res;
    $new = (int) $res['id'];
    // Preserve the card identity so edit/delete links never become stale. Both
    // rows exist right now, so the old id must be freed before it is reused.
    $db->prepare('DELETE FROM waiz_telegram_announcement_deliveries WHERE announcement_id=?')->execute([$id]);
    $db->prepare('DELETE FROM waiz_telegram_announcements WHERE id=?')->execute([$id]);
    $db->prepare('UPDATE waiz_telegram_announcements SET id=? WHERE id=?')->execute([$id, $new]);
    $res['id'] = $id;
    return $res;
}

function cancelTelegramAnnouncement(int $id): array {
    $db=getDB(); ensureTelegramAnnouncementsSchema($db);
    $st=$db->prepare("UPDATE waiz_telegram_announcements SET status='cancelled', updated_at=NOW() WHERE id=? AND status IN ('scheduled','failed','draft')");
    $st->execute([$id]);
    return $st->rowCount() ? ['success'=>true,'message'=>'Scheduled announcement cancelled.'] : ['success'=>false,'message'=>'This announcement cannot be cancelled.'];
}

function deleteTelegramAnnouncement(int $id): array {
    $db=getDB(); ensureTelegramAnnouncementsSchema($db);
    $db->prepare("DELETE FROM waiz_telegram_announcement_deliveries WHERE announcement_id=? AND EXISTS (SELECT 1 FROM waiz_telegram_announcements WHERE id=? AND status IN ('draft','scheduled','failed','cancelled'))")->execute([$id,$id]);
    $st=$db->prepare("DELETE FROM waiz_telegram_announcements WHERE id=? AND status IN ('draft','scheduled','failed','cancelled')");
    $st->execute([$id]);
    return $st->rowCount()?['success'=>true,'message'=>'Announcement deleted.']:['success'=>false,'message'=>'Sent or sending announcements cannot be deleted.'];
}

function listTelegramAnnouncements(int $limit = 20): array {
    $db = getDB();
    ensureTelegramAnnouncementsSchema($db);
    // A worker interruption must not leave a schedule permanently locked with
    // no Edit/Delete controls. Recover stale claims into a manageable state.
    $db->exec("UPDATE waiz_telegram_announcements SET status=IF(attempt_count<4,'scheduled','failed'),scheduled_at=IF(attempt_count<4,NOW(),scheduled_at),error_text='Previous delivery was interrupted; the safe retry worker recovered it.',updated_at=NOW() WHERE status='sending' AND updated_at < DATE_SUB(NOW(),INTERVAL 10 MINUTE)");
    $limit = max(1, min(100, $limit));
    $rows = $db->query("SELECT * FROM waiz_telegram_announcements ORDER BY COALESCE(scheduled_at, created_at) DESC, id DESC LIMIT {$limit}")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as &$row) {
        $row['buttons'] = json_decode((string) ($row['buttons_json'] ?? '[]'), true) ?: [];
        $row['target_ids'] = json_decode((string) ($row['target_ids_json'] ?? '[]'), true) ?: [];
        $row['weekly_days'] = json_decode((string) ($row['weekly_days_json'] ?? '[]'), true) ?: [];
        $row['media_items'] = json_decode((string) ($row['media_json'] ?? '[]'), true) ?: [];
        unset($row['buttons_json'], $row['target_ids_json']);
    }
    unset($row);
    return $rows;
}

function telegramAnnouncementSchedulerHealth(): array {
    $db=getDB(); ensureTelegramAnnouncementsSchema($db);
    $row=$db->query("SELECT *,TIMESTAMPDIFF(SECOND,last_finished_at,NOW()) AS seconds_since_finish FROM waiz_telegram_scheduler_health WHERE id=1")->fetch(PDO::FETCH_ASSOC)?:[];
    $overdue=(int)$db->query("SELECT COUNT(*) FROM waiz_telegram_announcements WHERE status='scheduled' AND scheduled_at IS NOT NULL AND scheduled_at < DATE_SUB(NOW(),INTERVAL 2 MINUTE)")->fetchColumn();
    return ['last_started_at'=>$row['last_started_at']??null,'last_finished_at'=>$row['last_finished_at']??null,'seconds_since_finish'=>isset($row['seconds_since_finish'])?(int)$row['seconds_since_finish']:null,'last_processed'=>(int)($row['last_processed']??0),'last_error'=>$row['last_error']??null,'overdue'=>$overdue,'healthy'=>!empty($row['last_finished_at'])&&(int)($row['seconds_since_finish']??999999)<=180&&$overdue===0];
}


function processTelegramScheduledAnnouncements(int $limit = 5, ?int $onlyId = null): array {
    if (!function_exists('waizBotApi')) return ['success'=>false,'processed'=>0,'message'=>'Telegram bot functions are not loaded.'];
    $db=getDB(); ensureTelegramAnnouncementsSchema($db);
    $db->exec("INSERT INTO waiz_telegram_scheduler_health(id,last_started_at,last_error) VALUES(1,NOW(),NULL) ON DUPLICATE KEY UPDATE last_started_at=NOW(),last_error=NULL");
    $lock=$db->query("SELECT GET_LOCK('waiz_tg_ann_scheduler',0)")->fetchColumn();
    if((int)$lock!==1)return ['success'=>true,'processed'=>0,'message'=>'Scheduler is already running.'];
    $processed=0;$workerError=null;
    try{
        $where=$onlyId!==null?"status='scheduled' AND scheduled_at IS NOT NULL AND scheduled_at<=NOW() AND id=?":"status='scheduled' AND scheduled_at IS NOT NULL AND scheduled_at<=NOW()";
        $stmt=$db->prepare("SELECT * FROM waiz_telegram_announcements WHERE {$where} ORDER BY scheduled_at,id LIMIT ?");
        $bind=1;if($onlyId!==null)$stmt->bindValue($bind++,$onlyId,PDO::PARAM_INT);$stmt->bindValue($bind,max(1,min(20,$limit)),PDO::PARAM_INT);$stmt->execute();
        foreach($stmt->fetchAll(PDO::FETCH_ASSOC)?:[] as $row){
            $id=(int)$row['id'];
            $claim=$db->prepare("UPDATE waiz_telegram_announcements SET status='sending',attempt_count=attempt_count+1,last_attempt_at=NOW(),updated_at=NOW() WHERE id=? AND status='scheduled'");
            $claim->execute([$id]);if($claim->rowCount()!==1)continue;
            try{
                $targets=array_values(array_unique(array_filter(array_map('intval',json_decode((string)($row['target_ids_json']??'[]'),true)?:[]))));
                $seed=$db->prepare("INSERT IGNORE INTO waiz_telegram_announcement_deliveries(announcement_id,chat_id,status,updated_at) VALUES(?,?,'pending',NOW())");
                foreach($targets as $chatId)$seed->execute([$id,$chatId]);
                $sentSt=$db->prepare("SELECT chat_id FROM waiz_telegram_announcement_deliveries WHERE announcement_id=? AND status='sent'");$sentSt->execute([$id]);
                $already=array_map('intval',$sentSt->fetchAll(PDO::FETCH_COLUMN)?:[]);$remaining=array_values(array_diff($targets,$already));
                $res=['success'=>true,'sent'=>0,'failed'=>[],'sent_chat_ids'=>[],'covered_chat_ids'=>[],'message'=>'Already delivered.'];
                if($remaining){
                    $res=telegramAnnouncementSendPayload(['bot'=>(string)($row['bot']??''),'title'=>$row['title'],'description'=>$row['description'],'media_url'=>$row['media_url'],'media_kind'=>$row['media_kind'],'media_mime'=>$row['media_mime'],'media_items'=>json_decode((string)($row['media_json']??'[]'),true)?:[],'buttons'=>json_decode((string)($row['buttons_json']??'[]'),true)?:[],'target_ids'=>$remaining,'token_day'=>(string)($row['scheduled_at']??'')]);
                }
                $delivered=array_values(array_unique(array_merge(array_map('intval',$res['sent_chat_ids']??[]),array_map('intval',$res['covered_chat_ids']??[]))));
                /* Keep the message id Telegram just created: it is what makes
                   Manage post (pin, edit, delete, copy) possible afterwards. */
                $messageIds=array_map('intval',(array)($res['message_ids']??[]));
                $markSent=$db->prepare("UPDATE waiz_telegram_announcement_deliveries SET status='sent',attempts=attempts+1,sent_at=NOW(),error_text=NULL,message_id=IF(?>0,?,message_id),updated_at=NOW() WHERE announcement_id=? AND chat_id=?");
                foreach($delivered as $chatId){$mid=(int)($messageIds[$chatId]??0);$markSent->execute([$mid,$mid,$id,$chatId]);}
                $failureByChat=[];foreach(($res['failed']??[]) as $failure)$failureByChat[(int)($failure['chat_id']??0)]=(string)($failure['message']??'Telegram delivery failed.');
                $markFailed=$db->prepare("UPDATE waiz_telegram_announcement_deliveries SET status='failed',attempts=attempts+1,error_text=?,updated_at=NOW() WHERE announcement_id=? AND chat_id=? AND status<>'sent'");
                foreach(array_diff($remaining,$delivered) as $chatId)$markFailed->execute([mb_substr($failureByChat[$chatId]??'Telegram did not confirm delivery.',0,500),$id,$chatId]);
                $counts=$db->prepare("SELECT COALESCE(SUM(status='sent'),0) sent,COALESCE(SUM(status<>'sent'),0) failed FROM waiz_telegram_announcement_deliveries WHERE announcement_id=?");$counts->execute([$id]);$countRow=$counts->fetch(PDO::FETCH_ASSOC)?:[];
                $sentCount=(int)($countRow['sent']??0);$failedCount=(int)($countRow['failed']??0);$allDelivered=count($targets)>0&&$sentCount===count($targets);
                $isWeekly=($row['schedule_type']??'once')==='weekly';$next=$isWeekly&&$allDelivered?telegramAnnouncementNextWeekly(json_decode((string)($row['weekly_days_json']??'[]'),true)?:[],(string)($row['schedule_time']??'')):null;
                $attempt=(int)($row['attempt_count']??0)+1;$error=implode(' | ',array_values($failureByChat));if($error==='')$error=$allDelivered?'':(string)($res['message']??'Telegram delivery was not confirmed.');
                if($allDelivered&&$isWeekly&&$next){
                    $db->prepare("UPDATE waiz_telegram_announcements SET status='scheduled',scheduled_at=?,last_sent_at=NOW(),sent_at=NOW(),sent_count=?,failed_count=0,error_text=NULL,attempt_count=0,updated_at=NOW() WHERE id=?")->execute([$next->format('Y-m-d H:i:s'),$sentCount,$id]);
                    $db->prepare("DELETE FROM waiz_telegram_announcement_deliveries WHERE announcement_id=?")->execute([$id]);
                }elseif($allDelivered){
                    $db->prepare("UPDATE waiz_telegram_announcements SET status='sent',sent_at=NOW(),last_sent_at=NOW(),sent_count=?,failed_count=0,error_text=NULL,updated_at=NOW() WHERE id=?")->execute([$sentCount,$id]);
                }elseif($attempt<4){
                    $delays=[1=>1,2=>5,3=>15];$delay=$delays[$attempt]??15;
                    $db->prepare("UPDATE waiz_telegram_announcements SET status='scheduled',scheduled_at=DATE_ADD(NOW(),INTERVAL ? MINUTE),sent_count=?,failed_count=?,error_text=?,updated_at=NOW() WHERE id=?")->execute([$delay,$sentCount,$failedCount,mb_substr($error,0,1000),$id]);
                }else{
                    $db->prepare("UPDATE waiz_telegram_announcements SET status='failed',sent_count=?,failed_count=?,error_text=?,updated_at=NOW() WHERE id=?")->execute([$sentCount,$failedCount,mb_substr($error,0,1000),$id]);
                }
                $processed++;
            }catch(Throwable $rowError){
                $db->prepare("UPDATE waiz_telegram_announcements SET status=IF(attempt_count<4,'scheduled','failed'),scheduled_at=IF(attempt_count<4,DATE_ADD(NOW(),INTERVAL 5 MINUTE),scheduled_at),error_text=?,updated_at=NOW() WHERE id=?")->execute([mb_substr($rowError->getMessage(),0,1000),$id]);
                $workerError=$rowError->getMessage();$processed++;
            }
        }
    }catch(Throwable $e){$workerError=$e->getMessage();}
    finally{try{$db->query("SELECT RELEASE_LOCK('waiz_tg_ann_scheduler')");}catch(Throwable $e){}}
    $health=$db->prepare("UPDATE waiz_telegram_scheduler_health SET last_finished_at=NOW(),last_processed=?,last_error=? WHERE id=1");$health->execute([$processed,$workerError?mb_substr($workerError,0,1000):null]);
    return ['success'=>$workerError===null,'processed'=>$processed,'message'=>$workerError?:'Scheduler completed.','health'=>telegramAnnouncementSchedulerHealth(),'announcements'=>listTelegramAnnouncements(20)];
}
}


function getAnnouncement(): array {
    $row = null;
    try {
        $db = getDB();
        ensureAnnouncementSchema($db);
        $row = $db->query("SELECT * FROM waiz_announcement WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $row = null;
    }
    $mobile = $row ? json_decode((string) ($row['layout_mobile'] ?? '[]'), true) : [];
    $desktop = $row ? json_decode((string) ($row['layout_desktop'] ?? '[]'), true) : [];
    require_once __DIR__ . '/shared/popup-fx.php';
    return [
        'enabled' => $row ? ((int) $row['enabled'] === 1) : false,
        'title' => $row ? (string) ($row['title'] ?? '') : '',
        'layout_mobile' => is_array($mobile) ? $mobile : [],
        'layout_desktop' => is_array($desktop) ? $desktop : [],
        // Popup Studio effects (2026-11-26): animations, modal effect, burst, close button (shared/popup-fx.php).
        'fx' => waizSanitizePopupFx($row['fx'] ?? null),
        'updated_at' => $row['updated_at'] ?? null,
        'version' => ($row && !empty($row['updated_at'])) ? (string) strtotime((string) $row['updated_at']) : '0',
    ];
}

function saveAnnouncement(bool $enabled, string $title, mixed $mobile, mixed $desktop, mixed $fx = null): array {
    try {
        $db = getDB();
        ensureAnnouncementSchema($db);
        require_once __DIR__ . '/shared/popup-fx.php';
        waizPopupFxEnsureColumn($db, 'waiz_announcement');
        $m = waizSanitizeAnnouncementLayout($mobile);
        $d = waizSanitizeAnnouncementLayout($desktop);
        $stmt = $db->prepare("
            INSERT INTO waiz_announcement (id, enabled, title, layout_mobile, layout_desktop, fx, updated_at)
            VALUES (1, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                enabled = VALUES(enabled), title = VALUES(title),
                layout_mobile = VALUES(layout_mobile), layout_desktop = VALUES(layout_desktop),
                fx = COALESCE(VALUES(fx), fx), updated_at = NOW()
        ");
        // A caller that does not send effects (the older builder) keeps the saved ones.
        $stmt->execute([
            $enabled ? 1 : 0,
            mb_substr($title, 0, 160),
            json_encode($m, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            json_encode($d, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            $fx === null ? null : json_encode(waizSanitizePopupFx($fx), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Could not save the announcement.'];
    }
    if (function_exists('logDashboardActivity')) {
        try { logDashboardActivity('announcement_saved', 'waiz_announcement', '1', 'Updated announcement modal.'); } catch (Throwable $e) {}
    }
    return ['success' => true, 'message' => 'Announcement saved.'] + getAnnouncement();
}

// Store an uploaded image/video into uploads/announcements and return its web URL.
function saveAnnouncementMediaUpload(array $file): array {
    $dir = __DIR__ . '/uploads/announcements';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return ['success' => false, 'message' => 'Could not create the uploads/announcements folder on the server. Set the uploads folder to be writable (chmod 755 or 775).'];
    }
    if (!is_writable($dir)) {
        return ['success' => false, 'message' => 'The uploads/announcements folder is not writable. Set it to chmod 755 or 775 in your host File Manager.'];
    }
    $res = saveUploadedProofMedia($file, $dir, 'ann', 26214400);
    if (empty($res['ok'])) {
        return ['success' => false, 'message' => $res['msg'] ?? 'Upload failed.'];
    }
    return [
        'success' => true,
        // Root-absolute so it resolves from the dashboard (root) AND the mini app
        // (/app/), which is where the popup actually renders. See
        // waizSanitizeAnnouncementMediaUrl().
        'url' => '/uploads/announcements/' . basename((string) $res['path']),
        'kind' => ($res['proof_type'] ?? 'image'),
        'mime' => function_exists('mime_content_type') ? ((string) @mime_content_type((string) $res['path'])) : '',
        'size' => (int) (@filesize((string) $res['path']) ?: 0),
    ];
}

// ===== TRICKS / BOOST POINTS (dashboard management; the mini app reads them) =====
// Keep the schema + block sanitizer in sync with the app copy in app/functions.php.
function ensureTricksSchema(?PDO $db = null): void {
    static $done = false;
    if ($done) return;
    $db = $db ?: getDB();
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_tricks (
            id INT(11) NOT NULL AUTO_INCREMENT,
            title VARCHAR(160) NOT NULL DEFAULT '',
            short_desc VARCHAR(300) NOT NULL DEFAULT '',
            blocks LONGTEXT DEFAULT NULL,
            card_mode VARCHAR(16) NOT NULL DEFAULT 'post',
            link_url VARCHAR(500) NOT NULL DEFAULT '',
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_tricks_active (active, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // Self-healing migration for installs created before layout modes existed.
        $cols = $db->query("SHOW COLUMNS FROM waiz_tricks")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (!in_array('card_mode', $cols, true)) {
            $db->exec("ALTER TABLE waiz_tricks ADD COLUMN card_mode VARCHAR(16) NOT NULL DEFAULT 'post' AFTER blocks");
        }
        if (!in_array('link_url', $cols, true)) {
            $db->exec("ALTER TABLE waiz_tricks ADD COLUMN link_url VARCHAR(500) NOT NULL DEFAULT '' AFTER card_mode");
        }
        $done = true;
    } catch (Throwable $e) { /* fail-open */ }
}

function waizTricksHref(string $v): string {
    $v = trim($v);
    if ($v === '') return '';
    if (preg_match('~^https?://~i', $v)) return mb_substr($v, 0, 400);
    if (preg_match('~^[A-Za-z0-9_./?=&#%+-]+$~', $v)) return mb_substr($v, 0, 200); // internal relative link
    return '';
}

function waizSanitizeTricksBlocks(mixed $blocks): array {
    if (is_string($blocks)) $blocks = json_decode($blocks, true);
    if (!is_array($blocks)) return [];
    $out = [];
    foreach ($blocks as $b) {
        if (!is_array($b)) continue;
        $type = (string) ($b['type'] ?? '');
        if (!in_array($type, ['heading', 'text', 'image', 'video', 'button'], true)) continue;
        $clean = ['type' => $type];
        if ($type === 'heading' || $type === 'text') {
            $clean['text'] = mb_substr((string) ($b['text'] ?? ''), 0, $type === 'heading' ? 160 : 4000);
            if (trim($clean['text']) === '') continue;
        } elseif ($type === 'image' || $type === 'video') {
            $clean['src'] = waizSanitizeAnnouncementMediaUrl((string) ($b['src'] ?? ''));
            if ($clean['src'] === '') continue;
            if ($type === 'video') {
                $clean['autoplay'] = !empty($b['autoplay']) ? 1 : 0;
                $clean['loop'] = !empty($b['loop']) ? 1 : 0;
                $clean['controls'] = array_key_exists('controls', $b) ? (!empty($b['controls']) ? 1 : 0) : 1;
            }
        } elseif ($type === 'button') {
            $clean['text'] = mb_substr((string) ($b['text'] ?? 'Open'), 0, 80);
            $clean['href'] = waizTricksHref((string) ($b['href'] ?? ''));
        }
        $out[] = $clean;
        if (count($out) >= 40) break; // sane cap
    }
    return $out;
}

function tricksAdminList(): array {
    try {
        $db = getDB();
        ensureTricksSchema($db);
        $rows = $db->query("SELECT id, title, short_desc, blocks, card_mode, link_url, active, created_at, updated_at FROM waiz_tricks ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['active'] = (int) $r['active'];
            $r['card_mode'] = ((string) ($r['card_mode'] ?? 'post') === 'link') ? 'link' : 'post';
            $r['link_url'] = (string) ($r['link_url'] ?? '');
            $blocks = json_decode((string) ($r['blocks'] ?? '[]'), true);
            $r['blocks'] = waizSanitizeTricksBlocks(is_array($blocks) ? $blocks : []);
        }
        unset($r);
        return ['success' => true, 'tricks' => $rows];
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Could not load tricks: ' . $e->getMessage()];
    }
}

function tricksAdminSave(array $p): array {
    $title = mb_substr(trim((string) ($p['title'] ?? '')), 0, 160);
    if ($title === '') return ['success' => false, 'message' => 'Title is required.'];
    $short = mb_substr(trim((string) ($p['short_desc'] ?? '')), 0, 300);
    $mode = ((string) ($p['card_mode'] ?? 'post') === 'link') ? 'link' : 'post';
    $linkUrl = waizTricksHref((string) ($p['link_url'] ?? ''));
    if ($mode === 'link' && $linkUrl === '') {
        return ['success' => false, 'message' => 'Link-only cards need a valid link URL.'];
    }
    // In link mode the card opens the URL directly, so no post blocks are stored.
    $blocks = $mode === 'link' ? '[]' : json_encode(waizSanitizeTricksBlocks($p['blocks'] ?? []), JSON_UNESCAPED_SLASHES);
    $active = !empty($p['active']) ? 1 : 0;
    $id = (int) ($p['id'] ?? 0);
    try {
        $db = getDB();
        ensureTricksSchema($db);
        if ($id > 0) {
            $db->prepare("UPDATE waiz_tricks SET title = ?, short_desc = ?, blocks = ?, card_mode = ?, link_url = ?, active = ?, updated_at = NOW() WHERE id = ?")
               ->execute([$title, $short, $blocks, $mode, $linkUrl, $active, $id]);
        } else {
            $db->prepare("INSERT INTO waiz_tricks (title, short_desc, blocks, card_mode, link_url, active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())")
               ->execute([$title, $short, $blocks, $mode, $linkUrl, $active]);
            $id = (int) $db->lastInsertId();
        }
        return ['success' => true, 'message' => 'Trick saved.', 'id' => $id];
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Could not save the trick: ' . $e->getMessage()];
    }
}

function tricksAdminDelete(int $id): array {
    if ($id <= 0) return ['success' => false, 'message' => 'Invalid trick.'];
    try {
        $db = getDB();
        ensureTricksSchema($db);
        $db->prepare("DELETE FROM waiz_tricks WHERE id = ?")->execute([$id]);
        return ['success' => true, 'message' => 'Trick deleted.'];
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Could not delete the trick: ' . $e->getMessage()];
    }
}

// Front-end: emit the announcement modal + boot JS, but ONLY for logged-in users
// when an announcement is enabled. Shown once per browser session (keyed by version
// so an updated announcement re-shows). Layout chosen by viewport (mobile/desktop).
function waizRenderAnnouncement(?array $user): void {
    if (!$user) return;
    $a = getAnnouncement();
    if (empty($a['enabled'])) return;
    if (empty($a['layout_mobile']) && empty($a['layout_desktop'])) return;
    $payload = [
        'version' => (string) $a['version'],
        'title' => (string) $a['title'],
        'mobile' => $a['layout_mobile'],
        'desktop' => $a['layout_desktop'],
    ];
    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if ($json === false) return;
    ?>
<div class="waiz-ann-overlay" id="waizAnnOverlay" aria-hidden="true">
    <div class="waiz-ann-shell">
        <button type="button" class="waiz-ann-close" id="waizAnnClose" aria-label="Close">&times;</button>
        <div class="waiz-ann-canvas" id="waizAnnCanvas"></div>
    </div>
</div>
<style>
.waiz-ann-overlay{position:fixed;inset:0;z-index:4000;display:none;align-items:center;justify-content:center;padding:18px;background:rgba(2,6,23,.74);backdrop-filter:blur(4px);}
.waiz-ann-overlay.show{display:flex;animation:waizAnnFade .2s ease;}
@keyframes waizAnnFade{from{opacity:0}to{opacity:1}}
.waiz-ann-shell{position:relative;width:100%;max-width:380px;}
.waiz-ann-canvas{position:relative;width:100%;border-radius:18px;overflow:hidden;background:#0b1322;box-shadow:0 24px 70px rgba(0,0,0,.55);}
.waiz-ann-el{position:absolute;overflow:hidden;}
.waiz-ann-el img,.waiz-ann-el video{width:100%;height:100%;display:block;}
.waiz-ann-el .waiz-ann-btn{display:flex;align-items:center;justify-content:center;width:100%;height:100%;text-decoration:none;font-weight:800;box-sizing:border-box;padding:2px 6px;text-align:center;}
.waiz-ann-el .waiz-ann-text{width:100%;height:100%;display:flex;box-sizing:border-box;padding:2px 4px;word-break:break-word;overflow:hidden;}
.waiz-ann-card{width:100%;height:100%;display:flex;align-items:center;gap:8px;padding:8%;border:0;text-align:left;overflow:hidden;box-sizing:border-box}.waiz-ann-card img{width:34%;height:100%;object-fit:cover;border-radius:8px}.waiz-ann-card span{min-width:0}.waiz-ann-card b,.waiz-ann-card small{display:block;overflow:hidden}.waiz-ann-card b{font-weight:800}.waiz-ann-card small{margin-top:4px;opacity:.72}.waiz-ann-detail{position:fixed;inset:0;z-index:8;display:grid;place-items:center;padding:24px;background:rgba(2,6,23,.75)}.waiz-ann-detail>article{width:min(360px,100%);max-height:70vh;overflow:auto;padding:20px;border-radius:16px;background:#101a2c;color:#fff;box-shadow:0 20px 60px rgba(0,0,0,.5)}.waiz-ann-detail img,.waiz-ann-detail video{width:100%;max-height:260px;margin-bottom:12px;border-radius:12px;object-fit:cover}.waiz-ann-detail h3{margin:0 0 8px}.waiz-ann-detail p{white-space:pre-wrap;line-height:1.55}.waiz-ann-detail button{float:right;border:0;border-radius:8px;padding:8px 12px;background:#263a58;color:#fff}
.waiz-ann-close{position:absolute;top:-12px;right:-12px;z-index:5;width:34px;height:34px;border-radius:50%;border:0;background:#0f172a;color:#fff;font-size:20px;line-height:1;cursor:pointer;box-shadow:0 6px 18px rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center;}
.waiz-ann-sound{position:absolute;left:50%;bottom:8px;transform:translateX(-50%);z-index:6;border:0;border-radius:999px;padding:7px 14px;font-weight:800;font-size:12px;background:rgba(15,23,42,.88);color:#fff;cursor:pointer;box-shadow:0 6px 16px rgba(0,0,0,.4);white-space:nowrap;}
@media(min-width:761px){.waiz-ann-shell{max-width:600px;}}
</style>
<script>
(function(){
    'use strict';
    var DATA = <?= $json ?>;
    if (!DATA) return;
    var KEY = 'waiz_announce_seen';
    try { if (sessionStorage.getItem(KEY) === DATA.version) return; } catch(e){}
    function isMobile(){ return window.matchMedia('(max-width: 760px)').matches; }
    function pickLayout(){
        var m = Array.isArray(DATA.mobile) ? DATA.mobile : [];
        var d = Array.isArray(DATA.desktop) ? DATA.desktop : [];
        if (isMobile()) return m.length ? m : d;
        return d.length ? d : m;
    }
    function esc(s){ var x=document.createElement('div'); x.textContent=String(s==null?'':s); return x.innerHTML; }
    // Hard-stop every announcement video (pause + detach the source). A <video>
    // that is merely hidden with display:none — or removed from the DOM without
    // being paused — keeps playing its audio in the background.
    function stopVideos(){
        var canvas = document.getElementById('waizAnnCanvas');
        if (!canvas) return;
        var vids = canvas.querySelectorAll('video');
        for (var i = 0; i < vids.length; i++){
            var v = vids[i];
            try { v.pause(); v.muted = true; v.removeAttribute('src'); v.load(); } catch(e){}
        }
    }
    // Autoplay WITH audio: the admin's "Autoplay" means the user should hear it
    // without touching the volume. Order of attack:
    //   1. play() unmuted straight away (works in Telegram's WebView and any
    //      browser that trusts the site);
    //   2. if refused, start MUTED so the video is visibly playing, then try a
    //      silent unmute once playback is rolling (several WebViews allow it);
    //   3. if the platform still insists on a gesture, the FIRST tap anywhere
    //      on the page unlocks the sound (capture-phase document listeners),
    //      with a small "Tap for sound" pill so the user knows one tap fixes it.
    function annSoundPill(v, show){
        var host = v.parentNode;
        if (!host) return;
        var pill = host.querySelector('.waiz-ann-sound');
        if (!show){ if (pill) pill.remove(); return; }
        if (pill) return;
        pill = document.createElement('button');
        pill.type = 'button'; pill.className = 'waiz-ann-sound';
        pill.textContent = '🔊 Tap for sound';
        pill.addEventListener('click', function(e){ e.stopPropagation(); annUnlockAudio(v); });
        host.appendChild(pill);
    }
    function annUnlockAudio(v){
        if (!v.src) return; // already stopped/closed
        v.muted = false; v.volume = 1;
        var p = v.play(); if (p && p.catch) p.catch(function(){});
        annSoundPill(v, false);
    }
    function annArmGestureUnlock(v){
        if (v.__waizGestureArmed) return;
        v.__waizGestureArmed = true;
        var fire = function(){
            document.removeEventListener('pointerdown', fire, true);
            document.removeEventListener('touchend', fire, true);
            document.removeEventListener('keydown', fire, true);
            annUnlockAudio(v);
        };
        document.addEventListener('pointerdown', fire, true);
        document.addEventListener('touchend', fire, true);
        document.addEventListener('keydown', fire, true);
    }
    function annStartMutedThenUnlock(v){
        if (v.__waizUnlockFlow) return;
        v.__waizUnlockFlow = true;
        v.muted = true;
        var pm = v.play(); if (pm && pm.catch) pm.catch(function(){});
        setTimeout(function(){
            if (!v.src) return;
            // Silent unmute attempt — platforms that disallow it pause the video.
            v.muted = false; v.volume = 1;
            setTimeout(function(){
                if (!v.src) return;
                if (v.paused || v.muted){
                    v.muted = true;
                    var pr = v.play(); if (pr && pr.catch) pr.catch(function(){});
                    annArmGestureUnlock(v);
                    annSoundPill(v, true);
                } else {
                    annSoundPill(v, false);
                }
            }, 300);
        }, 450);
    }
    function autoplayWithSound(v){
        v.autoplay = true; v.muted = false; v.volume = 1;
        var p = v.play();
        if (p && p.catch) p.catch(function(){ annStartMutedThenUnlock(v); });
        // Some WebViews resolve play() yet never actually start unmuted —
        // verify shortly after and fall back to the muted-then-unlock flow.
        setTimeout(function(){ if (v.src && v.paused) annStartMutedThenUnlock(v); }, 400);
    }
    function render(){
        var canvas = document.getElementById('waizAnnCanvas');
        if (!canvas) return;
        var mobile = isMobile();
        canvas.style.aspectRatio = mobile ? '9 / 16' : '16 / 9';
        var els = pickLayout();
        var w = canvas.clientWidth || (mobile ? 340 : 560);
        stopVideos();
        canvas.innerHTML = '';
        els.slice().sort(function(a,b){return (a.z||1)-(b.z||1);}).forEach(function(el){
            var d = document.createElement('div');
            d.className = 'waiz-ann-el';
            d.style.left = (el.x||0)+'%'; d.style.top = (el.y||0)+'%';
            d.style.width = (el.w||10)+'%'; d.style.height = (el.h||10)+'%';
            d.style.zIndex = el.z||1;
            if (el.type === 'image' && el.src){
                d.style.borderRadius = (el.radius||0)+'px';
                var img = document.createElement('img'); img.src = el.src; img.alt='';
                img.style.objectFit = el.fit||'cover'; img.draggable=false;
                d.appendChild(img);
            } else if (el.type === 'video' && el.src){
                d.style.borderRadius = (el.radius||0)+'px';
                var v = document.createElement('video'); v.src = el.src;
                v.style.objectFit = el.fit||'cover'; v.playsInline=true; v.setAttribute('playsinline','');
                v.preload = 'auto';
                if (el.loop) v.loop = true;
                if (el.controls) v.controls = true;
                // "Muted" only applies when the admin did NOT pick autoplay —
                // autoplay is defined as "plays with audio, no volume tap needed".
                v.muted = !!el.muted && !el.autoplay;
                if (el.autoplay) autoplayWithSound(v);
                d.appendChild(v);
            } else if (el.type === 'button'){
                var a = document.createElement('a'); a.className='waiz-ann-btn';
                a.textContent = el.text||'Open'; a.style.background = el.bg||'#10B981';
                a.style.color = el.color||'#fff'; a.style.borderRadius = (el.radius||10)+'px';
                a.style.fontSize = (((el.fontPct||4.5)/100)*w)+'px';
                if (el.href){ a.href = el.href; a.target='_blank'; a.rel='noopener'; }
                a.addEventListener('click', function(){ setTimeout(close, 50); });
                d.appendChild(a);
            } else if (el.type === 'text'){
                var t = document.createElement('div'); t.className='waiz-ann-text';
                t.textContent = el.text||''; t.style.color = el.color||'#fff';
                t.style.fontWeight = el.weight||600;
                t.style.fontSize = (((el.fontPct||6)/100)*w)+'px';
                t.style.justifyContent = el.align==='center'?'center':(el.align==='right'?'flex-end':'flex-start');
                t.style.alignItems = 'center'; t.style.textAlign = el.align||'left';
                if (el.bg){ t.style.background = el.bg; }
                d.appendChild(t);
            } else if (el.type === 'card'){
                var card=document.createElement('button');card.type='button';card.className='waiz-ann-card';card.style.background=el.bg||'#0f172a';card.style.color=el.color||'#fff';card.style.borderRadius=(el.radius||12)+'px';
                if(el.src){var ci=document.createElement('img');ci.src=el.src;ci.alt='';card.appendChild(ci);}var cc=document.createElement('span'),ct=document.createElement('b'),cd=document.createElement('small');ct.textContent=el.title||'Update';cd.textContent=el.desc||'Tap to view details';cc.appendChild(ct);cc.appendChild(cd);card.appendChild(cc);
                card.addEventListener('click',function(){var detail=document.createElement('div');detail.className='waiz-ann-detail';var article=document.createElement('article');if(el.src){var media=el.mediaKind==='video'?document.createElement('video'):document.createElement('img');media.src=el.src;if(el.mediaKind==='video')media.controls=true;article.appendChild(media);}var h=document.createElement('h3');h.textContent=el.title||'Update';var p=document.createElement('p');p.textContent=el.desc||'';var done=document.createElement('button');done.type='button';done.textContent='Done';done.onclick=function(){detail.remove();};article.appendChild(h);article.appendChild(p);article.appendChild(done);detail.appendChild(article);detail.onclick=function(e){if(e.target===detail)detail.remove();};document.body.appendChild(detail);});d.appendChild(card);
            } else { return; }
            canvas.appendChild(d);
        });
    }
    function open(){
        var o = document.getElementById('waizAnnOverlay');
        if (!o) return;
        o.classList.add('show'); o.setAttribute('aria-hidden','false');
        render();
        window.addEventListener('resize', render);
    }
    function close(){
        var o = document.getElementById('waizAnnOverlay');
        if (o){ o.classList.remove('show'); o.setAttribute('aria-hidden','true'); }
        // Kill loop/audio the moment the modal closes — no background playback.
        stopVideos();
        var c = document.getElementById('waizAnnCanvas'); if (c) c.innerHTML = '';
        try { sessionStorage.setItem(KEY, DATA.version); } catch(e){}
        window.removeEventListener('resize', render);
    }
    function init(){
        var layout = pickLayout();
        if (!layout || !layout.length) return;
        var btn = document.getElementById('waizAnnClose');
        if (btn) btn.addEventListener('click', close);
        var o = document.getElementById('waizAnnOverlay');
        if (o) o.addEventListener('click', function(e){ if (e.target === o) close(); });
        setTimeout(open, 600);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
</script>
    <?php
}

// Random, freshly-shuffled question set for one attempt. ORDER BY RAND() means the
// pick (and its order) differs every time a user starts the level, so retaking the
// Hard Quiz never serves the same sequence — discourages memorising/cheating.
// 2026-07-17: quizzes are multiple-choice ONLY everywhere except the exam —
// same contract as the mini app's pickers (app/functions.php). Filtered here
// too so the legacy web quiz can never serve an identification question.
function quizPickQuestionIds(int $limit, string $bank = 'general'): array {
    $limit = max(1, min(500, $limit));
    $db = getDB();
    ensureQuizTables($db);
    $stmt = $db->prepare("SELECT id FROM quiz_questions WHERE active = 1 AND type = 'multiple_choice' AND bank = ? ORDER BY RAND() LIMIT {$limit}");
    $stmt->execute([$bank]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

function quizGetQuestionById(int $id): ?array {
    $db = getDB();
    ensureQuizTables($db);
    $stmt = $db->prepare("SELECT * FROM quiz_questions WHERE id = ? AND active = 1 AND type = 'multiple_choice' LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? quizHydrateQuestionRow($row) : null;
}

// Question payload sent to the browser — the answer NEVER leaves the server.
function quizClientQuestion(array $q, int $number, int $total): array {
    $out = [
        'number'   => $number,
        'total'    => $total,
        'type'     => (string) $q['type'],
        'category' => (string) ($q['category'] ?? ''),
        'question' => (string) $q['question'],
    ];
    if ($q['type'] === 'multiple_choice' && is_array($q['choices'] ?? null)) {
        $out['choices'] = $q['choices'];
    }
    return $out;
}

// Normalize identification answers for fair matching (case, spacing, punctuation, commas in numbers).
function quizNormalizeAnswer(string $s): string {
    $s = function_exists('mb_strtolower') ? mb_strtolower(trim($s), 'UTF-8') : strtolower(trim($s));
    $s = str_replace([',', '"', "'", '₱'], '', $s);
    $s = preg_replace('/\s+/u', ' ', $s);
    return trim(rtrim($s, '.!?'));
}

function quizGetActiveSession(int $userId): ?array {
    $db = getDB();
    ensureQuizTables($db);
    $st = $db->prepare("SELECT * FROM user_quiz_sessions WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
    $st->execute([$userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function quizAbandonActiveSession(int $userId): array {
    $db = getDB();
    ensureQuizTables($db);
    $stmt = $db->prepare("UPDATE user_quiz_sessions SET status = 'abandoned', updated_at = NOW() WHERE user_id = ? AND status = 'active'");
    $stmt->execute([$userId]);
    return ['ok' => true, 'abandoned' => $stmt->rowCount() > 0];
}

// Start a fresh quiz: random question set per user per session.
// Any unfinished quiz is abandoned (its reward is forfeited).
function quizStartSession(int $userId, string $difficulty): array {
    ensureQuizTables(getDB());
    $diffs = getQuizDifficulties();
    if (!isset($diffs[$difficulty])) return ['ok' => false, 'msg' => 'Invalid quiz level.'];
    $cfg = $diffs[$difficulty];
    $bank = (string) ($cfg['bank'] ?? 'general');

    if (quizQuestionCount($bank) < $cfg['questions']) return ['ok' => false, 'msg' => 'Quiz questions are unavailable right now.'];

    $picked = quizPickQuestionIds((int) $cfg['questions'], $bank);
    if (count($picked) < (int) $cfg['questions']) return ['ok' => false, 'msg' => 'Quiz questions are unavailable right now.'];
    $firstQuestion = quizGetQuestionById((int) $picked[0]);
    if (!$firstQuestion) return ['ok' => false, 'msg' => 'Quiz questions are unavailable right now.'];

    // BrainPass cost is spent up front; abandoning the quiz forfeits it.
    $cost = (int) ($cfg['cost'] ?? 0);
    $spend = spendBrainPass($userId, $cost);
    if (empty($spend['ok'])) {
        return [
            'ok' => false,
            'need_brainpass' => true,
            'msg' => $spend['msg'] ?? 'Not enough BrainPass.',
            'brainpass' => $spend['brainpass'] ?? null,
            'brainpass_max' => $spend['max'] ?? brainpassMax(),
        ];
    }

    $db = getDB();
    $db->beginTransaction();
    try {
        $db->prepare("UPDATE user_quiz_sessions SET status = 'abandoned', updated_at = NOW() WHERE user_id = ? AND status = 'active'")
           ->execute([$userId]);
        $db->prepare("INSERT INTO user_quiz_sessions (user_id, difficulty, question_ids, current_index, correct_count, points_earned, status, created_at)
                      VALUES (?, ?, ?, 0, 0, 0, 'active', NOW())")
           ->execute([$userId, $difficulty, json_encode($picked)]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($cost > 0) addBrainPass($userId, $cost); // refund — the session never started
        error_log('quizStartSession error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not start the quiz. Please try again.'];
    }

    return [
        'ok'            => true,
        'config'        => $cfg,
        'points_so_far' => 0,
        'correct_count' => 0,
        'brainpass'     => (int) $spend['brainpass'],
        'brainpass_max' => (int) $spend['max'],
        'question'      => quizClientQuestion($firstQuestion, 1, count($picked)),
    ];
}

// Resume state for an unfinished quiz (e.g. modal was closed accidentally).
function quizResumeState(int $userId): array {
    $row = quizGetActiveSession($userId);
    if (!$row) return ['ok' => true, 'active' => false];

    $diffs = getQuizDifficulties();
    $cfg = $diffs[$row['difficulty']] ?? null;
    $ids = json_decode((string) $row['question_ids'], true);
    $idx = (int) $row['current_index'];
    $question = (!$cfg || !is_array($ids) || $idx >= count($ids)) ? null : quizGetQuestionById((int) $ids[$idx]);

    if (!$cfg || !is_array($ids) || $idx >= count($ids) || !$question) {
        getDB()->prepare("UPDATE user_quiz_sessions SET status = 'abandoned', updated_at = NOW() WHERE id = ?")->execute([$row['id']]);
        return ['ok' => true, 'active' => false];
    }

    return [
        'ok'            => true,
        'active'        => true,
        'config'        => $cfg,
        'points_so_far' => (int) $row['points_earned'],
        'correct_count' => (int) $row['correct_count'],
        'question'      => quizClientQuestion($question, $idx + 1, count($ids)),
    ];
}

// Validate one answer (or skip) server-side and advance. Finishing the last
// question pays out the accumulated correct-answer points plus completion rewards.
function quizSubmitAnswer(int $userId, string $answer, bool $skipped): array {
    $db = getDB();
    ensureQuizTables($db);
    // MySQL issues an implicit COMMIT on any CREATE/ALTER. Several reads inside the
    // transaction below lazily create/read their tables on first use this request:
    //   getQuizDifficulties() → getRewardSetting('quiz') → ensureRewardSettingsSchema() (CREATE TABLE)
    //   addDailyMissionProgress()/syncDailyMissionStars() → getRewardSetting('missions')
    // If that first call lands inside the transaction it silently commits it, and the
    // final commit() then throws "no active transaction" → the user sees
    // "Quiz answer could not be saved." Warm them all up here, BEFORE beginTransaction,
    // so nothing can implicitly commit the transaction mid-flight.
    ensureRewardSettingsSchema($db);
    getQuizDifficulties();
    getDailyMissionDefinitions();
    $db->beginTransaction();
    try {
    $st = $db->prepare("SELECT * FROM user_quiz_sessions WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $st->execute([$userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $db->rollBack();
        return ['ok' => false, 'msg' => 'No active quiz. Please start a new one.'];
    }

    $diffs = getQuizDifficulties();
    $cfg = $diffs[$row['difficulty']] ?? null;
    $ids = json_decode((string) $row['question_ids'], true);
    $idx = (int) $row['current_index'];

    if (!$cfg || !is_array($ids) || $idx >= count($ids)) {
        $db->prepare("UPDATE user_quiz_sessions SET status = 'abandoned', updated_at = NOW() WHERE id = ?")->execute([$row['id']]);
        $db->commit();
        return ['ok' => false, 'msg' => 'Quiz session expired. Please start a new one.'];
    }

    $q = quizGetQuestionById((int) $ids[$idx]);
    if (!$q) {
        $db->prepare("UPDATE user_quiz_sessions SET status = 'abandoned', updated_at = NOW() WHERE id = ?")->execute([$row['id']]);
        $db->commit();
        return ['ok' => false, 'msg' => 'Quiz question is unavailable. Please start a new one.'];
    }
    $isCorrect = false;
    $correctAnswerText = '';
    if ($q['type'] === 'multiple_choice') {
        $letter = strtoupper(trim($answer));
        $isCorrect = !$skipped && $letter !== '' && $letter === strtoupper(trim((string) $q['answer']));
        $ansText = (string) ($q['answer_text'] ?? ($q['choices'][$q['answer']] ?? ''));
        $correctAnswerText = trim((string) $q['answer'] . ($ansText !== '' ? '. ' . $ansText : ''));
    } else {
        $isCorrect = !$skipped && quizNormalizeAnswer($answer) !== '' && quizNormalizeAnswer($answer) === quizNormalizeAnswer((string) $q['answer']);
        $correctAnswerText = (string) $q['answer'];
    }

    $gained     = $isCorrect ? (int) $cfg['per_correct'] : 0;
    $newIdx     = $idx + 1;
    $newCorrect = (int) $row['correct_count'] + ($isCorrect ? 1 : 0);
    $newPoints  = (int) $row['points_earned'] + $gained;
    $finished   = $newIdx >= count($ids);

    $db->prepare("UPDATE user_quiz_sessions SET current_index = ?, correct_count = ?, points_earned = ?, status = ?, updated_at = NOW() WHERE id = ?")
       ->execute([$newIdx, $newCorrect, $newPoints, $finished ? 'completed' : 'active', $row['id']]);
    if ($isCorrect) {
        addDailyMissionProgress($userId, 'quiz_correct', 1);
    }

    $result = [
        'ok'             => true,
        'correct'        => $isCorrect,
        'skipped'        => $skipped,
        'correct_answer' => $correctAnswerText,
        'points_gained'  => $gained,
        'correct_count'  => $newCorrect,
        'points_so_far'  => $newPoints,
        'finished'       => $finished,
    ];

    if ($finished) {
        // Points come purely from correct answers (per_correct each). Waiz Cash and XP
        // are scaled by the share of correct answers — a perfect run pays the full base;
        // a half-correct run pays half (rounded).
        // Recompute from the CURRENT config (correct × per_correct) instead of trusting
        // the running session total: if the level's reward was changed mid-session (or
        // the row holds a stale accumulation), this guarantees the payout matches what
        // the level now advertises — e.g. a 1-point level can never pay out 5.
        $total = count($ids);
        $finalPoints = $newCorrect * (int) $cfg['per_correct'];
        $ratio = $total > 0 ? ($newCorrect / $total) : 0.0;
        $exp   = (int) round((int) ($cfg['exp'] ?? 0) * $ratio);
        $spins = (int) round((int) ($cfg['spins'] ?? 0) * $ratio);
        $cash  = (int) round((int) ($cfg['waiz_cash'] ?? 0) * $ratio);

        if ($exp > 0) {
            addDailyMissionProgress($userId, 'exp', $exp);
        }
        $credit = waizCreditUserReward($userId, [
            'points' => $finalPoints,
            'xp' => $exp,
            'spins' => $spins,
            'waiz_cash' => $cash,
        ], "Quiz {$cfg['label']} ({$newCorrect}/{$total} correct)", ['notify' => true]);
        if (empty($credit['ok'])) {
            throw new RuntimeException((string) ($credit['msg'] ?? 'Quiz reward credit failed.'));
        }

        $result['rewards'] = [
            'points'      => $finalPoints,
            'per_correct' => (int) $cfg['per_correct'],
            'exp'         => $exp,
            'spins'       => $spins,
            'waiz_cash'   => $cash,
            'correct'     => $newCorrect,
            'total'       => $total,
        ];
        $result['user'] = safeUser(getUserById($userId));
    } else {
        $nextQ = quizGetQuestionById((int) $ids[$newIdx]);
        if ($nextQ) {
            $result['next_question'] = quizClientQuestion($nextQ, $newIdx + 1, count($ids));
        }
    }

    $db->commit();
    return $result;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('quizSubmitAnswer error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Quiz answer could not be saved. Please try again.'];
    }
}

// Bonus the direct inviter earns when their invited friend reaches a level.
// Level 2 pays 500 points; every level above that pays 30% more (compounded).
function getInviteLevelBonusAmount(int $level): int {
    if ($level < 2) return 0;
    return (int) round(500 * pow(1.3, $level - 2));
}

// Flat Waiz Cash paid ON TOP of the points bonus for every level an invited
// friend reaches (once per friend per level, same guard as the points).
function getInviteLevelWcBonusAmount(): int { return 5; }

// Grant the direct inviter a one-time bonus for every new level the referred
// user reached. Direct line only — no secondary/indirect referrer is paid.
// referral_level_rewards (UNIQUE referred_id+level) guarantees once-per-level.
function grantInviterLevelBonuses(int $referredUserId, int $oldLevel, int $newLevel): void {
    if ($referredUserId <= 0 || $newLevel <= $oldLevel || $newLevel < 2) return;

    $db = getDB();
    $stmt = $db->prepare("SELECT referred_by, username FROM users WHERE id = ?");
    $stmt->execute([$referredUserId]);
    $referred = $stmt->fetch();
    if (!$referred || empty($referred['referred_by'])) return;

    $referrerId = (int) $referred['referred_by'];
    if ($referrerId <= 0 || $referrerId === $referredUserId) return;

    $referredName = trim((string) ($referred['username'] ?? '')) ?: 'Your invited friend';
    $granted = [];
    $startedTx = false;

    try {
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        for ($level = max(2, $oldLevel + 1); $level <= $newLevel; $level++) {
            $bonus = getInviteLevelBonusAmount($level);
            if ($bonus <= 0) continue;

            $ins = $db->prepare("
                INSERT IGNORE INTO referral_level_rewards (referrer_id, referred_id, level, points, created_at)
                VALUES (?, ?, ?, ?, NOW())
            ");
            $ins->execute([$referrerId, $referredUserId, $level, $bonus]);
            if ($ins->rowCount() < 1) continue; // this level was already rewarded

            $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")
               ->execute([$bonus, $referrerId]);
            insertPointsHistory($db, [
                'user_id' => $referrerId,
                'source' => "Invite Bonus (friend reached Level {$level})",
                'points' => $bonus,
                'status' => 'success',
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            // +5 Waiz Cash on every level-up, per friend (same once-per-level guard).
            $wcBonus = getInviteLevelWcBonusAmount();
            if ($wcBonus > 0) {
                $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?")
                   ->execute([$wcBonus, $referrerId]);
                insertWaizCashTransaction($db, $referrerId, (float) $wcBonus, 'credit', "Invite Bonus (friend reached Level {$level})");
            }

            if ($level === 2) {
                // Reaching Level 2 is what makes an invite count as successful/active.
                $db->prepare("UPDATE users SET successful_invites = successful_invites + 1 WHERE id = ?")
                   ->execute([$referrerId]);
                $db->prepare("UPDATE referrals SET rewarded = 1 WHERE referrer_id = ? AND referred_id = ?")
                   ->execute([$referrerId, $referredUserId]);
            }

            $granted[$level] = $bonus;
        }

        if ($startedTx) {
            $db->commit();
        }
    } catch (Exception $e) {
        if ($startedTx && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Failed to grant inviter level bonus: ' . $e->getMessage());
        return;
    }

    foreach ($granted as $level => $bonus) {
        addNotification(
            $referrerId,
            'referral',
            'Invite Level Bonus',
            "{$referredName} reached Level {$level}! You earned {$bonus} points + " . getInviteLevelWcBonusAmount() . " Waiz Cash as their direct inviter."
        );
    }

    if (!empty($granted)) {
        syncInviteTokenRewards($referrerId);
    }
}





// Reward referrer automatically with 10% of the referred user's cumulative task-earned points.
function triggerReferralReward(int $userId, int $latestTaskPoints = 0): void {
    $db = getDB();
    $stmt = $db->prepare("SELECT referred_by, tasks_earned_points FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row || !$row['referred_by']) return;

    $referrerId = (int) $row['referred_by'];
    $totalEarnedPoints = max(0, (int) ($row['tasks_earned_points'] ?? 0));
    $latestTaskPoints = max(0, $latestTaskPoints);

    $db->beginTransaction();
    try {
        $stmt = $db->prepare("
            SELECT id, points_reward_units_granted, points_reward_paid
            FROM referrals
            WHERE referrer_id = ? AND referred_id = ?
            FOR UPDATE
        ");
        $stmt->execute([$referrerId, $userId]);
        $referral = $stmt->fetch();
        if (!$referral) {
            $db->commit();
            return;
        }

        $previousPoints = max(0, $totalEarnedPoints - $latestTaskPoints);
        $currentUnits = (int) floor($totalEarnedPoints / 100);
        $targetRewardPaid = (int) floor($totalEarnedPoints * 0.10);
        $defaultRewardPaid = (int) floor($previousPoints * 0.10);
        $grantedRewardPaid = $referral['points_reward_paid'] !== null
            ? max(0, (int) $referral['points_reward_paid'])
            : (
                $referral['points_reward_units_granted'] !== null
                    ? max(0, (int) $referral['points_reward_units_granted']) * 10
                    : $defaultRewardPaid
            );
        $reward = max(0, $targetRewardPaid - $grantedRewardPaid);

        if ($reward > 0) {
            $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$reward, $referrerId]);
            insertPointsHistory($db, [
                'user_id' => $referrerId,
                'source' => 'Referral Reward (friend earned pts)',
                'points' => $reward,
                'status' => 'success',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            addNotification(
                $referrerId,
                'referral',
                'Referral Reward Earned',
                "Your referred friend earned {$totalEarnedPoints} task points. {$reward} points were added to your balance as the 10% referral reward."
            );
        }

        $db->prepare("UPDATE referrals SET points_reward_units_granted = ?, points_reward_paid = ? WHERE id = ?")
           ->execute([$currentUnits, $targetRewardPaid, $referral['id']]);
        $db->commit();
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log("Failed to grant referral points reward: " . $e->getMessage());
    }
}

function grantReferralFirstTaskBonus(int $referredUserId): void {
    $db = getDB();
    $qualifiedInvites = null;

    $stmt = $db->prepare("SELECT referred_by FROM users WHERE id = ?");
    $stmt->execute([$referredUserId]);
    $user = $stmt->fetch();
    if (!$user || !$user['referred_by']) return;
    $referrerId = (int) $user['referred_by'];

    $db->beginTransaction();
    try {
        $taskCheck = $db->prepare("
            SELECT COUNT(*)
            FROM task_submissions
            WHERE user_id = ?
              AND status IN ('success', 'approved')
        ");
        $taskCheck->execute([$referredUserId]);
        if ((int) $taskCheck->fetchColumn() < 1) {
            $db->commit();
            return;
        }

        $stmt = $db->prepare("SELECT rewarded FROM referrals WHERE referrer_id = ? AND referred_id = ? FOR UPDATE");
        $stmt->execute([$referrerId, $referredUserId]);
        $referral = $stmt->fetch();
        if (!$referral || (int) $referral['rewarded'] === 1) {
            $db->commit();
            return;
        }

        $db->prepare("UPDATE users SET points = points + 500, successful_invites = successful_invites + 1 WHERE id = ?")
           ->execute([$referrerId]);
        $db->prepare("UPDATE referrals SET rewarded = 1 WHERE referrer_id = ? AND referred_id = ?")
           ->execute([$referrerId, $referredUserId]);
        $qualifiedInvites = getQualifiedInviteExchangeCount($referrerId, 1);
        insertPointsHistory($db, [
            'user_id' => $referrerId,
            'source' => 'Referral First Task Bonus',
            'points' => 500,
            'status' => 'success',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $db->commit();
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log("Failed to grant referral first-task bonus: " . $e->getMessage());
        return;
    }

    addNotification(
        $referrerId,
        'referral',
        'Referral Bonus Earned',
        'You received 500 points because your invited friend completed their first approved task.'
    );

    syncInviteTokenRewards($referrerId, $qualifiedInvites);
}




function buildTaskSubmissionAdminKey(array $row): string {
    $parts = [
        (string) ($row['id'] ?? ''),
        (string) ($row['user_id'] ?? ''),
        (string) ($row['task_id'] ?? ''),
        (string) ($row['created_at'] ?? ''),
        (string) ($row['proof_image'] ?? ''),
        trim((string) ($row['ign'] ?? '')),
        trim((string) ($row['post_url'] ?? '')),
    ];

    return hash('sha256', implode('|', $parts));
}

function getTaskSubmissionAdminWhereClause(array $submission, array &$params): string {
    $params = [
        (int) ($submission['id'] ?? 0),
        (int) ($submission['user_id'] ?? 0),
        (int) ($submission['task_id'] ?? 0),
        (string) ($submission['created_at'] ?? ''),
        (string) ($submission['proof_image'] ?? ''),
    ];

    return "id = ? AND user_id = ? AND task_id = ? AND created_at = ? AND proof_image = ?";
}

function sanitizeTaskSubmissionAdminRef(array $rowRef): array {
    return [
        'user_id' => (int) ($rowRef['user_id'] ?? 0),
        'task_id' => (int) ($rowRef['task_id'] ?? 0),
        'created_at' => trim((string) ($rowRef['created_at'] ?? '')),
        'proof_image' => trim((string) ($rowRef['proof_image'] ?? '')),
    ];
}

function hasTaskSubmissionAdminRef(array $rowRef): bool {
    $ref = sanitizeTaskSubmissionAdminRef($rowRef);
    return $ref['user_id'] > 0
        && $ref['task_id'] > 0
        && $ref['created_at'] !== ''
        && $ref['proof_image'] !== '';
}

function findTaskSubmissionForAdminAction(int $submissionId, string $rowKey = '', array $rowRef = [], bool $forUpdate = false): ?array {
    $db = getDB();
    $sql = "SELECT ts.*, t.points, t.title, t.section, COALESCE(t.tokens, 1) AS task_tokens
            FROM task_submissions ts
            JOIN tasks t ON t.id = ts.task_id
            WHERE ts.id = ?";
    $params = [$submissionId];

    if (hasTaskSubmissionAdminRef($rowRef)) {
        $ref = sanitizeTaskSubmissionAdminRef($rowRef);
        $sql .= " AND ts.user_id = ? AND ts.task_id = ? AND ts.created_at = ? AND ts.proof_image = ?";
        $params[] = $ref['user_id'];
        $params[] = $ref['task_id'];
        $params[] = $ref['created_at'];
        $params[] = $ref['proof_image'];
    }

    $sql .= " ORDER BY ts.created_at DESC, ts.user_id DESC";
    if ($forUpdate) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    if (!$rows) {
        return null;
    }

    if ($rowKey !== '') {
        foreach ($rows as $row) {
            if (hash_equals(buildTaskSubmissionAdminKey($row), $rowKey)) {
                return $row;
            }
        }
    }

    return count($rows) === 1 ? $rows[0] : null;
}

function findTaskSubmissionPointsHistoryId(PDO $db, array $submission, array $statuses): int {
    $normalizedStatuses = array_values(array_unique(array_map(static function ($status): string {
        return strtolower(trim((string) $status));
    }, $statuses)));
    if (empty($normalizedStatuses)) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($normalizedStatuses), '?'));
    $baseParams = [
        (int) ($submission['id'] ?? 0),
        (int) ($submission['user_id'] ?? 0),
        (int) ($submission['task_id'] ?? 0),
        (string) ($submission['created_at'] ?? ''),
    ];

    $sql = "
        SELECT id
        FROM points_history
        WHERE submission_id = ?
          AND user_id = ?
          AND task_id = ?
          AND status IN ($placeholders)
        ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC, id DESC
        LIMIT 1
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute(array_merge(
        array_slice($baseParams, 0, 3),
        $normalizedStatuses,
        [end($baseParams)]
    ));
    $historyId = (int) ($stmt->fetchColumn() ?: 0);
    if ($historyId > 0) {
        return $historyId;
    }

    $fallbackSql = "
        SELECT id
        FROM points_history
        WHERE user_id = ?
          AND task_id = ?
          AND status IN ($placeholders)
        ORDER BY ABS(TIMESTAMPDIFF(SECOND, created_at, ?)) ASC, id DESC
        LIMIT 1
    ";
    $fallbackStmt = $db->prepare($fallbackSql);
    $fallbackStmt->execute(array_merge(
        [(int) ($submission['user_id'] ?? 0), (int) ($submission['task_id'] ?? 0)],
        $normalizedStatuses,
        [(string) ($submission['created_at'] ?? '')]
    ));

    return (int) ($fallbackStmt->fetchColumn() ?: 0);
}

function resolveTaskSubmissionTokenReward(PDO $db, array $submission): int {
    $snapshot = isset($submission['reward_tokens_snapshot']) ? (int) $submission['reward_tokens_snapshot'] : 0;
    if ($snapshot > 0) {
        return $snapshot;
    }

    $joinedTaskTokens = isset($submission['task_tokens']) ? (int) $submission['task_tokens'] : 0;
    if ($joinedTaskTokens > 0) {
        return $joinedTaskTokens;
    }

    try {
        $tokenStmt = $db->prepare("SELECT tokens FROM tasks WHERE id = ?");
        $tokenStmt->execute([(int) ($submission['task_id'] ?? 0)]);
        $taskTokens = (int) ($tokenStmt->fetchColumn() ?: 0);
        if ($taskTokens > 0) {
            return $taskTokens;
        }
    } catch (Exception $e) {
    }

    return 1;
}

function grantTaskSubmissionTokenReward(PDO $db, array $submission, int $taskTokens): void {
    $userId = (int) ($submission['user_id'] ?? 0);
    $submissionId = (int) ($submission['id'] ?? 0);
    if ($userId <= 0 || $submissionId <= 0 || $taskTokens <= 0) {
        return;
    }

    if (!empty($submission['token_reward_granted'])) {
        return;
    }

    $db->prepare("
        UPDATE users
        SET tokens = tokens + ?,
            token_3d = token_3d + ?,
            token_15d = token_15d + ?
        WHERE id = ?
    ")->execute([$taskTokens, $taskTokens, $taskTokens, $userId]);

    if (tableHasColumn($db, 'task_submissions', 'token_reward_granted')) {
        $db->prepare("UPDATE task_submissions SET token_reward_granted = 1 WHERE id = ?")
            ->execute([$submissionId]);
    }

    recordActiveRoomTokenEarning($userId, $taskTokens);
}

function repairMissingApprovedTaskTokenRewards(int $userId, int $limit = 10): int {
    if ($userId <= 0) {
        return 0;
    }

    $db = getDB();
    if (!tableHasColumn($db, 'task_submissions', 'token_reward_granted')) {
        return 0;
    }

    $limit = max(1, min(50, $limit));
    $sql = "
        SELECT ts.*, t.title
        FROM task_submissions ts
        LEFT JOIN tasks t ON t.id = ts.task_id
        WHERE ts.user_id = ?
          AND ts.status IN ('success', 'approved')
          AND COALESCE(ts.token_reward_granted, 0) = 0
          AND EXISTS (
              SELECT 1
              FROM points_history ph
              WHERE ph.user_id = ts.user_id
                AND ph.task_id = ts.task_id
                AND ph.submission_id = ts.id
                AND ph.status = 'success'
          )
        ORDER BY ts.created_at ASC, ts.id ASC
        LIMIT {$limit}
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();
    if (!$rows) {
        return 0;
    }

    $repaired = 0;
    $db->beginTransaction();
    try {
        foreach ($rows as $row) {
            $lockStmt = $db->prepare("SELECT * FROM task_submissions WHERE id = ? FOR UPDATE");
            $lockStmt->execute([(int) $row['id']]);
            $lockedSubmission = $lockStmt->fetch();
            if (!$lockedSubmission) {
                continue;
            }
            if (!in_array(strtolower((string) ($lockedSubmission['status'] ?? '')), ['success', 'approved'], true)) {
                continue;
            }
            if ((int) ($lockedSubmission['token_reward_granted'] ?? 0) === 1) {
                continue;
            }

            $taskTokens = resolveTaskSubmissionTokenReward($db, $lockedSubmission);
            if ($taskTokens <= 0) {
                $taskTokens = 1;
            }
            grantTaskSubmissionTokenReward($db, $lockedSubmission, $taskTokens);
            $repaired++;
        }
        $db->commit();
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Failed to repair missing approved task token rewards: ' . $e->getMessage());
        return 0;
    }

    return $repaired;
}


// Approve task submission, award points, and update user's tasks_earned_points.
function approveTaskSubmission(int $submissionId, string $rowKey = '', array $rowRef = [], string $adminInvitationId = ''): array {
    $db = getDB();

    $sub = findTaskSubmissionForAdminAction($submissionId, $rowKey, $rowRef);
    if (!$sub) return ['success' => false, 'message' => 'Submission not found.'];
    $currentStatus = strtolower((string) ($sub['status'] ?? ''));
    if (in_array($currentStatus, ['success', 'approved'], true)) {
        if ((int) ($sub['token_reward_granted'] ?? 0) === 0) {
            $repaired = repairMissingApprovedTaskTokenRewards((int) ($sub['user_id'] ?? 0), 10);
            if ($repaired > 0) {
                return ['success' => true, 'pts' => (int) ($sub['points'] ?? 0), 'tokens' => resolveTaskSubmissionTokenReward($db, $sub), 'message' => 'Submission already approved. Missing token reward repaired.'];
            }
        }
        return ['success' => true, 'pts' => (int) ($sub['points'] ?? 0), 'tokens' => resolveTaskSubmissionTokenReward($db, $sub), 'message' => 'Submission already approved.'];
    }
    $canApproveFromDeclined = $currentStatus === 'declined';
    if (!$canApproveFromDeclined && $currentStatus !== 'pending') return ['success' => false, 'message' => 'Submission is not pending.'];

    $userId = (int) $sub['user_id'];
    $pts    = (int) $sub['points'];

    $db->beginTransaction();
    try {
        $lockedSubmission = findTaskSubmissionForAdminAction($submissionId, $rowKey, $rowRef, true);
        if (!$lockedSubmission) {
            throw new RuntimeException('Submission not found.');
        }
        $lockedStatus = strtolower((string) ($lockedSubmission['status'] ?? ''));
        if (in_array($lockedStatus, ['success', 'approved'], true)) {
            $db->rollBack();
            return ['success' => true, 'pts' => (int) ($lockedSubmission['points'] ?? 0), 'tokens' => resolveTaskSubmissionTokenReward($db, $lockedSubmission), 'message' => 'Submission already approved.'];
        }
        $canApproveLockedDeclined = $lockedStatus === 'declined';
        if (!$canApproveLockedDeclined && $lockedStatus !== 'pending') {
            $db->rollBack();
            return ['success' => false, 'message' => 'Submission is not pending or declined.'];
        }

        $submissionWhereParams = [];
        $submissionWhere = getTaskSubmissionAdminWhereClause($lockedSubmission, $submissionWhereParams);
        $taskUpdateSql = "UPDATE task_submissions SET status='approved'";
        $taskUpdateParams = [];
        if (tableHasColumn($db, 'task_submissions', 'admin_note')) {
            $taskUpdateSql .= ", admin_note=NULL";
        }
        if (tableHasColumn($db, 'task_submissions', 'admin_invitation_id')) {
            $taskUpdateSql .= ", admin_invitation_id=?";
            $taskUpdateParams[] = trim($adminInvitationId);
        }
        $taskUpdateSql .= ", updated_at=NOW() WHERE {$submissionWhere} LIMIT 1";
        $updateStmt = $db->prepare($taskUpdateSql);
        $updateStmt->execute(array_merge($taskUpdateParams, $submissionWhereParams));
        if ($updateStmt->rowCount() !== 1) {
            throw new RuntimeException('Unable to update the selected submission.');
        }
        $sub = $lockedSubmission;

        $userUpdateSql = "UPDATE users SET points = points + ?";
        $userUpdateParams = [$pts];
        if (tableHasColumn($db, 'users', 'tasks_earned_points')) {
            $userUpdateSql .= ", tasks_earned_points = tasks_earned_points + ?";
            $userUpdateParams[] = $pts;
        }
        $userUpdateSql .= " WHERE id = ?";
        $userUpdateParams[] = $userId;
        $db->prepare($userUpdateSql)->execute($userUpdateParams);
        $taskTokens = resolveTaskSubmissionTokenReward($db, $sub);
        if ($taskTokens > 0) {
            grantTaskSubmissionTokenReward($db, $sub, $taskTokens);
        }

        $historyNote = $taskTokens > 0 ? "Task approved. Reward included {$taskTokens} token(s)." : 'Task approved.';
        if (!empty($sub['id'])) {
            try {
                $historyId = findTaskSubmissionPointsHistoryId($db, $sub, ['pending', 'declined']);
                if ($historyId > 0) {
                    $historySql = "UPDATE points_history SET status='success'";
                    $historyParams = [];
                    if (tableHasColumn($db, 'points_history', 'reason_detail')) {
                        $historySql .= ", reason_detail=?";
                        $historyParams[] = $historyNote;
                    }
                    if (tableHasColumn($db, 'points_history', 'admin_note')) {
                        $historySql .= ", admin_note=NULL";
                    }
                    $historySql .= " WHERE id=?";
                    $historyParams[] = $historyId;
                    $db->prepare($historySql)->execute($historyParams);
                }
            } catch (Exception $e) {
                $historySql = "UPDATE points_history SET status='success'";
                $historyParams = [];
                if (tableHasColumn($db, 'points_history', 'reason_detail')) {
                    $historySql .= ", reason_detail=?";
                    $historyParams[] = $historyNote;
                }
                if (tableHasColumn($db, 'points_history', 'admin_note')) {
                    $historySql .= ", admin_note=NULL";
                }
                $historySql .= " WHERE user_id=? AND task_id=? AND status IN ('pending','declined') ORDER BY created_at DESC LIMIT 1";
                $historyParams[] = $userId;
                $historyParams[] = $sub['task_id'];
                $db->prepare($historySql)->execute($historyParams);
            }
        }

        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }

    $warnings = [];

    try {
        grantReferralFirstTaskBonus($userId);
    } catch (Throwable $e) {
        $warnings[] = 'Referral first-task bonus skipped.';
    }
    try {
        triggerReferralReward($userId, $pts);
    } catch (Throwable $e) {
        $warnings[] = 'Referral reward update skipped.';
    }
    try {
        updateUserLevel($userId);
        $refStmt = $db->prepare("SELECT referred_by FROM users WHERE id = ?");
        $refStmt->execute([$userId]);
        $referrerId = (int) ($refStmt->fetchColumn() ?: 0);
        if ($referrerId > 0) {
            updateUserLevel($referrerId);
        }
    } catch (Throwable $e) {
        $warnings[] = 'Level update skipped.';
    }
    try {
        $isAppInstallReward = (string) ($sub['section'] ?? '') === 'special_app_install_reward';
        addNotification(
            $userId,
            $isAppInstallReward ? 'bonus' : 'task',
            $isAppInstallReward ? 'App Proof Approved' : 'Task Approved',
            $isAppInstallReward
                ? 'Your app download proof was approved. Open Bonus and claim 30 Waiz Cash.'
                : "Your task \"{$sub['title']}\" was approved. You earned {$pts} points" . ($taskTokens > 0 ? " and {$taskTokens} token" . ($taskTokens === 1 ? '' : 's') : '') . '.'
        );
    } catch (Throwable $e) {
        $warnings[] = 'Notification skipped.';
    }

    logDashboardActivity('task_approved', 'task_submission', (int) ($sub['id'] ?? $submissionId), 'Approved task submission.', [
        'submission_id' => (int) ($sub['id'] ?? $submissionId),
        'task_id' => (int) ($sub['task_id'] ?? 0),
        'user_id' => $userId,
        'points' => $pts,
        'tokens' => (int) $taskTokens,
        'title' => (string) ($sub['title'] ?? ''),
    ]);

    $baseMessage = $canApproveFromDeclined ? 'Declined task approved successfully.' : 'Task approved successfully.';
    return ['success' => true, 'pts' => $pts, 'tokens' => (int) $taskTokens, 'message' => empty($warnings) ? $baseMessage : trim($baseMessage . ' ' . implode(' ', $warnings))];
}


// Decline task submission with optional note
function declineTaskSubmission(int $submissionId, string $adminNote = '', string $rowKey = '', array $rowRef = [], string $adminInvitationId = ''): array {
    $db = getDB();
    $sub = findTaskSubmissionForAdminAction($submissionId, $rowKey, $rowRef);
    if (!$sub) return ['success' => false, 'message' => 'Submission not found.'];
    $currentStatus = strtolower((string) ($sub['status'] ?? ''));
    if ($currentStatus === 'declined') return ['success' => true, 'message' => 'Submission already declined.'];
    $wasApproved = in_array($currentStatus, ['success', 'approved'], true);
    if (!$wasApproved && $currentStatus !== 'pending') return ['success' => false, 'message' => 'Submission is not pending.'];

    $taskTokens = 0;
    try {
        $tokenStmt = $db->prepare("SELECT tokens FROM tasks WHERE id = ?");
        $tokenStmt->execute([$sub['task_id']]);
        $taskTokens = max(0, (int) ($tokenStmt->fetchColumn() ?: 0));
    } catch (Exception $e) {
        $taskTokens = 0;
    }

    $db->beginTransaction();
    try {
        $lockedSubmission = findTaskSubmissionForAdminAction($submissionId, $rowKey, $rowRef, true);
        if (!$lockedSubmission) {
            throw new RuntimeException('Submission not found.');
        }
        $lockedStatus = strtolower((string) ($lockedSubmission['status'] ?? ''));
        if ($lockedStatus === 'declined') {
            $db->rollBack();
            return ['success' => true, 'message' => 'Submission already declined.'];
        }
        $wasApproved = in_array($lockedStatus, ['success', 'approved'], true);
        if (!$wasApproved && $lockedStatus !== 'pending') {
            $db->rollBack();
            return ['success' => false, 'message' => 'Submission is not pending.'];
        }
        $sub = $lockedSubmission;

        $taskUpdateSql = "UPDATE task_submissions SET status='declined'";
        $taskUpdateParams = [];
        if (tableHasColumn($db, 'task_submissions', 'admin_note')) {
            $taskUpdateSql .= ", admin_note=?";
            $taskUpdateParams[] = $adminNote;
        }
        if (tableHasColumn($db, 'task_submissions', 'admin_invitation_id')) {
            $taskUpdateSql .= ", admin_invitation_id=?";
            $taskUpdateParams[] = trim($adminInvitationId);
        }
        $submissionWhereParams = [];
        $submissionWhere = getTaskSubmissionAdminWhereClause($sub, $submissionWhereParams);
        $taskUpdateSql .= ", updated_at=NOW() WHERE {$submissionWhere} LIMIT 1";
        $taskUpdateParams = array_merge($taskUpdateParams, $submissionWhereParams);
        $taskStmt = $db->prepare($taskUpdateSql);
        $taskStmt->execute($taskUpdateParams);
        if ($taskStmt->rowCount() !== 1) {
            throw new RuntimeException('Unable to update the selected submission.');
        }

        if ($wasApproved) {
            $userSql = "UPDATE users SET points = GREATEST(points - ?, 0)";
            $userParams = [(int) $sub['points']];
            if (tableHasColumn($db, 'users', 'tasks_earned_points')) {
                $userSql .= ", tasks_earned_points = GREATEST(tasks_earned_points - ?, 0)";
                $userParams[] = (int) $sub['points'];
            }
            if ($taskTokens > 0) {
                foreach (['tokens', 'token_3d', 'token_15d'] as $tokenColumn) {
                    if (tableHasColumn($db, 'users', $tokenColumn)) {
                        $userSql .= ", {$tokenColumn} = GREATEST({$tokenColumn} - ?, 0)";
                        $userParams[] = $taskTokens;
                    }
                }
            }
            $userSql .= " WHERE id = ?";
            $userParams[] = (int) $sub['user_id'];
            $db->prepare($userSql)->execute($userParams);
        }

        if (!empty($sub['id'])) {
            try {
                $historyStatuses = $wasApproved ? ['pending', 'success'] : ['pending'];
                $historyId = findTaskSubmissionPointsHistoryId($db, $sub, $historyStatuses);
                if ($historyId > 0) {
                    $historySql = "UPDATE points_history SET status='declined'";
                    $historyParams = [];
                    if (tableHasColumn($db, 'points_history', 'admin_note')) {
                        $historySql .= ", admin_note=?";
                        $historyParams[] = $adminNote;
                    }
                    $historySql .= " WHERE id=?";
                    $historyParams[] = $historyId;
                    $db->prepare($historySql)->execute($historyParams);
                }
            } catch (Exception $e) {
                $historySql = "UPDATE points_history SET status='declined'";
                $historyParams = [];
                if (tableHasColumn($db, 'points_history', 'admin_note')) {
                    $historySql .= ", admin_note=?";
                    $historyParams[] = $adminNote;
                }
                $historyStatuses = $wasApproved ? ['pending', 'success'] : ['pending'];
                $placeholders = implode(',', array_fill(0, count($historyStatuses), '?'));
                $historySql .= " WHERE user_id=? AND task_id=? AND status IN ($placeholders) ORDER BY created_at DESC LIMIT 1";
                $historyParams[] = (int) $sub['user_id'];
                $historyParams[] = (int) $sub['task_id'];
                foreach ($historyStatuses as $historyStatus) {
                    $historyParams[] = $historyStatus;
                }
                $db->prepare($historySql)->execute($historyParams);
            }
        }

        $db->commit();
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'message' => 'Failed to decline task: ' . $e->getMessage()];
    }

    try {
        updateUserLevel((int) $sub['user_id']);
    } catch (Throwable $e) {}
    try {
        addNotification(
            (int) $sub['user_id'],
            'task',
            'Task Declined',
            'Your submitted task was declined' . ($adminNote !== '' ? ': ' . $adminNote : '.')
        );
    } catch (Throwable $e) {}

    logDashboardActivity('task_declined', 'task_submission', (int) ($sub['id'] ?? $submissionId), 'Declined task submission.', [
        'submission_id' => (int) ($sub['id'] ?? $submissionId),
        'task_id' => (int) ($sub['task_id'] ?? 0),
        'user_id' => (int) ($sub['user_id'] ?? 0),
        'admin_note' => $adminNote,
        'was_approved' => $wasApproved,
    ]);

    return ['success' => true, 'message' => $wasApproved ? 'Approved task was reversed and declined successfully.' : 'Task declined successfully.'];
}

// Return a declined quiz-cash withdrawal to its exact pre-submission state.
// The withdrawal record is only a reservation while pending; approval keeps it,
// while decline deletes it so the user can immediately submit the same tier.
function restoreQuizCashBonusAfterDecline(PDO $db, array $tx): array {
    $key = (string)($tx['row_key'] ?? '');
    if (!preg_match('/^quiz_cash_bonus_stage_([1-3])$/', $key, $m)) return ['ok' => true, 'handled' => false];
    $uid=(int)($tx['user_id'] ?? 0); $stage=(int)$m[1]; $txId=(int)($tx['id'] ?? 0);
    if ($uid<=0 || $txId<=0) return ['ok'=>false,'message'=>'Invalid quiz bonus withdrawal.'];
    try {
        ensureColumns($db, 'waiz_quiz_cash_bonus_withdrawals', [
            'baseline_correct' => "ALTER TABLE waiz_quiz_cash_bonus_withdrawals ADD COLUMN baseline_correct INT(11) NOT NULL DEFAULT 0 AFTER redeem_transaction_id",
        ]);
        $q=$db->prepare('SELECT baseline_correct, created_at FROM waiz_quiz_cash_bonus_withdrawals WHERE user_id=? AND stage=? AND redeem_transaction_id=? FOR UPDATE');
        $q->execute([$uid,$stage,$txId]); $reservation=$q->fetch(PDO::FETCH_ASSOC);
        if (!$reservation) return ['ok'=>true,'handled'=>false];
        $baseline=(int)($reservation['baseline_correct'] ?? 0);
        // Old requests created before the snapshot column are repaired to a
        // claimable baseline, based on answers earned by the submission time.
        if ($baseline === 0) {
            $requirements=[1=>300,2=>1500,3=>10000]; $cfg=getRewardSetting('quiz_cash_bonus');
            if (is_array($cfg) && isset($cfg['tiers'][$stage-1]['required'])) $requirements[$stage]=max(1,(int)$cfg['tiers'][$stage-1]['required']);
            $earned=$db->prepare('SELECT COALESCE(SUM(correct_count),0) FROM user_quiz_sessions WHERE user_id=? AND created_at>=? AND created_at<=?');
            $earned->execute([$uid,'2026-07-29 00:00:00',(string)$reservation['created_at']]);
            $baseline=max(0,(int)$earned->fetchColumn()-($requirements[$stage]??1));
        }
        $db->prepare('UPDATE waiz_quiz_cash_bonus_progress SET stage=?, baseline_correct=?, baseline_version=3, updated_at=NOW() WHERE user_id=?')
           ->execute([$stage,$baseline,$uid]);
        $db->prepare('DELETE FROM waiz_quiz_cash_bonus_withdrawals WHERE user_id=? AND stage=? AND redeem_transaction_id=?')->execute([$uid,$stage,$txId]);
        // Stage 1 also mirrors its transaction id on users for the retired
        // legacy promo. Clear only this declined id or State would mistake the
        // rejection for a successful legacy payout and lock Stage 1 again.
        if ($stage === 1) {
            $db->prepare('UPDATE users SET notif_promo_tx_id=NULL WHERE id=? AND notif_promo_tx_id=?')
               ->execute([$uid,$txId]);
        }
        return ['ok'=>true,'handled'=>true];
    } catch (Throwable $e) { error_log('Quiz cash bonus decline rollback failed: '.$e->getMessage()); return ['ok'=>false,'message'=>'Could not restore this quiz bonus.']; }
}

/* Telegram redemption approval receipts.  These are intentionally separate
 * from subscriber broadcasts: a group receipt only goes to selected verified
 * chats and a private receipt only ever targets the redeemer's own Telegram ID.
 */
function ensureTelegramRedeemReceiptSchema(PDO $db): void {
    /* DDL implicitly COMMITS in MySQL. Called inside a caller's transaction,
       every CREATE/ALTER below would silently settle that caller's half-finished
       work — a payout committed before its ledger row was written. The tables are
       always created by the first call outside a transaction, so skipping here
       costs nothing and closes the hole. */
    if ($db->inTransaction()) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_telegram_redeem_receipt_settings (
        id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        bot VARCHAR(32) NOT NULL DEFAULT 'learnify',
        group_enabled TINYINT(1) NOT NULL DEFAULT 0,
        target_ids_json TEXT NULL,
        user_enabled TINYINT(1) NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_telegram_redeem_receipts (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        redeem_id BIGINT UNSIGNED NOT NULL,
        delivery_kind ENUM('group','user','user_decline') NOT NULL,
        bot VARCHAR(32) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        detail TEXT NULL,
        sent_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        app VARCHAR(16) NOT NULL DEFAULT 'waiz',
        UNIQUE KEY waiz_redeem_receipt_once (app, redeem_id, delivery_kind)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    /* The four apps number their payouts independently, so Learnify #508 and
       Hearnify #508 are different payouts. Keyed on redeem_id alone, the second
       one to be settled would find the row already claimed and silently send
       nothing. The key therefore carries the app. */
    ensureColumns($db, 'waiz_telegram_redeem_receipts', [
        'app' => "ALTER TABLE waiz_telegram_redeem_receipts ADD COLUMN app VARCHAR(16) NOT NULL DEFAULT 'waiz'",
    ]);
    try {
        $keyCols = (string) $db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
                                          FROM information_schema.STATISTICS
                                         WHERE TABLE_SCHEMA=DATABASE()
                                           AND TABLE_NAME='waiz_telegram_redeem_receipts'
                                           AND INDEX_NAME='waiz_redeem_receipt_once'")->fetchColumn();
        if ($keyCols !== '' && stripos($keyCols, 'app') === false) {
            $db->exec("ALTER TABLE waiz_telegram_redeem_receipts DROP INDEX waiz_redeem_receipt_once,
                       ADD UNIQUE KEY waiz_redeem_receipt_once (app, redeem_id, delivery_kind)");
        }
    } catch (Throwable $e) { error_log('Redeem receipt key widen: ' . $e->getMessage()); }
    // Installs that predate decline receipts. Both are additive and safe to
    // re-run; a decline is a SEPARATE delivery kind so it can never collide
    // with the approval receipt already claimed for the same redeem id.
    ensureColumns($db, 'waiz_telegram_redeem_receipt_settings', [
        'decline_enabled' => "ALTER TABLE waiz_telegram_redeem_receipt_settings ADD COLUMN decline_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER user_enabled",
        // Receipt channels per app (2026-10-22).
        'app_targets_json' => "ALTER TABLE waiz_telegram_redeem_receipt_settings ADD COLUMN app_targets_json TEXT NULL",
    ]);
    try {
        $kinds = (string) $db->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS
                                       WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='waiz_telegram_redeem_receipts'
                                         AND COLUMN_NAME='delivery_kind'")->fetchColumn();
        if ($kinds !== '' && stripos($kinds, 'user_decline') === false) {
            $db->exec("ALTER TABLE waiz_telegram_redeem_receipts MODIFY delivery_kind ENUM('group','user','user_decline') NOT NULL");
        }
    } catch (Throwable $e) { error_log('Redeem receipt kind widen: ' . $e->getMessage()); }
    $db->exec("INSERT IGNORE INTO waiz_telegram_redeem_receipt_settings (id) VALUES (1)");
}

/**
 * "xhianx" → "x***nx".
 *
 * A group receipt is public proof that payouts really happen, so it must not
 * publish who was paid. First and last characters stay so a member can still
 * recognise their own row; everything between them is covered.
 */
function waizMaskMemberName(string $name): string {
    // One public-name rule everywhere (juandela → j******a): shared/public-names.php.
    if (trim($name) === '') return 'Member';
    require_once __DIR__ . '/shared/public-names.php';
    return waizMaskPublicName($name);
}

function telegramRedeemReceiptSettings(): array {
    $db=getDB(); ensureTelegramRedeemReceiptSchema($db);
    require_once __DIR__.'/shared/payout-receipt-outbox.php';
    waizRestorePrivateReceiptSettings($db);
    $row=$db->query('SELECT * FROM waiz_telegram_redeem_receipt_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:[];
    $ids=json_decode((string)($row['target_ids_json']??'[]'),true);
    return ['bot'=>(string)($row['bot']??'learnify'),'group_enabled'=>!empty($row['group_enabled']),'target_ids'=>array_values(array_unique(array_filter(array_map('intval',is_array($ids)?$ids:[])))),'user_enabled'=>!empty($row['user_enabled']),'decline_enabled'=>!empty($row['decline_enabled']),'app_targets'=>waizRedeemReceiptDecodeTargets($row['app_targets_json']??'')];
}

function saveTelegramRedeemReceiptSettings(array $input): array {
    require_once __DIR__.'/learnify/protected/config.local.php'; require_once __DIR__.'/learnify/bot_functions.php';
    $bot=(string)($input['bot']??'learnify');
    if(!isset(waizBotRegistry()[$bot])||waizBotToken($bot)==='') return ['success'=>false,'message'=>'Choose a configured Telegram bot.'];
    $group=!empty($input['group_enabled']); $user=!empty($input['user_enabled']); $decline=!empty($input['decline_enabled']);
    $requested=array_values(array_unique(array_filter(array_map('intval',(array)($input['target_ids']??[])))));
    $allowed=[]; foreach(getBotBroadcastChats($bot) as $chat) if(!empty($chat['active'])&&!empty($chat['can_post'])) $allowed[]=(int)$chat['chat_id'];
    $targets=array_values(array_intersect($requested,$allowed));
    if($group&&!$targets)return ['success'=>false,'message'=>'Select at least one verified destination, or turn off group receipts.'];
    $db=getDB(); ensureTelegramRedeemReceiptSchema($db);
    $db->prepare('UPDATE waiz_telegram_redeem_receipt_settings SET bot=?, group_enabled=?, target_ids_json=?, user_enabled=?, decline_enabled=? WHERE id=1')
       ->execute([$bot,$group?1:0,json_encode($targets),$user?1:0,$decline?1:0]);
    if($group)foreach($targets as $chat)$db->prepare('UPDATE waiz_bot_broadcast_chats SET receipt_enabled=1,updated_at=NOW() WHERE bot=? AND chat_id=?')->execute([$bot,$chat]);
    return ['success'=>true,'message'=>'Approval receipt settings saved.','settings'=>telegramRedeemReceiptSettings()];
}

/**
 * Receipt channels per app (2026-10-22). Each app can post its public receipts
 * to channels of its own — any chat a configured bot can post in, delivered by
 * that bot. An app with none chosen uses the shared channels switched on in
 * Groups & channels. Stored as {"waiz":[{"bot":"learnify","chat":-100…}],…}.
 */
function waizRedeemReceiptDecodeTargets($json): array {
    $map = json_decode((string) $json, true);
    $out = [];
    foreach (is_array($map) ? $map : [] as $app => $list) {
        if (!in_array($app, ['waiz', 'pald', 'hear', 'trace', 'promo'], true) || !is_array($list)) continue;
        foreach ($list as $t) {
            $bot = (string) ($t['bot'] ?? ''); $chat = (int) ($t['chat'] ?? 0);
            if ($bot !== '' && $chat < 0) $out[$app][] = ['bot' => $bot, 'chat' => $chat];
        }
    }
    return $out;
}

/** Every group or channel a configured bot can post in — the choices for a receipt channel. */
function waizRedeemReceiptDestinations(): array {
    require_once __DIR__ . '/learnify/protected/config.local.php'; require_once __DIR__ . '/learnify/bot_functions.php';
    $out = [];
    foreach (waizBotRegistry() as $bot => $meta) {
        if (waizBotToken((string) $bot) === '') continue;
        foreach (getBotBroadcastChats((string) $bot) as $c) {
            if (empty($c['active']) || empty($c['can_post']) || (int) $c['chat_id'] >= 0) continue;
            $out[] = ['bot' => (string) $bot, 'bot_label' => (string) ($meta['label'] ?? $bot), 'chat' => (int) $c['chat_id'],
                      'title' => (string) ($c['title'] ?? ''), 'username' => (string) ($c['username'] ?? ''), 'type' => (string) ($c['chat_type'] ?? '')];
        }
    }
    return $out;
}

/** Save each app's receipt channels; only verified destinations are kept. */
function saveTelegramRedeemReceiptAppTargets(array $map): array {
    $allowed = [];
    foreach (waizRedeemReceiptDestinations() as $d) $allowed[$d['bot'] . '|' . $d['chat']] = true;
    $clean = [];
    foreach (waizRedeemReceiptDecodeTargets(json_encode($map)) as $app => $list) {
        foreach ($list as $t) if (isset($allowed[$t['bot'] . '|' . $t['chat']])) $clean[$app][] = $t;
    }
    $db = getDB(); ensureTelegramRedeemReceiptSchema($db);
    $db->prepare('UPDATE waiz_telegram_redeem_receipt_settings SET app_targets_json=? WHERE id=1')->execute([json_encode((object) $clean)]);
    foreach($clean as $list)foreach($list as $t)$db->prepare('UPDATE waiz_bot_broadcast_chats SET receipt_enabled=1,updated_at=NOW() WHERE bot=? AND chat_id=?')->execute([$t['bot'],$t['chat']]);
    return ['success' => true, 'message' => 'Receipt channels saved.', 'app_targets' => $clean];
}

/** The verified channels one app's public receipts go to, or [] for the shared channels. */
function waizRedeemReceiptTargetsForApp(array $settings, string $appKey): array {
    $list = $settings['app_targets'][$appKey] ?? [];
    if (!$list) return [];
    $ok = [];
    foreach (waizRedeemReceiptDestinations() as $d) $ok[$d['bot'] . '|' . $d['chat']] = true;
    return array_values(array_filter($list, static fn(array $t): bool => isset($ok[$t['bot'] . '|' . $t['chat']])));
}

/**
 * One receipt, two audiences, two outcomes.
 *
 * GROUP copy is public proof that payouts happen, so the member is MASKED and
 * the amount stays in pesos — the operator's base currency, the same number in
 * every chat. A DECLINE is never public: it is between the player and the
 * operator, so this returns an EMPTY group body for a decline and the sender
 * refuses to post one.
 *
 * PRIVATE copy is for the player, so it is written in THEIR OWN money. The row
 * stores its amount in whatever currency it was requested in, so the value is
 * taken back to pesos and re-expressed with the player's own symbol, placement
 * and rate. Those rates are exactly what the dashboard's Currency Values page
 * writes — waizCurrencyTable() applies the `currency_rates` override — so a
 * receipt can never quote a rate the dashboard does not show.
 *
 * Cents are shown when the currency is counted in single units (step <= 1) and
 * dropped otherwise, because a receipt has to state the exact amount paid. The
 * shared waizFormatMoney() is built for whole-unit chips and would print "₱10"
 * for a ₱10.00 payout.
 *
 * @param string $kind 'approved' | 'declined'
 */
function waizRedeemReceiptText(array $tx, string $kind = 'approved', string $app = 'waiz'): array {
    if (function_exists('waizLocaleEngine')) waizLocaleEngine();
    $declined = strtolower(trim($kind)) === 'declined';
    $paid = strtolower(trim($kind)) === 'paid';

    $rowCurrency = strtoupper(trim((string)($tx['currency'] ?? ''))) ?: 'PHP';
    $rowAmount   = (float)($tx['pesos'] ?? 0);
    $php = ($rowCurrency === 'PHP' || !function_exists('waizConvertToPhp'))
        ? $rowAmount
        : waizConvertToPhp($rowAmount, $rowCurrency);

    // Which money this player reads. An explicit code wins; otherwise the
    // country their account is stamped with decides, exactly as the apps do.
    $userCurrency = strtoupper(trim((string)($tx['user_currency'] ?? '')));
    if ($userCurrency === '' && function_exists('waizCurrencyForCountry')) {
        $cc = strtoupper(trim((string)($tx['geo_country'] ?? '')));
        if ($cc !== '') $userCurrency = waizCurrencyForCountry($cc);
    }
    if ($userCurrency === '' || (function_exists('waizCurrencyExists') && !waizCurrencyExists($userCurrency))) {
        $userCurrency = $rowCurrency;
    }
    /* Converted at the rate, NOT step-rounded.
     *
     * waizConvertFromPhp() rounds to the currency's redeem step in the
     * direction that protects the business — right when setting a goal or a
     * payout target, wrong when REPORTING money that has already moved. USD
     * has step 1, so a ₱10 payout (about $0.17) floored to "$0.00"; Indonesia
     * read "Rp 2,000" for what was really Rp 2,400. A receipt must state the
     * amount that was actually sent, so it uses the plain rate and lets the
     * formatter decide the decimals. */
    $userAmount = $php;
    if ($userCurrency !== 'PHP' && function_exists('waizCurrency')) {
        $rate = (float) (waizCurrency($userCurrency)['rate'] ?? 0);
        if ($rate > 0) $userAmount = $php * $rate;
    }

    /* Receipts state dollars (2026-11-04, operator): the channel post and the private copy both read $, at the
       fixed platform rate $1 = ₱60. Inside the apps every player still sees their own money. */
    $usdRate = function_exists('waizCurrency') ? (float) (waizCurrency('USD')['rate'] ?? 0) : 0.0;
    if ($usdRate <= 0) $usdRate = 1 / 60;
    $usd = $php * $usdRate;

    $money = static function (float $value, string $code): string {
        $code = strtoupper($code ?: 'PHP');
        if (!function_exists('waizCurrency')) return ($code === 'USD' ? '$' : '₱') . number_format($value, 2);
        $cur = waizCurrency($code);
        $dec = ((float)($cur['step'] ?? 1)) <= 1 ? 2 : 0;
        $num = number_format($value, $dec);
        $gap = !empty($cur['space']) ? ' ' : '';
        return ($cur['pos'] ?? 'before') === 'after' ? $num . $gap . $cur['symbol'] : $cur['symbol'] . $gap . $num;
    };

    $id     = (int)($tx['id'] ?? 0);
    $method = trim((string)($tx['method'] ?? '')) ?: 'Withdrawal';
    $account = trim((string)($tx['account'] ?? $tx['acc_number'] ?? $tx['payout_masked'] ?? ''));
    // A QR payout keeps its image's marker where the account would be (shared/payout-qr.php, 2026-10-22).
    if (preg_match('/^QR-[a-f0-9]{8,64}$/D', $account) || str_starts_with($account, 'QR code: ')) $account = 'QR code';
    $name   = trim((string)($tx['username'] ?? '')) ?: ('User #' . (int)($tx['user_id'] ?? 0));
    $when   = (string)($tx['paid_at']??$tx['updated_at']??date('Y-m-d H:i:s'));
    $word   = $declined ? 'Declined' : ($paid ? 'Paid' : 'Approved');
    $appKey = strtolower(trim($app));
    $appName = ['waiz'=>'Learnify','learnify'=>'Learnify','hear'=>'Hearnify','hearnify'=>'Hearnify',
                'pald'=>'PaldEarn','paldearn'=>'PaldEarn','trace'=>'Tracearn','tracearn'=>'Tracearn'][$appKey] ?? 'Learnify';

    $group = $declined ? '' : implode("\n", [
        "Receipt #{$id}",
        "App: {$appName}",
        'Member: ' . waizMaskMemberName($name),
        'Amount: ' . $money($usd, 'USD'),
        "Method: {$method}",
        "Status: {$word}",
        "{$word}: {$when}",
    ]);

    // No "Member:" line in the private copy — the reader is the member.
    $lines = [
        "Receipt #{$id}",
        'Amount: ' . $money($usd, 'USD'),
        "Method: {$method}",
    ];
    if ($account !== '') $lines[] = 'Account: ' . $account;
    $reference=trim((string)($tx['paid_reference']??$tx['payment_reference']??''));
    if($paid&&$reference!=='')$lines[]='Payment reference: '.$reference;
    $lines[] = "Status: {$word}";
    $lines[] = "{$word}: {$when}";
    $reason = trim((string)($tx['admin_comment'] ?? ''));
    if ($declined && $reason !== '') $lines[] = 'Reason: ' . $reason;
    $lead = $declined
        ? 'Your withdrawal was declined and the balance has been returned to your account.'
        : ($paid ? 'Your withdrawal has been paid.' : 'Your withdrawal has been approved for transfer.');

    return [
        'title'    => $declined ? '❌ Withdrawal Declined' : ($paid ? '✅ Withdrawal Paid' : '✅ Withdrawal Approved'),
        'group'    => $group,
        'user'     => $lead . "\n\n" . implode("\n", $lines),
        'currency' => 'USD',
        'user_currency' => $userCurrency, // what the apps show this player (unused by receipts since 2026-11-04)
        'user_amount' => $userAmount,
        'php'      => $php,
        'usd'      => $usd,
        'declined' => $declined,
    ];
}

/**
 * Which bot talks to this app's players.
 *
 * A Learnify player started @learnifyapp_bot, a PaldEarn player started
 * @paldearn_bot. Sending a Learnify receipt through the PaldEarn bot does not
 * just look wrong — Telegram refuses it outright, because that person never
 * started that bot. So the app decides the bot, and an app whose bot has no
 * token configured falls back to the operator's configured receipt bot rather
 * than silently sending nothing.
 */
function waizRedeemReceiptBotForApp(string $app, string $configuredBot = ''): string {
    $app = strtolower(trim($app));
    $map = ['waiz'=>'learnify','learnify'=>'learnify','pald'=>'paldearn','paldearn'=>'paldearn',
            'hear'=>'hearnify','hearnify'=>'hearnify','trace'=>'tracearn','tracearn'=>'tracearn'];
    $slug = $map[$app] ?? '';
    if ($slug !== '') return $slug;
    return $configuredBot !== '' ? $configuredBot : (function_exists('waizBotDefaultSlug') ? waizBotDefaultSlug() : 'learnify');
}

/**
 * The player's Telegram id, looked up in the database that actually owns them.
 *
 * Each app stores it on its own user row and they disagree on the column name,
 * so this cannot be one join. Learnify additionally prefers a live subscriber
 * record, because a private message is only permitted once that person has
 * started that specific bot.
 */
function waizRedeemReceiptTelegramId(string $app, int $userId, string $bot): string {
    $app = strtolower(trim($app));
    if ($userId <= 0) return '';
    try {
        if ($app === 'waiz' || $app === 'learnify') {
            $db = getDB();
            $q = $db->prepare('SELECT s.telegram_id FROM waiz_telegram_bot_subscribers s
                                 JOIN users u ON s.telegram_id=COALESCE(NULLIF(u.telegram_id,0),NULLIF(u.tg_user_id,0))
                                WHERE u.id=? AND s.bot=? AND s.active=1 ORDER BY s.last_seen_at DESC LIMIT 1');
            $q->execute([$userId, $bot]);
            $id = (string)($q->fetchColumn() ?: '');
            if ($id !== '') return $id;
            // No subscriber row (the bot was split out later): fall back to the
            // id the account itself carries.
            $q = $db->prepare('SELECT COALESCE(NULLIF(telegram_id,0),NULLIF(tg_user_id,0)) FROM users WHERE id=?');
            $q->execute([$userId]);
            return (string)($q->fetchColumn() ?: '');
        }
        if ($app === 'hear' || $app === 'hearnify') {
            if (!function_exists('hfHasDatabase') || !hfHasDatabase()) return '';
            $q = getHearnifyDB()->prepare('SELECT telegram_id FROM hf_users WHERE id=?');
            $q->execute([$userId]);
            return (string)($q->fetchColumn() ?: '');
        }
        if ($app === 'pald' || $app === 'paldearn') {
            require_once __DIR__ . '/dashboard/services/BotManagementService.php';
            $q = BotManagementService::paldDb()->prepare('SELECT tg_id FROM pe_users WHERE id=?');
            $q->execute([$userId]);
            return (string)($q->fetchColumn() ?: '');
        }
        if ($app === 'trace' || $app === 'tracearn') {
            require_once __DIR__ . '/dashboard/services/TracearnAdminService.php';
            if (!TracearnAdminService::available()) return '';
            $row = \Tracearn\DB::one('SELECT telegram_id FROM tr_users WHERE id=?', [$userId]);
            return (string)($row['telegram_id'] ?? '');
        }
    } catch (Throwable $e) {
        error_log('Redeem receipt telegram id (' . $app . '): ' . $e->getMessage());
    }
    return '';
}

/** Back-compat: the original approval-only entry point. */
function sendTelegramRedeemApprovalReceipt(array $tx, string $app = 'waiz'): void {
    sendTelegramRedeemReceipt($tx, 'approved', $app);
}

/**
 * Send a payout receipt for ANY app, for an approval or a decline.
 *
 * $app is the queue the row came from ('waiz'|'pald'|'hear'|'trace' or the full
 * slug). It decides which bot delivers, which database holds the player's
 * Telegram id, and — through the receipt ledger — makes repeated admin clicks
 * idempotent per outcome.
 */
function sendTelegramRedeemReceipt(array $tx, string $kind = 'approved', string $app = 'waiz'): void {
    try {
        require_once __DIR__.'/learnify/protected/config.local.php';
        require_once __DIR__.'/learnify/bot_functions.php';
        require_once __DIR__.'/shared/payout-receipt-outbox.php';
        $db=getDB();ensureTelegramRedeemReceiptSchema($db);waizEnsureReceiptOutbox($db);
        $settings=telegramRedeemReceiptSettings();$declined=$kind==='declined';
        $paid=$kind==='paid'||trim((string)($tx['paid_reference']??$tx['payment_reference']??''))!=='';
        if($paid)$kind='paid';
        $wantUser=$declined?!empty($settings['decline_enabled']):!empty($settings['user_enabled']);
        $bot=waizRedeemReceiptBotForApp($app,(string)$settings['bot']);
        $copy=waizRedeemReceiptText($tx,$kind,$app);$redeemId=(int)($tx['id']??0);if($redeemId<=0)return;
        $appKey=['learnify'=>'waiz','waiz'=>'waiz','hearnify'=>'hear','hear'=>'hear','paldearn'=>'pald','pald'=>'pald','tracearn'=>'trace','trace'=>'trace'][strtolower(trim($app))]??'waiz';
        /* Public receipt (2026-10-23): every channel switched on for receipts in ANY bot's Groups & channels (or the
           app's own receipt channels), once per payout — at approval or payment, whichever comes first, with its true
           status ("Approved" / "Paid"). It used to wait for a payment reference and read only the shared receipt
           bot's channels, so Hearnify approvals, Pald Earn, Tracearn and manual payouts never reached a channel. */
        $settingsRow=$db->query('SELECT * FROM waiz_telegram_redeem_receipt_settings WHERE id=1')->fetch(PDO::FETCH_ASSOC)?:[];
        $groupTargets=$declined||$copy['group']===''?[]:waizReceiptChannelTargets($db,$settingsRow,$appKey,!empty($settings['group_enabled']));
        if(!$wantUser&&!$groupTargets)return;
        $payload=static fn($body)=>['text'=>'<b>'.htmlspecialchars($copy['title'],ENT_QUOTES,'UTF-8')."</b>\n\n".htmlspecialchars($body,ENT_QUOTES,'UTF-8'),'parse_mode'=>'HTML'];
        if($groupTargets&&!waizReceiptGroupQueued($db,$appKey,$redeemId)){
            foreach($groupTargets as $t)waizQueueReceipt($db,$appKey,$redeemId,$paid?'group_paid':'group_approved',$t['bot'],$t['chat'],$payload($copy['group']));
        }
        if($wantUser){
            $telegramId=waizRedeemReceiptTelegramId($app,(int)($tx['user_id']??0),$bot);
            if((int)$telegramId>0){
                require_once __DIR__.'/shared/bot-update-buttons.php';
                /* Rate & review · points back (2026-11-04): Learnify, Hearnify and Pald Earn approvals and payments invite
                   the player to rate the app; any honest rating gets the configured percentage of the approved cash-payout total back in the app's Points, once per
                   player (shared/payout-reviews.php). Declines never carry it. */
                $offerText='';$rows=[];
                if(!$declined){
                    try{
                        require_once __DIR__.'/shared/payout-reviews.php';
                        $offerUid=(int)($tx['user_id']??0);
                        $total=waizPayoutReviewApprovedTotal($db,$app,$offerUid);
                        $offerRedeemId=(int)($total['redeem_id']??$redeemId);
                        $offerPhp=(float)($total['php']??($copy['php']??0));
                        $offer=waizPayoutReviewOffer($db,$app,$offerUid,$offerRedeemId,$offerPhp);
                        if($offer){$offerText="\n\n⭐ ".waizPayoutReviewOfferText($offer);$rows[]=[['text'=>'⭐ Rate & review · +'.number_format((int)$offer['points']).' points back','url'=>$offer['url']]];}
                    }catch(Throwable $e){error_log('Receipt review offer: '.$e->getMessage());}
                }
                waizQueueReceipt($db,$appKey,$redeemId,$declined?'user_decline':($paid?'user_paid':'user_approved'),$bot,(int)$telegramId,
                    $payload($copy['user'].$offerText)+['reply_markup'=>['inline_keyboard'=>waizBotUpdateKeyboard($bot,$rows)]]);
            }
        }
        waizScheduleReceiptOutbox($db);
        // Ordinary Apache has no finish-request hook. Deliver this committed
        // decision now; failed recipients remain in the durable retry queue.
        // Scope this attempt so an older backlog cannot starve this receipt.
        waizFlushReceiptOutbox($db,10,static fn($bot,$payload)=>waizBotApiFor($bot,'sendMessage',$payload,2),['app'=>$appKey,'redeem_id'=>$redeemId],6);
    }catch(Throwable $e){error_log('Telegram redeem receipt: '.$e->getMessage());}
}

// Update redeem transaction status
function updateRedeemStatus(int $txId, string $status, string $comment = '', string $rowKey = '', string $paymentRef = '', string $actor = ''): array {
    $db = getDB();
    // Payment records (2026-10-21): the reference of the transfer is stored with the approval.
    require_once __DIR__ . '/shared/payouts.php';
    waizRedeemEnsurePaymentColumns($db);
    // One decision at a time per request (2026-11-27): the dashboard and the Promoters manager desk ($actor
    // 'manager:<id>') settle the same queue, so an approval and a decline can never both run on one withdrawal.
    $settleLock = function_exists('waizRedeemSettleLock') ? waizRedeemSettleLock($db, 'learnify:' . $txId) : null;
    if ($settleLock && !$settleLock->held) return ['success' => false, 'message' => 'Someone else is settling this withdrawal right now. Reload in a moment.'];
    $s = $db->prepare("
        SELECT rt.*, u.geo_country, u.username
        FROM redeem_transactions rt
        LEFT JOIN users u ON u.id = rt.user_id
        WHERE rt.id = ?
    ");
    $s->execute([$txId]);
    $tx = $s->fetch();
    if (!$tx) return ['success' => false, 'message' => 'Transaction not found.'];
    $currentStatus = strtolower((string) ($tx['status'] ?? ''));
    $normalizedStatus = strtolower(trim($status));
    if ($normalizedStatus === 'approved') {
        $normalizedStatus = 'success';
    }
    if (in_array($currentStatus, ['success', 'approved'], true) && $normalizedStatus === 'success') {
        return ['success' => true, 'message' => 'Transaction already approved.'];
    }
    if ($currentStatus === 'declined' && $normalizedStatus === 'declined') {
        return ['success' => true, 'message' => 'Transaction already declined.'];
    }
    if ($currentStatus !== 'pending') return ['success' => false, 'message' => 'Transaction is not pending.'];

    // The review UI supplies the immutable row key as an extra guard for
    // older installations where the selected row did not include it.
    if (empty($tx['row_key']) && $rowKey !== '') $tx['row_key'] = $rowKey;

    $userId = (int) $tx['user_id'];
    $currency = strtoupper(trim((string) ($tx['currency'] ?? '')));
    waizLocaleEngine();
    $hasCurrency = waizCurrencyExists($currency);
    if (!$hasCurrency) {
        $currency = waizDashLegacyRedeemCurrency($tx['geo_country'] ?? '');
    }
    $points = (int) ($tx['points'] ?? 0);
    if ($points > 0 && !$hasCurrency) {
        $expectedNet = waizDashRedeemNetForPoints($points, $currency);
        $storedNet = round((float) ($tx['pesos'] ?? 0), 2);
        if (abs($storedNet - $expectedNet) > 0.011 || strtoupper(trim((string) ($tx['currency'] ?? ''))) !== $currency) {
            $db->prepare("UPDATE redeem_transactions SET pesos = ?, currency = ?, updated_at = NOW() WHERE id = ? AND status = 'pending'")
               ->execute([$expectedNet, $currency, $txId]);
            $tx['pesos'] = $expectedNet;
            $tx['currency'] = $currency;
        }
    }

    if ($normalizedStatus === 'success') {
        // Approving means the money was already sent — so it is recorded with the transfer's reference,
        // who recorded it and when. Without a reference nothing is marked sent.
        $paymentRef = waizCleanPaymentReference($paymentRef);
        if ($paymentRef === '') {
            return ['success' => false, 'message' => 'Enter the payment reference of the transfer you sent (for example the GCash reference number). A withdrawal is marked sent only with its reference.'];
        }
        $paidBy = $actor !== '' ? $actor : 'admin:' . (string) ($_SESSION['admin_id'] ?? $_SESSION['user_id'] ?? (function_exists('getDashboardAuthRole') ? getDashboardAuthRole() : 'dashboard'));
        $mark = $db->prepare("UPDATE redeem_transactions SET status='success', paid_reference=?, paid_at=NOW(), paid_by=?, updated_at=NOW() WHERE id=? AND status='pending'");
        $mark->execute([$paymentRef, mb_substr($paidBy, 0, 80), $txId]);
        if ($mark->rowCount() !== 1) return ['success' => true, 'message' => 'Transaction already approved.'];
        $tx['paid_reference'] = $paymentRef;
        if (strcasecmp((string) ($tx['method'] ?? ''), 'Spin Wheel') === 0) {
            $stateStmt = $db->prepare("SELECT invite_offset FROM user_spin_state WHERE user_id = ?");
            $stateStmt->execute([$userId]);
            $stateRow = $stateStmt->fetch(PDO::FETCH_ASSOC);
            if (!$stateRow) {
                $db->prepare("INSERT IGNORE INTO user_spin_state (user_id, phase, intro_used, coins, spins, invite_offset) VALUES (?, 'intro', 0, 0, 2, 0)")
                   ->execute([$userId]);
                $stateRow = ['invite_offset' => 0];
            }

            $inviteOffset = max(0, (int) ($stateRow['invite_offset'] ?? 0));
            $cycleQualInvites = max(0, getQuizQualifiedInviteCount($db, $userId) - $inviteOffset);
            $consumeInvites = $cycleQualInvites >= SPIN_WHEEL_INVITE_REQUIREMENT ? SPIN_WHEEL_INVITE_REQUIREMENT : 0;

            if ($consumeInvites > 0) {
                $db->prepare("UPDATE user_spin_state SET phase = 'intro', intro_used = 0, coins = 0, spins = 2, invite_offset = invite_offset + ?, updated_at = NOW() WHERE user_id = ?")
                   ->execute([$consumeInvites, $userId]);
            } else {
                $db->prepare("UPDATE user_spin_state SET phase = 'intro', intro_used = 0, coins = 0, spins = 2, updated_at = NOW() WHERE user_id = ?")
                   ->execute([$userId]);
            }
        }
        if (function_exists('lwcOnRedeemSettled')) { try { lwcOnRedeemSettled($db, $tx, 'success'); } catch (Throwable $e) { error_log('wc2 paid mark: ' . $e->getMessage()); } }
        if ((int) ($tx['points'] ?? 0) > 0) {
            $db->prepare("
                UPDATE points_history SET status='success'
                WHERE user_id=? AND source LIKE 'Redeem%' AND status='pending'
                ORDER BY created_at DESC LIMIT 1
            ")->execute([$userId]);
        }
        addNotification(
            $userId,
            'redeem_approved',
            'Withdrawal sent',
            'Your withdrawal of ' . number_format((float) ($tx['pesos'] ?? 0), 2) . ' ' . (strtoupper((string) ($tx['currency'] ?? '')) ?: 'PHP')
                . ' via ' . (string) ($tx['method'] ?? 'your wallet') . ' was sent. Payment reference: ' . $paymentRef . '.'
        );
        // A receipt is dispatched only after the database status is approved.
        // The receipt ledger makes repeated admin clicks idempotent.
        sendTelegramRedeemApprovalReceipt($tx);
    } elseif ($normalizedStatus === 'declined') {
        $rollback = restoreQuizCashBonusAfterDecline($db, $tx);
        if (empty($rollback['ok'])) return ['success'=>false,'message'=>$rollback['message'] ?? 'Could not restore the declined quiz bonus.'];
        // Waiz Cash v2 withdrawal: its Waiz Cash comes back exactly once (status guard on waiz_wc_withdrawals).
        $wcReturned = false;
        if (function_exists('lwcOnRedeemSettled')) {
            try { $wcReturned = lwcOnRedeemSettled($db, $tx, 'declined', $comment); }
            catch (Throwable $e) { return ['success' => false, 'message' => 'Could not return the Waiz Cash. Nothing was changed — try again.']; }
        }
        if ((int) ($tx['points'] ?? 0) > 0) {
            $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$tx['points'], $userId]);
        }
        $db->prepare("UPDATE redeem_transactions SET status='declined', admin_comment=?, updated_at=NOW() WHERE id=?")
           ->execute([$comment, $txId]);
        if ((int) ($tx['points'] ?? 0) > 0) {
            $db->prepare("
                UPDATE points_history SET status='declined', admin_note=?
                WHERE user_id=? AND source LIKE 'Redeem%' AND status='pending'
                ORDER BY created_at DESC LIMIT 1
            ")->execute([$comment, $userId]);
            insertPointsHistory($db, [
                'user_id' => $userId,
                'source' => 'Redeem Refunded',
                'points' => (int) $tx['points'],
                'status' => 'success',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        addNotification(
            $userId,
            'redeem_declined',
            'Redeem Declined',
            'Your redeem request was declined' . ($comment !== '' ? ': ' . $comment : ($wcReturned ? '. The Waiz Cash was returned to your balance.' : '. The points were returned to your balance.'))
        );
        // The decline receipt is PRIVATE only — sendTelegramRedeemReceipt()
        // refuses to post a decline to any group. Sent after the refund so the
        // player's balance is already correct when they read it.
        $tx['admin_comment'] = $comment;
        sendTelegramRedeemReceipt($tx, 'declined', 'waiz');
    }

    logDashboardActivity(
        $normalizedStatus === 'success' ? 'redeem_approved' : 'redeem_declined',
        'redeem_request',
        $txId,
        $normalizedStatus === 'success' ? 'Approved redeem request.' : 'Declined redeem request.',
        [
            'tx_id' => $txId,
            'user_id' => $userId,
            'points' => (int) ($tx['points'] ?? 0),
            'pesos' => (float) ($tx['pesos'] ?? 0),
            'comment' => $comment,
        ]
    );

    return ['success' => true];
}

function deleteZeroPointInactiveUsers(): array {
    $db = getDB();
    $stmt = $db->query("
        SELECT u.id,
               u.points,
               u.tokens,
               u.token_3d,
               u.token_15d,
               u.is_admin,
               u.last_seen,
               u.created_at,
               (
                   SELECT COUNT(*)
                   FROM task_submissions ts
                   WHERE ts.user_id = u.id
                     AND ts.status IN ('pending', 'success', 'approved', 'declined')
               ) AS activity_count
        FROM users u
        WHERE COALESCE(u.is_admin, 0) = 0
          AND COALESCE(u.points, 0) = 0
          AND COALESCE(u.tokens, 0) = 0
          AND COALESCE(u.token_3d, 0) = 0
          AND COALESCE(u.token_15d, 0) = 0
        ORDER BY u.id ASC
    ");
    $rows = $stmt->fetchAll();

    $deleted = 0;
    $skipped = 0;
    foreach ($rows as $row) {
        $inactiveSince = !empty($row['last_seen']) ? $row['last_seen'] : ($row['created_at'] ?? null);
        $inactiveTs = !empty($inactiveSince) ? strtotime((string) $inactiveSince) : false;
        $isOfflineLongEnough = $inactiveTs !== false && $inactiveTs <= strtotime('-3 days');
        $hasNoActivity = (int) ($row['activity_count'] ?? 0) === 0;

        if (!$isOfflineLongEnough || !$hasNoActivity) {
            $skipped++;
            continue;
        }

        $result = permanentlyDeleteUser((int) $row['id']);
        if (!empty($result['success'])) {
            $deleted++;
        } else {
            $skipped++;
        }
    }

    return [
        'success' => true,
        'deleted' => $deleted,
        'skipped' => $skipped,
        'message' => "Deleted {$deleted} inactive zero-point users."
    ];
}

// ===== ONE-TIME TOOL: ×10 all user points =====
// A dedicated single-row lock table makes this permanent and atomic. We RESERVE
// the lock row first (INSERT on a PRIMARY KEY) and only then run the bulk update,
// so a repeat/concurrent click hits the duplicate key and is refused — the tool
// can never double-apply. CREATE TABLE runs OUTSIDE the transaction (DDL implicitly
// commits in MySQL). Only `users.points` is touched — Waiz Cash, XP and tokens are
// left alone.
function waizEnsurePointsX10Lock(PDO $db): void {
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_points_x10_lock (
        lock_key VARCHAR(24) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL,
        applied_by INT NULL,
        users_affected INT NOT NULL DEFAULT 0,
        points_before BIGINT NOT NULL DEFAULT 0,
        points_after BIGINT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function waizGetPointsX10State(): array {
    $db = getDB();
    try {
        waizEnsurePointsX10Lock($db);
        $record = $db->query("SELECT applied_at, applied_by, users_affected, points_before, points_after FROM waiz_points_x10_lock WHERE lock_key = 'x10' LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Tools lock table unavailable.'];
    }
    $preview = ['users' => 0, 'points_total' => 0];
    try {
        $p = $db->query("SELECT COUNT(*) AS c, COALESCE(SUM(points), 0) AS s FROM users WHERE points > 0")->fetch(PDO::FETCH_ASSOC);
        $preview['users'] = (int) ($p['c'] ?? 0);
        $preview['points_total'] = (int) ($p['s'] ?? 0);
    } catch (Throwable $e) {}
    return ['ok' => true, 'done' => (bool) $record, 'record' => $record, 'preview' => $preview];
}

function waizMultiplyAllPointsX10(string $confirm, ?int $adminId): array {
    if (strtoupper(trim($confirm)) !== 'MULTIPLY X10') {
        return ['ok' => false, 'msg' => 'Type MULTIPLY X10 exactly to confirm.'];
    }
    $db = getDB();
    try {
        waizEnsurePointsX10Lock($db); // DDL — must run before the transaction begins.
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Could not prepare the tools lock.'];
    }

    $db->beginTransaction();
    try {
        // RESERVE FIRST: claim the one-time lock. A duplicate key means it already ran.
        try {
            $db->prepare("INSERT INTO waiz_points_x10_lock (lock_key, applied_at, applied_by) VALUES ('x10', NOW(), ?)")
               ->execute([$adminId]);
        } catch (Throwable $dup) {
            $db->rollBack();
            return ['ok' => false, 'already' => true, 'msg' => 'Already applied once. This one-time tool is locked.'];
        }

        $before = (int) $db->query("SELECT COALESCE(SUM(points), 0) FROM users")->fetchColumn();
        // Multiply. points*10 is evaluated as BIGINT by MySQL, and LEAST caps the
        // result so a stray huge balance can never overflow the column.
        $affected = (int) $db->exec("UPDATE users SET points = LEAST(points * 10, 2000000000) WHERE points > 0");
        $after = (int) $db->query("SELECT COALESCE(SUM(points), 0) FROM users")->fetchColumn();

        $db->prepare("UPDATE waiz_points_x10_lock SET users_affected = ?, points_before = ?, points_after = ? WHERE lock_key = 'x10'")
           ->execute([$affected, $before, $after]);

        $db->commit();
        return ['ok' => true, 'users_affected' => $affected, 'points_before' => $before, 'points_after' => $after];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('waizMultiplyAllPointsX10 error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Multiply failed and was rolled back. Nothing changed.'];
    }
}

// Admin: Add or subtract points from a user (does NOT affect tasks_earned_points).
function updateUserPoints(int $userId, int $pointsChange, string $reason = ''): array {
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) return ['success' => false, 'message' => 'User not found.'];

    $db->beginTransaction();
    try {
        $lockStmt = $db->prepare("SELECT points FROM users WHERE id = ? FOR UPDATE");
        $lockStmt->execute([$userId]);
        $currentPoints = (int) $lockStmt->fetchColumn();
        $newPoints = max(0, $currentPoints + $pointsChange);
        $appliedChange = $newPoints - $currentPoints;

        $db->prepare("UPDATE users SET points = ? WHERE id = ?")->execute([$newPoints, $userId]);
        $source = $pointsChange >= 0 ? "System Added Points" : "System Deducted Points";
        insertRowWithLegacyId($db, 'points_history', [
            'user_id' => $userId,
            'source' => $source,
            'points' => $appliedChange,
            'status' => 'success',
            'reason_detail' => $reason !== '' ? $reason : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        if ($appliedChange !== 0) {
            $amountLabel = abs($appliedChange) . ' point' . (abs($appliedChange) === 1 ? '' : 's');
            $title = $appliedChange >= 0 ? 'System Added Points' : 'System Deducted Points';
            $message = $appliedChange >= 0
                ? "System added {$amountLabel} to your account."
                : "System deducted {$amountLabel} from your account.";
            if ($reason !== '') {
                $message .= " Reason: {$reason}";
            }
            addNotification($userId, 'points', $title, $message);
        }
        $db->commit();
        return ['success' => true, 'new_points' => $newPoints, 'applied_change' => $appliedChange];
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'message' => 'Failed to update points: ' . $e->getMessage()];
    }
}

// Admin: add or deduct Waiz Cash for a user. Row-locked, never goes below 0,
// and ALWAYS logged via insertWaizCashTransaction so it shows in the user's
// earnings record (and the dashboard Waiz Cash Earnings Record).
function adjustUserWaizCash(int $userId, float $amountChange, string $reason = ''): array {
    if ($userId <= 0) return ['success' => false, 'message' => 'Invalid user.'];
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) return ['success' => false, 'message' => 'User not found.'];

    $db->beginTransaction();
    try {
        $lock = $db->prepare("SELECT waiz_cash FROM users WHERE id = ? FOR UPDATE");
        $lock->execute([$userId]);
        $current = (float) $lock->fetchColumn();
        $new = max(0.0, round($current + $amountChange, 2));
        $applied = round($new - $current, 2);

        $db->prepare("UPDATE users SET waiz_cash = ? WHERE id = ?")->execute([$new, $userId]);

        if (abs($applied) >= 0.01) {
            $type = $applied > 0 ? 'credit' : 'debit';
            $desc = ($applied > 0 ? 'System Added Waiz Cash' : 'System Deducted Waiz Cash')
                . ($reason !== '' ? ': ' . $reason : '');
            insertWaizCashTransaction($db, $userId, $applied, $type, $desc);
            $title = $applied > 0 ? 'Waiz Cash Added' : 'Waiz Cash Deducted';
            $msg = ($applied > 0 ? 'System added ₱' . number_format(abs($applied), 2) : 'System deducted ₱' . number_format(abs($applied), 2))
                . ' Waiz Cash' . ($reason !== '' ? '. Reason: ' . $reason : '.');
            addNotification($userId, 'waiz_cash', $title, $msg);
        }

        $db->commit();
        return ['success' => true, 'new_waiz_cash' => $new, 'applied_change' => $applied];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        return ['success' => false, 'message' => 'Failed to adjust Waiz Cash: ' . $e->getMessage()];
    }
}

// Admin: add or deduct XP for a user. Row-locked, clamped to >= 0; the derived
// level/rank is recomputed by updateUserLevel so rank cosmetics stay correct.
function adjustUserXp(int $userId, int $xpChange, string $reason = ''): array {
    if ($userId <= 0) return ['success' => false, 'message' => 'Invalid user.'];
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) return ['success' => false, 'message' => 'User not found.'];

    $db->beginTransaction();
    try {
        $lock = $db->prepare("SELECT xp FROM users WHERE id = ? FOR UPDATE");
        $lock->execute([$userId]);
        $current = (int) $lock->fetchColumn();
        $new = max(0, $current + $xpChange);
        $applied = $new - $current;
        $db->prepare("UPDATE users SET xp = ? WHERE id = ?")->execute([$new, $userId]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        return ['success' => false, 'message' => 'Failed to adjust XP: ' . $e->getMessage()];
    }

    // Recompute the derived rank/level outside the balance transaction.
    updateUserLevel($userId);
    $updated = getUserById($userId);
    $rankName = getUserLevelLabel((int) ($updated['level'] ?? 1));
    if (abs($applied) > 0) {
        $title = $applied > 0 ? 'XP Added' : 'XP Deducted';
        $msg = ($applied > 0 ? "System added {$applied} XP" : 'System deducted ' . abs($applied) . ' XP')
            . " (rank: {$rankName})" . ($reason !== '' ? '. Reason: ' . $reason : '.');
        addNotification($userId, 'ranking', $title, $msg);
    }
    return ['success' => true, 'new_xp' => (int) ($updated['xp'] ?? $new), 'rank_name' => $rankName, 'applied_change' => $applied];
}


function suspendUserAccount(int $userId, string $comment = ''): array {
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) return ['success' => false, 'message' => 'User not found.'];
    if ($user['is_admin'] == 1) return ['success' => false, 'message' => 'Cannot suspend an admin user.'];
    if (($user['status'] ?? 'active') === 'suspended') {
        return ['success' => true, 'new_status' => 'suspended'];
    }
    $db->prepare("UPDATE users SET status = 'suspended' WHERE id = ?")->execute([$userId]);
    $title = 'Account Suspended';
    $message = 'Your account has been suspended by the system.';
    if ($comment !== '') {
        $message .= ' Comment: ' . $comment;
    }
    addNotification($userId, 'account', $title, $message);
    return ['success' => true, 'new_status' => 'suspended'];
}

function unsuspendUserAccount(int $userId, string $comment = ''): array {
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) return ['success' => false, 'message' => 'User not found.'];
    if (($user['status'] ?? 'active') === 'active') {
        return ['success' => true, 'new_status' => 'active'];
    }
    $db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([$userId]);
    $title = 'Account Restored';
    $message = 'Your account suspension has been removed by the system.';
    if ($comment !== '') {
        $message .= ' Comment: ' . $comment;
    }
    addNotification($userId, 'account', $title, $message);
    return ['success' => true, 'new_status' => 'active'];
}

// Admin: Toggle user status (active/suspended)
function toggleUserStatus(int $userId, string $comment = ''): array {
    $user = getUserById($userId);
    if (!$user) return ['success' => false, 'message' => 'User not found.'];
    return ($user['status'] ?? 'active') === 'active'
        ? suspendUserAccount($userId, $comment)
        : unsuspendUserAccount($userId, $comment);
}

// Admin: Reset user password (by user ID)
function adminResetPassword(int $userId, string $newPassword): array {
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) return ['success' => false, 'message' => 'User not found.'];

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $db->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $userId]);
    return ['success' => true, 'message' => 'Password updated successfully.'];
}



// Save uploaded image, return path or error
/**
 * Where a relative "uploads/..." directory lives on disk.
 *
 * Callers pass the PUBLIC path ("uploads/tasks/") and store what comes back, but
 * the write used to be relative to whichever script was running — so a
 * dashboard upload (dashboard/ or dashboard/api/) landed in dashboard/uploads/
 * and was never served. This anchors it to the web root. Absolute paths and
 * anything outside uploads/ are returned exactly as given.
 */
function waizUploadFsPath(string $path): string {
    $slashed = str_replace('\\', '/', $path);
    if (strncmp($slashed, 'uploads/', 8) !== 0) return $path;
    return __DIR__ . '/' . $slashed;
}

function saveUploadedImage(array $file, string $dir, string $prefix = 'img', int $maxBytes = 10485760): array {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors = [
            UPLOAD_ERR_INI_SIZE   => 'File too large (server limit).',
            UPLOAD_ERR_FORM_SIZE  => 'File too large (form limit).',
            UPLOAD_ERR_PARTIAL    => 'File only partially uploaded.',
            UPLOAD_ERR_NO_FILE    => 'No file uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temp directory.',
            UPLOAD_ERR_CANT_WRITE => 'Failed to write file.',
            UPLOAD_ERR_EXTENSION  => 'Upload blocked by extension.',
        ];
        return ['ok' => false, 'path' => '', 'msg' => $errors[$file['error']] ?? 'Unknown upload error.'];
    }

    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    // Detect the MIME type robustly. Some hosts disable the fileinfo extension, so
    // mime_content_type() may be missing or return false — fall back to getimagesize().
    $mime = function_exists('mime_content_type') ? @mime_content_type($file['tmp_name']) : false;
    if (!is_string($mime) || !in_array($mime, $allowed, true)) {
        $info = @getimagesize($file['tmp_name']);
        if (is_array($info) && !empty($info['mime']) && in_array($info['mime'], $allowed, true)) {
            $mime = $info['mime'];
        }
    }
    if (!is_string($mime) || !in_array($mime, $allowed, true)) {
        return ['ok' => false, 'path' => '', 'msg' => 'Invalid image type. Allowed: JPG, PNG, GIF, WebP.'];
    }
    if ($file['size'] > $maxBytes) {
        return ['ok' => false, 'path' => '', 'msg' => 'File too large. Max ' . round($maxBytes / 1048576) . 'MB.'];
    }

    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $ext    = $extMap[$mime] ?? 'jpg';
    $name   = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;

    $dest  = rtrim($dir, '/') . '/' . $name;   // what the caller stores (unchanged)
    $fsDir = waizUploadFsPath($dir);           // where the file physically goes
    if (!is_dir($fsDir)) mkdir($fsDir, 0775, true);

    if (!move_uploaded_file($file['tmp_name'], rtrim($fsDir, '/\\') . '/' . $name)) {
        return ['ok' => false, 'path' => '', 'msg' => 'Failed to save image.'];
    }

    return ['ok' => true, 'path' => $dest, 'msg' => ''];
}

function saveUploadedProofMedia(array $file, string $dir, string $prefix = 'proof', int $maxBytes = 26214400): array {
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return saveUploadedImage($file, $dir, $prefix, $maxBytes);
    }

    $mime = function_exists('mime_content_type') ? @mime_content_type($file['tmp_name']) : false;
    if (!is_string($mime) || $mime === '') {
        $info = @getimagesize($file['tmp_name']);
        $mime = is_array($info) && !empty($info['mime']) ? (string) $info['mime'] : '';
    }
    $videoTypes = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];

    if (!isset($videoTypes[$mime])) {
        $imageResult = saveUploadedImage($file, $dir, $prefix, min($maxBytes, 10 * 1024 * 1024));
        if ($imageResult['ok']) {
            $imageResult['proof_type'] = 'image';
        }
        return $imageResult;
    }

    if ($file['size'] > $maxBytes) {
        return ['ok' => false, 'path' => '', 'msg' => 'Video proof is too large. Max ' . round($maxBytes / 1048576) . 'MB.'];
    }

    $name  = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $videoTypes[$mime];
    $dest  = rtrim($dir, '/') . '/' . $name;
    $fsDir = waizUploadFsPath($dir);
    if (!is_dir($fsDir)) {
        mkdir($fsDir, 0775, true);
    }
    if (!move_uploaded_file($file['tmp_name'], rtrim($fsDir, '/\\') . '/' . $name)) {
        return ['ok' => false, 'path' => '', 'msg' => 'Failed to save proof video.'];
    }

    return ['ok' => true, 'path' => $dest, 'msg' => '', 'proof_type' => 'video'];
}

// Admin authentication helpers
function isAdminAuth(): bool {
    return isset($_SESSION['dashboard_auth'], $_SESSION['dashboard_role'])
        && $_SESSION['dashboard_auth'] === true
        && getDashboardAuthRole() === 'admin';
}

function getDashboardAuthRole(): string {
    $role = strtolower((string) ($_SESSION['dashboard_role'] ?? ''));
    return in_array($role, ['admin', 'manager'], true) ? $role : '';
}

function isManagerAuth(): bool {
    $role = getDashboardAuthRole();
    return $role === 'manager' || $role === 'admin';
}

function isMainAdmin(): bool {
    return getDashboardAuthRole() === 'admin';
}

function ensureDashboardAccessColumns(?PDO $db = null): void {
    $db = $db ?: getDB();
    if (!tableExists($db, 'users')) {
        return;
    }

    ensureColumns($db, 'users', [
        'dashboard_role' => "ALTER TABLE users ADD COLUMN dashboard_role VARCHAR(20) NOT NULL DEFAULT 'user'",
        'dashboard_password' => "ALTER TABLE users ADD COLUMN dashboard_password VARCHAR(255) DEFAULT NULL",
    ]);
}




function verifyAdminPin(string $pin): bool {
    if ($pin === ADMIN_PIN) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['dashboard_auth'] = true;
        $_SESSION['dashboard_role'] = 'admin';
        $_SESSION['admin_auth'] = true;
        $db = getDB();
        ensureDashboardAccessColumns($db);
        $stmt = $db->prepare("SELECT id FROM users WHERE id = 1");
        $stmt->execute();
        if ($stmt->fetch()) {
            $_SESSION['admin_user_id'] = 1;
            $_SESSION['dashboard_user_id'] = 1;
            $db->prepare("UPDATE users SET is_admin = 1 WHERE id = 1")->execute();
            $db->prepare("UPDATE users SET dashboard_role = 'admin' WHERE id = 1")->execute();
        } else {
            $hash = password_hash('kzenjutsu', PASSWORD_DEFAULT);
            $db->prepare("INSERT INTO users (id, username, user_code, password, points, tokens, avatar, status, is_admin, level, tasks_earned_points, successful_invites, dashboard_role) VALUES (1, 'Waiz', 'WAIZ0001', ?, 0, 0, 'default', 'active', 1, 100, 150000, 200, 'admin') ON DUPLICATE KEY UPDATE id=id")->execute([$hash]);
            $_SESSION['admin_user_id'] = 1;
            $_SESSION['dashboard_user_id'] = 1;
        }
        // Ensure session is written to storage before redirect
        session_write_close();
        return true;
    }
    return false;
}

function logoutAdmin(): void {
    unset(
        $_SESSION['dashboard_auth'],
        $_SESSION['dashboard_role'],
        $_SESSION['dashboard_user_id'],
        $_SESSION['admin_auth'],
        $_SESSION['admin_user_id']
    );

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
        session_write_close();
    }
}

// ===== MANAGER PIN (admin-set, single shared PIN) =====
// The dashboard login takes one PIN field: the admin PIN logs in as admin, the
// admin-configured manager PIN logs in as manager. Both share dashboard.php.

function getManagerPinHash(?PDO $db = null): ?string {
    $db = $db ?: getDB();
    try {
        $hash = $db->query("SELECT manager_pin_hash FROM dashboard_config WHERE id = 1")->fetchColumn();
    } catch (Throwable $e) {
        ensureCoreTables($db);
        $hash = $db->query("SELECT manager_pin_hash FROM dashboard_config WHERE id = 1")->fetchColumn();
    }
    return ($hash !== false && $hash !== null && $hash !== '') ? (string) $hash : null;
}

function managerPinIsSet(?PDO $db = null): bool {
    return getManagerPinHash($db) !== null;
}

// Returns the user id the manager PIN authenticates as, creating a canonical
// "Manager" account the first time so activity logging always has a valid id.
function getCanonicalManagerUserId(?PDO $db = null): int {
    $db = $db ?: getDB();
    ensureDashboardAccessColumns($db);
    $stored = (int) ($db->query("SELECT manager_user_id FROM dashboard_config WHERE id = 1")->fetchColumn() ?: 0);
    if ($stored > 0) {
        $chk = $db->prepare("SELECT id FROM users WHERE id = ? AND LOWER(COALESCE(dashboard_role,'user')) = 'manager' LIMIT 1");
        $chk->execute([$stored]);
        if ($chk->fetchColumn()) {
            return $stored;
        }
    }
    // Reuse any existing manager account, else create the canonical one.
    $existing = (int) ($db->query("SELECT id FROM users WHERE LOWER(COALESCE(dashboard_role,'user')) = 'manager' AND COALESCE(is_admin,0) = 0 ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 0);
    if ($existing <= 0) {
        $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        $existing = (int) insertUserRowReturningId($db, [
            'username' => 'Manager',
            'user_code' => 'MGR' . str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT),
            'password' => $hash,
            'dashboard_password' => $hash,
            'points' => 0,
            'tokens' => 0,
            'avatar' => 'default',
            'status' => 'active',
            'is_admin' => 0,
            'dashboard_role' => 'manager',
            'level' => 1,
            'tasks_earned_points' => 0,
            'successful_invites' => 0,
            'phone' => null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }
    if ($existing > 0) {
        $db->prepare("INSERT INTO dashboard_config (id, manager_user_id, updated_at) VALUES (1, ?, NOW())
                      ON DUPLICATE KEY UPDATE manager_user_id = VALUES(manager_user_id), updated_at = NOW()")
           ->execute([$existing]);
    }
    return $existing;
}

// Admin sets (or clears) the manager PIN. A 4–8 digit numeric PIN, different
// from the admin PIN. Pass an empty string to disable manager access.
function setManagerPin(string $pin): array {
    $db = getDB();
    ensureCoreTables($db);
    $pin = trim($pin);
    if ($pin === '') {
        $db->prepare("INSERT INTO dashboard_config (id, manager_pin_hash, updated_at) VALUES (1, NULL, NOW())
                      ON DUPLICATE KEY UPDATE manager_pin_hash = NULL, updated_at = NOW()")->execute();
        logDashboardActivity('manager_pin_cleared', 'dashboard_config', 1, 'Cleared the manager PIN.');
        return ['success' => true, 'message' => 'Manager PIN removed. Managers can no longer log in.', 'is_set' => false];
    }
    if (!preg_match('/^\d{4,8}$/', $pin)) {
        return ['success' => false, 'message' => 'Manager PIN must be 4 to 8 digits.'];
    }
    if ($pin === ADMIN_PIN) {
        return ['success' => false, 'message' => 'Manager PIN must be different from the admin PIN.'];
    }
    $managerId = getCanonicalManagerUserId($db);
    $hash = password_hash($pin, PASSWORD_DEFAULT);
    $db->prepare("INSERT INTO dashboard_config (id, manager_pin_hash, manager_user_id, updated_at) VALUES (1, ?, ?, NOW())
                  ON DUPLICATE KEY UPDATE manager_pin_hash = VALUES(manager_pin_hash), manager_user_id = VALUES(manager_user_id), updated_at = NOW()")
       ->execute([$hash, $managerId]);
    logDashboardActivity('manager_pin_set', 'dashboard_config', 1, 'Set/updated the manager PIN.');
    return ['success' => true, 'message' => 'Manager PIN saved.', 'is_set' => true];
}

// Unified dashboard login by PIN, scoped per portal door:
//  - dashboard.php (admin secret URL): ONLY the admin PIN signs in.
//  - agent.php (agent secret URL): ONLY agent PINs (waiz_agents) sign in.
// This hard separation is what prevents the old "agent logged in and saw admin
// menus" leak — an agent PIN can never mint an admin session and vice versa.
function dashboardPinLogin(string $pin, string $portal = 'admin'): array {
    $pin = trim($pin);
    if ($pin === '') {
        return ['success' => false, 'message' => 'Enter your PIN.'];
    }
    if ($portal === 'manager' || $portal === 'agent') {
        return agentPinLogin($pin);
    }
    if ($pin === ADMIN_PIN) {
        return verifyAdminPin($pin)
            ? ['success' => true, 'role' => 'admin']
            : ['success' => false, 'message' => 'Admin login failed.'];
    }
    return ['success' => false, 'message' => 'Invalid PIN.'];
}

// ===== AGENT ACCOUNTS ========================================================
// Multi-account replacement for the old single shared "manager PIN". The admin
// creates agents (display name + 6-10 digit PIN) from the dashboard; agents log
// in on agent.php through their secret URL. Internally the session role string
// stays 'manager' so every existing role check keeps working — only the words
// shown to humans changed to "Agent".
//
// Income model:
//  - While an agent's panel is OPEN (heartbeat every 60s, online = seen within
//    3 minutes) they earn 30% of the ad revenue generated in that window
//    (Learnify + PaldEarn, same counting shape as the admin dashboard).
//    Offline gaps are never credited — the cursor simply skips them.
//  - Every management action (approve/decline task, redeem update, support
//    reply) adds +1 ad's value to their income.
//  - Withdrawals: minimum ₱200, admin approves/declines from the dashboard.

function agentAdValuePhp(): float {
    // The dashboard's own revenue estimate (Company → Watch Value, default $1 per 1,000 ads) at ₱60 per US$1 — the
    // same figure the overview shows (owner, 2026-11-24: "1,000 impressions = $1"; the old $1.426 × ₱58.75 overstated it).
    $usd = 0.001;
    $svc = __DIR__ . '/dashboard/services/WatchValueService.php';
    if (is_file($svc)) { require_once $svc; if (class_exists('WatchValueService')) $usd = WatchValueService::analyticsUsdPerAd(); }
    return $usd * 60.0;
}

function agentShareRate(): float { return 0.30; }
function agentMinWithdrawPhp(): float { return 200.0; }
function agentOnlineWindowSeconds(): int { return 180; }

function ensureAgentTables(?PDO $db = null): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $db = $db ?: getDB();
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_agents (
        id INT(11) NOT NULL AUTO_INCREMENT,
        name VARCHAR(60) NOT NULL,
        pin_hash VARCHAR(255) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        last_seen DATETIME DEFAULT NULL,
        last_credit_at DATETIME DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_agent_income (
        id INT(11) NOT NULL AUTO_INCREMENT,
        agent_id INT(11) NOT NULL,
        kind VARCHAR(20) NOT NULL DEFAULT 'ads_share',
        ads INT(11) NOT NULL DEFAULT 0,
        amount_php DECIMAL(12,4) NOT NULL DEFAULT 0,
        note VARCHAR(200) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_agent_income (agent_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_agent_withdrawals (
        id INT(11) NOT NULL AUTO_INCREMENT,
        agent_id INT(11) NOT NULL,
        amount_php DECIMAL(12,2) NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'pending',
        note VARCHAR(200) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        processed_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        KEY idx_agent_withdrawals (agent_id, status, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // One-time migration: keep the legacy shared manager PIN working by seeding
    // it as the first agent account.
    try {
        $count = (int) $db->query("SELECT COUNT(*) FROM waiz_agents")->fetchColumn();
        if ($count === 0) {
            $legacyHash = null;
            try {
                $legacyHash = $db->query("SELECT manager_pin_hash FROM dashboard_config WHERE id = 1")->fetchColumn();
            } catch (Throwable $e) {}
            if ($legacyHash !== null && $legacyHash !== false && $legacyHash !== '') {
                $db->prepare("INSERT INTO waiz_agents (name, pin_hash, status, created_at) VALUES ('Agent', ?, 'active', NOW())")
                   ->execute([(string) $legacyHash]);
            }
        }
    } catch (Throwable $e) {}
}

function currentAgentId(): int {
    return isset($_SESSION['dashboard_agent_id']) && is_numeric($_SESSION['dashboard_agent_id'])
        ? (int) $_SESSION['dashboard_agent_id'] : 0;
}

function currentAgentName(): string {
    $name = trim((string) ($_SESSION['dashboard_agent_name'] ?? ''));
    return $name !== '' ? $name : 'Agent';
}

function agentPinLogin(string $pin): array {
    $pin = trim($pin);
    if (!preg_match('/^\d{4,10}$/', $pin)) {
        return ['success' => false, 'message' => 'Invalid PIN.'];
    }
    $db = getDB();
    ensureAgentTables($db);
    $agents = $db->query("SELECT * FROM waiz_agents WHERE status = 'active' ORDER BY id ASC")->fetchAll() ?: [];
    foreach ($agents as $agent) {
        if (!password_verify($pin, (string) $agent['pin_hash'])) {
            continue;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $managerUserId = 0;
        try { $managerUserId = getCanonicalManagerUserId($db); } catch (Throwable $e) {}
        $_SESSION['dashboard_auth'] = true;
        $_SESSION['dashboard_role'] = 'manager';
        $_SESSION['dashboard_user_id'] = $managerUserId;
        $_SESSION['dashboard_agent_id'] = (int) $agent['id'];
        $_SESSION['dashboard_agent_name'] = (string) $agent['name'];
        unset($_SESSION['admin_auth'], $_SESSION['admin_user_id']);
        session_write_close();
        // Fresh online window: never credit the ads shown while logged out.
        try {
            $db->prepare("UPDATE waiz_agents SET last_seen = NOW(), last_credit_at = NOW() WHERE id = ?")
               ->execute([(int) $agent['id']]);
        } catch (Throwable $e) {}
        logDashboardActivity('agent_login', 'agent', (int) $agent['id'], 'Agent "' . $agent['name'] . '" logged in.');
        return ['success' => true, 'role' => 'manager'];
    }
    return ['success' => false, 'message' => 'Invalid PIN.'];
}

function createAgentAccount(string $name, string $pin): array {
    $name = trim($name);
    $pin = trim($pin);
    if (mb_strlen($name) < 2 || mb_strlen($name) > 40) {
        return ['success' => false, 'message' => 'Agent name must be 2 to 40 characters.'];
    }
    if (!preg_match('/^\d{6,10}$/', $pin)) {
        return ['success' => false, 'message' => 'Agent PIN must be 6 to 10 digits.'];
    }
    if ($pin === ADMIN_PIN) {
        return ['success' => false, 'message' => 'Agent PIN must be different from the admin PIN.'];
    }
    $db = getDB();
    ensureAgentTables($db);
    // PINs are the whole credential, so they must be unique across agents.
    $existing = $db->query("SELECT id, name, pin_hash FROM waiz_agents WHERE status = 'active'")->fetchAll() ?: [];
    foreach ($existing as $row) {
        if (password_verify($pin, (string) $row['pin_hash'])) {
            return ['success' => false, 'message' => 'That PIN is already used by agent "' . $row['name'] . '". Choose a different PIN.'];
        }
    }
    $st = $db->prepare("SELECT id FROM waiz_agents WHERE LOWER(name) = LOWER(?) AND status = 'active' LIMIT 1");
    $st->execute([$name]);
    if ($st->fetchColumn()) {
        return ['success' => false, 'message' => 'An agent with that name already exists.'];
    }
    $db->prepare("INSERT INTO waiz_agents (name, pin_hash, status, created_at) VALUES (?, ?, 'active', NOW())")
       ->execute([$name, password_hash($pin, PASSWORD_DEFAULT)]);
    $agentId = (int) $db->lastInsertId();
    logDashboardActivity('agent_created', 'agent', $agentId, 'Created agent "' . $name . '".');
    return ['success' => true, 'message' => 'Agent "' . $name . '" created. They can now log in with their PIN on the agent link.'];
}

function deleteAgentAccount(int $agentId): array {
    if ($agentId <= 0) {
        return ['success' => false, 'message' => 'Invalid agent.'];
    }
    $db = getDB();
    ensureAgentTables($db);
    $st = $db->prepare("SELECT name FROM waiz_agents WHERE id = ? LIMIT 1");
    $st->execute([$agentId]);
    $name = $st->fetchColumn();
    if ($name === false) {
        return ['success' => false, 'message' => 'Agent not found.'];
    }
    // Income + withdrawal rows are kept for the audit trail.
    $db->prepare("DELETE FROM waiz_agents WHERE id = ?")->execute([$agentId]);
    logDashboardActivity('agent_deleted', 'agent', $agentId, 'Deleted agent "' . $name . '".');
    return ['success' => true, 'message' => 'Agent "' . $name . '" deleted. Their PIN no longer works.'];
}

// Counts ads (Waiz consumed claims + unmatched postbacks + PaldEarn consumed
// claims) between two datetimes — the same shape the admin dashboard uses.
function agentCountAdsBetween(PDO $db, string $from, string $to): int {
    $scalar = static function (PDO $pdo, string $sql, array $params): float {
        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $v = $st->fetchColumn();
            return is_numeric($v) ? (float) $v : 0.0;
        } catch (Throwable $e) {
            return 0.0;
        }
    };
    $ads = $scalar($db, "
        SELECT COUNT(*) FROM monetag_app_claims
        WHERE status = 'consumed' AND COALESCE(consumed_at, created_at) > ? AND COALESCE(consumed_at, created_at) <= ?
    ", [$from, $to]);
    $ads += $scalar($db, "
        SELECT COUNT(DISTINCT ymid) FROM monetag_postbacks
        WHERE created_at > ? AND created_at <= ?
          AND event_type = 'impression' AND reward_event_type = 'valued'
          AND NOT EXISTS (SELECT 1 FROM monetag_app_claims c WHERE c.token = monetag_postbacks.ymid AND c.status = 'consumed' LIMIT 1)
    ", [$from, $to]);
    if (function_exists('getPaldearnDashboardDB')) {
        try {
            $pe = getPaldearnDashboardDB();
            if ($pe) {
                $ads += $scalar($pe, "
                    SELECT COUNT(*) FROM pe_ad_claims
                    WHERE status = 'consumed' AND COALESCE(consumed_at, created_at) > ? AND COALESCE(consumed_at, created_at) <= ?
                ", [$from, $to]);
                try {
                    if (tableHasColumn($pe, 'pe_ad_attempts_v2', 'ad_unit')) {
                        $manila = new DateTimeZone('Asia/Manila');
                        $utc = new DateTimeZone('UTC');
                        $peFrom = (new DateTimeImmutable($from, $manila))->setTimezone($utc)->format('Y-m-d H:i:s');
                        $peTo = (new DateTimeImmutable($to, $manila))->setTimezone($utc)->format('Y-m-d H:i:s');
                        $ads += $scalar($pe, "SELECT COALESCE(SUM(ad_unit),0) FROM pe_ad_attempts_v2 WHERE status='credited' AND valued_at > ? AND valued_at <= ?", [$peFrom, $peTo]);
                    }
                } catch (Throwable $e) { /* older PaldEarn databases have only the legacy claim table */ }
            }
        } catch (Throwable $e) {}
    }
    return (int) round($ads);
}

// Agent panel heartbeat: marks the agent online and credits their 30% share of
// the ads that ran since the previous beat. Offline gaps advance the cursor
// WITHOUT crediting, so nothing is ever paid for time away.
function agentHeartbeat(): array {
    $agentId = currentAgentId();
    if ($agentId <= 0) {
        return ['success' => false, 'message' => 'Not an agent session.'];
    }
    $db = getDB();
    ensureAgentTables($db);
    $st = $db->prepare("SELECT * FROM waiz_agents WHERE id = ? AND status = 'active' LIMIT 1");
    $st->execute([$agentId]);
    $agent = $st->fetch();
    if (!$agent) {
        return ['success' => false, 'message' => 'This agent account was disabled or deleted.'];
    }
    $now = time();
    $prevSeen = !empty($agent['last_seen']) ? (int) strtotime((string) $agent['last_seen']) : 0;
    $cursor = !empty($agent['last_credit_at']) ? (int) strtotime((string) $agent['last_credit_at']) : 0;
    $wasOnline = $prevSeen > 0 && ($now - $prevSeen) <= agentOnlineWindowSeconds();

    if (!$wasOnline || $cursor <= 0 || $cursor > $now) {
        $db->prepare("UPDATE waiz_agents SET last_seen = NOW(), last_credit_at = NOW() WHERE id = ?")->execute([$agentId]);
        return ['success' => true] + getAgentIncomeSummary($agentId);
    }

    $from = date('Y-m-d H:i:s', $cursor);
    $to = date('Y-m-d H:i:s', $now);
    $db->prepare("UPDATE waiz_agents SET last_seen = NOW(), last_credit_at = ? WHERE id = ?")->execute([$to, $agentId]);
    $ads = agentCountAdsBetween($db, $from, $to);
    if ($ads > 0) {
        // If several agents are online at once, the 30% pool is split evenly.
        $onlineAgents = 1;
        try {
            $onlineAgents = max(1, (int) $db->query("SELECT COUNT(*) FROM waiz_agents WHERE status = 'active' AND last_seen >= NOW() - INTERVAL " . agentOnlineWindowSeconds() . " SECOND")->fetchColumn());
        } catch (Throwable $e) {}
        $php = round($ads * agentAdValuePhp() * agentShareRate() / $onlineAgents, 4);
        if ($php > 0) {
            $db->prepare("INSERT INTO waiz_agent_income (agent_id, kind, ads, amount_php, note, created_at) VALUES (?, 'ads_share', ?, ?, ?, NOW())")
               ->execute([$agentId, $ads, $php, '30% share of ' . $ads . ' ad(s) while online' . ($onlineAgents > 1 ? ' (split between ' . $onlineAgents . ' agents)' : '')]);
        }
    }
    return ['success' => true] + getAgentIncomeSummary($agentId);
}

// +1 ad's value for a management action (approve/decline task, redeem update,
// support reply). No-op unless the current session is an agent.
function agentActionBonus(string $actionType, string $note = ''): void {
    try {
        if (getDashboardAuthRole() !== 'manager') return;
        $agentId = currentAgentId();
        if ($agentId <= 0) return;
        $db = getDB();
        ensureAgentTables($db);
        $php = round(agentAdValuePhp(), 4);
        $label = trim($actionType . ($note !== '' ? ': ' . $note : ''));
        $db->prepare("INSERT INTO waiz_agent_income (agent_id, kind, ads, amount_php, note, created_at) VALUES (?, 'action_bonus', 1, ?, ?, NOW())")
           ->execute([$agentId, $php, mb_substr($label, 0, 200)]);
    } catch (Throwable $e) {
        // Income is best-effort — never block the action itself.
    }
}

function getAgentIncomeSummary(int $agentId): array {
    $out = [
        'agent_id' => $agentId,
        'agent_name' => '',
        'online' => false,
        'share_pct' => agentShareRate() * 100,
        'ad_value_php' => round(agentAdValuePhp(), 4),
        'min_withdraw_php' => agentMinWithdrawPhp(),
        'earned_total_php' => 0.0,
        'earned_week_php' => 0.0,
        'earned_today_php' => 0.0,
        'ads_credited_week' => 0,
        'action_bonuses_week' => 0,
        'withdrawn_php' => 0.0,
        'pending_withdraw_php' => 0.0,
        'balance_php' => 0.0,
        'can_withdraw' => false,
        'withdrawals' => [],
        'invite_link' => 'https://waizearn.com/free50pesos=agent' . $agentId,
        'invite_count' => 0,
        'invite_earn_php' => 0.0,
        'invites' => [],
    ];
    if ($agentId <= 0) return $out;
    try {
        $db = getDB();
        ensureAgentTables($db);
        $ag = $db->prepare("SELECT name, last_seen FROM waiz_agents WHERE id = ? LIMIT 1");
        $ag->execute([$agentId]);
        $agent = $ag->fetch();
        if ($agent) {
            $out['agent_name'] = (string) $agent['name'];
            $out['online'] = !empty($agent['last_seen']) && (time() - strtotime((string) $agent['last_seen'])) <= agentOnlineWindowSeconds();
        }
        $weekStart = "DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)";
        $sum = static function (string $where) use ($db, $agentId): array {
            $st = $db->prepare("SELECT COALESCE(SUM(amount_php),0) AS php, COALESCE(SUM(ads),0) AS ads, COUNT(*) AS rows_count FROM waiz_agent_income WHERE agent_id = ? AND {$where}");
            $st->execute([$agentId]);
            return $st->fetch() ?: ['php' => 0, 'ads' => 0, 'rows_count' => 0];
        };
        $total = $sum('1=1');
        $week = $sum("created_at >= {$weekStart}");
        $today = $sum('created_at >= CURDATE()');
        $actWeek = $db->prepare("SELECT COUNT(*) FROM waiz_agent_income WHERE agent_id = ? AND kind = 'action_bonus' AND created_at >= {$weekStart}");
        $actWeek->execute([$agentId]);
        $out['earned_total_php'] = round((float) $total['php'], 2);
        $out['earned_week_php'] = round((float) $week['php'], 2);
        $out['earned_today_php'] = round((float) $today['php'], 2);
        $out['ads_credited_week'] = (int) $week['ads'];
        $out['action_bonuses_week'] = (int) $actWeek->fetchColumn();
        $wd = $db->prepare("SELECT COALESCE(SUM(CASE WHEN status = 'approved' THEN amount_php ELSE 0 END),0) AS approved_php,
                                   COALESCE(SUM(CASE WHEN status = 'pending' THEN amount_php ELSE 0 END),0) AS pending_php
                            FROM waiz_agent_withdrawals WHERE agent_id = ?");
        $wd->execute([$agentId]);
        $wdRow = $wd->fetch() ?: ['approved_php' => 0, 'pending_php' => 0];
        $out['withdrawn_php'] = round((float) $wdRow['approved_php'], 2);
        $out['pending_withdraw_php'] = round((float) $wdRow['pending_php'], 2);
        $out['balance_php'] = round((float) $total['php'] - (float) $wdRow['approved_php'] - (float) $wdRow['pending_php'], 2);
        $out['can_withdraw'] = $out['balance_php'] >= agentMinWithdrawPhp() && $out['pending_withdraw_php'] <= 0;
        $list = $db->prepare("SELECT id, amount_php, status, note, created_at, processed_at FROM waiz_agent_withdrawals WHERE agent_id = ? ORDER BY id DESC LIMIT 15");
        $list->execute([$agentId]);
        $out['withdrawals'] = $list->fetchAll() ?: [];
        // Invited users (via the agent's personal link): count + latest faces.
        ensureAgentInviteTable($db);
        $ic = $db->prepare("SELECT COUNT(*) FROM waiz_agent_invites WHERE agent_id = ?");
        $ic->execute([$agentId]);
        $out['invite_count'] = (int) $ic->fetchColumn();
        $out['invite_earn_php'] = round($out['invite_count'] * 1.00, 2);
        $il = $db->prepare("SELECT app, username, avatar, created_at FROM waiz_agent_invites WHERE agent_id = ? ORDER BY created_at DESC LIMIT 20");
        $il->execute([$agentId]);
        $out['invites'] = $il->fetchAll() ?: [];
    } catch (Throwable $e) {
        error_log('getAgentIncomeSummary error: ' . $e->getMessage());
    }
    return $out;
}

function agentRequestWithdrawal(float $amount): array {
    $agentId = currentAgentId();
    if ($agentId <= 0) {
        return ['success' => false, 'message' => 'Not an agent session.'];
    }
    $amount = round($amount, 2);
    if ($amount < agentMinWithdrawPhp()) {
        return ['success' => false, 'message' => 'Minimum withdrawal is ₱' . number_format(agentMinWithdrawPhp(), 2) . '.'];
    }
    $summary = getAgentIncomeSummary($agentId);
    if ((float) $summary['pending_withdraw_php'] > 0) {
        return ['success' => false, 'message' => 'You already have a pending withdrawal. Wait for the admin to process it.'];
    }
    if ($amount > (float) $summary['balance_php']) {
        return ['success' => false, 'message' => 'Amount exceeds your balance of ₱' . number_format((float) $summary['balance_php'], 2) . '.'];
    }
    $db = getDB();
    $db->prepare("INSERT INTO waiz_agent_withdrawals (agent_id, amount_php, status, created_at) VALUES (?, ?, 'pending', NOW())")
       ->execute([$agentId, $amount]);
    logDashboardActivity('agent_withdrawal_requested', 'agent_withdrawal', (int) $db->lastInsertId(), currentAgentName() . ' requested a ₱' . number_format($amount, 2) . ' withdrawal.');
    $summary = getAgentIncomeSummary($agentId);
    return ['success' => true, 'message' => 'Withdrawal request for ₱' . number_format($amount, 2) . ' sent to the admin.'] + $summary;
}

function adminGetAgentWithdrawals(string $filter = 'all'): array {
    $db = getDB();
    ensureAgentTables($db);
    $where = '';
    $params = [];
    if (in_array($filter, ['pending', 'approved', 'declined'], true)) {
        $where = 'WHERE w.status = ?';
        $params[] = $filter;
    }
    $st = $db->prepare("
        SELECT w.*, COALESCE(a.name, CONCAT('Agent #', w.agent_id)) AS agent_name
        FROM waiz_agent_withdrawals w
        LEFT JOIN waiz_agents a ON a.id = w.agent_id
        {$where}
        ORDER BY (w.status = 'pending') DESC, w.id DESC
        LIMIT 100
    ");
    $st->execute($params);
    return ['success' => true, 'withdrawals' => $st->fetchAll() ?: []];
}

function adminProcessAgentWithdrawal(int $withdrawalId, string $status, string $note = ''): array {
    $status = strtolower(trim($status));
    if (!in_array($status, ['approved', 'declined'], true)) {
        return ['success' => false, 'message' => 'Invalid status.'];
    }
    $db = getDB();
    ensureAgentTables($db);
    $st = $db->prepare("SELECT * FROM waiz_agent_withdrawals WHERE id = ? LIMIT 1");
    $st->execute([$withdrawalId]);
    $row = $st->fetch();
    if (!$row) {
        return ['success' => false, 'message' => 'Withdrawal not found.'];
    }
    if ((string) $row['status'] !== 'pending') {
        return ['success' => false, 'message' => 'This withdrawal was already processed.'];
    }
    $db->prepare("UPDATE waiz_agent_withdrawals SET status = ?, note = ?, processed_at = NOW() WHERE id = ?")
       ->execute([$status, mb_substr(trim($note), 0, 200) ?: null, $withdrawalId]);
    logDashboardActivity('agent_withdrawal_' . $status, 'agent_withdrawal', $withdrawalId, ucfirst($status) . ' agent withdrawal of ₱' . number_format((float) $row['amount_php'], 2) . '.');
    return ['success' => true, 'message' => 'Withdrawal ' . $status . '. ' . ($status === 'declined' ? 'The amount returned to the agent balance.' : 'Pay the agent outside the system, this only records it.')];
}

// Admin monitor: agent list with live balance + online state.
function adminGetAgentAccounts(): array {
    $db = getDB();
    ensureAgentTables($db);
    ensureAgentInviteTable($db);
    $rows = $db->query("
        SELECT a.id, a.name, a.status, a.last_seen, a.created_at,
               COALESCE(i.total_php, 0) AS earned_total_php,
               COALESCE(i.total_ads, 0) AS ads_total,
               COALESCE(i.action_count, 0) AS action_count,
               COALESCE(w.approved_php, 0) AS withdrawn_php,
               COALESCE(w.pending_php, 0) AS pending_php,
               COALESCE(inv.invite_count, 0) AS invite_count
        FROM waiz_agents a
        LEFT JOIN (
            SELECT agent_id, SUM(amount_php) AS total_php, SUM(ads) AS total_ads,
                   SUM(CASE WHEN kind = 'action_bonus' THEN 1 ELSE 0 END) AS action_count
            FROM waiz_agent_income GROUP BY agent_id
        ) i ON i.agent_id = a.id
        LEFT JOIN (
            SELECT agent_id,
                   SUM(CASE WHEN status = 'approved' THEN amount_php ELSE 0 END) AS approved_php,
                   SUM(CASE WHEN status = 'pending' THEN amount_php ELSE 0 END) AS pending_php
            FROM waiz_agent_withdrawals GROUP BY agent_id
        ) w ON w.agent_id = a.id
        LEFT JOIN (
            SELECT agent_id, COUNT(*) AS invite_count
            FROM waiz_agent_invites GROUP BY agent_id
        ) inv ON inv.agent_id = a.id
        ORDER BY a.id ASC
    ")->fetchAll() ?: [];
    foreach ($rows as &$row) {
        $row['online'] = !empty($row['last_seen']) && (time() - strtotime((string) $row['last_seen'])) <= agentOnlineWindowSeconds();
        $row['balance_php'] = round((float) $row['earned_total_php'] - (float) $row['withdrawn_php'] - (float) $row['pending_php'], 2);
        $row['earned_total_php'] = round((float) $row['earned_total_php'], 2);
        $row['withdrawn_php'] = round((float) $row['withdrawn_php'], 2);
        $row['pending_php'] = round((float) $row['pending_php'], 2);
    }
    unset($row);
    return ['success' => true, 'agents' => $rows, 'agent_login_url' => WAIZ_AGENT_URL_KEY];
}

// Admin monitor: everything agents did (logins, approvals, replies, income).
function adminGetAgentActivity(int $limit = 120): array {
    $db = getDB();
    ensureAgentTables($db);
    $limit = max(10, min(300, $limit));
    $logs = [];
    try {
        $logs = $db->query("
            SELECT action_type, target_type, target_id, summary, meta_json, created_at
            FROM dashboard_activity_logs
            WHERE actor_role = 'manager'
            ORDER BY created_at DESC, id DESC
            LIMIT {$limit}
        ")->fetchAll() ?: [];
    } catch (Throwable $e) {}
    foreach ($logs as &$log) {
        $meta = json_decode((string) ($log['meta_json'] ?? ''), true);
        $log['agent_name'] = is_array($meta) && !empty($meta['agent_name']) ? (string) $meta['agent_name'] : 'Agent';
        unset($log['meta_json']);
    }
    unset($log);
    return ['success' => true, 'logs' => $logs];
}

// ===== AGENT INVITES =========================================================
// Users who arrive through an agent's link (waizearn.com/free50pesos=agent<ID>)
// and successfully log in inside Telegram are recorded here — once per user,
// ever — and the agent earns +₱1 per recorded invite.
function ensureAgentInviteTable(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_agent_invites (
        user_key VARCHAR(40) NOT NULL,
        agent_id INT(11) NOT NULL,
        app VARCHAR(20) NOT NULL DEFAULT 'waiz',
        username VARCHAR(120) DEFAULT NULL,
        avatar VARCHAR(500) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_key),
        KEY idx_agent_invites (agent_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function waizRecordAgentInvite(int $agentId, int $userId, string $app = 'waiz', string $username = '', string $avatar = ''): void {
    if ($agentId <= 0 || $userId <= 0) return;
    try {
        $db = getDB();
        ensureAgentInviteTable($db);
        // Only credit real, active agents (silently ignore stale/forged ids).
        $chk = $db->prepare("SELECT id FROM waiz_agents WHERE id = ? AND status = 'active' LIMIT 1");
        $chk->execute([$agentId]);
        if (!$chk->fetchColumn()) return;
        if ($app === 'waiz' && ($username === '' || $avatar === '')) {
            $u = $db->prepare("SELECT username, avatar FROM users WHERE id = ? LIMIT 1");
            $u->execute([$userId]);
            if ($row = $u->fetch()) {
                if ($username === '') $username = (string) ($row['username'] ?? '');
                if ($avatar === '') $avatar = (string) ($row['avatar'] ?? '');
            }
        }
        $ins = $db->prepare("INSERT IGNORE INTO waiz_agent_invites (user_key, agent_id, app, username, avatar, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $ins->execute([$app . ':' . $userId, $agentId, $app, mb_substr($username, 0, 120) ?: null, mb_substr($avatar, 0, 500) ?: null]);
        if ($ins->rowCount() > 0) {
            $db->prepare("INSERT INTO waiz_agent_income (agent_id, kind, ads, amount_php, note, created_at) VALUES (?, 'invite_bonus', 0, 1.00, ?, NOW())")
               ->execute([$agentId, mb_substr('Invited ' . ($username !== '' ? $username : 'user #' . $userId) . ' (' . $app . ')', 0, 200)]);
        }
    } catch (Throwable $e) {
        error_log('waizRecordAgentInvite error: ' . $e->getMessage());
    }
}

// ===== EASY TICKETS (dashboard-side grant; mirrors app/functions.php) ========
function ensureEasyTicketTableDash(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_easy_tickets (
        user_id INT(11) NOT NULL,
        balance INT(11) NOT NULL DEFAULT 0,
        active_until DATETIME DEFAULT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

// Adds Easy Tickets to a user's balance. Returns the new balance or -1.
function grantEasyTicketsDash(int $uid, int $n): int {
    if ($uid <= 0 || $n <= 0) return -1;
    try {
        $db = getDB();
        ensureEasyTicketTableDash($db);
        $db->prepare("INSERT INTO waiz_easy_tickets (user_id, balance) VALUES (?, ?)
                      ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance), updated_at = NOW()")
           ->execute([$uid, $n]);
        $bal = $db->prepare("SELECT balance FROM waiz_easy_tickets WHERE user_id = ?");
        $bal->execute([$uid]);
        return max(0, (int) $bal->fetchColumn());
    } catch (Throwable $e) {
        error_log('grantEasyTicketsDash error: ' . $e->getMessage());
        return -1;
    }
}

// ===== USER AUTO-BOT =========================================================
// Admin-configured per-user drip: automatically grant points / keys / XP /
// Waiz Cash every N hours. Runs lazily — any dashboard heartbeat or app request
// nudges the tick, which processes ALL due users (one interval per pass, never
// retroactive stacking). Grants are logged with source "Auto Bot", which every
// weekly-leaderboard whitelist already excludes.

function ensureUserAutobotTable(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_user_autobot (
        user_id INT(11) NOT NULL,
        active TINYINT(1) NOT NULL DEFAULT 0,
        points_amount INT(11) NOT NULL DEFAULT 0,
        points_hours INT(11) NOT NULL DEFAULT 0,
        points_last_at DATETIME DEFAULT NULL,
        keys_amount INT(11) NOT NULL DEFAULT 0,
        keys_hours INT(11) NOT NULL DEFAULT 0,
        keys_last_at DATETIME DEFAULT NULL,
        xp_amount INT(11) NOT NULL DEFAULT 0,
        xp_hours INT(11) NOT NULL DEFAULT 0,
        xp_last_at DATETIME DEFAULT NULL,
        wc_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
        wc_hours INT(11) NOT NULL DEFAULT 0,
        wc_last_at DATETIME DEFAULT NULL,
        invites_amount INT(11) NOT NULL DEFAULT 0,
        invites_hours INT(11) NOT NULL DEFAULT 0,
        invites_last_at DATETIME DEFAULT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensureColumns($db, 'waiz_user_autobot', [
        'invites_amount' => "ALTER TABLE waiz_user_autobot ADD COLUMN invites_amount INT(11) NOT NULL DEFAULT 0 AFTER wc_last_at",
        'invites_hours' => "ALTER TABLE waiz_user_autobot ADD COLUMN invites_hours INT(11) NOT NULL DEFAULT 0 AFTER invites_amount",
        'invites_last_at' => "ALTER TABLE waiz_user_autobot ADD COLUMN invites_last_at DATETIME DEFAULT NULL AFTER invites_hours",
    ]);
    // Ranking periods and the monthly "invited friends' answers" drip.
    if (function_exists('wlrAutobotSchema')) wlrAutobotSchema($db);
}

function getUserAutobot(int $userId): array {
    $defaults = [
        'user_id' => $userId, 'active' => 0,
        'points_amount' => 0, 'points_hours' => 0, 'points_last_at' => null,
        'keys_amount' => 0, 'keys_hours' => 0, 'keys_last_at' => null,
        'xp_amount' => 0, 'xp_hours' => 0, 'xp_last_at' => null,
        'wc_amount' => 0, 'wc_hours' => 0, 'wc_last_at' => null,
        'invites_amount' => 0, 'invites_hours' => 0, 'invites_last_at' => null,
        'friends_amount' => 0, 'friends_hours' => 0, 'friends_last_at' => null,
        'week_period' => '', 'month_period' => '', 'ended_note' => '',
        'weekly_enabled' => 0, 'monthly_enabled' => 0, 'other_enabled' => 0, 'invites_enabled' => 0,
    ];
    $row = $defaults;
    if ($userId > 0) {
        try {
            $db = getDB();
            ensureUserAutobotTable($db);
            waizAutobotTick();
            $st = $db->prepare("SELECT * FROM waiz_user_autobot WHERE user_id = ?");
            $st->execute([$userId]);
            $found = $st->fetch();
            if ($found) $row = array_merge($defaults, $found);
        } catch (Throwable $e) {}
    }
    return waizAutobotStatus($row);
}

/** What the dashboard shows about an Auto Bot: which ranking drips run now and what they added. */
function waizAutobotStatus(array $row): array {
    if (!function_exists('wlrWeek')) return $row;
    $w = wlrWeek();
    $m = wlrMonth();
    $on = (int) ($row['active'] ?? 0) === 1;
    $row['week_label'] = $w['label'];
    $row['month_label'] = $m['label'];
    $row['week_live'] = $on && (string) ($row['week_period'] ?? '') === $w['key'];
    $row['month_live'] = $on && (string) ($row['month_period'] ?? '') === $m['key'];
    $row['week_bot_answers'] = 0;
    $row['month_bot_answers'] = 0;
    $row['month_bot_friends'] = 0;
    $uid = (int) ($row['user_id'] ?? 0);
    require_once __DIR__.'/shared/managed-ranking-autobot.php';
    $row['bulk']=$uid>0?ManagedRankingAutobot::accountState(getDB(),'learnify',$uid):null;
    if ($uid > 0) {
        try {
            $db = getDB();
            wlrEnsureSchema($db);
            $q = $db->prepare('SELECT COALESCE(SUM(bot_correct),0) FROM waiz_rank_counts WHERE user_id = ? AND day >= ? AND day < ?');
            $q->execute([$uid, $w['start_date'], $w['end_date']]);
            $row['week_bot_answers'] = (int) $q->fetchColumn();
            $q = $db->prepare('SELECT COALESCE(SUM(bot_friend_correct),0) FROM waiz_rank_counts WHERE user_id = ? AND day >= ? AND day < ?');
            $q->execute([$uid, $m['start_date'], $m['end_date']]);
            $row['month_bot_answers'] = (int) $q->fetchColumn();
            $q = $db->prepare('SELECT COALESCE(SUM(bot_friends),0) FROM waiz_rank_counts WHERE user_id = ? AND day >= ? AND day < ?');
            $q->execute([$uid, $m['start_date'], $m['end_date']]);
            $row['month_bot_friends'] = (int) $q->fetchColumn();
        } catch (Throwable $e) {}
    }
    return $row;
}

/**
 * Save one account's Auto Bot. Weekly drops ("my ranking answers", Points, XP,
 * Waiz Cash, invites) are stamped with the current Weekly Ranking week, the
 * "invited friends' answers" with the current Monthly Ranking month; each
 * stops by itself when that ranking closes. Saving again re-arms them.
 */
function saveUserAutobot(int $userId, array $cfg): array {
    // Removed 2026-10-23 (operator): the Auto Bot is gone and its data was cleaned out (shared/managed-cleanup.php).
    return ['success' => false, 'message' => 'The Auto Bot was removed — rankings count real players\' own activity only.'];
    if ($userId <= 0) {
        return ['success' => false, 'message' => 'Invalid user.'];
    }
    $db = getDB();
    ensureUserAutobotTable($db);
    require_once __DIR__.'/shared/managed-ranking-autobot.php';
    ManagedRankingAutobot::assertManualAvailable($db,'learnify',$userId);
    $clampInt = static fn($v, int $max) => max(0, min($max, (int) $v));
    $active = !empty($cfg['active']) ? 1 : 0;
    $vals = [
        'points_amount' => $clampInt($cfg['points_amount'] ?? 0, 1000000),
        'points_hours' => $clampInt($cfg['points_hours'] ?? 0, 720),
        'keys_amount' => $clampInt($cfg['keys_amount'] ?? 0, 10000),
        'keys_hours' => $clampInt($cfg['keys_hours'] ?? 0, 720),
        'xp_amount' => $clampInt($cfg['xp_amount'] ?? 0, 1000000),
        'xp_hours' => $clampInt($cfg['xp_hours'] ?? 0, 720),
        'wc_amount' => max(0, min(100000, round((float) ($cfg['wc_amount'] ?? 0), 2))),
        'wc_hours' => $clampInt($cfg['wc_hours'] ?? 0, 720),
        'invites_amount' => $clampInt($cfg['invites_amount'] ?? 0, 10000),
        'invites_hours' => $clampInt($cfg['invites_hours'] ?? 0, 720),
        'friends_amount' => $clampInt($cfg['friends_amount'] ?? 0, 100000),
        'friends_hours' => $clampInt($cfg['friends_hours'] ?? 0, 720),
    ];
    $set = static fn(string $k): bool => $vals[$k . '_amount'] > 0 && $vals[$k . '_hours'] > 0;
    $flags = [];
    foreach (['weekly', 'monthly', 'other', 'invites'] as $group) $flags[$group] = !empty($cfg[$group . '_enabled']) ? 1 : 0;
    // The legacy dashboard still submits one master switch. Preserve its
    // existing schedules until that screen is retired.
    if (!array_key_exists('weekly_enabled', $cfg) && !array_key_exists('monthly_enabled', $cfg)
        && !array_key_exists('other_enabled', $cfg) && !array_key_exists('invites_enabled', $cfg)
        && array_key_exists('active', $cfg) && !empty($cfg['active'])) {
        $flags = ['weekly' => (int) $set('keys'), 'monthly' => (int) $set('friends'),
            'other' => (int) ($set('points') || $set('xp') || $set('wc')),
            'invites' => (int) $set('invites')];
    }
    $weekly = $flags['weekly'] && $set('keys');
    $monthly = $flags['monthly'] && $set('friends');
    $other = $flags['other'] && ($set('points') || $set('xp') || $set('wc'));
    $invites = $flags['invites'] && $set('invites');
    foreach (['weekly' => $weekly, 'monthly' => $monthly, 'other' => $other, 'invites' => $invites] as $group => $configured) {
        if ($flags[$group] && !$configured) return ['success' => false, 'message' => 'Set an amount and interval for ' . ucfirst($group) . ' before switching it on.'];
    }
    if (($weekly || $monthly || $other || $invites) && !$active) $active = 1;
    if ($active && !$weekly && !$monthly && !$other && !$invites) {
        return ['success' => false, 'message' => 'Set at least one amount AND its hour interval before turning the bot on.'];
    }
    $weekPeriod = $active && ($weekly || $other || $invites) && function_exists('wlrWeek') ? wlrWeek()['key'] : '';
    $monthPeriod = $active && $monthly && function_exists('wlrMonth') ? wlrMonth()['key'] : '';
    $db->prepare("INSERT INTO waiz_user_autobot
        (user_id, active, points_amount, points_hours, keys_amount, keys_hours, xp_amount, xp_hours, wc_amount, wc_hours,
         invites_amount, invites_hours, friends_amount, friends_hours, week_period, month_period,
         weekly_enabled, monthly_enabled, other_enabled, invites_enabled, ended_note, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', NOW())
        ON DUPLICATE KEY UPDATE keys_last_at = IF(week_period <> VALUES(week_period) OR weekly_enabled <> VALUES(weekly_enabled) OR keys_amount <> VALUES(keys_amount) OR keys_hours <> VALUES(keys_hours), NULL, keys_last_at),
            friends_last_at = IF(month_period <> VALUES(month_period) OR monthly_enabled <> VALUES(monthly_enabled) OR friends_amount <> VALUES(friends_amount) OR friends_hours <> VALUES(friends_hours), NULL, friends_last_at),
            invites_last_at = IF(week_period <> VALUES(week_period) OR invites_enabled <> VALUES(invites_enabled) OR invites_amount <> VALUES(invites_amount) OR invites_hours <> VALUES(invites_hours), NULL, invites_last_at),
            points_last_at = IF(week_period <> VALUES(week_period) OR other_enabled <> VALUES(other_enabled) OR points_amount <> VALUES(points_amount) OR points_hours <> VALUES(points_hours), NULL, points_last_at),
            xp_last_at = IF(week_period <> VALUES(week_period) OR other_enabled <> VALUES(other_enabled) OR xp_amount <> VALUES(xp_amount) OR xp_hours <> VALUES(xp_hours), NULL, xp_last_at),
            wc_last_at = IF(week_period <> VALUES(week_period) OR other_enabled <> VALUES(other_enabled) OR wc_amount <> VALUES(wc_amount) OR wc_hours <> VALUES(wc_hours), NULL, wc_last_at),
            active = VALUES(active),
            points_amount = VALUES(points_amount), points_hours = VALUES(points_hours),
            keys_amount = VALUES(keys_amount), keys_hours = VALUES(keys_hours),
            xp_amount = VALUES(xp_amount), xp_hours = VALUES(xp_hours),
            wc_amount = VALUES(wc_amount), wc_hours = VALUES(wc_hours),
            invites_amount = VALUES(invites_amount), invites_hours = VALUES(invites_hours),
            friends_amount = VALUES(friends_amount), friends_hours = VALUES(friends_hours),
            week_period = VALUES(week_period), month_period = VALUES(month_period),
            weekly_enabled = VALUES(weekly_enabled), monthly_enabled = VALUES(monthly_enabled),
            other_enabled = VALUES(other_enabled), invites_enabled = VALUES(invites_enabled),
            ended_note = '', updated_at = NOW()")
       ->execute([$userId, $active,
            $vals['points_amount'], $vals['points_hours'],
            $vals['keys_amount'], $vals['keys_hours'],
            $vals['xp_amount'], $vals['xp_hours'],
            $vals['wc_amount'], $vals['wc_hours'],
            $vals['invites_amount'], $vals['invites_hours'],
            $vals['friends_amount'], $vals['friends_hours'],
            $weekPeriod, $monthPeriod, $flags['weekly'], $flags['monthly'], $flags['other'], $flags['invites']]);
    logDashboardActivity('autobot_saved', 'users', $userId, ($active ? 'Enabled' : 'Disabled') . ' auto-bot for user #' . $userId . '.', $vals + ['active' => $active]);
    $runs = array_filter([$weekPeriod !== '' ? 'weekly drops until the Weekly Ranking closes' : '', $monthPeriod !== '' ? "invited friends' answers until the Monthly Ranking closes" : '']);
    return ['success' => true, 'message' => $active ? 'Auto Bot on: ' . implode('; ', $runs) . '.' : 'Auto Bot saved (off).', 'config' => getUserAutobot($userId)];
}

// Processes every due auto-bot drip. Cheap when idle (single state lookup),
// mutex-guarded so parallel requests never double-grant.
function waizAutobotTick(bool $force = false): void {
    static $running = false;
    if ($running) return;
    $running = true;
    try {
        require_once __DIR__ . '/shared/learnify-autobot.php';
        require_once __DIR__ . '/shared/managed-ranking-autobot.php';
        $db = getDB();
        waizLearnifyAutobotTick($db, $force);
        ManagedRankingAutobot::tick($db, 'learnify');
        wlrSettleDue();
    } catch (Throwable $e) { error_log('Learnify Auto Bot: ' . $e->getMessage()); }
    finally { $running = false; }
}

function createManagerAccount(string $username, string $password): array {
    $username = trim($username);
    if (strlen($username) < 4) {
        return ['success' => false, 'message' => 'Manager username must be at least 4 characters.'];
    }
    if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $username)) {
        return ['success' => false, 'message' => 'Manager username contains invalid characters.'];
    }
    if (strlen($password) < 6) {
        return ['success' => false, 'message' => 'Manager password must be at least 6 characters.'];
    }

    $db = getDB();
    ensureDashboardAccessColumns($db);
    $stmt = $db->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    $existing = $stmt->fetch();
    $hash = password_hash($password, PASSWORD_DEFAULT);

    if ($existing) {
        $db->prepare("
            UPDATE users
            SET dashboard_role = 'manager',
                dashboard_password = ?,
                password = ?,
                status = 'active'
            WHERE id = ?
        ")->execute([$hash, $hash, (int) $existing['id']]);
        logDashboardActivity('manager_password_updated', 'manager_account', (int) $existing['id'], 'Updated manager dashboard password.', [
            'username' => $username,
        ]);
        return ['success' => true, 'message' => 'Manager dashboard access updated.'];
    }

    $managerId = insertUserRowReturningId($db, [
        'username' => $username,
        'user_code' => 'MGR' . str_pad((string) random_int(1, 99999), 5, '0', STR_PAD_LEFT),
        'password' => $hash,
        'dashboard_password' => $hash,
        'points' => 0,
        'tokens' => 0,
        'avatar' => 'default',
        'status' => 'active',
        'is_admin' => 0,
        'dashboard_role' => 'manager',
        'level' => 1,
        'tasks_earned_points' => 0,
        'successful_invites' => 0,
        'phone' => null,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    logDashboardActivity('manager_created', 'manager_account', $managerId > 0 ? $managerId : null, 'Created new manager account.', [
        'username' => $username,
    ]);
    return ['success' => true, 'message' => 'Manager account created successfully.'];
}

function resetManagerAccountPassword(int $userId, string $password): array {
    if ($userId <= 0) {
        return ['success' => false, 'message' => 'Invalid manager account.'];
    }
    if (strlen($password) < 6) {
        return ['success' => false, 'message' => 'Manager password must be at least 6 characters.'];
    }

    $db = getDB();
    ensureDashboardAccessColumns($db);
    $stmt = $db->prepare("SELECT id, username FROM users WHERE id = ? AND dashboard_role = 'manager' LIMIT 1");
    $stmt->execute([$userId]);
    $manager = $stmt->fetch();
    if (!$manager) {
        return ['success' => false, 'message' => 'Manager account not found.'];
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $db->prepare("UPDATE users SET dashboard_password = ?, password = ?, status = 'active' WHERE id = ?")
        ->execute([$hash, $hash, $userId]);

    logDashboardActivity('manager_password_reset', 'manager_account', $userId, 'Reset manager dashboard password.', [
        'username' => (string) ($manager['username'] ?? ''),
    ]);

    return ['success' => true, 'message' => 'Manager password updated successfully.'];
}

function getManagerAccounts(): array {
    $db = getDB();
    ensureDashboardAccessColumns($db);
    try {
        $stmt = $db->query("
            SELECT u.id,
                   u.username,
                   u.user_code,
                   u.status,
                   u.created_at,
                   COALESCE(activity.total_actions, 0) AS total_actions,
                   COALESCE(activity.task_actions, 0) AS task_actions,
                   COALESCE(activity.redeem_actions, 0) AS redeem_actions,
                   activity.latest_summary,
                   activity.latest_created_at
            FROM users
            LEFT JOIN (
                SELECT actor_user_id,
                       COUNT(*) AS total_actions,
                       SUM(CASE WHEN target_type = 'task_submission' THEN 1 ELSE 0 END) AS task_actions,
                       SUM(CASE WHEN target_type = 'redeem_request' THEN 1 ELSE 0 END) AS redeem_actions,
                       SUBSTRING_INDEX(GROUP_CONCAT(summary ORDER BY created_at DESC, id DESC SEPARATOR '||'), '||', 1) AS latest_summary,
                       MAX(created_at) AS latest_created_at
                FROM dashboard_activity_logs
                WHERE actor_role = 'manager'
                GROUP BY actor_user_id
            ) activity ON activity.actor_user_id = u.id
            WHERE u.dashboard_role = 'manager'
            ORDER BY u.created_at DESC, u.id DESC
        ");
    } catch (Throwable $e) {
        ensureDashboardAccessColumns($db);
        $stmt = $db->query("
            SELECT u.id,
                   u.username,
                   u.user_code,
                   u.status,
                   u.created_at,
                   0 AS total_actions,
                   0 AS task_actions,
                   0 AS redeem_actions,
                   NULL AS latest_summary,
                   NULL AS latest_created_at
            FROM users u
            WHERE u.dashboard_role = 'manager'
            ORDER BY u.created_at DESC, u.id DESC
        ");
    }
    return $stmt->fetchAll() ?: [];
}

function canAccessDashboardMenu(string $menu): bool {
    $menu = strtolower(trim($menu));
    if (getDashboardAuthRole() === 'admin') {
        return true;
    }
    // Agents get exactly: their Dashboard, Users (view-only), Task Requests and
    // the Support Inbox. Nothing else ever renders or resolves for them.
    return in_array($menu, ['dashboard', 'users', 'task_requests', 'support'], true);
}

function canPerformDashboardAction(string $action): bool {
    $action = strtolower(trim($action));
    if (getDashboardAuthRole() === 'admin') {
        return true;
    }
    // Agents are scoped to their panel: income/heartbeat, task request review,
    // support replies, and READ-ONLY user views. Every user mutation (points,
    // keys, balances, deletes), settings and tools stay admin-only.
    return in_array($action, [
        'ping',
        'get_nav_badges',
        // Agent panel
        'agent_heartbeat',
        'agent_income',
        'agent_request_withdrawal',
        // Support Inbox
        'admin_support_get_threads',
        'admin_support_get_thread_messages',
        'admin_support_reply',
        'admin_support_update_status',
        'admin_support_mark_read',
        'admin_support_get_unread_count',
        // Task Requests (review queue, incl. the bonus-proof queue that lives there)
        'get_task_requests',
        'approve_task',
        'decline_task',
        'get_decline_scripts',
        'review_bonus_proof',
        // Users — read-only listings and activity logs
        'get_users',
        'get_user_activities',
        'get_paldearn_users',
    ], true);
}

// Sanitize user input
function sanitize(string $str): string {
    return htmlspecialchars(strip_tags(trim($str)), ENT_QUOTES, 'UTF-8');
}

// Determine online status based on last_seen
function onlineStatus(?string $lastSeen): string {
    if (!$lastSeen) return 'offline';
    $diff = time() - strtotime($lastSeen);
    return $diff <= 300 ? 'online' : 'offline';
}

// Simple pagination helper
function paginate(PDO $db, string $table, int $page, int $perPage, string $where = '', array $params = []): array {
    $offset = ($page - 1) * $perPage;
    $whereClause = $where ? "WHERE $where" : '';

    $count = $db->prepare("SELECT COUNT(*) FROM `$table` $whereClause");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $rows = $db->prepare("SELECT * FROM `$table` $whereClause ORDER BY id DESC LIMIT $perPage OFFSET $offset");
    $rows->execute($params);
    $data = $rows->fetchAll();

    return [
        'data'       => $data,
        'total'      => $total,
        'page'       => $page,
        'per_page'   => $perPage,
        'last_page'  => (int) ceil($total / $perPage),
    ];
}


// Supported payout wallet methods. `type` drives the account-field validation.
function waizWalletMethods(): array {
    // The marks live in waiz-locale.php, which every app loads lazily. Pull it in
    // first: this function runs on pages that had not needed the locale engine yet.
    if (function_exists("waizLocaleEngine")) waizLocaleEngine();
    return [
        // `icon` is the historic bare filename; `icon_url` is the shared mark in
        // images/wallet-methods/, which is what every surface should render.
        'GCash'       => ['label' => 'GCash',       'type' => 'ph_mobile', 'icon' => 'gcash.ico',     'icon_url' => waizWalletMethodIcon('GCash'),  'placeholder' => '11-digit GCash number'],
        'Maya'        => ['label' => 'Maya',        'type' => 'ph_mobile', 'icon' => 'maya.ico',      'icon_url' => waizWalletMethodIcon('Maya'),   'placeholder' => '11-digit Maya number'],
        'PayPal'      => ['label' => 'PayPal',      'type' => 'email',     'icon' => 'paypal.ico',    'icon_url' => waizWalletMethodIcon('PayPal'), 'placeholder' => 'PayPal email address'],
        'TON'         => ['label' => 'TON',         'type' => 'crypto',    'icon' => 'ton.svg',       'icon_url' => waizWalletMethodIcon('TON'),    'placeholder' => 'TON wallet address (UQ… or EQ…)'],
    ];
}

/**
 * Wallet account columns wide enough for every payout method. The first launch
 * sized them for an 11-digit GCash number — redeem_transactions.acc_number
 * VARCHAR(20), users.wallet_method ENUM('GCash','Maya') — which truncates a
 * PayPal email and refuses a TON address under strict SQL mode.
 * DDL implicitly commits, so call this BEFORE any beginTransaction(). Guarded by
 * information_schema: a table is only altered while it is still too narrow.
 */
function waizEnsureWalletAddressSchema(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $cols = $db->query("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE()
                               AND ((TABLE_NAME IN ('redeem_transactions', 'user_wallets') AND COLUMN_NAME = 'acc_number')
                                 OR (TABLE_NAME = 'users' AND COLUMN_NAME IN ('wallet_number', 'wallet_method')))")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return; }
    $fix = [
        'redeem_transactions.acc_number' => [128, "ALTER TABLE redeem_transactions MODIFY acc_number VARCHAR(128) NOT NULL"],
        'user_wallets.acc_number'        => [128, "ALTER TABLE user_wallets MODIFY acc_number VARCHAR(128) NOT NULL"],
        'users.wallet_number'            => [128, "ALTER TABLE users MODIFY wallet_number VARCHAR(128) DEFAULT NULL"],
        'users.wallet_method'            => [20,  "ALTER TABLE users MODIFY wallet_method VARCHAR(20) DEFAULT NULL"],
    ];
    foreach ($cols as $c) {
        $key = $c['TABLE_NAME'] . '.' . $c['COLUMN_NAME'];
        if (!isset($fix[$key])) continue;
        [$min, $sql] = $fix[$key];
        if (strtolower((string) $c['DATA_TYPE']) === 'enum' || (int) $c['CHARACTER_MAXIMUM_LENGTH'] < $min) {
            try { $db->exec($sql); } catch (Throwable $e) { error_log('waizEnsureWalletAddressSchema ' . $key . ': ' . $e->getMessage()); }
        }
    }
}

function waizNormalizeWalletMethod(string $method): string {
    return array_key_exists($method, waizWalletMethods()) ? $method : 'GCash';
}

// Validate the account field for a method. Returns '' if valid, else an error msg.
function waizValidateWalletAccount(string $method, string $accNumber): string {
    $cfg = waizWalletMethods()[waizNormalizeWalletMethod($method)];
    $accNumber = trim($accNumber);
    if ($cfg['type'] === 'email') {
        if (!filter_var($accNumber, FILTER_VALIDATE_EMAIL)) {
            return 'Enter a valid ' . $cfg['label'] . ' email address.';
        }
        return '';
    }
    if ($cfg['type'] === 'ph_mobile') {
        if (!preg_match('/^\d{11}$/', $accNumber)) return 'Enter a valid 11-digit ' . $cfg['label'] . ' number.';
        return '';
    }
    if ($cfg['type'] === 'account') {
        if (!preg_match('/^[A-Za-z0-9 -]{6,34}$/', $accNumber)) return 'Enter a valid ' . $cfg['label'] . ' account number.';
        return '';
    }
    if ($cfg['type'] === 'crypto') {
        if (!preg_match('/^[A-Za-z0-9:_-]{24,128}$/', $accNumber)) return 'Enter a valid ' . $cfg['label'] . ' wallet address.';
        return '';
    }
    if ($cfg['type'] === 'bank') {
        if (mb_strlen($accNumber) < 8 || mb_strlen($accNumber) > 160) return 'Enter bank name and account number/IBAN.';
        return '';
    }
    if (!preg_match('/^[A-Za-z0-9@.+_$: -]{3,100}$/', $accNumber)) return 'Enter valid ' . $cfg['label'] . ' account details.';
    return '';
}

// Save one wallet method without clearing the others; optionally make it active.
function saveUserWalletMethod(int $userId, string $method, string $accName, string $accNumber, bool $makeActive = true): array {
    $db = getDB();
    $method = waizNormalizeWalletMethod($method);
    $accName = trim($accName);
    $accNumber = trim($accNumber);
    if ($accName === '' || $accNumber === '') return ['ok' => false, 'msg' => __('all_fields_required')];
    $accErr = waizValidateWalletAccount($method, $accNumber);
    if ($accErr !== '') return ['ok' => false, 'msg' => $accErr];

    $st = $db->prepare("SELECT id FROM users WHERE wallet_number = ? AND id != ? AND wallet_number IS NOT NULL");
    $st->execute([$accNumber, $userId]);
    if ($st->fetch()) return ['ok' => false, 'msg' => 'This account is already used by another user.'];
    $st = $db->prepare("SELECT id FROM user_wallets WHERE acc_number = ? AND user_id != ?");
    $st->execute([$accNumber, $userId]);
    if ($st->fetch()) return ['ok' => false, 'msg' => 'This number is already used by another user.'];

    $qrCol = waizLearnifyWalletQrSchema($db);
    $oldQr = $qrCol ? waizLearnifyWalletQrPath($db, $userId, $method) : '';
    $db->prepare("INSERT INTO user_wallets (user_id, method, acc_name, acc_number)
                  VALUES (?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE acc_name = VALUES(acc_name), acc_number = VALUES(acc_number)" . ($qrCol ? ", qr_path = NULL" : "") . ", updated_at = NOW()")
       ->execute([$userId, $method, $accName, $accNumber]);
    if ($oldQr !== '') waizLearnifyWalletQrRelease($db, $oldQr);

    if ($makeActive) {
        $db->prepare("UPDATE users SET wallet_method = ?, wallet_name = ?, wallet_number = ? WHERE id = ?")
           ->execute([$method, $accName, $accNumber, $userId]);
    }
    return ['ok' => true];
}

// All saved wallets for a user keyed by method, falling back to the legacy users columns.
function getUserWallets(int $userId): array {
    $db = getDB();
    $wallets = [];
    foreach (array_keys(waizWalletMethods()) as $m) {
        $wallets[$m] = ['name' => '', 'number' => '', 'mode' => 'details', 'qr' => ''];
    }
    try {
        // A QR wallet (2026-10-22) carries the image URL; its number is only the image's marker.
        $qrCol = waizLearnifyWalletQrSchema($db);
        $st = $db->prepare("SELECT method, acc_name, acc_number" . ($qrCol ? ", qr_path" : "") . " FROM user_wallets WHERE user_id = ?");
        $st->execute([$userId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $m = waizNormalizeWalletMethod((string) $row['method']);
            $qr = $qrCol ? waizPayoutQrPublicUrl((string) ($row['qr_path'] ?? '')) : '';
            $wallets[$m] = [
                'name'   => trim((string) $row['acc_name']),
                'number' => trim((string) $row['acc_number']),
                'mode'   => $qr !== '' ? 'qr' : 'details',
                'qr'     => $qr,
            ];
        }
    } catch (Throwable $e) {
        // Table may be missing right after a clean import; legacy fallback below still applies.
    }

    $user = getUserById($userId);
    if ($user) {
        $legacyMethod = waizNormalizeWalletMethod((string) ($user['wallet_method'] ?? 'GCash'));
        $legacyName = trim((string) ($user['wallet_name'] ?? ''));
        $legacyNumber = trim((string) ($user['wallet_number'] ?? ''));
        if ($legacyName !== '' && $legacyNumber !== '' && $wallets[$legacyMethod]['number'] === '') {
            $wallets[$legacyMethod] = ['name' => $legacyName, 'number' => $legacyNumber, 'mode' => 'details', 'qr' => ''];
        }
    }
    return $wallets;
}

/**
 * Payout QR wallets (2026-10-22). A method can be paid to a QR the player
 * uploaded instead of a typed account. acc_number then holds a marker unique to
 * that image (shared/payout-qr.php), so the one-account-per-player checks cover
 * QR wallets too; qr_path keeps the file the Redeem dashboard shows, and each
 * payout request keeps its own copy of the path in redeem_transactions.payout_qr.
 * Returns whether both columns are there (they are added outside transactions).
 */
function waizLearnifyWalletQrSchema(PDO $db): bool {
    require_once __DIR__ . '/shared/payout-qr.php';
    $a = waizPayoutQrEnsureColumn($db, 'user_wallets', 'qr_path');
    $b = waizPayoutQrEnsureColumn($db, 'redeem_transactions', 'payout_qr');
    return $a && $b;
}

/** The QR file saved for one method, or ''. */
function waizLearnifyWalletQrPath(PDO $db, int $userId, string $method): string {
    require_once __DIR__ . '/shared/payout-qr.php';
    try {
        $q = $db->prepare('SELECT qr_path FROM user_wallets WHERE user_id = ? AND method = ?');
        $q->execute([$userId, $method]);
        $path = (string) ($q->fetchColumn() ?: '');
        return waizPayoutQrExists($path) ? $path : '';
    } catch (Throwable $e) { return ''; }
}

/** Remove a replaced QR file unless a wallet or a payout request still points at it. */
function waizLearnifyWalletQrRelease(PDO $db, string $path): void {
    require_once __DIR__ . '/shared/payout-qr.php';
    if (!waizPayoutQrValidPath($path)) return;
    try {
        foreach (['SELECT 1 FROM redeem_transactions WHERE payout_qr = ? LIMIT 1', 'SELECT 1 FROM user_wallets WHERE qr_path = ? LIMIT 1'] as $sql) {
            $q = $db->prepare($sql); $q->execute([$path]);
            if ($q->fetchColumn()) return;
        }
    } catch (Throwable $e) { return; }
    waizPayoutQrDiscard($path);
}

/**
 * The QR a save or a payout uses: a newly uploaded image wins, otherwise the one
 * already saved for this method. @return array{path:string,marker:string,fresh:bool}
 */
function waizLearnifyResolveQr(PDO $db, int $userId, string $method, string $image): array {
    require_once __DIR__ . '/shared/payout-qr.php';
    if (trim($image) !== '') {
        $s = waizPayoutQrStore('learnify', $image);
        return ['path' => $s['path'], 'marker' => waizPayoutQrMarker($s['hash']), 'fresh' => true];
    }
    $path = waizLearnifyWalletQrPath($db, $userId, $method);
    if ($path === '') throw new DomainException('Upload the QR code of your ' . $method . ' wallet.');
    $q = $db->prepare('SELECT acc_number FROM user_wallets WHERE user_id = ? AND method = ?');
    $q->execute([$userId, $method]);
    $marker = (string) ($q->fetchColumn() ?: '');
    if (!waizPayoutQrIsMarker($marker)) $marker = waizPayoutQrMarker((string) hash_file('sha256', waizPayoutQrRoot() . '/' . $path));
    return ['path' => $path, 'marker' => $marker, 'fresh' => false];
}

/** Save one method as a QR wallet (holder name + image), keeping the player's other methods. */
function saveUserWalletQr(int $userId, string $method, string $accName, string $image, bool $makeActive = true): array {
    $db = getDB();
    if (!waizLearnifyWalletQrSchema($db)) return ['ok' => false, 'msg' => 'QR payouts are not available yet. Enter your account details.'];
    $method = waizNormalizeWalletMethod($method);
    $accName = trim($accName);
    if (mb_strlen($accName) < 2 || mb_strlen($accName) > 120) return ['ok' => false, 'msg' => 'Enter the account holder name.'];
    $old = waizLearnifyWalletQrPath($db, $userId, $method);
    try { $qr = waizLearnifyResolveQr($db, $userId, $method, $image); }
    catch (DomainException $e) { return ['ok' => false, 'msg' => $e->getMessage()]; }
    catch (Throwable $e) { error_log('saveUserWalletQr: ' . $e->getMessage()); return ['ok' => false, 'msg' => 'The QR image could not be saved. Try again.']; }
    foreach (['SELECT 1 FROM user_wallets WHERE acc_number = ? AND user_id <> ? LIMIT 1', 'SELECT 1 FROM users WHERE wallet_number = ? AND id <> ? LIMIT 1'] as $sql) {
        $q = $db->prepare($sql); $q->execute([$qr['marker'], $userId]);
        if ($q->fetchColumn()) {
            if ($qr['fresh']) waizPayoutQrDiscard($qr['path']);
            return ['ok' => false, 'msg' => 'This QR code is already used by another user.'];
        }
    }
    $db->prepare("INSERT INTO user_wallets (user_id, method, acc_name, acc_number, qr_path)
                  VALUES (?, ?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE acc_name = VALUES(acc_name), acc_number = VALUES(acc_number), qr_path = VALUES(qr_path), updated_at = NOW()")
       ->execute([$userId, $method, $accName, $qr['marker'], $qr['path']]);
    if ($makeActive) {
        $db->prepare("UPDATE users SET wallet_method = ?, wallet_name = ?, wallet_number = ? WHERE id = ?")
           ->execute([$method, $accName, $qr['marker'], $userId]);
    }
    if ($old !== '' && $old !== $qr['path']) waizLearnifyWalletQrRelease($db, $old);
    return ['ok' => true, 'path' => $qr['path'], 'marker' => $qr['marker']];
}


// Change user password (for frontend security modal)
function changeUserPassword(int $userId, string $currentPassword, string $newPassword): array {
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) return ['success' => false, 'msg' => 'User not found.'];

    $needsSetup = (int) ($user['password_needs_setup'] ?? 0) === 1;

    if (!$needsSetup && !password_verify($currentPassword, (string) $user['password'])) {
        return ['success' => false, 'msg' => 'Current password is incorrect.'];
    }

    if (strlen($newPassword) < 8) {
        return ['success' => false, 'msg' => 'New password must be at least 8 characters.'];
    }

    if (!$needsSetup && password_verify($newPassword, (string) $user['password'])) {
        return ['success' => false, 'msg' => 'New password must be different from your current password.'];
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $updates = ['password = ?', 'password_needs_setup = 0'];
    $params = [$hash];
    if (tableHasColumn($db, 'users', 'auth_provider') && strtolower((string) ($user['auth_provider'] ?? 'local')) === 'google') {
        $updates[] = 'auth_provider = ?';
        $params[] = 'google_local';
    }
    $params[] = $userId;
    $db->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")->execute($params);
    return ['success' => true, 'msg' => $needsSetup ? 'Password added successfully.' : 'Password changed successfully.'];
}

// Resolve mail settings (SMTP credentials + From identity) from config.local.php
// constants, falling back to env vars. SMTP is used only when host+user+pass are all
// set; otherwise sendSystemEmail() falls back to PHP mail().
function waizMailConfig(): array {
    $get = static function (string $const, string $env, string $default = '') {
        if (defined($const)) return (string) constant($const);
        $v = getenv($env);
        return $v !== false && $v !== '' ? (string) $v : $default;
    };
    $host = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
    return [
        'smtp_host'   => $get('WAIZ_SMTP_HOST', 'WAIZ_SMTP_HOST'),
        'smtp_port'   => (int) ($get('WAIZ_SMTP_PORT', 'WAIZ_SMTP_PORT', '465')),
        'smtp_user'   => $get('WAIZ_SMTP_USER', 'WAIZ_SMTP_USER'),
        'smtp_pass'   => $get('WAIZ_SMTP_PASS', 'WAIZ_SMTP_PASS'),
        'smtp_secure' => strtolower($get('WAIZ_SMTP_SECURE', 'WAIZ_SMTP_SECURE', 'ssl')), // ssl | tls | none
        'from_email'  => $get('WAIZ_SMTP_FROM', 'WAIZ_SMTP_FROM', 'noreply@' . preg_replace('/[^a-z0-9.-]/i', '', $host)),
        'from_name'   => $get('WAIZ_SMTP_FROM_NAME', 'WAIZ_SMTP_FROM_NAME', 'Learnify'),
    ];
}

function waizSmtpConfigured(): bool {
    $c = waizMailConfig();
    return $c['smtp_host'] !== '' && $c['smtp_user'] !== '' && $c['smtp_pass'] !== '';
}

// RFC 2047 encode a header value if it contains non-ASCII characters.
function waizEncodeMimeHeader(string $value): string {
    if (preg_match('/[^\x20-\x7E]/', $value)) {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }
    return $value;
}

// Minimal, dependency-free SMTP client (AUTH LOGIN; SSL on 465 or STARTTLS on 587).
// $contentHeaders are the MIME content headers (Content-Type/Transfer-Encoding) and
// $body is the already-built message body. Returns true only on a 250 after DATA.
function waizSmtpSend(array $cfg, string $to, string $subject, array $contentHeaders, string $body): bool {
    $host = (string) $cfg['smtp_host'];
    $port = (int) $cfg['smtp_port'];
    $secure = (string) $cfg['smtp_secure'];
    $user = (string) $cfg['smtp_user'];
    $pass = (string) $cfg['smtp_pass'];
    $fromEmail = (string) ($cfg['from_email'] !== '' ? $cfg['from_email'] : $user);
    $fromName = (string) $cfg['from_name'];
    if ($host === '' || $fromEmail === '') return false;

    $transport = ($secure === 'ssl') ? 'ssl://' : 'tcp://';
    $errno = 0; $errstr = '';
    $ctx = stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true]]);
    $fp = @stream_socket_client($transport . $host . ':' . $port, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) { error_log("waizSmtpSend connect failed: {$errstr} ({$errno})"); return false; }
    stream_set_timeout($fp, 20);

    $read = static function () use ($fp): string {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            // A space in the 4th char marks the final line of a (multi-line) reply.
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = static function (?string $c, $okCodes) use ($fp, $read) {
        if ($c !== null) fwrite($fp, $c . "\r\n");
        $resp = $read();
        $code = (int) substr($resp, 0, 3);
        return in_array($code, (array) $okCodes, true) ? $resp : false;
    };

    $heloHost = preg_replace('/[^A-Za-z0-9.\-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
    $ok = true;
    try {
        if ($cmd(null, 220) === false) { fclose($fp); return false; }            // greeting
        if ($cmd('EHLO ' . $heloHost, 250) === false) {
            if ($cmd('HELO ' . $heloHost, 250) === false) { fclose($fp); return false; }
        }
        if ($secure === 'tls') {
            if ($cmd('STARTTLS', 220) === false) { fclose($fp); return false; }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_1_CLIENT)) { fclose($fp); return false; }
            if ($cmd('EHLO ' . $heloHost, 250) === false) { fclose($fp); return false; }
        }
        if ($cmd('AUTH LOGIN', 334) === false) { fclose($fp); return false; }
        if ($cmd(base64_encode($user), 334) === false) { fclose($fp); return false; }
        if ($cmd(base64_encode($pass), 235) === false) { fclose($fp); return false; }
        if ($cmd('MAIL FROM:<' . $fromEmail . '>', 250) === false) { fclose($fp); return false; }
        if ($cmd('RCPT TO:<' . $to . '>', [250, 251]) === false) { fclose($fp); return false; }
        if ($cmd('DATA', 354) === false) { fclose($fp); return false; }

        $headers = array_merge([
            'Date: ' . date('r'),
            'From: ' . waizEncodeMimeHeader($fromName) . ' <' . $fromEmail . '>',
            'To: <' . $to . '>',
            'Subject: ' . waizEncodeMimeHeader($subject),
            'Reply-To: ' . $fromEmail,
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $heloHost . '>',
            'MIME-Version: 1.0',
            'X-Mailer: Learnify',
        ], $contentHeaders);
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $body;
        $message = preg_replace('/^\./m', '..', $message);          // dot-stuffing
        $message = str_replace(["\r\n", "\n", "\r"], "\r\n", $message); // normalise EOL
        fwrite($fp, $message . "\r\n.\r\n");
        if ($cmd(null, 250) === false) { fclose($fp); return false; }
        $cmd('QUIT', [221, 250]);
    } catch (Throwable $e) {
        error_log('waizSmtpSend error: ' . $e->getMessage());
        $ok = false;
    }
    if (is_resource($fp)) fclose($fp);
    return $ok;
}

function sendSystemEmail(string $to, string $subject, string $message, ?string $htmlMessage = null): bool {
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $cfg = waizMailConfig();

    // Build the MIME content headers + body once (shared by SMTP and mail()).
    if ($htmlMessage !== null && trim($htmlMessage) !== '') {
        $boundary = 'waiz_' . md5((string) microtime(true));
        $contentHeaders = ['Content-Type: multipart/alternative; boundary="' . $boundary . '"'];
        $body  = '--' . $boundary . "\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $message . "\r\n\r\n";
        $body .= '--' . $boundary . "\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $htmlMessage . "\r\n\r\n";
        $body .= '--' . $boundary . '--';
    } else {
        $contentHeaders = ['Content-Type: text/plain; charset=UTF-8'];
        $body = $message;
    }

    // Preferred path: authenticated SMTP (reliable delivery, no spam-foldering).
    if (waizSmtpConfigured()) {
        if (waizSmtpSend($cfg, $to, $subject, $contentHeaders, $body)) {
            return true;
        }
        error_log('sendSystemEmail: SMTP send failed for ' . $to . ' — falling back to mail()');
    }

    // Fallback: PHP mail() (works only when the host has a working MTA). Add the
    // headers that most improve deliverability / reduce spam-foldering: Date,
    // a domain-matched Message-ID, and an explicit envelope sender (-f) so SPF
    // aligns with the From domain.
    $from = $cfg['from_email'];
    $fromDomain = preg_replace('/^[^@]*@/', '', $from) ?: (preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost');
    $messageId = '<' . bin2hex(random_bytes(12)) . '@' . $fromDomain . '>';
    $headers = array_merge([
        'MIME-Version: 1.0',
        'Date: ' . date('r'),
        'Message-ID: ' . $messageId,
        'From: ' . waizEncodeMimeHeader($cfg['from_name']) . ' <' . $from . '>',
        'Reply-To: ' . $from,
        'X-Mailer: Waiz/' . phpversion(),
    ], $contentHeaders);
    $ok = @mail($to, $subject, $body, implode("\r\n", $headers), '-f' . $from);
    if (!$ok) {
        // Retry once without the -f param (some hosts disable the 5th arg).
        $ok = @mail($to, $subject, $body, implode("\r\n", $headers));
    }
    if (!$ok) {
        error_log('sendSystemEmail: mail() fallback failed for ' . $to . ' — configure WAIZ_SMTP_* in protected/config.local.php for reliable delivery.');
    }
    return $ok;
}

function buildVerificationEmailTemplate(string $title, string $intro, string $code, string $footerNote = 'If you did not request this, you can ignore this email.'): string {
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeIntro = htmlspecialchars($intro, ENT_QUOTES, 'UTF-8');
    $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
    $safeFooter = htmlspecialchars($footerNote, ENT_QUOTES, 'UTF-8');

    return '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>' . $safeTitle . '</title>
</head>
<body style="margin:0;padding:0;background:#07111f;font-family:Inter,Segoe UI,Arial,Helvetica,sans-serif;color:#e5eefb;">
  <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background:#07111f;padding:30px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:620px;border-collapse:separate;border-spacing:0;">
          <tr>
            <td style="padding:1px;border-radius:30px;background:linear-gradient(135deg,#38bdf8,#22c55e 45%,#f59e0b);">
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background:#0b1426;border-radius:29px;overflow:hidden;">
                <tr>
                  <td style="padding:30px 28px 22px;background:linear-gradient(135deg,#101d35 0%,#0c1f28 52%,#151221 100%);">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                      <tr>
                        <td valign="middle" style="width:54px;">
                          <div style="width:48px;height:48px;border-radius:50%;background:linear-gradient(135deg,#38bdf8,#22c55e);display:inline-block;text-align:center;line-height:48px;color:#06111f;font-size:22px;font-weight:900;">W</div>
                        </td>
                        <td valign="middle">
                          <div style="font-size:12px;font-weight:900;letter-spacing:2.4px;text-transform:uppercase;color:#7dd3fc;">Learnify Security</div>
                          <div style="font-size:25px;font-weight:900;line-height:1.18;color:#f8fafc;margin-top:6px;">' . $safeTitle . '</div>
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>
                <tr>
                  <td style="padding:30px 28px 28px;background:#0b1426;">
                    <p style="margin:0 0 22px 0;font-size:15px;line-height:1.7;color:#b6c4d8;">' . $safeIntro . '</p>
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 20px 0;">
                      <tr>
                        <td align="center" style="padding:22px 14px;border-radius:24px;background:#111c31;border:1px solid #24344f;box-shadow:inset 0 1px 0 rgba(255,255,255,.06);">
                          <div style="font-size:11px;font-weight:900;letter-spacing:2px;text-transform:uppercase;color:#93c5fd;margin-bottom:12px;">Verification code</div>
                          <div style="font-family:Consolas,Menlo,Monaco,monospace;font-size:42px;line-height:1;font-weight:900;letter-spacing:11px;color:#ffffff;text-shadow:0 0 18px rgba(56,189,248,.35);">' . $safeCode . '</div>
                        </td>
                      </tr>
                    </table>
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin:0 0 18px 0;">
                      <tr>
                        <td style="padding:15px 16px;border-radius:18px;background:#17201e;border:1px solid #24543d;color:#bbf7d0;font-size:14px;line-height:1.55;">
                          This code expires in <strong style="color:#ffffff;">15 minutes</strong>. Never share it with anyone, including Learnify support.
                        </td>
                      </tr>
                    </table>
                    <p style="margin:0;font-size:13px;line-height:1.65;color:#8ea0b8;">' . $safeFooter . '</p>
                  </td>
                </tr>
                <tr>
                  <td style="padding:18px 28px;background:#08111f;border-top:1px solid #17233a;">
                    <div style="font-size:11px;line-height:1.6;color:#66758c;">Learnify account protection message. Sent automatically for your security.</div>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';
}

function getVerificationCodeCooldownSeconds(): int {
    return 60;
}

function getVerificationCooldownSessionPrefix(string $scope): string {
    $normalized = preg_replace('/[^a-z0-9_]+/i', '_', strtolower(trim($scope)));
    return 'verification_cooldown_' . trim((string) $normalized, '_');
}

function getVerificationCooldownRemaining(string $scope, string $target = '', int $userId = 0): int {
    $prefix = getVerificationCooldownSessionPrefix($scope);
    $sentAt = (int) ($_SESSION[$prefix . '_sent_at'] ?? 0);
    $storedTarget = strtolower(trim((string) ($_SESSION[$prefix . '_target'] ?? '')));
    $storedUserId = (int) ($_SESSION[$prefix . '_user_id'] ?? 0);
    $target = strtolower(trim($target));

    if ($sentAt <= 0) {
        return 0;
    }
    if ($target !== '' && $storedTarget !== '' && !hash_equals($storedTarget, $target)) {
        return 0;
    }
    if ($userId > 0 && $storedUserId > 0 && $storedUserId !== $userId) {
        return 0;
    }

    return max(0, getVerificationCodeCooldownSeconds() - (time() - $sentAt));
}

function storeVerificationCooldown(string $scope, string $target = '', int $userId = 0): void {
    $prefix = getVerificationCooldownSessionPrefix($scope);
    $_SESSION[$prefix . '_sent_at'] = time();
    $_SESSION[$prefix . '_target'] = strtolower(trim($target));
    $_SESSION[$prefix . '_user_id'] = max(0, $userId);
}

function clearVerificationCooldown(string $scope): void {
    $prefix = getVerificationCooldownSessionPrefix($scope);
    unset(
        $_SESSION[$prefix . '_sent_at'],
        $_SESSION[$prefix . '_target'],
        $_SESSION[$prefix . '_user_id']
    );
}

function requestForgotPasswordEmailCode(string $email): array {
    $db = getDB();
    $email = trim($email);

    if ($email === '') {
        return ['success' => false, 'msg' => 'Email is required.'];
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'msg' => 'Please enter a valid email address.'];
    }

    if (!tableHasColumn($db, 'users', 'email')) {
        return ['success' => false, 'msg' => 'Email recovery is not available yet because the users table is missing the email column.'];
    }

    $stmt = $db->prepare("
        SELECT *
        FROM users
        WHERE email = ?
        ORDER BY id DESC, created_at DESC
        LIMIT 1
    ");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user) {
        return ['success' => false, 'msg' => 'No account found with that email address.'];
    }

    $isProtectedAccount = (int) ($user['is_admin'] ?? 0) === 1
        || strtolower((string) ($user['dashboard_role'] ?? 'user')) !== 'user';
    if ($isProtectedAccount) {
        return ['success' => false, 'msg' => 'This account cannot be reset from the app recovery form.'];
    }

    $pendingEmail = strtolower(trim((string) ($_SESSION['forgot_password_email_address'] ?? '')));
    $pendingUserId = (int) ($_SESSION['forgot_password_email_user_id'] ?? 0);
    $resendCount = (int) ($_SESSION['forgot_password_email_resend_count'] ?? 0);
    $samePending = $pendingEmail !== ''
        && hash_equals($pendingEmail, strtolower($email))
        && $pendingUserId === (int) ($user['id'] ?? 0);
    $isResend = $samePending && !empty($_POST['resend']);

    $cooldownSeconds = getVerificationCooldownRemaining('forgot_password', $email);
    if ($cooldownSeconds > 0) {
        return [
            'success' => false,
            'msg' => "Please wait {$cooldownSeconds} seconds before requesting another code.",
            'cooldown_seconds' => $cooldownSeconds,
            'resend_remaining' => max(0, 1 - $resendCount),
        ];
    }

    if ($isResend && $resendCount >= 1) {
        return ['success' => false, 'msg' => 'Resend limit reached for this verification code.', 'resend_remaining' => 0];
    }

    $code = (string) random_int(100000, 999999);
    $_SESSION['forgot_password_email_user_id'] = (int) $user['id'];
    $_SESSION['forgot_password_email_code_hash'] = password_hash($code, PASSWORD_DEFAULT);
    $_SESSION['forgot_password_email_expires_at'] = time() + 900;
    $_SESSION['forgot_password_email_address'] = strtolower($email);
    $_SESSION['forgot_password_email_sent_at'] = time();
    $_SESSION['forgot_password_email_resend_count'] = $isResend ? ($resendCount + 1) : 0;

    $subject = 'Learnify password reset code';
    $message = "Your Learnify password reset code is: {$code}\n\nThis code will expire in 15 minutes.\nIf you did not request this, you can ignore this email.";
    $htmlMessage = buildVerificationEmailTemplate(
        'Password Reset Code',
        'Use the code below to continue resetting your Learnify password.',
        $code
    );
    if (!sendSystemEmail($email, $subject, $message, $htmlMessage)) {
        unset(
            $_SESSION['forgot_password_email_user_id'],
            $_SESSION['forgot_password_email_code_hash'],
            $_SESSION['forgot_password_email_expires_at'],
            $_SESSION['forgot_password_email_address'],
            $_SESSION['forgot_password_email_sent_at'],
            $_SESSION['forgot_password_email_resend_count']
        );
        return ['success' => false, 'msg' => 'Unable to send the reset code email. Check mail configuration and try again.'];
    }

    storeVerificationCooldown('forgot_password', $email, (int) $user['id']);

    return [
        'success' => true,
        'msg' => $isResend ? 'A new verification code was sent to your email.' : 'A verification code was sent to your email.',
        'cooldown_seconds' => getVerificationCodeCooldownSeconds(),
        'resend_remaining' => max(0, 1 - (int) $_SESSION['forgot_password_email_resend_count']),
    ];
}

function getAccountInfoForUser(int $userId): array {
    $user = getUserById($userId);
    if (!$user) {
        return ['success' => false, 'msg' => 'Account not found.'];
    }

    return [
        'success' => true,
        'email' => trim((string) ($user['email'] ?? '')),
        'email_verified' => (int) ($user['email_verified'] ?? 0),
        'auth_provider' => (string) ($user['auth_provider'] ?? 'local'),
        'has_email' => trim((string) ($user['email'] ?? '')) !== '',
        'has_google' => trim((string) ($user['google_id'] ?? '')) !== '',
        'password_needs_setup' => (int) ($user['password_needs_setup'] ?? 0) === 1,
    ];
}

function startRegistrationEmailVerification(string $username, string $email, string $password, string $refCode = ''): array {
    $db = getDB();
    $username = trim($username);
    $email = strtolower(trim($email));
    $refCode = strtoupper(trim($refCode));

    if ($username === '' || $email === '' || $password === '') {
        return ['success' => false, 'msg' => __('all_fields_required')];
    }
    if (strlen($username) < 6) {
        return ['success' => false, 'msg' => __('username_min_6')];
    }
    if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $username)) {
        return ['success' => false, 'msg' => __('username_chars')];
    }
    if (preg_match('/admin/i', $username)) {
        return ['success' => false, 'msg' => __('username_no_admin')];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'msg' => 'Please enter a valid email address.'];
    }
    if (strlen($password) < 8) {
        return ['success' => false, 'msg' => __('password_min_8')];
    }

    $stmt = $db->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    if ($stmt->fetchColumn()) {
        return ['success' => false, 'msg' => __('username_taken')];
    }

    if (!tableHasColumn($db, 'users', 'email')) {
        return ['success' => false, 'msg' => 'Registration email verification is not available yet.'];
    }

    $stmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        return ['success' => false, 'msg' => 'This email is already registered.', 'already_registered' => true];
    }

    $pendingEmail = strtolower(trim((string) ($_SESSION['register_pending_email'] ?? '')));
    $pendingUsername = trim((string) ($_SESSION['register_pending_username'] ?? ''));
    $resendCount = (int) ($_SESSION['register_pending_resend_count'] ?? 0);
    $samePending = $pendingEmail !== ''
        && hash_equals($pendingEmail, $email)
        && hash_equals($pendingUsername, $username);
    $isResend = $samePending && !empty($_POST['resend']);

    $cooldownSeconds = getVerificationCooldownRemaining('register', $email);
    if ($cooldownSeconds > 0) {
        return [
            'success' => false,
            'msg' => "Please wait {$cooldownSeconds} seconds before requesting another code.",
            'cooldown_seconds' => $cooldownSeconds,
            'resend_remaining' => max(0, 1 - $resendCount),
        ];
    }

    if ($isResend && $resendCount >= 1) {
        return ['success' => false, 'msg' => 'Resend limit reached for this verification code.', 'resend_remaining' => 0];
    }

    $code = (string) random_int(100000, 999999);
    $_SESSION['register_pending_username'] = $username;
    $_SESSION['register_pending_email'] = $email;
    $_SESSION['register_pending_password_hash'] = password_hash($password, PASSWORD_DEFAULT);
    $_SESSION['register_pending_ref_code'] = $refCode;
    $_SESSION['register_pending_code_hash'] = password_hash($code, PASSWORD_DEFAULT);
    $_SESSION['register_pending_expires_at'] = time() + 900;
    $_SESSION['register_pending_sent_at'] = time();
    $_SESSION['register_pending_resend_count'] = $isResend ? ($resendCount + 1) : 0;

    $subject = 'Learnify registration code';
    $message = "Your Learnify registration code is: {$code}\n\nThis code will expire in 15 minutes.\nIf you did not request this, you can ignore this email.";
    $htmlMessage = buildVerificationEmailTemplate(
        'Registration Code',
        'Use the code below to finish creating your Learnify account.',
        $code
    );
    if (!sendSystemEmail($email, $subject, $message, $htmlMessage)) {
        unset(
            $_SESSION['register_pending_username'],
            $_SESSION['register_pending_email'],
            $_SESSION['register_pending_password_hash'],
            $_SESSION['register_pending_ref_code'],
            $_SESSION['register_pending_code_hash'],
            $_SESSION['register_pending_expires_at'],
            $_SESSION['register_pending_sent_at'],
            $_SESSION['register_pending_resend_count']
        );
        return ['success' => false, 'msg' => 'Unable to send the verification code email. Check mail configuration and try again.'];
    }

    storeVerificationCooldown('register', $email);

    return [
        'success' => true,
        'msg' => $isResend ? 'A new verification code was sent to your email.' : 'A verification code was sent to your email.',
        'cooldown_seconds' => getVerificationCodeCooldownSeconds(),
        'resend_remaining' => max(0, 1 - (int) $_SESSION['register_pending_resend_count']),
    ];
}

function completeRegistrationEmailVerification(string $code): array {
    $db = getDB();
    $code = trim($code);
    $username = trim((string) ($_SESSION['register_pending_username'] ?? ''));
    $email = strtolower(trim((string) ($_SESSION['register_pending_email'] ?? '')));
    $passwordHash = (string) ($_SESSION['register_pending_password_hash'] ?? '');
    $refCode = strtoupper(trim((string) ($_SESSION['register_pending_ref_code'] ?? '')));
    $codeHash = (string) ($_SESSION['register_pending_code_hash'] ?? '');
    $expiresAt = (int) ($_SESSION['register_pending_expires_at'] ?? 0);

    if ($username === '' || $email === '' || $passwordHash === '' || $codeHash === '' || $expiresAt <= 0 || time() > $expiresAt) {
        unset(
            $_SESSION['register_pending_username'],
            $_SESSION['register_pending_email'],
            $_SESSION['register_pending_password_hash'],
            $_SESSION['register_pending_ref_code'],
            $_SESSION['register_pending_code_hash'],
            $_SESSION['register_pending_expires_at'],
            $_SESSION['register_pending_sent_at'],
            $_SESSION['register_pending_resend_count']
        );
        return ['success' => false, 'msg' => 'Registration verification expired. Please try again.'];
    }

    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $codeHash)) {
        return ['success' => false, 'msg' => 'Invalid verification code.'];
    }

    $stmt = $db->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $stmt->execute([$username]);
    if ($stmt->fetchColumn()) {
        return ['success' => false, 'msg' => __('username_taken')];
    }

    $stmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    if ($stmt->fetchColumn()) {
        return ['success' => false, 'msg' => 'This email is already registered.', 'already_registered' => true];
    }

    do {
        $userCode = str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
        $stmt = $db->prepare("SELECT id FROM users WHERE user_code = ? LIMIT 1");
        $stmt->execute([$userCode]);
    } while ($stmt->fetchColumn());

    try {
        if (!$db->inTransaction()) {
            $db->beginTransaction();
        }

        insertUserRow($db, [
            'username' => $username,
            'email' => $email,
            'phone' => null,
            'password' => $passwordHash,
            'user_code' => $userCode,
            'points' => 0,
            'tokens' => 0,
            'avatar' => 'default',
            'wallet_name' => null,
            'wallet_number' => null,
            'username_changed' => 0,
            'telegram_claimed' => 0,
            'ref_entered' => 0,
            'status' => 'active',
            'auth_provider' => 'local',
            'email_verified' => 1,
            'password_needs_setup' => 0,
            'created_at' => date('Y-m-d H:i:s'),
            'last_seen' => date('Y-m-d H:i:s'),
            'language' => 'english',
        ]);

        $stmt = $db->prepare("SELECT * FROM users WHERE user_code = ? AND username = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$userCode, $username]);
        $user = $stmt->fetch();
        if (!$user || (int) ($user['id'] ?? 0) <= 0) {
            throw new RuntimeException('Failed to create the user account.');
        }
        $newId = (int) $user['id'];

        if ($refCode !== '') {
            $stmt = $db->prepare("SELECT id FROM users WHERE UPPER(user_code) = ? AND id != ? ORDER BY id DESC LIMIT 1");
            $stmt->execute([$refCode, $newId]);
            $referrer = $stmt->fetch();
            if ($referrer) {
                $db->prepare("UPDATE users SET points = points + 500 WHERE id = ?")->execute([$newId]);
                insertPointsHistory($db, [
                    'user_id' => $newId,
                    'source' => 'New User Bonus',
                    'points' => 500,
                    'status' => 'success',
                    'reason_detail' => 'New user referral bonus. Excluded from earned-points dashboard totals.',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                insertReferralRow($db, [
                    'referrer_id' => (int) $referrer['id'],
                    'referred_id' => $newId,
                    'rewarded' => 0,
                    'bonus_500_granted' => 0,
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                $db->prepare("UPDATE users SET ref_entered = 1, referred_by = ? WHERE id = ?")
                    ->execute([(int) $referrer['id'], $newId]);
                $user = getUserById($newId);
            }
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'msg' => $e->getMessage() ?: 'Registration failed.'];
    }

    unset(
        $_SESSION['register_pending_username'],
        $_SESSION['register_pending_email'],
        $_SESSION['register_pending_password_hash'],
        $_SESSION['register_pending_ref_code'],
        $_SESSION['register_pending_code_hash'],
        $_SESSION['register_pending_expires_at'],
        $_SESSION['register_pending_sent_at'],
        $_SESSION['register_pending_resend_count']
    );
    clearVerificationCooldown('register');

    return ['success' => true, 'user' => $user];
}

function startAccountEmailVerification(int $userId, string $newEmail): array {
    $db = getDB();
    $newEmail = strtolower(trim($newEmail));

    if ($userId <= 0) {
        return ['success' => false, 'msg' => 'Login required.'];
    }
    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'msg' => 'Please enter a valid email address.'];
    }
    if (!tableHasColumn($db, 'users', 'email')) {
        return ['success' => false, 'msg' => 'Email accounts are not available because the users table is missing the email column.'];
    }

    $user = getUserById($userId);
    if (!$user) {
        return ['success' => false, 'msg' => 'Account not found.'];
    }

    $currentEmail = strtolower(trim((string) ($user['email'] ?? '')));
    if ($currentEmail !== '' && hash_equals($currentEmail, $newEmail)) {
        return ['success' => false, 'msg' => 'That email is already bound to your account.'];
    }

    $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
    $stmt->execute([$newEmail, $userId]);
    if ($stmt->fetchColumn()) {
        return ['success' => false, 'msg' => 'This email is already registered.'];
    }

    $pendingEmail = strtolower(trim((string) ($_SESSION['account_email_pending_email'] ?? '')));
    $sentAt = (int) ($_SESSION['account_email_pending_sent_at'] ?? 0);
    $resendCount = (int) ($_SESSION['account_email_pending_resend_count'] ?? 0);
    $samePending = $pendingEmail !== ''
        && hash_equals($pendingEmail, $newEmail)
        && (int) ($_SESSION['account_email_pending_user_id'] ?? 0) === $userId;
    $isResend = $samePending && !empty($_POST['resend']);
    $cooldownSeconds = getVerificationCooldownRemaining('account_email', $newEmail, $userId);

    if ($cooldownSeconds > 0) {
        return [
            'success' => false,
            'msg' => "Please wait {$cooldownSeconds} seconds before requesting another code.",
            'cooldown_seconds' => $cooldownSeconds,
            'resend_remaining' => max(0, 1 - $resendCount),
        ];
    }

    if ($isResend) {
        if ($resendCount >= 1) {
            return ['success' => false, 'msg' => 'Resend limit reached for this verification code.'];
        }
        $secondsLeft = max(0, getVerificationCodeCooldownSeconds() - (time() - $sentAt));
        if ($secondsLeft > 0) {
            return ['success' => false, 'msg' => "Please wait {$secondsLeft} seconds before resending the code.", 'cooldown_seconds' => $secondsLeft];
        }
    }

    $code = (string) random_int(100000, 999999);
    $_SESSION['account_email_pending_user_id'] = $userId;
    $_SESSION['account_email_pending_email'] = $newEmail;
    $_SESSION['account_email_pending_code_hash'] = password_hash($code, PASSWORD_DEFAULT);
    $_SESSION['account_email_pending_expires_at'] = time() + 900;
    $_SESSION['account_email_pending_mode'] = $currentEmail === '' ? 'bind' : 'change';
    $_SESSION['account_email_pending_sent_at'] = time();
    $_SESSION['account_email_pending_resend_count'] = $isResend ? ($resendCount + 1) : 0;

    $subject = 'Learnify account email verification';
    $message = "Your Learnify verification code is: {$code}\n\nThis code will expire in 15 minutes.\nIf you did not request this, you can ignore this email.";
    $htmlMessage = buildVerificationEmailTemplate(
        'Email Verification Code',
        'Use the code below to verify this email address for your Learnify account.',
        $code
    );
    if (!sendSystemEmail($newEmail, $subject, $message, $htmlMessage)) {
        unset(
            $_SESSION['account_email_pending_user_id'],
            $_SESSION['account_email_pending_email'],
            $_SESSION['account_email_pending_code_hash'],
            $_SESSION['account_email_pending_expires_at'],
            $_SESSION['account_email_pending_mode'],
            $_SESSION['account_email_pending_sent_at'],
            $_SESSION['account_email_pending_resend_count']
        );
        return ['success' => false, 'msg' => 'Unable to send the verification code email. Check mail configuration and try again.'];
    }

    storeVerificationCooldown('account_email', $newEmail, $userId);

    return [
        'success' => true,
        'msg' => $isResend
            ? 'A new verification code was sent to your email.'
            : ($currentEmail === '' ? 'A verification code was sent so you can bind this email.' : 'A verification code was sent to your new email.'),
        'mode' => $_SESSION['account_email_pending_mode'],
        'pending_email' => $newEmail,
        'cooldown_seconds' => getVerificationCodeCooldownSeconds(),
        'resend_remaining' => max(0, 1 - (int) $_SESSION['account_email_pending_resend_count']),
    ];
}

function completeAccountEmailVerification(int $userId, string $code): array {
    $db = getDB();
    $code = trim($code);
    $pendingUserId = (int) ($_SESSION['account_email_pending_user_id'] ?? 0);
    $pendingEmail = strtolower(trim((string) ($_SESSION['account_email_pending_email'] ?? '')));
    $codeHash = (string) ($_SESSION['account_email_pending_code_hash'] ?? '');
    $expiresAt = (int) ($_SESSION['account_email_pending_expires_at'] ?? 0);

    if ($userId <= 0 || $pendingUserId !== $userId || $pendingEmail === '' || $codeHash === '' || $expiresAt <= 0 || time() > $expiresAt) {
        unset(
            $_SESSION['account_email_pending_user_id'],
            $_SESSION['account_email_pending_email'],
            $_SESSION['account_email_pending_code_hash'],
            $_SESSION['account_email_pending_expires_at'],
            $_SESSION['account_email_pending_mode'],
            $_SESSION['account_email_pending_sent_at'],
            $_SESSION['account_email_pending_resend_count']
        );
        return ['success' => false, 'msg' => 'Email verification session expired. Please request a new code.'];
    }

    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $codeHash)) {
        return ['success' => false, 'msg' => 'Invalid verification code.'];
    }

    $stmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
    $stmt->execute([$pendingEmail, $userId]);
    if ($stmt->fetchColumn()) {
        return ['success' => false, 'msg' => 'This email is already registered.'];
    }

    $updates = ["email = ?"];
    $params = [$pendingEmail];
    if (tableHasColumn($db, 'users', 'email_verified')) {
        $updates[] = "email_verified = 1";
    }
    $params[] = $userId;
    $db->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")->execute($params);

    unset(
        $_SESSION['account_email_pending_user_id'],
        $_SESSION['account_email_pending_email'],
        $_SESSION['account_email_pending_code_hash'],
        $_SESSION['account_email_pending_expires_at'],
        $_SESSION['account_email_pending_mode'],
        $_SESSION['account_email_pending_sent_at'],
        $_SESSION['account_email_pending_resend_count']
    );
    clearVerificationCooldown('account_email');

    return ['success' => true, 'msg' => 'Your account email has been updated successfully.'];
}


function verifyForgotPasswordEmailCode(string $code): array {
    $code = trim($code);
    $userId = (int) ($_SESSION['forgot_password_email_user_id'] ?? 0);
    $codeHash = (string) ($_SESSION['forgot_password_email_code_hash'] ?? '');
    $expiresAt = (int) ($_SESSION['forgot_password_email_expires_at'] ?? 0);

    if ($userId <= 0 || $codeHash === '' || $expiresAt <= 0 || time() > $expiresAt) {
        clearVerificationCooldown('forgot_password');
        unset(
            $_SESSION['forgot_password_email_user_id'],
            $_SESSION['forgot_password_email_code_hash'],
            $_SESSION['forgot_password_email_expires_at'],
            $_SESSION['forgot_password_email_address'],
            $_SESSION['forgot_password_email_sent_at'],
            $_SESSION['forgot_password_email_resend_count'],
            $_SESSION['forgot_password_verified_user_id'],
            $_SESSION['forgot_password_verified_at']
        );
        return ['success' => false, 'msg' => 'Verification code expired. Please request a new code.'];
    }

    if ($code === '' || !preg_match('/^\d{6}$/', $code) || !password_verify($code, $codeHash)) {
        return ['success' => false, 'msg' => 'Invalid verification code.'];
    }

    $_SESSION['forgot_password_verified_user_id'] = $userId;
    $_SESSION['forgot_password_verified_at'] = time();
    unset(
        $_SESSION['forgot_password_email_code_hash'],
        $_SESSION['forgot_password_email_expires_at'],
        $_SESSION['forgot_password_email_sent_at'],
        $_SESSION['forgot_password_email_resend_count']
    );
    clearVerificationCooldown('forgot_password');

    return ['success' => true, 'msg' => 'Code verified. You can now set a new password.'];
}

// Complete forgot password reset after a verified recovery step.
function completeForgotPasswordReset(int $userId, string $newPassword): array {
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) {
        return ['success' => false, 'msg' => 'User not found.'];
    }

    if (strlen($newPassword) < 8) {
        return ['success' => false, 'msg' => 'Password must be at least 8 characters.'];
    }

    if (password_verify($newPassword, (string) $user['password'])) {
        return ['success' => false, 'msg' => 'New password must be different from your current password.'];
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $db->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, (int) $user['id']]);

    try {
        addNotification(
            (int) $user['id'],
            'security',
            'Password Reset',
            'Your password was changed using account recovery details.'
        );
    } catch (Throwable $e) {
    }

    return ['success' => true, 'msg' => 'Password reset successful. You can now log in with your new password.'];
}

// ========== SOCIAL FEED FUNCTIONS (simplified with single media) ==========


/**
 * Toggle like on a post
 */
/**
 * Add a comment (or reply)
 */
function buildCommentTree(array $rows, ?int $parentId = null): array {
    $branch = [];
    foreach ($rows as $row) {
        $rowParentId = isset($row['parent_id']) ? (int) $row['parent_id'] : null;
        if ($rowParentId !== $parentId) {
            continue;
        }
        $row['replies'] = buildCommentTree($rows, (int) $row['id']);
        $branch[] = $row;
    }
    return $branch;
}

/**
 * Get comments for a post, with unlimited nested replies
 */
/**
 * Delete a comment (user can delete own, admin can delete any)
 */
/**
 * Create a post (for admin or user).
 */
function getWithdrawalProofs(int $limit = 100): array {
    $db = getDB();
    $safeLimit = max(1, min(200, $limit));
    $sql = "
        SELECT wp.*,
               COALESCE(u.username, 'Deleted User') AS username,
               COALESCE(NULLIF(u.avatar, ''), 'default') AS avatar,
               COALESCE(rt.status, 'success') AS redeem_status
        FROM withdrawal_proofs wp
        INNER JOIN users u ON u.id = wp.user_id
        LEFT JOIN redeem_transactions rt ON rt.id = wp.redeem_transaction_id
        WHERE COALESCE(u.is_admin, 0) = 0
          AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
        ORDER BY wp.created_at DESC, wp.id DESC
        LIMIT {$safeLimit}
    ";
    $rows = $db->query($sql)->fetchAll() ?: [];
    foreach ($rows as &$row) {
        $row['media_items'] = getWithdrawalProofMediaItemsFromRow($row);
    }
    unset($row);
    return $rows;
}


function getUserAvailableWithdrawalProofRedeems(int $userId): array {
    if ($userId <= 0) {
        return [];
    }

    $db = getDB();
    $stmt = $db->prepare("
        SELECT rt.id,
               rt.points,
               rt.pesos,
               rt.method,
               COALESCE(rt.updated_at, rt.created_at) AS activity_at
        FROM redeem_transactions rt
        LEFT JOIN withdrawal_proofs wp ON wp.redeem_transaction_id = rt.id
        WHERE rt.user_id = ?
          AND LOWER(COALESCE(rt.status, '')) IN ('success', 'approved')
          AND wp.id IS NULL
        ORDER BY COALESCE(rt.updated_at, rt.created_at) DESC, rt.id DESC
    ");
    $stmt->execute([$userId]);
    return $stmt->fetchAll() ?: [];
}

function createWithdrawalProof(int $userId, int $redeemTransactionId, string $description, array $mediaItems): array {
    if ($userId <= 0) {
        return ['success' => false, 'msg' => 'Please log in first.'];
    }

    $description = trim($description);
    if ($description === '') {
        return ['success' => false, 'msg' => 'Please enter a short description.'];
    }
    if (function_exists('mb_substr')) {
        $description = mb_substr($description, 0, 280);
    } else {
        $description = substr($description, 0, 280);
    }

    if (count($mediaItems) !== 2) {
        return ['success' => false, 'msg' => 'Please upload exactly 2 proof images.'];
    }
    foreach ($mediaItems as $item) {
        if (strtolower(trim((string) ($item['type'] ?? ''))) !== 'image' || trim((string) ($item['url'] ?? '')) === '') {
            return ['success' => false, 'msg' => 'Only image proofs are allowed.'];
        }
    }

    $db = getDB();
    $savedPaths = array_map(static fn(array $item): string => (string) ($item['url'] ?? ''), $mediaItems);

    try {
        $db->beginTransaction();

        $userStmt = $db->prepare("SELECT id, points FROM users WHERE id = ? LIMIT 1 FOR UPDATE");
        $userStmt->execute([$userId]);
        $user = $userStmt->fetch();
        if (!$user) {
            throw new RuntimeException('User not found. Please log in again.');
        }

        $txStmt = $db->prepare("
            SELECT id, user_id, method, points, pesos, status
            FROM redeem_transactions
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ");
        $txStmt->execute([$redeemTransactionId]);
        $tx = $txStmt->fetch();
        if (!$tx || (int) ($tx['user_id'] ?? 0) !== $userId) {
            throw new RuntimeException('Selected withdrawal was not found.');
        }

        $txStatus = strtolower(trim((string) ($tx['status'] ?? '')));
        if (!in_array($txStatus, ['success', 'approved'], true)) {
            throw new RuntimeException('Only successful withdrawals can be posted here.');
        }

        $existingStmt = $db->prepare("SELECT id FROM withdrawal_proofs WHERE redeem_transaction_id = ? LIMIT 1 FOR UPDATE");
        $existingStmt->execute([$redeemTransactionId]);
        if ($existingStmt->fetchColumn()) {
            throw new RuntimeException('You already posted proof for that successful withdrawal.');
        }

        insertWithdrawalProofRow($db, [
            'user_id' => $userId,
            'redeem_transaction_id' => $redeemTransactionId,
            'description' => $description,
            'media_items_json' => json_encode(array_values($mediaItems), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'amount_points' => (int) ($tx['points'] ?? 0),
            'amount_pesos' => (float) ($tx['pesos'] ?? 0),
            'wallet_method' => trim((string) ($tx['method'] ?? '')),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $rewardPoints = max(1, (int) floor(((int) ($tx['points'] ?? 0)) * 0.03));
        $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$rewardPoints, $userId]);
        insertPointsHistory($db, [
            'user_id' => $userId,
            'source' => 'Withdrawal Proof Bonus',
            'points' => $rewardPoints,
            'status' => 'success',
            'reason_detail' => 'Posted a withdrawal proof bonus worth 3% of a successful redeem.',
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Create a post for the withdrawal proof with 'cashout' status
        $proofMediaItem = null;
        if (!empty($mediaItems) && isset($mediaItems[0])) {
            $proofMediaItem = $mediaItems[0];
        }
        createPost(
            $userId,
            'Withdrawal Proof: ' . $description,
            $proofMediaItem,
            'limited',
            false,
            null,
            true,
            'cashout'
        );

        $db->commit();

        addNotification(
            $userId,
            'withdrawal_proof',
            'Withdrawal Proof Posted',
            'Your withdrawal proof was posted and ' . $rewardPoints . ' points were added to your balance.'
        );

        return [
            'success' => true,
            'msg' => 'Withdrawal proof posted successfully. You earned ' . $rewardPoints . ' points.',
            'new_points' => (int) ($user['points'] ?? 0) + $rewardPoints,
            'reward_points' => $rewardPoints,
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        foreach ($savedPaths as $path) {
            deleteUploadedFileIfExists($path);
        }
        return ['success' => false, 'msg' => $e->getMessage()];
    }
}

function deleteWithdrawalProof(int $proofId): array {
    $db = getDB();
    if ($proofId <= 0) {
        return ['success' => false, 'message' => 'Invalid withdrawal proof.'];
    }

    $stmt = $db->prepare("SELECT * FROM withdrawal_proofs WHERE id = ? LIMIT 1");
    $stmt->execute([$proofId]);
    $proof = $stmt->fetch();
    if (!$proof) {
        return ['success' => false, 'message' => 'Withdrawal proof not found.'];
    }

    deleteWithdrawalProofMediaFiles($proof);
    $deleteStmt = $db->prepare("DELETE FROM withdrawal_proofs WHERE id = ?");
    $deleteStmt->execute([$proofId]);

    return ['success' => true, 'message' => 'Withdrawal proof deleted.'];
}

/**
 * Update a post (admin only) – replace media item.
 */
function getUserGuideCardViewMap(array $user): array {
    $raw = $user['last_viewed_guide_cards'] ?? null;
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }

    $views = [];
    foreach ($decoded as $cardId => $timestamp) {
        $normalizedId = (int) $cardId;
        $normalizedTs = trim((string) $timestamp);
        if ($normalizedId > 0 && $normalizedTs !== '') {
            $views[$normalizedId] = $normalizedTs;
        }
    }

    return $views;
}

function getTaskSubmissionUpdateCount(int $userId, ?string $lastViewedAt = null): int {
    if ($userId <= 0) {
        return 0;
    }

    $db = getDB();
    $stmt = $db->prepare("
        SELECT COUNT(*)
        FROM task_submissions ts
        WHERE ts.user_id = ?
          AND NOT (
              ts.status = 'declined'
              AND (
                  COALESCE(ts.admin_note, '') LIKE 'Auto-declined: This IGN was already submitted before%'
                  OR COALESCE(ts.admin_note, '') LIKE 'Auto-declined: This ID was already approved before%'
              )
          )
          AND DATE(COALESCE(ts.updated_at, ts.created_at)) = CURDATE()
          AND COALESCE(ts.updated_at, ts.created_at) > COALESCE(?, '1970-01-01')
    ");
    $stmt->execute([$userId, $lastViewedAt]);
    return (int) $stmt->fetchColumn();
}

function getGuideCards(bool $onlyActive = true, ?int $viewerUserId = null): array {
    $db = getDB();
    $sql = "
        SELECT gc.*,
               (
                   SELECT COUNT(*)
                   FROM posts p
                   WHERE p.guide_card_id = gc.id
                     AND p.status = 'approved'
               ) AS posts_count
        FROM guide_cards gc
    ";
    if ($onlyActive) {
        $sql .= " WHERE gc.active = 1";
    }
    $sql .= " ORDER BY gc.sort_order ASC, gc.id ASC";
    $stmt = $db->query($sql);
    $cards = $stmt->fetchAll() ?: [];
    foreach ($cards as &$card) {
        $icon = trim((string) ($card['icon'] ?? ''));
        $card['icon'] = ($icon === '' || $icon === '0') ? 'Updates' : $icon;
        $card['unread_count'] = 0;
    }
    unset($card);

    if ($viewerUserId && $viewerUserId > 0 && $cards) {
        $viewer = getUserById($viewerUserId);
        $viewMap = $viewer ? getUserGuideCardViewMap($viewer) : [];
        $countStmt = $db->prepare("
            SELECT COUNT(*)
            FROM posts p
            INNER JOIN users u ON u.id = p.user_id
            WHERE p.guide_card_id = ?
              AND p.status = 'approved'
              AND ((COALESCE(u.is_admin, 0) = 1) OR LOWER(COALESCE(u.dashboard_role, 'user')) = 'manager')
              AND p.user_id <> ?
              AND p.created_at > COALESCE(?, '1970-01-01')
        ");

        foreach ($cards as &$card) {
            $cardId = (int) ($card['id'] ?? 0);
            $lastViewed = $viewMap[$cardId] ?? null;
            $countStmt->execute([$cardId, $viewerUserId, $lastViewed]);
            $card['unread_count'] = (int) $countStmt->fetchColumn();
        }
        unset($card);
    }

    return $cards;
}

function saveGuideCard(?int $cardId, string $title, string $subtitle = '', string $icon = '', string $accent = '', int $active = 1, int $sortOrder = 0, ?int $createdBy = null): array {
    $db = getDB();
    $title = trim($title);
    $subtitle = trim($subtitle);
    $icon = trim($icon);
    $accent = trim($accent);
    if ($icon === '' || $icon === '0') {
        $icon = 'Updates';
    }
    if ($title === '') {
        return ['success' => false, 'message' => 'Card title is required.'];
    }

    if ($cardId && $cardId > 0) {
        $stmt = $db->prepare("
            UPDATE guide_cards
            SET title = ?, subtitle = ?, icon = ?, accent = ?, active = ?, sort_order = ?, updated_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$title, $subtitle, $icon, $accent, $active ? 1 : 0, $sortOrder, $cardId]);
        return ['success' => true, 'message' => 'Guide card updated.'];
    }

    insertRowWithLegacyId($db, 'guide_cards', [
        'title' => $title,
        'subtitle' => $subtitle,
        'icon' => $icon,
        'accent' => $accent,
        'active' => $active ? 1 : 0,
        'sort_order' => $sortOrder,
        'created_by' => $createdBy,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    return ['success' => true, 'message' => 'Guide card created.'];
}

function deleteGuideCard(int $cardId): array {
    $db = getDB();
    if ($cardId <= 0) {
        return ['success' => false, 'message' => 'Invalid card.'];
    }

    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT id FROM guide_cards WHERE id = ? LIMIT 1");
        $stmt->execute([$cardId]);
        if (!$stmt->fetch()) {
            $db->rollBack();
            return ['success' => false, 'message' => 'Card not found.'];
        }

        $db->prepare("UPDATE posts SET guide_card_id = NULL, show_in_home = 1, updated_at = NOW() WHERE guide_card_id = ?")
            ->execute([$cardId]);
        $db->prepare("DELETE FROM guide_cards WHERE id = ?")->execute([$cardId]);

        $db->commit();
        return ['success' => true, 'message' => 'Guide card deleted.'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'message' => 'Failed to delete guide card.'];
    }
}

function normalizeLinktreeSlug(string $slug): string {
    $slug = trim(strtolower(preg_replace('/[^a-z0-9]+/', '-', (string) $slug) ?: ''));
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : '';
}

function linktreeSlugIsReserved(string $slug): bool {
    $slug = normalizeLinktreeSlug($slug);
    if ($slug === '') {
        return true;
    }
    $reserved = [
        'app', 'uploads', 'images', 'audio', 'favicon-io', 'paldearn',
        'dashboard', 'dashboard-php', 'agent', 'agent-php', 'api', 'api-php',
        'index', 'index-php', 'privacy', 'privacy-php', 'linktree',
        WAIZ_ADMIN_URL_KEY, WAIZ_AGENT_URL_KEY,
    ];
    return in_array($slug, $reserved, true);
}

function ensureLinktreeSchema(PDO $db): void {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS linktree_pages (
                id INT(11) NOT NULL AUTO_INCREMENT,
                slug VARCHAR(80) NOT NULL,
                title VARCHAR(160) NOT NULL,
                hero_text VARCHAR(180) NOT NULL,
                effect_text VARCHAR(180) NOT NULL,
                app_link VARCHAR(255) DEFAULT '',
                image_path VARCHAR(255) DEFAULT '',
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uniq_linktree_slug (slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        $db->exec("
            CREATE TABLE IF NOT EXISTS linktree_links (
                id INT(11) NOT NULL AUTO_INCREMENT,
                page_id INT(11) NOT NULL DEFAULT 1,
                label VARCHAR(120) NOT NULL DEFAULT '',
                url VARCHAR(255) NOT NULL DEFAULT '',
                sort_order INT(11) NOT NULL DEFAULT 0,
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME DEFAULT NULL,
                updated_at DATETIME DEFAULT NULL,
                PRIMARY KEY (id),
                KEY idx_linktree_links_page_sort (page_id, active, sort_order, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        ensureColumns($db, 'linktree_pages', [
            'slug' => "ALTER TABLE linktree_pages ADD COLUMN slug VARCHAR(80) NOT NULL AFTER id",
            'title' => "ALTER TABLE linktree_pages ADD COLUMN title VARCHAR(160) NOT NULL AFTER slug",
            'hero_text' => "ALTER TABLE linktree_pages ADD COLUMN hero_text VARCHAR(180) NOT NULL AFTER title",
            'effect_text' => "ALTER TABLE linktree_pages ADD COLUMN effect_text VARCHAR(180) NOT NULL AFTER hero_text",
            'app_link' => "ALTER TABLE linktree_pages ADD COLUMN app_link VARCHAR(255) DEFAULT '' AFTER effect_text",
            'image_path' => "ALTER TABLE linktree_pages ADD COLUMN image_path VARCHAR(255) DEFAULT '' AFTER app_link",
            'active' => "ALTER TABLE linktree_pages ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1 AFTER image_path",
            'updated_at' => "ALTER TABLE linktree_pages ADD COLUMN updated_at DATETIME DEFAULT NULL",
        ]);
        try { $db->exec("ALTER TABLE linktree_pages MODIFY id INT(11) NOT NULL AUTO_INCREMENT"); } catch (Throwable $e) {}
        ensureColumns($db, 'linktree_links', [
            'page_id' => "ALTER TABLE linktree_links ADD COLUMN page_id INT(11) NOT NULL DEFAULT 1 AFTER id",
            'label' => "ALTER TABLE linktree_links ADD COLUMN label VARCHAR(120) NOT NULL DEFAULT '' AFTER page_id",
            'url' => "ALTER TABLE linktree_links ADD COLUMN url VARCHAR(255) NOT NULL DEFAULT '' AFTER label",
            'sort_order' => "ALTER TABLE linktree_links ADD COLUMN sort_order INT(11) NOT NULL DEFAULT 0 AFTER url",
            'active' => "ALTER TABLE linktree_links ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1 AFTER sort_order",
            'created_at' => "ALTER TABLE linktree_links ADD COLUMN created_at DATETIME DEFAULT NULL",
            'updated_at' => "ALTER TABLE linktree_links ADD COLUMN updated_at DATETIME DEFAULT NULL",
        ]);
        ensureTableIndex($db, 'linktree_links', 'idx_linktree_links_page_sort', "ALTER TABLE linktree_links ADD KEY idx_linktree_links_page_sort (page_id, active, sort_order, id)");
    } catch (Throwable $e) {
        // Best effort only; callers will return a normal error if saving still fails.
    }
}

function buildLinktreePublicUrl(string $slug): string {
    $slug = normalizeLinktreeSlug($slug);
    if ($slug === '') {
        return getBaseUrl();
    }
    return rtrim(getBaseUrl(), '/') . '/' . rawurlencode($slug);
}

function buildLinktreeAssetUrl(string $path): string {
    $path = trim((string) $path);
    if ($path === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }

    $baseUrl = rtrim(getBaseUrl(), '/');
    if (strpos($path, '/') === 0) {
        return $baseUrl . $path;
    }
    return $baseUrl . '/' . ltrim($path, '/');
}

function getLinktreePageLinks(int $pageId = 1): array {
    $db = getDB();
    ensureLinktreeSchema($db);
    $pageId = max(1, (int) $pageId);
    try {
        $stmt = $db->prepare("SELECT id, page_id, label, url, sort_order, active FROM linktree_links WHERE page_id = ? ORDER BY active DESC, sort_order ASC, id ASC");
        $stmt->execute([$pageId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }

    $links = [];
    foreach ($rows as $row) {
        $label = trim((string) ($row['label'] ?? ''));
        $url = trim((string) ($row['url'] ?? ''));
        if ($label === '' && $url === '') {
            continue;
        }
        $links[] = [
            'id' => (int) ($row['id'] ?? 0),
            'page_id' => (int) ($row['page_id'] ?? $pageId),
            'label' => $label,
            'url' => $url,
            'sort_order' => (int) ($row['sort_order'] ?? 0),
            'active' => !empty($row['active']) ? 1 : 0,
        ];
    }

    return $links;
}

function saveLinktreePageLinks(int $pageId, array $entries): void {
    $db = getDB();
    ensureLinktreeSchema($db);
    $pageId = max(1, (int) $pageId);
    $db->beginTransaction();
    try {
        $db->prepare("DELETE FROM linktree_links WHERE page_id = ?")->execute([$pageId]);
        $sortOrder = 0;
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $label = trim((string) ($entry['label'] ?? ''));
            $url = trim((string) ($entry['url'] ?? ''));
            if ($label === '' && $url === '') {
                continue;
            }
            $active = !empty($entry['active']) && $entry['active'] !== '0' && $entry['active'] !== 'false' ? 1 : 0;
            $db->prepare("INSERT INTO linktree_links (page_id, label, url, sort_order, active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)")
                ->execute([$pageId, $label, $url, $sortOrder, $active, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
            $sortOrder++;
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
}

function getLinktreePageBySlug(string $slug): array {
    $db = getDB();
    ensureLinktreeSchema($db);
    $slug = normalizeLinktreeSlug($slug);
    if ($slug === '') {
        return [];
    }

    try {
        $stmt = $db->prepare("SELECT * FROM linktree_pages WHERE slug = ? AND active = 1 LIMIT 1");
        $stmt->execute([$slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : [];
    } catch (Throwable $e) {
        return [];
    }
}

function getLinktreeAdminConfig(?PDO $db = null): array {
    $db = $db ?: getDB();
    ensureLinktreeSchema($db);
    try {
        $stmt = $db->query("SELECT * FROM linktree_pages WHERE id = 1 LIMIT 1");
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
    } catch (Throwable $e) {
        $row = false;
    }

    if (!is_array($row) || empty($row)) {
        return ['slug' => '', 'title' => '', 'hero_text' => '', 'effect_text' => '', 'app_link' => '', 'image_path' => '', 'image_url' => '', 'active' => 1, 'public_url' => '', 'links' => []];
    }

    $imagePath = trim((string) ($row['image_path'] ?? ''));
    $row['image_url'] = $imagePath !== '' ? buildLinktreeAssetUrl($imagePath) : '';
    $row['public_url'] = buildLinktreePublicUrl((string) ($row['slug'] ?? ''));
    $row['links'] = getLinktreePageLinks(1);
    return $row;
}

function getLinktreeAdminApps(?PDO $db = null): array {
    $db = $db ?: getDB();
    ensureLinktreeSchema($db);
    try {
        $rows = $db->query("SELECT * FROM linktree_pages ORDER BY updated_at DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }

    foreach ($rows as &$row) {
        $imagePath = trim((string) ($row['image_path'] ?? ''));
        $row['image_url'] = $imagePath !== '' ? buildLinktreeAssetUrl($imagePath) : '';
        $row['public_url'] = buildLinktreePublicUrl((string) ($row['slug'] ?? ''));
        $row['active'] = (int) ($row['active'] ?? 0);
    }
    unset($row);
    return $rows;
}

function getLinktreeAppById(PDO $db, int $appId): array {
    if ($appId <= 0) return [];
    ensureLinktreeSchema($db);
    try {
        $stmt = $db->prepare("SELECT * FROM linktree_pages WHERE id = ? LIMIT 1");
        $stmt->execute([$appId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) return [];
        $imagePath = trim((string) ($row['image_path'] ?? ''));
        $row['image_url'] = $imagePath !== '' ? buildLinktreeAssetUrl($imagePath) : '';
        $row['public_url'] = buildLinktreePublicUrl((string) ($row['slug'] ?? ''));
        $row['active'] = (int) ($row['active'] ?? 0);
        return $row;
    } catch (Throwable $e) {
        return [];
    }
}

function saveLinktreeConfigFromRequest(array $payload, ?array $logoFile = null): array {
    $db = getDB();
    ensureLinktreeSchema($db);
    $appId = max(0, (int) ($payload['app_id'] ?? 0));
    $existing = $appId > 0 ? getLinktreeAppById($db, $appId) : [];
    $slug = normalizeLinktreeSlug((string) ($payload['slug'] ?? ''));
    if ($slug === '') {
        return ['success' => false, 'message' => 'A public slug is required.'];
    }
    if (linktreeSlugIsReserved($slug)) {
        return ['success' => false, 'message' => 'That slug is reserved. Please use another public slug.'];
    }

    $title = trim((string) ($payload['title'] ?? ''));
    $heroText = trim((string) ($payload['hero_text'] ?? ''));
    $effectText = trim((string) ($payload['effect_text'] ?? ''));
    $appLink = trim((string) ($payload['app_link'] ?? ''));
    if ($title === '' || $heroText === '' || $effectText === '') {
        return ['success' => false, 'message' => 'Title, hero text, and effect text are required.'];
    }
    if ($appLink !== '' && !filter_var($appLink, FILTER_VALIDATE_URL)) {
        return ['success' => false, 'message' => 'Enter a valid download link, starting with http:// or https://.'];
    }
    if ($appLink !== '' && !preg_match('#^https?://#i', $appLink)) {
        return ['success' => false, 'message' => 'Download links must start with http:// or https://.'];
    }

    $imagePath = trim((string) ($existing['image_path'] ?? ''));
    $removeImage = !empty($payload['remove_image']) && $payload['remove_image'] !== '0' && $payload['remove_image'] !== 'false';
    if ($removeImage) {
        deleteUploadedFileIfExists($imagePath);
        $imagePath = '';
    }

    if (is_array($logoFile) && !empty($logoFile['name'])) {
        if (!empty($imagePath) && $imagePath !== '') {
            deleteUploadedFileIfExists($imagePath);
        }
        $upload = saveUploadedImage($logoFile, 'uploads/linktree/', 'linktree_logo', 2 * 1024 * 1024);
        if (!$upload['ok']) {
            return ['success' => false, 'message' => $upload['msg']];
        }
        $imagePath = (string) $upload['path'];
    }

    $active = !empty($payload['active']) && $payload['active'] !== '0' && $payload['active'] !== 'false' ? 1 : 0;
    $now = date('Y-m-d H:i:s');

    $linksPayload = $payload['links_json'] ?? ($payload['links'] ?? []);
    if (is_string($linksPayload)) {
        $decodedLinks = json_decode($linksPayload, true);
        $linksPayload = is_array($decodedLinks) ? $decodedLinks : [];
    }
    if (!is_array($linksPayload)) {
        $linksPayload = [];
    }

    try {
        if ($appId > 0) {
            $check = $db->prepare("SELECT id FROM linktree_pages WHERE slug = ? AND id <> ? LIMIT 1");
            $check->execute([$slug, $appId]);
            if ($check->fetchColumn()) {
                return ['success' => false, 'message' => 'That public slug is already used by another app.'];
            }
            $sql = "UPDATE linktree_pages SET
                slug = VALUES(slug),
                title = VALUES(title),
                hero_text = VALUES(hero_text),
                effect_text = VALUES(effect_text),
                app_link = VALUES(app_link),
                image_path = VALUES(image_path),
                active = VALUES(active),
                updated_at = VALUES(updated_at)
                WHERE id = ?";
            $sql = "UPDATE linktree_pages
                SET slug = ?, title = ?, hero_text = ?, effect_text = ?, app_link = ?, image_path = ?, active = ?, updated_at = ?
                WHERE id = ?";
            $db->prepare($sql)->execute([$slug, $title, $heroText, $effectText, $appLink, $imagePath, $active, $now, $appId]);
            $pageId = $appId;
        } else {
            $check = $db->prepare("SELECT id FROM linktree_pages WHERE slug = ? LIMIT 1");
            $check->execute([$slug]);
            if ($check->fetchColumn()) {
                return ['success' => false, 'message' => 'That public slug is already used by another app.'];
            }
            $sql = "INSERT INTO linktree_pages (slug, title, hero_text, effect_text, app_link, image_path, active, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $db->prepare($sql)->execute([$slug, $title, $heroText, $effectText, $appLink, $imagePath, $active, $now, $now]);
            $pageId = (int) $db->lastInsertId();
        }
        saveLinktreePageLinks($pageId, $linksPayload);
    } catch (Throwable $e) {
        return ['success' => false, 'message' => 'Could not save the Linktree page: ' . $e->getMessage()];
    }

    return ['success' => true, 'message' => 'Linktre app saved.', 'app' => getLinktreeAppById($db, (int) $pageId), 'apps' => getLinktreeAdminApps($db)];
}

function deleteLinktreeApp(int $appId): array {
    if ($appId <= 0) return ['success' => false, 'message' => 'Invalid app ID.'];
    $db = getDB();
    ensureLinktreeSchema($db);
    $app = getLinktreeAppById($db, $appId);
    if (!$app) return ['success' => false, 'message' => 'App not found.'];
    try {
        $db->beginTransaction();
        $db->prepare("DELETE FROM linktree_links WHERE page_id = ?")->execute([$appId]);
        $db->prepare("DELETE FROM linktree_pages WHERE id = ? LIMIT 1")->execute([$appId]);
        $db->commit();
        deleteUploadedFileIfExists((string) ($app['image_path'] ?? ''));
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        return ['success' => false, 'message' => 'Could not delete app: ' . $e->getMessage()];
    }
    return ['success' => true, 'message' => 'Linktre app deleted.', 'apps' => getLinktreeAdminApps($db)];
}

/**
 * Admin approve a user post
 */
/**
 * Admin decline a post
 */
/**
 * Admin delete a post
 */
function deleteUploadedFileIfExists(?string $path): void {
    if (!$path || $path === 'default') return;
    $normalized = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $path);
    $resolved = $normalized;
    // Root-absolute public URLs such as /uploads/proofs/x.webp are paths under
    // this application root, not filesystem-root paths (especially on Windows).
    if (preg_match('~^[\\\\/]uploads[\\\\/]~i', $normalized)) {
        $resolved = __DIR__ . DIRECTORY_SEPARATOR . ltrim($normalized, DIRECTORY_SEPARATOR);
    } elseif (!preg_match('/^[A-Za-z]:\\\\|^\//', $normalized)) {
        $resolved = __DIR__ . DIRECTORY_SEPARATOR . ltrim($normalized, DIRECTORY_SEPARATOR);
    }
    if (is_file($resolved)) {
        @unlink($resolved);
    }
}

function purgeTaskProofMediaLibrary(): array {
    $db = getDB();
    $proofDir = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'proofs';
    $proofDirPrefix = strtolower(rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $proofDir), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);

    ensureCustomBonusTables($db);
    $stmt = $db->query("
        SELECT id, proof_image
        FROM task_submissions
        WHERE proof_image IS NOT NULL
          AND TRIM(proof_image) != ''
        ORDER BY id ASC
    ");
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $submissionIds = [];
    $dbProofPaths = [];
    foreach ($rows as $row) {
        $submissionId = (int) ($row['id'] ?? 0);
        $proofPath = trim((string) ($row['proof_image'] ?? ''));
        if ($submissionId > 0) {
            $submissionIds[] = $submissionId;
        }
        if ($proofPath !== '') {
            $dbProofPaths[] = $proofPath;
        }
    }

    $clearedSubmissions = 0;
    if (!empty($submissionIds)) {
        $placeholders = implode(',', array_fill(0, count($submissionIds), '?'));
        $updateStmt = $db->prepare("UPDATE task_submissions SET proof_image = '' WHERE id IN ($placeholders)");
        $updateStmt->execute($submissionIds);
        $clearedSubmissions = count($submissionIds);
    }

    $bonusRows = $db->query("SELECT id, media FROM waiz_custom_bonus_proofs WHERE TRIM(media) != '' ORDER BY id ASC")
                    ->fetchAll(PDO::FETCH_ASSOC);
    $bonusProofIds = [];
    foreach ($bonusRows as $row) {
        $bonusProofIds[] = (int) $row['id'];
        $dbProofPaths[] = (string) $row['media'];
    }
    $clearedBonusProofs = 0;
    if ($bonusProofIds) {
        $placeholders = implode(',', array_fill(0, count($bonusProofIds), '?'));
        $st = $db->prepare("UPDATE waiz_custom_bonus_proofs SET media = '' WHERE id IN ($placeholders)");
        $st->execute($bonusProofIds);
        $clearedBonusProofs = count($bonusProofIds);
    }

    $deletedFiles = 0;
    $deletedPathMap = [];
    foreach ($dbProofPaths as $proofPath) {
        $normalized = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $proofPath);
        $resolved = $normalized;
        if (!preg_match('/^[A-Za-z]:\\\\|^\//', $normalized)) {
            $resolved = __DIR__ . DIRECTORY_SEPARATOR . ltrim($normalized, DIRECTORY_SEPARATOR);
        }
        $normalizedResolved = strtolower(rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $resolved), DIRECTORY_SEPARATOR));
        if (strpos($normalizedResolved . DIRECTORY_SEPARATOR, $proofDirPrefix) !== 0) {
            continue;
        }
        if (!isset($deletedPathMap[$normalizedResolved]) && is_file($resolved)) {
            @unlink($resolved);
            if (!is_file($resolved)) {
                $deletedFiles++;
                $deletedPathMap[$normalizedResolved] = true;
            }
        }
    }

    $deletedOrphans = 0;
    if (is_dir($proofDir)) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($proofDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isFile()) {
                $pathName = $item->getPathname();
                $normalizedPath = strtolower(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $pathName));
                if (isset($deletedPathMap[$normalizedPath])) {
                    continue;
                }
                @unlink($pathName);
                if (!is_file($pathName)) {
                    $deletedOrphans++;
                }
                continue;
            }
            @rmdir($item->getPathname());
        }
    }

    return [
        'success' => true,
        'cleared_submissions' => $clearedSubmissions,
        'cleared_bonus_proofs' => $clearedBonusProofs,
        'deleted_files' => $deletedFiles,
        'deleted_orphaned_files' => $deletedOrphans,
        'message' => 'Task proof media cleanup completed.'
    ];
}

function deleteBonusProofPermanently(int $proofId, array $allowedStatuses = ['pending', 'declined']): array {
    if ($proofId <= 0) return ['success' => false, 'message' => 'Invalid bonus proof.'];
    $db = getDB();
    ensureCustomBonusTables($db);
    $st = $db->prepare("SELECT id, media, status FROM waiz_custom_bonus_proofs WHERE id = ? LIMIT 1");
    $st->execute([$proofId]);
    $proof = $st->fetch(PDO::FETCH_ASSOC);
    if (!$proof) return ['success' => false, 'message' => 'Bonus proof not found.'];
    if (!in_array(strtolower((string) $proof['status']), $allowedStatuses, true)) {
        return ['success' => false, 'message' => 'Only pending or declined bonus proofs can be deleted.'];
    }
    $db->prepare("DELETE FROM waiz_custom_bonus_proofs WHERE id = ? LIMIT 1")->execute([$proofId]);
    deleteUploadedFileIfExists((string) ($proof['media'] ?? ''));
    return ['success' => true];
}

function deleteAllReviewRequestsByStatuses(array $statuses): array {
    $allowed = ['pending', 'declined'];
    $statuses = array_values(array_intersect($allowed, array_unique(array_map(
        static fn($v) => strtolower(trim((string) $v)), $statuses
    ))));
    if (!$statuses) return ['success' => false, 'message' => 'No valid statuses were provided.'];

    $taskResult = deleteTaskSubmissionsByStatuses($statuses);
    $db = getDB();
    ensureCustomBonusTables($db);
    $ph = implode(',', array_fill(0, count($statuses), '?'));
    $st = $db->prepare("SELECT id FROM waiz_custom_bonus_proofs WHERE status IN ($ph) ORDER BY id ASC");
    $st->execute($statuses);
    $bonusIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    $bonusDeleted = 0;
    $bonusFailed = 0;
    foreach ($bonusIds as $proofId) {
        $result = deleteBonusProofPermanently($proofId, $statuses);
        !empty($result['success']) ? $bonusDeleted++ : $bonusFailed++;
    }
    $taskDeleted = (int) ($taskResult['deleted'] ?? 0);
    $failed = (int) ($taskResult['failed'] ?? 0) + $bonusFailed;
    return [
        'success' => true,
        'deleted' => $taskDeleted + $bonusDeleted,
        'deleted_tasks' => $taskDeleted,
        'deleted_bonus_proofs' => $bonusDeleted,
        'failed' => $failed,
        'message' => 'Deleted ' . ($taskDeleted + $bonusDeleted) . ' review request(s).',
    ];
}

function approveAllPendingReviewRequests(): array {
    $db = getDB();
    ensureCustomBonusTables($db);
    $taskIds = array_map('intval', $db->query(
        "SELECT id FROM task_submissions WHERE status = 'pending' ORDER BY id ASC"
    )->fetchAll(PDO::FETCH_COLUMN));
    $bonusIds = array_map('intval', $db->query(
        "SELECT id FROM waiz_custom_bonus_proofs WHERE status = 'pending' ORDER BY id ASC"
    )->fetchAll(PDO::FETCH_COLUMN));
    $approvedTasks = $approvedBonuses = $failed = 0;
    $errors = [];
    foreach ($taskIds as $id) {
        $result = approveTaskSubmission($id);
        if (!empty($result['success'])) $approvedTasks++;
        else { $failed++; if (count($errors) < 5) $errors[] = "Task #{$id}: " . ($result['message'] ?? 'failed'); }
    }
    foreach ($bonusIds as $id) {
        $result = adminReviewBonusProof($id, 'approve');
        if (!empty($result['success'])) $approvedBonuses++;
        else { $failed++; if (count($errors) < 5) $errors[] = "Bonus proof #{$id}: " . ($result['message'] ?? 'failed'); }
    }
    return [
        'success' => true,
        'approved' => $approvedTasks + $approvedBonuses,
        'approved_tasks' => $approvedTasks,
        'approved_bonus_proofs' => $approvedBonuses,
        'failed' => $failed,
        'errors' => $errors,
        'message' => 'Approved ' . ($approvedTasks + $approvedBonuses) . ' pending review request(s).',
    ];
}

function collectUserDeletionFilePaths(PDO $db, int $userId, ?array $user = null): array {
    $paths = [];

    if (!empty($user['avatar']) && $user['avatar'] !== 'default') {
        $paths[] = (string) $user['avatar'];
    }

    if (tableExists($db, 'task_submissions')) {
        $stmt = $db->prepare("SELECT proof_image FROM task_submissions WHERE user_id = ? AND proof_image IS NOT NULL AND proof_image != ''");
        $stmt->execute([$userId]);
        $paths = array_merge($paths, array_column($stmt->fetchAll(), 'proof_image'));
    }

    if (tableExists($db, 'level_max_requests')) {
        $stmt = $db->prepare("SELECT proof_image FROM level_max_requests WHERE user_id = ? AND proof_image IS NOT NULL AND proof_image != ''");
        $stmt->execute([$userId]);
        $paths = array_merge($paths, array_column($stmt->fetchAll(), 'proof_image'));
    }

    if (tableExists($db, 'posts')) {
        $stmt = $db->prepare("SELECT media_type, media_url, media_items_json FROM posts WHERE user_id = ?");
        $stmt->execute([$userId]);
        foreach ($stmt->fetchAll() as $postRow) {
            $paths = array_merge($paths, getPostImagePaths($postRow));
        }
    }

    $paths = array_values(array_unique(array_filter(array_map('strval', $paths))));
    return $paths;
}

function permanentlyDeleteUser(int $userId): array {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user) {
        return ['success' => false, 'message' => 'User not found.'];
    }
    if ((int) ($user['is_admin'] ?? 0) === 1) {
        return ['success' => false, 'message' => 'Admin users cannot be deleted.'];
    }

    $filePaths = collectUserDeletionFilePaths($db, $userId, $user);

    $db->beginTransaction();
    try {
        if (tableExists($db, 'comments') && tableExists($db, 'posts')) {
            $db->prepare("DELETE FROM comments WHERE post_id IN (SELECT id FROM posts WHERE user_id = ?)")->execute([$userId]);
        }

        if (tableExists($db, 'reactions') && tableExists($db, 'posts')) {
            $db->prepare("DELETE FROM reactions WHERE post_id IN (SELECT id FROM posts WHERE user_id = ?)")->execute([$userId]);
        }

        if (tableExists($db, 'shares') && tableExists($db, 'posts')) {
            $db->prepare("DELETE FROM shares WHERE post_id IN (SELECT id FROM posts WHERE user_id = ?)")->execute([$userId]);
        }

        $userScopedDeletes = [
            ['comments', 'user_id = ?'],
            ['reactions', 'user_id = ?'],
            ['shares', 'user_id = ?'],
            ['posts', 'user_id = ?'],
            ['level_max_requests', 'user_id = ?'],
            ['points_history', 'user_id = ?'],
            ['notifications', 'user_id = ?'],
            ['task_submissions', 'user_id = ?'],
            ['redeem_transactions', 'user_id = ?'],
            ['ranking_participants', 'user_id = ?'],
            ['ranking_history', 'user_id = ?'],
            ['ranking_15day_results', 'user_id = ?'],
            ['referrals', 'referrer_id = ? OR referred_id = ?'],
        ];

        foreach ($userScopedDeletes as [$table, $where]) {
            if (!tableExists($db, $table)) {
                continue;
            }
            $params = str_contains($where, ' OR ') ? [$userId, $userId] : [$userId];
            $db->prepare("DELETE FROM {$table} WHERE {$where}")->execute($params);
        }

        $db->prepare("UPDATE users SET referred_by = NULL WHERE referred_by = ?")->execute([$userId]);

        $deleteUserStmt = $db->prepare("DELETE FROM users WHERE id = ?");
        $deleteUserStmt->execute([$userId]);
        if ($deleteUserStmt->rowCount() < 1) {
            throw new Exception('User deletion did not affect any rows.');
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'message' => 'Failed to permanently delete user.'];
    }

    foreach ($filePaths as $path) {
        deleteUploadedFileIfExists($path);
    }

    return ['success' => true, 'deleted_files' => count($filePaths)];
}

function deleteTaskSubmissionPermanently(int $submissionId, string $rowKey = '', array $rowRef = []): array {
    $db = getDB();
    $submission = findTaskSubmissionForAdminAction($submissionId, $rowKey, $rowRef);
    if (!$submission) {
        return ['success' => false, 'message' => 'Task submission not found.'];
    }

    $db->beginTransaction();
    try {
        try {
            $historyId = findTaskSubmissionPointsHistoryId($db, $submission, ['pending', 'declined', 'success']);
            if ($historyId > 0) {
                $historyStmt = $db->prepare("DELETE FROM points_history WHERE id = ?");
                $historyStmt->execute([$historyId]);
            }
        } catch (Exception $e) {
            // Best effort only.
        }

        $submissionWhereParams = [];
        $submissionWhere = getTaskSubmissionAdminWhereClause($submission, $submissionWhereParams);
        $deleteStmt = $db->prepare("DELETE FROM task_submissions WHERE {$submissionWhere} LIMIT 1");
        $deleteStmt->execute($submissionWhereParams);
        $db->commit();
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'message' => 'Failed to delete task submission.'];
    }

    deleteUploadedFileIfExists($submission['proof_image'] ?? null);
    return ['success' => true];
}

function deleteTaskSubmissionsByStatuses(array $statuses): array {
    $db = getDB();
    $allowed = ['pending', 'declined'];
    $statuses = array_values(array_unique(array_map(
        static fn($status): string => strtolower(trim((string) $status)),
        $statuses
    )));
    $statuses = array_values(array_filter($statuses, static fn(string $status): bool => in_array($status, $allowed, true)));

    if (empty($statuses)) {
        return ['success' => false, 'message' => 'No valid task statuses were provided.'];
    }

    $placeholders = implode(',', array_fill(0, count($statuses), '?'));
    $stmt = $db->prepare("SELECT id FROM task_submissions WHERE status IN ($placeholders) ORDER BY id ASC");
    $stmt->execute($statuses);
    $submissionIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    $deleted = 0;
    $failed = 0;
    foreach ($submissionIds as $submissionId) {
        $result = deleteTaskSubmissionPermanently($submissionId);
        if (!empty($result['success'])) {
            $deleted++;
        } else {
            $failed++;
        }
    }

    return [
        'success' => true,
        'deleted' => $deleted,
        'failed' => $failed,
        'message' => 'Deleted ' . $deleted . ' task request(s).'
    ];
}

function permanentlyDeleteInactiveUser(int $userId): array {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT u.*,
               (
                   SELECT COUNT(*)
                   FROM task_submissions ts
                   WHERE ts.user_id = u.id
                     AND ts.status IN ('success', 'approved')
               ) AS completed_tasks
        FROM users u
        WHERE u.id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user) {
        return ['success' => false, 'message' => 'User not found.'];
    }
    if ((int) ($user['is_admin'] ?? 0) === 1) {
        return ['success' => false, 'message' => 'Admin users cannot be deleted.'];
    }

    $inactiveSince = $user['last_seen'] ?? null;
    if (empty($inactiveSince)) {
        $inactiveSince = $user['created_at'] ?? null;
    }
    $isOfflineLongEnough = !empty($inactiveSince) && strtotime((string) $inactiveSince) <= strtotime('-3 days');
    $hasNoTokens = (int) ($user['tokens'] ?? 0) === 0
        && (int) ($user['token_3d'] ?? 0) === 0
        && (int) ($user['token_15d'] ?? 0) === 0;
    $hasNoCompletedTasks = (int) ($user['completed_tasks'] ?? 0) === 0;

    if (!$isOfflineLongEnough || !$hasNoTokens || !$hasNoCompletedTasks) {
        return ['success' => false, 'message' => 'User is not eligible for permanent deletion.'];
    }
    return permanentlyDeleteUser($userId);
}

/**
 * Share a post (record share, or just return link)
 */

// A qualified (active) invite is a directly referred user who reached Level 2+.
function getQualifiedInviteExchangeCount(int $referrerId, int $minLevel = 2): int {
    $db = getDB();
    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE referred_by = ? AND level >= ?");
    $stmt->execute([$referrerId, max(2, $minLevel)]);
    return (int) $stmt->fetchColumn();
}

function getInviteTokenThresholds(): array {
    return [3, 5, 10, 20, 40, 60, 80, 100, 150, 200, 250, 300, 350, 400, 450, 500];
}

function getInviteTokenEligibleCount(int $qualifiedInvites): int {
    $qualifiedInvites = max(0, $qualifiedInvites);
    $eligible = 0;
    foreach (getInviteTokenThresholds() as $threshold) {
        if ($qualifiedInvites < $threshold) {
            break;
        }
        $eligible++;
    }
    return $eligible;
}

function syncInviteTokenRewards(int $referrerId, ?int $qualifiedInvites = null): array {
    if ($referrerId <= 0) {
        return [
            'awarded_tokens' => 0,
            'qualified_invites' => 0,
            'tokens_earned_from_invites' => 0,
            'next_threshold' => getInviteTokenThresholds()[0],
        ];
    }

    $db = getDB();
    $qualifiedInvites = $qualifiedInvites ?? getQualifiedInviteExchangeCount($referrerId, 1);
    $qualifiedInvites = max(0, (int) $qualifiedInvites);
    $thresholds = getInviteTokenThresholds();
    $awardedTokens = 0;
    $newEarnedTotal = 0;
    $reachedThresholds = [];

    $db->beginTransaction();
    try {
        $lockStmt = $db->prepare("
            SELECT tokens, token_3d, token_15d, tokens_earned_from_invites
            FROM users
            WHERE id = ?
            FOR UPDATE
        ");
        $lockStmt->execute([$referrerId]);
        $user = $lockStmt->fetch();
        if (!$user) {
            throw new RuntimeException('Referrer not found.');
        }

        $alreadyEarned = max(0, (int) ($user['tokens_earned_from_invites'] ?? 0));
        $eligibleTokens = getInviteTokenEligibleCount($qualifiedInvites);
        $awardedTokens = max(0, $eligibleTokens - $alreadyEarned);
        $newEarnedTotal = $alreadyEarned + $awardedTokens;

        if ($awardedTokens > 0) {
            $reachedThresholds = array_slice($thresholds, $alreadyEarned, $awardedTokens);
            $db->prepare("
                UPDATE users
                SET tokens = tokens + ?,
                    token_3d = token_3d + ?,
                    token_15d = token_15d + ?,
                    tokens_earned_from_invites = ?
                WHERE id = ?
            ")->execute([$awardedTokens, $awardedTokens, $awardedTokens, $newEarnedTotal, $referrerId]);

            $thresholdLabel = implode(', ', $reachedThresholds);
            $reasonDetail = $awardedTokens === 1
                ? "Earned 1 invite token automatically after reaching the {$thresholdLabel}-invite tier."
                : "Earned {$awardedTokens} invite tokens automatically after reaching invite tiers: {$thresholdLabel}.";

            insertPointsHistory($db, [
                'user_id' => $referrerId,
                'source' => 'Invite Token Earned',
                'points' => 0,
                'status' => 'success',
                'reason_detail' => $reasonDetail,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        $db->commit();
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('Failed to sync invite token rewards: ' . $e->getMessage());
        return [
            'awarded_tokens' => 0,
            'qualified_invites' => $qualifiedInvites,
            'tokens_earned_from_invites' => 0,
            'next_threshold' => $thresholds[0] ?? null,
        ];
    }

    if ($awardedTokens > 0) {
        recordActiveRoomTokenEarning($referrerId, $awardedTokens);

        $thresholdLabel = implode(', ', $reachedThresholds);
        $tokenLabel = $awardedTokens . ' token' . ($awardedTokens === 1 ? '' : 's');
        $message = $awardedTokens === 1
            ? "You earned {$tokenLabel} automatically after reaching the {$thresholdLabel}-invite tier."
            : "You earned {$tokenLabel} automatically after reaching invite tiers {$thresholdLabel}.";
        addNotification($referrerId, 'tokens', 'Invite Token Earned', $message);
    }

    return [
        'awarded_tokens' => $awardedTokens,
        'qualified_invites' => $qualifiedInvites,
        'tokens_earned_from_invites' => $newEarnedTotal,
        'next_threshold' => $thresholds[$newEarnedTotal] ?? null,
    ];
}


/**
 * Grant referrer a one‑time 50‑point bonus when the referred user reaches 500 tasks_earned_points.
 */

/**
 * Update last viewed timestamp for a user
 */
function updateLastViewed(int $userId, string $type, array $options = []): bool {
    $db = getDB();
    $column = '';
    $timestampSql = 'NOW()';
    $guideCardId = (int) ($options['card_id'] ?? 0);

    switch ($type) {
        case 'history':
            $column = 'last_viewed_points_history';
            break;
        case 'redeem':
            $column = 'last_viewed_redeem_tx';
            break;
        case 'myposts':
            $column = 'last_viewed_my_posts';
            break;
        case 'task_updates':
            $column = 'last_viewed_task_updates';
            break;
        case 'guide_card':
            $column = 'last_viewed_guide_cards';
            if ($guideCardId <= 0) {
                return false;
            }
            break;
        default:
            return false;
    }

    if ($column === '') return false;

    try {
        $db->beginTransaction();

        // Get the latest timestamp for the respective type
        if ($type === 'history') {
            $tsStmt = $db->prepare("SELECT COALESCE(MAX(created_at), NOW()) FROM points_history WHERE user_id = ?");
            $tsStmt->execute([$userId]);
            $latestTs = $tsStmt->fetchColumn();
            
            $stmt = $db->prepare("UPDATE users SET $column = ? WHERE id = ?");
            $updated = $stmt->execute([$latestTs, $userId]);
            
            $markRead = $db->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
            $markRead->execute([$userId]);
        } elseif ($type === 'redeem') {
            $tsStmt = $db->prepare("SELECT COALESCE(MAX(COALESCE(updated_at, created_at)), NOW()) FROM redeem_transactions WHERE user_id = ?");
            $tsStmt->execute([$userId]);
            $latestTs = $tsStmt->fetchColumn();
            
            $stmt = $db->prepare("UPDATE users SET $column = ? WHERE id = ?");
            $updated = $stmt->execute([$latestTs, $userId]);
        } elseif ($type === 'myposts') {
            $tsStmt = $db->prepare("SELECT COALESCE(MAX(created_at), NOW()) FROM posts WHERE user_id = ?");
            $tsStmt->execute([$userId]);
            $latestTs = $tsStmt->fetchColumn();
            
            $stmt = $db->prepare("UPDATE users SET $column = ? WHERE id = ?");
            $updated = $stmt->execute([$latestTs, $userId]);
        } elseif ($type === 'task_updates') {
            $tsStmt = $db->prepare("
                SELECT COALESCE(MAX(COALESCE(ts.updated_at, ts.created_at)), NOW())
                FROM task_submissions ts
                WHERE ts.user_id = ?
                  AND NOT (
                      ts.status = 'declined'
                      AND (
                          COALESCE(ts.admin_note, '') LIKE 'Auto-declined: This IGN was already submitted before%'
                          OR COALESCE(ts.admin_note, '') LIKE 'Auto-declined: This ID was already approved before%'
                      )
                  )
                  AND DATE(COALESCE(ts.updated_at, ts.created_at)) = CURDATE()
            ");
            $tsStmt->execute([$userId]);
            $latestTs = $tsStmt->fetchColumn();

            $stmt = $db->prepare("UPDATE users SET $column = ? WHERE id = ?");
            $updated = $stmt->execute([$latestTs, $userId]);
        } elseif ($type === 'guide_card') {
            $userStmt = $db->prepare("SELECT last_viewed_guide_cards FROM users WHERE id = ? LIMIT 1 FOR UPDATE");
            $userStmt->execute([$userId]);
            $userRow = $userStmt->fetch() ?: [];
            $views = getUserGuideCardViewMap($userRow);

            $tsStmt = $db->prepare("
                SELECT COALESCE(MAX(p.created_at), NOW())
                FROM posts p
                INNER JOIN users u ON u.id = p.user_id
                WHERE p.guide_card_id = ?
                  AND p.status = 'approved'
                  AND ((COALESCE(u.is_admin, 0) = 1) OR LOWER(COALESCE(u.dashboard_role, 'user')) = 'manager')
            ");
            $tsStmt->execute([$guideCardId]);
            $latestTs = (string) $tsStmt->fetchColumn();

            $views[$guideCardId] = $latestTs;
            $encodedViews = json_encode($views, JSON_UNESCAPED_SLASHES);
            if ($encodedViews === false) {
                $db->rollBack();
                return false;
            }

            $stmt = $db->prepare("UPDATE users SET $column = ? WHERE id = ?");
            $updated = $stmt->execute([$encodedViews, $userId]);
        } else {
            $updated = false;
        }

        if (!$updated) {
            $db->rollBack();
            return false;
        }

        $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}

// ========== RANKING FUNCTIONS (Completely Revamped) ==========

/**
 * Get or create the currently active 3-day cycle
 */
function get3DayCycle(): array {
    if (!WAIZ_RANKING_CYCLES_ENABLED) {
        return [
            'id' => 0,
            'start_date' => null,
            'start_time' => null,
            'end_date' => null,
            'end_time' => null,
            'status' => 'disabled',
            'is_active' => 0,
            'time_remaining' => 0,
            'time_remaining_formatted' => 'Disabled',
            'is_expired' => false,
        ];
    }
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM ranking_3day_cycles WHERE status = 'active' ORDER BY id DESC LIMIT 1");
    $stmt->execute();
    $cycle = $stmt->fetch();

    if (!$cycle) {
        try {
            $db->exec("INSERT INTO ranking_3day_cycles (start_date, end_date, status) VALUES (NOW(), DATE_ADD(NOW(), INTERVAL 3 DAY), 'active')");
            $newId = (int) $db->lastInsertId();
            $stmt = $db->prepare("SELECT * FROM ranking_3day_cycles WHERE id = ?");
            $stmt->execute([$newId]);
            $cycle = $stmt->fetch();
        } catch (Exception $e) {
            error_log("get3DayCycle insert error: " . $e->getMessage());
        }
    }

    if (!$cycle) {
        $now = time();
        $end = $now + (3 * 24 * 60 * 60);
        return [
            'id' => 0,
            'start_date' => date('Y-m-d H:i:s', $now),
            'start_time' => date('Y-m-d H:i:s', $now),
            'end_date' => date('Y-m-d H:i:s', $end),
            'end_time' => date('Y-m-d H:i:s', $end),
            'status' => 'active',
            'is_active' => 1,
            'time_remaining' => $end - $now,
            'time_remaining_formatted' => formatTimeRemaining($end - $now),
            'is_expired' => false,
        ];
    }

    $endTime = strtotime($cycle['end_date']);
    $timeRemaining = max(0, $endTime - time());

    return [
        'id' => (int) $cycle['id'],
        'start_date' => $cycle['start_date'],
        'start_time' => $cycle['start_date'],
        'end_date' => $cycle['end_date'],
        'end_time' => $cycle['end_date'],
        'status' => $cycle['status'],
        'is_active' => $cycle['status'] === 'active' ? 1 : 0,
        'time_remaining' => $timeRemaining,
        'time_remaining_formatted' => formatTimeRemaining($timeRemaining),
        'is_expired' => $timeRemaining <= 0,
    ];
}

function getRaw15DayCycleByStatus(PDO $db, string $status): ?array {
    if (!WAIZ_RANKING_CYCLES_ENABLED) {
        return null;
    }
    ensure15DayCycleRuntimeSchema($db);
    $hasSeasonNumber = tableHasColumn($db, 'ranking_15day_cycles', 'season_number');
    $stmt = $db->prepare("
        SELECT *
        FROM ranking_15day_cycles
        WHERE status = ?
        ORDER BY " . ($hasSeasonNumber ? "season_number DESC, " : "") . "id DESC
        LIMIT 1
    ");
    $stmt->execute([$status]);
    $cycle = $stmt->fetch();
    return $cycle ?: null;
}

function hydrate15DayCycle(array $cycle): array {
    $nowTs = time();
    $endTs = !empty($cycle['end_date']) ? strtotime((string) $cycle['end_date']) : ($nowTs + (15 * 86400));
    if ($endTs === false) {
        $endTs = $nowTs + (15 * 86400);
    }
    $timeRemaining = max(0, $endTs - $nowTs);

    return [
        'id' => (int) ($cycle['id'] ?? 0),
        'season_number' => max(1, (int) ($cycle['season_number'] ?? $cycle['id'] ?? 1)),
        'start_date' => (string) ($cycle['start_date'] ?? date('Y-m-d H:i:s', $nowTs)),
        'end_date' => (string) ($cycle['end_date'] ?? date('Y-m-d H:i:s', $endTs)),
        'status' => (string) ($cycle['status'] ?? 'active'),
        'duration_days' => max(1, (int) ($cycle['duration_days'] ?? 15)),
        'time_remaining' => $timeRemaining,
        'time_remaining_formatted' => formatTimeRemaining($timeRemaining),
        'is_expired' => $timeRemaining <= 0,
    ];
}

function create15DayCycleRow(PDO $db, string $status, int $seasonNumber, string $startDate, int $durationDays): int {
    $durationDays = max(1, $durationDays);
    $stmt = $db->prepare("
        INSERT INTO ranking_15day_cycles (start_date, end_date, status, duration_days, season_number, created_at)
        VALUES (?, DATE_ADD(?, INTERVAL ? DAY), ?, ?, ?, NOW())
    ");
    $stmt->execute([$startDate, $startDate, $durationDays, $status, $durationDays, $seasonNumber]);
    return (int) $db->lastInsertId();
}

function ensure15DayCycleSchedule(PDO $db): void {
    if (!WAIZ_RANKING_CYCLES_ENABLED) {
        removeDisabledRankingCycleSchema($db);
        return;
    }
    ensure15DayCycleRuntimeSchema($db);
    if (!tableExists($db, 'ranking_15day_cycles')) {
        return;
    }

    try {
        $db->exec("ALTER TABLE ranking_15day_cycles MODIFY status ENUM('active','upcoming','ended') NOT NULL DEFAULT 'active'");
    } catch (Throwable $e) {
    }
    try {
        $db->exec("
            UPDATE ranking_15day_cycles
            SET duration_days = GREATEST(
                1,
                COALESCE(
                    NULLIF(duration_days, 0),
                    TIMESTAMPDIFF(DAY, start_date, COALESCE(end_date, DATE_ADD(start_date, INTERVAL 15 DAY))),
                    15
                )
            )
            WHERE duration_days IS NULL OR duration_days <= 0
        ");
    } catch (Throwable $e) {
    }
    try {
        $db->exec("UPDATE ranking_15day_cycles SET season_number = id WHERE season_number IS NULL OR season_number <= 0");
    } catch (Throwable $e) {
    }
    try {
        $db->exec("UPDATE ranking_15day_cycles SET end_date = DATE_ADD(start_date, INTERVAL duration_days DAY) WHERE end_date IS NULL");
    } catch (Throwable $e) {
    }

    $activeCycle = getRaw15DayCycleByStatus($db, 'active');
    if (!$activeCycle) {
        $activeId = create15DayCycleRow($db, 'active', 1, date('Y-m-d H:i:s'), 15);
        $activeStmt = $db->prepare("SELECT * FROM ranking_15day_cycles WHERE id = ? LIMIT 1");
        $activeStmt->execute([$activeId]);
        $activeCycle = $activeStmt->fetch() ?: null;
    }

    if (!$activeCycle) {
        return;
    }

    $upcomingCycle = getRaw15DayCycleByStatus($db, 'upcoming');
    if (!$upcomingCycle) {
        create15DayCycleRow(
            $db,
            'upcoming',
            max(1, (int) ($activeCycle['season_number'] ?? $activeCycle['id'] ?? 1)) + 1,
            (string) $activeCycle['end_date'],
            max(1, (int) ($activeCycle['duration_days'] ?? 15))
        );
    }
}



/**
 * Get or create the currently active ranking season
 */
function get15DayCycle(): array {
    if (!WAIZ_RANKING_CYCLES_ENABLED) {
        return [
            'id' => 0,
            'season_number' => 0,
            'start_date' => null,
            'end_date' => null,
            'status' => 'disabled',
            'duration_days' => 0,
            'time_remaining' => 0,
            'time_remaining_formatted' => 'Disabled',
            'is_expired' => false,
        ];
    }
    $db = getDB();
    ensure15DayCycleSchedule($db);
    $cycle = getRaw15DayCycleByStatus($db, 'active');

    if (!$cycle) {
        $now = time();
        $end = $now + (15 * 86400);
        return [
            'id' => 0,
            'season_number' => 1,
            'start_date' => date('Y-m-d H:i:s', $now),
            'end_date' => date('Y-m-d H:i:s', $end),
            'status' => 'active',
            'duration_days' => 15,
            'time_remaining' => $end - $now,
            'time_remaining_formatted' => formatTimeRemaining($end - $now),
            'is_expired' => false,
        ];
    }

    $hydrated = hydrate15DayCycle($cycle);
    if ($hydrated['is_expired']) {
        $result = process15DayReset(false);
        if (!empty($result['ok'])) {
            $cycle = getRaw15DayCycleByStatus($db, 'active');
            if ($cycle) {
                return hydrate15DayCycle($cycle);
            }
        }
    }

    return $hydrated;
}

/**
 * Format time remaining for display (3 days, 5 hours, 30 minutes)
 */
function formatTimeRemaining(int $seconds): string {
    $days = floor($seconds / (24 * 3600));
    $hours = floor(($seconds % (24 * 3600)) / 3600);
    $minutes = floor(($seconds % 3600) / 60);
    
    $parts = [];
    if ($days > 0) $parts[] = "$days day" . ($days !== 1 ? 's' : '');
    if ($hours > 0) $parts[] = "$hours hour" . ($hours !== 1 ? 's' : '');
    if ($minutes > 0) $parts[] = "$minutes minute" . ($minutes !== 1 ? 's' : '');
    
    return implode(', ', $parts) ?: 'Less than a minute';
}

/**
 * Get all active ranking rooms (3 rooms)
 * Only returns rooms that belong to the current 3-day cycle
 */
function getActiveRankingRooms(): array {
    $db = getDB();
    $cycle = get3DayCycle();
    $cycleId = (int) $cycle['id'];
    
    $rooms = [];
    $hasCycleColumn = tableHasColumn($db, 'ranking_rooms', 'current_cycle_id');
    
    if ($hasCycleColumn) {
        try {
            $stmt = $db->prepare("SELECT * FROM ranking_rooms WHERE active = 1 AND is_upcoming = 0 AND (current_cycle_id = 0 OR current_cycle_id = ?) ORDER BY room_order ASC, token_requirement ASC, id ASC");
            $stmt->execute([$cycleId]);
            $rooms = $stmt->fetchAll();
        } catch (Exception $e) {
            error_log("getActiveRankingRooms error: " . $e->getMessage());
        }
    }
    
    if (empty($rooms)) {
        try {
            $stmt = $db->prepare("SELECT * FROM ranking_rooms WHERE active = 1 AND is_upcoming = 0 ORDER BY room_order ASC, token_requirement ASC, id ASC");
            $stmt->execute();
            $rooms = $stmt->fetchAll();
        } catch (Exception $e) {
            error_log("getActiveRankingRooms fallback error: " . $e->getMessage());
        }
    }
    
    // Set default name if empty
    foreach ($rooms as &$room) {
        if (empty($room['name'])) {
            $room['name'] = 'Room ' . $room['token_requirement'] . '+';
        }
    }
    
    return $rooms;
}

function getLatestRankingHistory(string $mode = '3day', int $limit = 20): array {
    $db = getDB();
    $mode = strtolower($mode) === '15day' ? '15day' : '3day';

    if ($mode === '15day') {
        $seasonLimit = max(1, (int) ceil(max(1, $limit) / 3));
        return get15DaySeasonWinners($seasonLimit, 3);
    }
    
    $hasRoomId = tableHasColumn($db, 'ranking_history', 'room_id');
    if (!$hasRoomId) {
        return [];
    }
    
    $roomCondition = $mode === '15day' ? 'rh.room_id IS NULL' : 'rh.room_id IS NOT NULL';
    $hasRoomSnapshot = tableHasColumn($db, 'ranking_history', 'room_name_snapshot');
    $roomNameSelect = $hasRoomSnapshot
        ? 'rh.room_name_snapshot'
        : "COALESCE(rr.name, CONCAT('Room ', rh.room_id)) AS room_name_snapshot";

    try {
        $latestCycleStmt = $db->query("
            SELECT started_at, ended_at
            FROM ranking_history rh
            JOIN users u ON u.id = rh.user_id
            WHERE {$roomCondition}
              AND COALESCE(u.is_admin, 0) = 0
              AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
            ORDER BY COALESCE(started_at, ended_at) DESC, ended_at DESC, id DESC
            LIMIT 1
        ");
        $latestCycle = $latestCycleStmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("getLatestRankingHistory latest cycle error: " . $e->getMessage());
        return [];
    }
    
    if (!$latestCycle) {
        return [];
    }

    $latestStartedAt = $latestCycle['started_at'] ?? null;
    $latestEndedAt = $latestCycle['ended_at'] ?? null;
    if (!$latestStartedAt && !$latestEndedAt) {
        return [];
    }

    $cycleFilter = $latestStartedAt
        ? 'rh.started_at = ?'
        : 'rh.ended_at = ?';
    $cycleValue = $latestStartedAt ?: $latestEndedAt;

    try {
        $stmt = $db->prepare("
            SELECT rh.*, {$roomNameSelect}, u.username, u.avatar
            FROM ranking_history rh
            JOIN users u ON u.id = rh.user_id
            LEFT JOIN ranking_rooms rr ON rr.id = rh.room_id
            WHERE {$roomCondition} AND {$cycleFilter}
              AND COALESCE(u.is_admin, 0) = 0
              AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
        ORDER BY rh.rank_position ASC, rh.points_earned DESC, rh.id ASC
        LIMIT ?
    ");
    $stmt->execute([$cycleValue, $limit]);
    return $stmt->fetchAll();
    } catch (Exception $e) {
        error_log("getLatestRankingHistory query error: " . $e->getMessage());
        return [];
    }
}

function rotateUpcomingRankingRooms(): void {
    $db = getDB();
    
    try {
        $startedTransaction = !$db->inTransaction();
        if ($startedTransaction) {
            $db->beginTransaction();
        }
        
        // Check if upcoming rooms exist
        $upcomingCheck = $db->query("SELECT COUNT(*) as cnt FROM ranking_rooms WHERE is_upcoming = 1")->fetch();
        $upcomingCount = (int) ($upcomingCheck['cnt'] ?? 0);
        
        if ($upcomingCount > 0) {
            // Promote upcoming rooms to active (without deleting old rooms)
            $db->exec("UPDATE ranking_rooms SET active = 1, is_upcoming = 0 WHERE is_upcoming = 1");
        }
        
        if ($startedTransaction && $db->inTransaction()) {
            $db->commit();
        }
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
}


/**
 * Get a single ranking room by ID
 */
function getRankingRoom(int $roomId): ?array {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM ranking_rooms WHERE id = ?");
    $stmt->execute([$roomId]);
    return $stmt->fetch() ?: null;
}


function get3DayRoomParticipantsByCycle(int $roomId, int $cycleId, int $limit = 10): array {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT rp.id, rp.user_id, rp.tokens_earned, rp.tokens_deducted,
               u.username, u.avatar, u.level,
               u.token_3d as total_tokens,
               (rp.tokens_earned - rp.tokens_deducted) as participant_total_tokens
        FROM ranking_participants rp
        JOIN users u ON u.id = rp.user_id
        WHERE rp.room_id = ? AND rp.cycle_3day_id = ? AND rp.status = 'participating'
          AND COALESCE(u.is_admin, 0) = 0
          AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
        ORDER BY total_tokens DESC, participant_total_tokens DESC, rp.id ASC
        LIMIT ?
    ");
    $stmt->execute([$roomId, $cycleId, $limit]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['total_tokens'] = (int) ($row['total_tokens'] ?? 0);
        $row['participant_total_tokens'] = (int) ($row['participant_total_tokens'] ?? 0);
    }
    unset($row);
    return $rows;
}

/**
 * Get user's participants in a specific room for current 3-day cycle
 */
function getUserRoomParticipant(int $userId, int $roomId): ?array {
    $db = getDB();
    $cycle = get3DayCycle();
    $room = getRankingRoom($roomId);
    
    $roomCycleId = $room ? (int) ($room['current_cycle_id'] ?? 0) : 0;
    if ($roomCycleId > 0 && $roomCycleId !== (int) $cycle['id']) {
        return null;
    }
    
    $stmt = $db->prepare("
        SELECT * FROM ranking_participants 
        WHERE user_id = ? AND room_id = ? AND cycle_3day_id = ? AND status = 'participating'
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$userId, $roomId, $cycle['id']]);
    return $stmt->fetch() ?: null;
}





function ensureCurrentRoomParticipant(int $userId, ?int $roomId = null): ?array {
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) {
        return null;
    }

    $activeRoomId = (int) ($user['active_room_id'] ?? 0);
    $roomId = $roomId ?? $activeRoomId;
    if ($roomId <= 0) {
        return null;
    }
    if ($activeRoomId > 0 && $roomId !== $activeRoomId) {
        return null;
    }

    $room = getRankingRoom($roomId);
    if (!$room || (int) ($room['active'] ?? 0) !== 1) {
        return null;
    }

    $cycle3 = get3DayCycle();
    $cycle15 = get15DayCycle();
    $participant = getUserRoomParticipant($userId, $roomId);
    if ($participant) {
        if ((int) ($participant['cycle_15day_id'] ?? 0) !== (int) $cycle15['id'] || $participant['status'] !== 'participating') {
            $db->prepare("
                UPDATE ranking_participants
                SET cycle_15day_id = ?, status = 'participating', updated_at = NOW()
                WHERE id = ?
            ")->execute([$cycle15['id'], $participant['id']]);
            $participant = getUserRoomParticipant($userId, $roomId);
        }
        return $participant ?: null;
    }

    try {
        insertRankingParticipantRow($db, [
            'user_id' => $userId,
            'room_id' => $roomId,
            'cycle_3day_id' => $cycle3['id'],
            'cycle_15day_id' => $cycle15['id'],
            'tokens_earned' => 0,
            'tokens_deducted' => 0,
            'status' => 'participating',
        ]);
    } catch (Exception $e) {
        return getUserRoomParticipant($userId, $roomId);
    }

    return getUserRoomParticipant($userId, $roomId);
}







function recordActiveRoomTokenEarning(int $userId, int $tokensEarned): void {
    if ($tokensEarned <= 0) {
        return;
    }

    $user = getUserById($userId);
    if (!$user || empty($user['active_room_id'])) {
        return;
    }

    $participant = ensureCurrentRoomParticipant($userId, (int) $user['active_room_id']);
    if (!$participant) {
        return;
    }

    $db = getDB();
    $db->prepare("
        UPDATE ranking_participants
        SET tokens_earned = tokens_earned + ?, updated_at = NOW()
        WHERE id = ?
    ")->execute([$tokensEarned, $participant['id']]);
}


/**
 * End 3-day cycle and award points to top participants
 * Called automatically or by admin
 */
function process3DayReset(bool $force = false): array {
    if (!WAIZ_RANKING_CYCLES_ENABLED) {
        return ['ok' => false, 'msg' => 'Ranking cycles are disabled.'];
    }
    $db = getDB();
    $cycle = get3DayCycle();
    
    // Validate cycle exists and is not dummy
    if (empty($cycle['id']) || !is_numeric($cycle['id']) || (int)$cycle['id'] <= 0) {
        return ['ok' => false, 'msg' => 'No active 3-day cycle found.'];
    }
    
    if ($cycle['is_expired'] === false && !$force) {
        return ['ok' => false, 'msg' => 'Current cycle has not ended yet.'];
    }

    $rooms = getActiveRankingRooms();
    $hasRoomSnapshot = tableHasColumn($db, 'ranking_history', 'room_name_snapshot');
    $endedAt = date('Y-m-d H:i:s');

    $db->beginTransaction();
    try {
        // Safe delete - only delete if room_id column exists
        try {
            $db->exec("DELETE FROM ranking_history WHERE room_id IS NOT NULL");
        } catch (Exception $e) {
            error_log("process3DayReset ranking_history delete error (ignoring): " . $e->getMessage());
        }

        foreach ($rooms as $room) {
            $topParticipants = get3DayRoomParticipantsByCycle((int) $room['id'], (int) $cycle['id'], 1);
            if (empty($topParticipants)) {
                continue;
            }

            $points = (int) ($room['reward_points'] ?? 0);
            if ($points <= 0) {
                continue;
            }

            $roomName = trim((string) ($room['name'] ?? 'Room'));
            $winner = $topParticipants[0];
            $participantTokens = (int) ($winner['total_tokens'] ?? 0);
            if ($participantTokens <= 0) {
                continue;
            }

            $awardedPoints = $points;

            $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$awardedPoints, $winner['user_id']]);

            $source = "{$roomName} - Top 1";
            $reasonDetail = null;
            insertPointsHistory($db, [
                'user_id' => (int) $winner['user_id'],
                'source' => $source,
                'points' => $awardedPoints,
                'status' => 'success',
                'reason_detail' => $reasonDetail,
                'created_at' => $endedAt,
            ]);

            if ($hasRoomSnapshot) {
                insertRankingHistoryRow($db, [
                    'user_id' => (int) $winner['user_id'],
                    'room_id' => (int) $room['id'],
                    'room_name_snapshot' => $roomName,
                    'rank_position' => 1,
                    'tokens_gained' => $participantTokens,
                    'points_earned' => $awardedPoints,
                    'started_at' => $cycle['start_date'],
                    'ended_at' => $endedAt,
                    'created_at' => $endedAt,
                ]);
            } else {
                insertRankingHistoryRow($db, [
                    'user_id' => (int) $winner['user_id'],
                    'room_id' => (int) $room['id'],
                    'rank_position' => 1,
                    'tokens_gained' => $participantTokens,
                    'points_earned' => $awardedPoints,
                    'started_at' => $cycle['start_date'],
                    'ended_at' => $endedAt,
                    'created_at' => $endedAt,
                ]);
            }

            $message = "You won Top 1 in {$roomName}. {$awardedPoints} points were added automatically. Final room total: {$participantTokens} tokens.";
            addNotification((int) $winner['user_id'], 'ranking', '3-Day Event Winner', $message);

            /*
            foreach ($topParticipants as $index => $participant) {
                $participantTokens = (int) ($participant['total_tokens_earned'] ?? 0);
                if ($participantTokens <= 0) {
                    continue;
                }
                
                $rank = $index + 1;
                $rewardPercentage = $rewardPercentages[$index] ?? 50;
                $awardedPoints = (int) floor(($points * $rewardPercentage) / 100);
                
                if ($awardedPoints <= 0) {
                    continue;
                }
                
                // Award points to user
                $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$awardedPoints, $participant['user_id']]);
                
                // Record in points history
                $source = "You won in the room ({$roomName})";
                $reasonDetail = "3-Day Top {$rank} Winner";
                $db->prepare("INSERT INTO points_history (user_id, source, points, status, reason_detail, created_at) VALUES (?, ?, ?, 'success', ?, NOW())")
                    ->execute([$participant['user_id'], $source, $awardedPoints, $reasonDetail]);
                
                // Record in ranking history
                $db->prepare("
                    INSERT INTO ranking_history (user_id, room_id, rank_position, tokens_gained, points_earned, started_at, ended_at, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
                ")->execute([$participant['user_id'], $room['id'], $rank, $participantTokens, $awardedPoints, $cycle['start_date']]);
                
                // Send notification to awardee
            $message = "Rank #{$rank} in {$roomName}! You won {$awardedPoints} points with {$participantTokens} token(s) during the 3-day event.";
                $notificationTitle = $rank === 1 ? "🥇 Champion!" : ($rank === 2 ? "🥈 Runner-up!" : "🥉 Third Place!");
                addNotification((int) $participant['user_id'], 'ranking', $notificationTitle, $message);
            }
            */
        }

        $db->prepare("UPDATE ranking_3day_cycles SET status = 'ended', end_date = ? WHERE id = ?")->execute([$endedAt, $cycle['id']]);
        $db->prepare("UPDATE ranking_participants SET status = 'exited' WHERE cycle_3day_id = ? AND status = 'participating'")->execute([$cycle['id']]);
        
        $db->exec("UPDATE users SET token_15d = token_15d + token_3d, token_3d = 0, active_room_id = 0");
        
        rotateUpcomingRankingRooms();
        
        $db->prepare("INSERT INTO ranking_3day_cycles (start_date, end_date, status) VALUES (?, DATE_ADD(?, INTERVAL 3 DAY), 'active')")->execute([$endedAt, $endedAt]);
        $newCycleId = (int) $db->lastInsertId();
        
        try {
            $db->prepare("UPDATE ranking_rooms SET current_cycle_id = ? WHERE active = 1")->execute([$newCycleId]);
        } catch (Exception $e) {
            error_log("process3DayReset update room cycle error (ignoring): " . $e->getMessage());
        }

        $db->commit();
        return ['ok' => true, 'msg' => 'Successfully reset the 3-day cycle, cleared room participants, and awarded the Top 1 winner in each room.'];
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log("3-Day Reset Error: " . $e->getMessage());
        return ['ok' => false, 'msg' => 'Failed to reset 3-day cycle: ' . $e->getMessage()];
    }
}

function get15DayTopByCycle(int $cycleId): array {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT u.id,
               u.username,
               u.avatar,
               u.level,
               u.token_15d as total_tokens
        FROM users u
        WHERE u.token_15d > 0
          AND COALESCE(u.is_admin, 0) = 0
          AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
        ORDER BY u.token_15d DESC, u.id ASC
        LIMIT 10
    ");
    $stmt->execute();
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['total_tokens'] = (int) ($row['total_tokens'] ?? 0);
    }
    unset($row);
    return $rows;
}


function get15DayTopRewardsByCycle(int $cycleId): array {
    if (!WAIZ_RANKING_CYCLES_ENABLED) {
        return [];
    }
    if ($cycleId == 0) {
        return [
            ['rank_position' => 1, 'points_reward' => 75000, 'cycle_15day_id' => 0],
            ['rank_position' => 2, 'points_reward' => 50000, 'cycle_15day_id' => 0],
            ['rank_position' => 3, 'points_reward' => 35000, 'cycle_15day_id' => 0],
            ['rank_position' => 4, 'points_reward' => 0, 'cycle_15day_id' => 0],
            ['rank_position' => 5, 'points_reward' => 0, 'cycle_15day_id' => 0],
            ['rank_position' => 6, 'points_reward' => 0, 'cycle_15day_id' => 0],
            ['rank_position' => 7, 'points_reward' => 0, 'cycle_15day_id' => 0],
            ['rank_position' => 8, 'points_reward' => 0, 'cycle_15day_id' => 0],
            ['rank_position' => 9, 'points_reward' => 0, 'cycle_15day_id' => 0],
            ['rank_position' => 10, 'points_reward' => 0, 'cycle_15day_id' => 0]
        ];
    }
    
    $db = getDB();
    $stmt = $db->prepare("
        SELECT * FROM ranking_15day_top_rewards
        WHERE cycle_15day_id = ?
        ORDER BY rank_position ASC
        LIMIT 10
    ");
    $stmt->execute([$cycleId]);
    $rewards = $stmt->fetchAll();
    
    // Default rewards for top 10 if none set
    $defaultRewards = [1 => 75000, 2 => 50000, 3 => 35000, 4 => 0, 5 => 0, 6 => 0, 7 => 0, 8 => 0, 9 => 0, 10 => 0];
    
    // Fill in any missing ranks
    for ($i = 1; $i <= 10; $i++) {
        $found = false;
        foreach ($rewards as $r) {
            if ((int) $r['rank_position'] === $i) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            $rewards[] = ['rank_position' => $i, 'points_reward' => $defaultRewards[$i], 'cycle_15day_id' => $cycleId];
        }
    }
    
    usort($rewards, fn($a, $b) => $a['rank_position'] <=> $b['rank_position']);
    return $rewards;
}


/**
 * End 15-day cycle, calculate final rankings, auto-award points
 */
function process15DayReset(bool $force = false): array {
    if (!WAIZ_RANKING_CYCLES_ENABLED) {
        return ['ok' => false, 'msg' => 'Ranking cycles are disabled.'];
    }
    $db = getDB();
    ensure15DayCycleSchedule($db);
    $rawCycle = getRaw15DayCycleByStatus($db, 'active');
    $cycle = $rawCycle ? hydrate15DayCycle($rawCycle) : get15DayCycle();
    $endedAt = !empty($cycle['is_expired']) && !$force
        ? (string) ($cycle['end_date'] ?? date('Y-m-d H:i:s'))
        : date('Y-m-d H:i:s');
    $seasonNumber = max(1, (int) ($cycle['season_number'] ?? $cycle['id'] ?? 0));
    
    // Validate cycle exists - be more lenient with ID check
    if (empty($cycle['id']) && !$force) {
        return ['ok' => false, 'msg' => 'No active 15-day cycle found.'];
    }
    
    // Skip the expiration check when force=true
    if (!$force && isset($cycle['is_expired']) && $cycle['is_expired'] === false) {
        return ['ok' => false, 'msg' => 'Current cycle has not ended yet. Use force=true to end anyway.'];
    }
    
    $db->beginTransaction();
    try {
    // Get top 10 and rewards for the cycle that is ending
    $top10 = get15DayTopByCycle((int) $cycle['id']);
    $rewards = get15DayTopRewardsByCycle((int) $cycle['id']);

    $seasonWinners = [];

    // Create results and auto-award
    foreach ($top10 as $index => $user) {
        $rank = $index + 1;
        $rewardPoints = 0;
        
        foreach ($rewards as $r) {
            if ((int) $r['rank_position'] === $rank) {
                $rewardPoints = $r['points_reward'];
                break;
            }
        }
        
        // Insert result record
        insertRanking15DayResultRow($db, [
            'cycle_15day_id' => (int) $cycle['id'],
            'user_id' => (int) $user['id'],
            'rank_position' => $rank,
            'total_tokens' => (int) $user['total_tokens'],
            'points_earned' => $rewardPoints,
            'claimed_at' => $endedAt,
            'created_at' => $endedAt,
        ]);
        
        // Award points automatically
        if ($rewardPoints > 0) {
            $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")
                ->execute([$rewardPoints, $user['id']]);
            insertPointsHistory($db, [
                'user_id' => (int) $user['id'],
                'source' => "15-Day Top Ranking Reward (Rank #$rank)",
                'points' => $rewardPoints,
                'status' => 'success',
                'reason_detail' => '15-Day Cycle Winner',
                'created_at' => $endedAt,
            ]);
        }

        insertRankingHistoryRow($db, [
            'user_id' => (int) $user['id'],
            'room_id' => null,
            'rank_position' => $rank,
            'tokens_gained' => (int) $user['total_tokens'],
            'points_earned' => $rewardPoints,
            'started_at' => $cycle['start_date'],
            'ended_at' => $endedAt,
            'created_at' => $endedAt,
        ]);

        addNotification((int) $user['id'], 'ranking', '15-Day Event Winner', "15-Day Event winner update: Rank #{$rank} in 15-Day Ranking. " . ($rewardPoints > 0 ? "{$rewardPoints} points were added automatically to your account." : 'No points reward was configured for this rank.') . " Final total: " . (int) $user['total_tokens'] . " tokens.");
        $seasonWinners[] = [
            'user_id' => (int) $user['id'],
            'username' => (string) ($user['username'] ?? 'Unknown'),
            'avatar' => (string) ($user['avatar'] ?? 'default'),
            'rank_position' => $rank,
            'total_tokens' => (int) ($user['total_tokens'] ?? 0),
            'points_earned' => (int) $rewardPoints,
            'ended_at' => $endedAt,
            'season_number' => $seasonNumber,
        ];
    }

        $db->prepare("UPDATE ranking_15day_cycles SET status = 'ended', end_date = ? WHERE id = ?")->execute([$endedAt, $cycle['id']]);
        $db->prepare("DELETE FROM ranking_participants WHERE cycle_15day_id = ?")->execute([$cycle['id']]);
        
        // Reset all users' 15-day tokens to 0 for new cycle
        $db->exec("UPDATE users SET token_15d = 0");

        $upcomingCycle = getRaw15DayCycleByStatus($db, 'upcoming');
        $newCycleId = 0;
        $newSeasonNumber = $seasonNumber + 1;
        $newDurationDays = max(1, (int) ($cycle['duration_days'] ?? 15));

        if ($upcomingCycle) {
            $newCycleId = (int) $upcomingCycle['id'];
            $newSeasonNumber = max($newSeasonNumber, (int) ($upcomingCycle['season_number'] ?? $newSeasonNumber));
            $newDurationDays = max(1, (int) ($upcomingCycle['duration_days'] ?? $newDurationDays));
            $activateStmt = $db->prepare("
                UPDATE ranking_15day_cycles
                SET status = 'active',
                    start_date = ?,
                    end_date = DATE_ADD(?, INTERVAL duration_days DAY)
                WHERE id = ?
            ");
            $activateStmt->execute([$endedAt, $endedAt, $newCycleId]);
        } else {
            $newCycleId = create15DayCycleRow($db, 'active', $newSeasonNumber, $endedAt, $newDurationDays);
        }

        foreach ($rewards as $rewardConfig) {
            $rankPosition = (int) ($rewardConfig['rank_position'] ?? 0);
            if ($rankPosition <= 0) {
                continue;
            }
            $rewardExistsStmt = $db->prepare("
                SELECT id
                FROM ranking_15day_top_rewards
                WHERE cycle_15day_id = ? AND rank_position = ?
                LIMIT 1
            ");
            $rewardExistsStmt->execute([$newCycleId, $rankPosition]);
            if ($rewardExistsStmt->fetchColumn()) {
                $db->prepare("
                    UPDATE ranking_15day_top_rewards
                    SET points_reward = ?
                    WHERE cycle_15day_id = ? AND rank_position = ?
                ")->execute([(int) ($rewardConfig['points_reward'] ?? 0), $newCycleId, $rankPosition]);
                continue;
            }
            insertRowWithLegacyId($db, 'ranking_15day_top_rewards', [
                'cycle_15day_id' => $newCycleId,
                'rank_position' => $rankPosition,
                'points_reward' => (int) ($rewardConfig['points_reward'] ?? 0),
                'active' => 1,
                'created_at' => $endedAt,
            ]);
        }

        $nextSeasonNumber = $newSeasonNumber + 1;
        $nextCycleStart = date('Y-m-d H:i:s', strtotime($endedAt . " +{$newDurationDays} days"));
        $nextCycleId = create15DayCycleRow($db, 'upcoming', $nextSeasonNumber, $nextCycleStart, $newDurationDays);
        foreach ($rewards as $rewardConfig) {
            $rankPosition = (int) ($rewardConfig['rank_position'] ?? 0);
            if ($rankPosition <= 0) {
                continue;
            }
            insertRowWithLegacyId($db, 'ranking_15day_top_rewards', [
                'cycle_15day_id' => $nextCycleId,
                'rank_position' => $rankPosition,
                'points_reward' => (int) ($rewardConfig['points_reward'] ?? 0),
                'active' => 1,
                'created_at' => $endedAt,
            ]);
        }

        $db->commit();
        return [
            'ok' => true,
            'msg' => 'Successfully ended 15-day cycle and awarded rewards.',
            'season_number' => $seasonNumber,
            'winners' => $seasonWinners,
            'top3' => array_slice($seasonWinners, 0, 3),
        ];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("15-Day Reset Error: " . $e->getMessage());
        return ['ok' => false, 'msg' => 'Failed to process 15-day cycle: ' . $e->getMessage()];
    }
}

function get15DaySeasonWinners(int $seasonLimit = 1, int $ranksPerSeason = 3): array {
    if (!WAIZ_RANKING_CYCLES_ENABLED) {
        return [];
    }
    $db = getDB();
    $seasonLimit = max(1, $seasonLimit);
    $ranksPerSeason = max(1, min(10, $ranksPerSeason));

    try {
        $stmt = $db->prepare("
            SELECT
                COALESCE(NULLIF(c.season_number, 0), c.id) AS season_number,
                c.start_date,
                c.end_date,
                r.cycle_15day_id,
                r.user_id,
                r.rank_position,
                r.total_tokens,
                r.points_earned,
                r.claimed_at,
                r.created_at,
                u.username,
                u.avatar
            FROM ranking_15day_results r
            INNER JOIN ranking_15day_cycles c ON c.id = r.cycle_15day_id
            INNER JOIN users u ON u.id = r.user_id
            INNER JOIN (
                SELECT id
                FROM ranking_15day_cycles
                WHERE status = 'ended'
                ORDER BY id DESC
                LIMIT {$seasonLimit}
            ) recent_cycles ON recent_cycles.id = c.id
            WHERE r.rank_position <= ?
              AND COALESCE(u.is_admin, 0) = 0
              AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
            ORDER BY c.id DESC, r.rank_position ASC, r.id ASC
        ");
        $stmt->execute([$ranksPerSeason]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Exception $e) {
        error_log("get15DaySeasonWinners error: " . $e->getMessage());
        return [];
    }
}






// ========== LANGUAGE FUNCTIONS ==========

/**
 * Get user language (default 'english')
 */
function getUserLanguage(int $userId, bool $forget = false): string {
    // Asked once per translated string; once per request is enough.
    static $memo = [];
    if ($forget) { unset($memo[$userId]); return ''; }
    if (isset($memo[$userId])) return $memo[$userId];
    $db = getDB();
    $stmt = $db->prepare("SELECT language FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $lang = normalizeLanguageCode((string) ($stmt->fetchColumn() ?: 'english'));
    if ($lang === 'tagalog') {
        try {
            $db->prepare("UPDATE users SET language = 'tagalog' WHERE id = ? AND LOWER(COALESCE(language, 'english')) = 'bisaya'")
               ->execute([$userId]);
        } catch (Exception $e) {}
    }
    return $memo[$userId] = $lang;
}

/**
 * Set user language
 */
function setUserLanguage(int $userId, string $lang): bool {
    $lang = normalizeLanguageCode($lang);
    if (!in_array($lang, getSupportedLanguages(), true)) return false;
    $db = getDB();
    $stmt = $db->prepare("UPDATE users SET language = ? WHERE id = ?");
    getUserLanguage($userId, true);
    return $stmt->execute([$lang, $userId]);
}

// Multi-language was removed — the site is English-only now. These remain so every
// existing caller (and any stored preference) safely resolves to English.
// English + Tagalog (re-enabled 2026-07-12) — keep in sync with app/functions.php.
/**
 * Currency value management for the dashboard.
 *
 * The seeded rate for every currency lives in waiz-locale.php. Anything the
 * admin edits is stored as an override in reward setting `currency_rates`, so
 * the seed stays as a documented baseline and "reset" is always possible.
 */
function waizCurrencyAdminList(float $referencePhp = 600.0): array
{
    waizLocaleEngine();
    if (!function_exists('waizCurrencyTable')) return [];
    $overrides = getRewardSetting('currency_rates') ?: [];
    $out = [];
    foreach (waizCurrencyTable() as $code => $cur) {
        $over = is_array($overrides[$code] ?? null) ? $overrides[$code] : [];
        $out[] = [
            'code'        => $code,
            'name'        => $cur['name'],
            'symbol'      => $cur['symbol'],
            'flag'        => (string) ($cur['flag'] ?? ''),
            'flag_cc'     => waizCurrencyFlagCode($code),
            'rate'        => (float) $cur['rate'],
            'step'        => (float) $cur['step'],
            'dec'         => (int) $cur['dec'],
            'pos'         => $cur['pos'],
            'space'       => (bool) $cur['space'],
            'customised'  => $over !== [],
            // What the admin is really deciding: what a peso is worth here.
            'preview'     => [
                'require' => waizFormatMoney((float) waizConvertFromPhp($referencePhp, $code, 'require'), $code),
                'payout'  => waizFormatMoney((float) waizConvertFromPhp($referencePhp, $code, 'payout'), $code),
                // A COMPLETE phrase, never a fragment the caller has to prefix —
                // prefixing produced "₱1 = 1 THB = ₱2". Not step-rounded either,
                // and precise enough that 1.24 does not collapse to 1.
                'one_php' => waizRatePhrase($code, (float) $cur['rate'], $cur['symbol']),
                'back'    => round(waizConvertToPhp((float) waizConvertFromPhp($referencePhp, $code, 'payout'), $code), 2),
                // How much the rounding step inflates a goal, in percent.
                'overshoot' => $referencePhp > 0
                    ? round((waizConvertToPhp((float) waizConvertFromPhp($referencePhp, $code, 'require'), $code) - $referencePhp) / $referencePhp * 100, 1)
                    : 0.0,
            ],
        ];
    }
    return $out;
}

/**
 * Human phrasing for an exchange rate.
 *
 * Above parity we say what a peso buys ("₱1 = ៛60"). Below parity we invert,
 * because "₱1 = €0" is useless — "1 € = ₱74" is what the operator needs to see.
 * Decimals are kept only while they carry information.
 */
function waizRatePhrase(string $code, float $rate, string $symbol): string
{
    $trim = static function (float $v): string {
        $dp = $v >= 100 ? 0 : ($v >= 10 ? 1 : 2);
        $out = number_format($v, $dp, '.', ',');
        // Only trim zeros that sit AFTER a decimal point — a blind rtrim turned
        // 370 into 37 and 240 into 24.
        return str_contains($out, '.') ? rtrim(rtrim($out, '0'), '.') : $out;
    };
    if ($rate >= 1) return '₱1 = ' . $symbol . $trim($rate);
    return '1' . $symbol . ' = ₱' . $trim(1 / max(1e-9, $rate));
}

/**
 * Save one currency's rate and step.
 *
 * Refuses anything that would break the guarantee the whole economy rests on:
 * a payout must never convert back to MORE pesos than we owed. A step that is
 * coarse relative to the rate can do exactly that, so it is checked here rather
 * than discovered on a payout run.
 */
function waizCurrencyAdminSave(string $code, $rate, $step): array
{
    waizLocaleEngine();
    $code = strtoupper(trim($code));
    if (!function_exists('waizCurrencyTable') || !isset(waizCurrencyTable()[$code])) {
        return ['success' => false, 'message' => 'Unknown currency.'];
    }
    if (!is_numeric($rate) || (float) $rate <= 0) {
        return ['success' => false, 'message' => 'The rate must be a number greater than zero.'];
    }
    if (!is_numeric($step) || !is_finite((float) $step) || (float) $step < 0.000001) {
        return ['success' => false, 'message' => 'The rounding step must be positive (for example 0.01, 0.1 or 1).'];
    }
    $rate = (float) $rate;
    $step = round((float) $step, 6);
    if (!is_finite($rate)) return ['success' => false, 'message' => 'The rate must be finite.'];
    if ($code === 'PHP' && (abs($rate - 1.0) > 0.000001 || abs($step - 1.0) > 0.000001)) {
        return ['success' => false, 'message' => 'The peso is the base currency: its rate is always 1 and its step 1.'];
    }
    if ($code === 'USD' && abs($rate - 1 / 60) > 0.000000001) {
        return ['success' => false, 'message' => 'USD uses the fixed platform rate: $1 = ₱60.'];
    }

    // Simulate the new setting before storing it.
    foreach ([1, 50, 100, 600, 1000, 5000, 25000] as $php) {
        $units = $php * $rate;
        $payout = waizLocaleRound($units, $step, 'payout');
        if ($payout > $units + 1e-6) {
            return ['success' => false, 'message' => 'That step would pay out more than the peso value at ₱' . number_format($php) . '. Lower the step.'];
        }
        $back = $rate > 0 ? $payout / $rate : 0;
        if ($back > $php + 0.011) {
            return ['success' => false, 'message' => 'That combination converts back to more than ₱' . number_format($php) . '. Lower the step or the rate.'];
        }
        // The other direction matters just as much. A step that is coarse next to
        // the amount inflates every REQUIREMENT: with a 100,000 step a ₱600
        // minimum would demand ₱1,667 of earnings. Never overpays, but it quietly
        // punishes the player, so it is refused too.
        $require = waizLocaleRound($units, $step, 'require');
        $requireBack = $rate > 0 ? $require / $rate : 0;
        // Only judged at realistic withdrawal amounts: at ₱50 a €1 step is
        // unavoidably coarse, and that is not a misconfiguration.
        if ($php >= 500 && $requireBack > $php * 1.25) {
            return ['success' => false, 'message' => 'That step inflates a ₱' . number_format($php) . ' goal to ₱'
                . number_format($requireBack) . ' of earnings. Use a smaller rounding step.'];
        }
    }

    $all = getRewardSetting('currency_rates') ?: [];
    $all[$code] = ['rate' => $rate, 'step' => $step];
    if (!saveRewardSetting('currency_rates', $all)) {
        return ['success' => false, 'message' => 'Could not save the currency.'];
    }
    return ['success' => true, 'message' => $code . ' updated.'];
}

/** What the dashboard shows on the "everyone sees this" panel. */
function waizLocaleDefaultsForAdmin(): array
{
    waizLocaleEngine();
    if (!function_exists('waizLocaleDefaults')) return ['language' => '', 'currency' => '', 'lock' => false];
    $cfg = waizLocaleDefaults();
    $langs = [];
    foreach (waizLanguageTable() as $key => $row) {
        $langs[] = ['key' => $key, 'label' => $row['label'], 'native' => $row['native']];
    }
    $curs = [];
    foreach (waizCurrencyTable() as $code => $row) {
        $curs[] = ['code' => $code, 'name' => $row['name'], 'symbol' => $row['symbol'], 'flag' => (string) ($row['flag'] ?? '')];
    }
    return $cfg + ['languages' => $langs, 'currencies' => $curs];
}

/**
 * Force (or release) a global language/currency.
 *
 * `lock` decides how hard it bites: unlocked it only sets the STARTING point for
 * players who have not chosen a language, so anyone who already picked one keeps
 * it. Locked, it overrules every player. Empty strings mean "follow the country",
 * which is the original behaviour.
 */
function waizLocaleDefaultsSave(string $language, string $currency, bool $lock): array
{
    waizLocaleEngine();
    $language = trim($language);
    $currency = strtoupper(trim($currency));
    if ($language !== '' && !isset(waizLanguageTable()[$language])) {
        return ['success' => false, 'message' => 'Unknown language.'];
    }
    if ($currency !== '' && !isset(waizCurrencyTable()[$currency])) {
        return ['success' => false, 'message' => 'Unknown currency.'];
    }
    $defaults = getRewardSetting('locale_default') ?: [];
    if (!saveRewardSetting('locale_default', array_replace($defaults, ['language' => $language, 'currency' => $currency, 'lock' => $lock]))) {
        return ['success' => false, 'message' => 'Could not save the default.'];
    }
    $bits = [];
    $bits[] = $language === '' ? 'language follows the country' : 'language forced to ' . $language;
    $bits[] = $currency === '' ? 'currency follows the language' : 'currency forced to ' . $currency;
    return ['success' => true, 'message' => ucfirst(implode(', ', $bits)) . ($lock ? ' (locked for everyone).' : ' (new players only).')];
}

/** Drop an override so the currency returns to its documented seed. */
function waizCurrencyAdminReset(string $code): array
{
    waizLocaleEngine();
    $code = strtoupper(trim($code));
    $all = getRewardSetting('currency_rates') ?: [];
    if (!isset($all[$code])) return ['success' => true, 'message' => $code . ' is already on its default.'];
    unset($all[$code]);
    if (!saveRewardSetting('currency_rates', $all)) {
        return ['success' => false, 'message' => 'Could not reset the currency.'];
    }
    return ['success' => true, 'message' => $code . ' reset to its default rate.'];
}

// The language list is no longer hard-coded here. waiz-locale.php owns the
// catalogue so every app, and the currency each language implies, stay in sync.
function waizLocaleEngine(): void {
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;
    $path = __DIR__ . '/waiz-locale.php';
    if (!is_file($path)) $path = dirname(__DIR__) . '/waiz-locale.php';
    if (is_file($path)) require_once $path;
}

function getSupportedLanguages(): array {
    waizLocaleEngine();
    return function_exists('waizLanguageTable')
        ? array_keys(waizLanguageTable())
        : ['english', 'tagalog'];
}

function normalizeLanguageCode(string $lang): string {
    waizLocaleEngine();
    return function_exists('waizNormalizeLanguage')
        ? waizNormalizeLanguage($lang)
        : 'english';
}

// ========== ADMIN RANKING MANAGEMENT ==========




function deleteRankingRoom(int $id): array {
    $db = getDB();
    $db->prepare("DELETE FROM ranking_rooms WHERE id=?")->execute([$id]);
    return ['success' => true];
}

function deleteAllRankingRoomData(): array {
    $db = getDB();

    try {
        $db->beginTransaction();
        if (tableExists($db, 'ranking_participants')) {
            $db->exec("DELETE FROM ranking_participants");
        }
        if (tableExists($db, 'ranking_history')) {
            if (tableHasColumn($db, 'ranking_history', 'room_id')) {
                $db->exec("DELETE FROM ranking_history WHERE room_id IS NOT NULL");
            } else {
                $db->exec("DELETE FROM ranking_history");
            }
        }
        if (tableExists($db, 'ranking_rooms')) {
            $db->exec("DELETE FROM ranking_rooms");
        }
        if (tableExists($db, 'ranking_3day_cycles')) {
            $db->exec("DELETE FROM ranking_3day_cycles");
        }
        if (tableExists($db, 'users') && tableHasColumn($db, 'users', 'active_room_id')) {
            $db->exec("UPDATE users SET active_room_id = 0");
        }
        $db->commit();
        return ['success' => true, 'msg' => 'Ranking room data deleted successfully.'];
    } catch (Exception $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['success' => false, 'msg' => 'Failed to delete ranking room data: ' . $e->getMessage()];
    }
}

/* ============================================================================
 *  Account Transfer & Merge  (main site  ->  Telegram Mini App)
 *  The main site and the Mini App share ONE database and ONE `users` table, so
 *  "transferring" an account means COMBINING the main-site row into the user's
 *  Telegram row. The main site mints a short one-time token (fits Telegram's
 *  64-char startapp limit); the Mini App redeems it on launch (auto-merge) or
 *  via the in-app "Merge old account" button (ownership proven by e-mail code).
 *  Idempotent: a merged source row is flagged with users.merged_into so the
 *  same token / e-mail can never double-credit.
 * ========================================================================== */

if (!function_exists('waizEnsureTransferSchema')) {
function waizEnsureTransferSchema(PDO $db): void {
    static $done = false;
    if ($done) return;
    $db->exec("
        CREATE TABLE IF NOT EXISTS waiz_transfer_tokens (
            token VARCHAR(64) NOT NULL,
            user_id INT(11) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            used_at DATETIME DEFAULT NULL,
            merged_into INT(11) DEFAULT NULL,
            PRIMARY KEY (token),
            KEY idx_wtt_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    if (!tableHasColumn($db, 'users', 'merged_into')) {
        try { $db->exec("ALTER TABLE users ADD COLUMN merged_into INT(11) DEFAULT NULL"); } catch (Throwable $e) {}
    }
    if (tableHasColumn($db, 'users', 'status')) {
        try { $db->exec("ALTER TABLE users MODIFY status ENUM('active','suspended','merged') NOT NULL DEFAULT 'active'"); } catch (Throwable $e) {}
    }
    $done = true;
}}

if (!function_exists('waizCreateTransferToken')) {
function waizCreateTransferToken(int $userId): string {
    $db = getDB();
    waizEnsureTransferSchema($db);
    // One active transfer per account: retire any prior unused tokens.
    $db->prepare("UPDATE waiz_transfer_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")->execute([$userId]);
    $token = bin2hex(random_bytes(12)); // 24 hex chars -> startapp 'xfer'+token = 28 chars
    $db->prepare("INSERT INTO waiz_transfer_tokens (token, user_id) VALUES (?, ?)")->execute([$token, $userId]);
    return $token;
}}

if (!function_exists('waizLookupTransferToken')) {
function waizLookupTransferToken(PDO $db, string $token): ?array {
    waizEnsureTransferSchema($db);
    $stmt = $db->prepare("SELECT * FROM waiz_transfer_tokens WHERE token = ? LIMIT 1");
    $stmt->execute([$token]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || !empty($row['used_at'])) return null;
    if (strtotime((string) $row['created_at']) < time() - 1800) return null; // 30-minute expiry
    return $row;
}}

if (!function_exists('waizMergeReferenceColumnsBestEffort')) {
function waizMergeReferenceColumnsBestEffort(PDO $db, int $sourceId, int $targetId): void {
    $map = [
        'support_messages' => ['sender_user_id'],
        'dashboard_activity_logs' => ['actor_user_id'],
        'waiz_bet_rooms' => ['creator_id', 'opponent_id', 'winner_id', 'ring_target_id'],
        'waiz_key_season_winners' => ['user_id'],
    ];
    foreach (waizUserIdTables($db) as $table) {
        $map[$table] = array_values(array_unique(array_merge($map[$table] ?? [], ['user_id'])));
    }
    foreach ($map as $table => $cols) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $table) || !tableExists($db, $table)) continue;
        foreach (array_unique($cols) as $col) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $col) || !tableHasColumn($db, $table, $col)) continue;
            try {
                $db->prepare("UPDATE IGNORE `$table` SET `$col` = ? WHERE `$col` = ?")->execute([$targetId, $sourceId]);
                if ($col === 'user_id') {
                    $db->prepare("DELETE FROM `$table` WHERE `$col` = ?")->execute([$sourceId]);
                }
            } catch (Throwable $e) {
                error_log("waizMergeReferenceColumnsBestEffort: {$table}.{$col}: " . $e->getMessage());
            }
        }
    }
}}

if (!function_exists('waizMergeUserAccounts')) {
function waizMergeUserAccounts(PDO $db, int $sourceId, int $targetId): array {
    if ($sourceId <= 0 || $targetId <= 0) return ['success' => false, 'msg' => 'Invalid accounts.'];
    if ($sourceId === $targetId) return ['success' => true, 'already' => true, 'msg' => 'This is already your account.'];

    $ownTx = false;
    try {
        if (!$db->inTransaction()) { $db->beginTransaction(); $ownTx = true; }

        // Lock both rows (lowest id first) to avoid deadlocks.
        $lock = $db->prepare("SELECT * FROM users WHERE id IN (?, ?) ORDER BY id FOR UPDATE");
        $lock->execute([min($sourceId, $targetId), max($sourceId, $targetId)]);
        $byId = [];
        foreach ($lock->fetchAll(PDO::FETCH_ASSOC) as $r) { $byId[(int) $r['id']] = $r; }
        $src = $byId[$sourceId] ?? null;
        $tgt = $byId[$targetId] ?? null;
        if (!$src || !$tgt) { if ($ownTx) $db->rollBack(); return ['success' => false, 'msg' => 'Account not found.']; }

        // Idempotent: this exact merge already happened.
        if (array_key_exists('merged_into', $src) && (int) $src['merged_into'] === $targetId) {
            if ($ownTx) $db->commit();
            return ['success' => true, 'already' => true, 'msg' => 'This account was already transferred.'];
        }
        if (!empty($src['merged_into'])) {
            if ($ownTx) $db->rollBack();
            return ['success' => false, 'msg' => 'This account was already transferred to a different account.'];
        }

        $hasEmail         = tableHasColumn($db, 'users', 'email');
        $hasGoogle        = tableHasColumn($db, 'users', 'google_id');
        $hasEmailVerified = tableHasColumn($db, 'users', 'email_verified');
        $hasPwSetup       = tableHasColumn($db, 'users', 'password_needs_setup');
        $hasPassword      = tableHasColumn($db, 'users', 'password');
        $srcEmail  = $hasEmail  ? trim((string) ($src['email'] ?? '')) : '';
        $tgtEmail  = $hasEmail  ? trim((string) ($tgt['email'] ?? '')) : '';
        $srcGoogle = $hasGoogle ? trim((string) ($src['google_id'] ?? '')) : '';
        $tgtGoogle = $hasGoogle ? trim((string) ($tgt['google_id'] ?? '')) : '';
        $carryEmail  = ($hasEmail  && $srcEmail !== ''  && $tgtEmail === '');
        $carryGoogle = ($hasGoogle && $srcGoogle !== '' && $tgtGoogle === '');

        $idSets = [];
        $idParams = [];
        if ($carryEmail) {
            $idSets[] = 'email = ?';
            $idParams[] = $srcEmail;
            if ($hasEmailVerified) {
                $idSets[] = 'email_verified = ?';
                $idParams[] = (int) ($src['email_verified'] ?? 0);
            }
        }
        if ($carryGoogle) {
            $idSets[] = 'google_id = ?';
            $idParams[] = $srcGoogle;
        }
        if (!empty($idSets) && $hasPassword) {
            $tgtNeedsPw = $hasPwSetup ? ((int) ($tgt['password_needs_setup'] ?? 0) === 1) : false;
            $srcHasPw = trim((string) ($src['password'] ?? '')) !== '';
            if ($tgtNeedsPw && $srcHasPw) {
                $idSets[] = 'password = ?';
                $idParams[] = $src['password'];
                if ($hasPwSetup) $idSets[] = 'password_needs_setup = 0';
            }
        }
        $clearSrc = [];
        if ($carryEmail) {
            $clearSrc[] = 'email = NULL';
            if ($hasEmailVerified) $clearSrc[] = 'email_verified = 0';
        }
        if ($carryGoogle) $clearSrc[] = 'google_id = NULL';
        if ($clearSrc) {
            $db->prepare("UPDATE users SET " . implode(', ', $clearSrc) . " WHERE id = ?")->execute([$sourceId]);
        }
        if ($idSets) {
            $idParams[] = $targetId;
            $db->prepare("UPDATE users SET " . implode(', ', $idSets) . " WHERE id = ?")->execute($idParams);
        }

        // Combine numeric balances onto the target row.
        $intCols = array_values(array_filter(['points', 'tokens', 'xp', 'brainpass'], static fn($c) => tableHasColumn($db, 'users', $c)));
        $decCols = array_values(array_filter(['waiz_cash'], static fn($c) => tableHasColumn($db, 'users', $c)));
        $mergedPoints   = (int) ($src['points'] ?? 0);
        $mergedWaizCash = isset($src['waiz_cash']) ? (float) $src['waiz_cash'] : 0.0;
        $sets = []; $params = [];
        foreach ($intCols as $c) { $sets[] = "`$c` = `$c` + ?"; $params[] = (int) ($src[$c] ?? 0); }
        foreach ($decCols as $c) { $sets[] = "`$c` = `$c` + ?"; $params[] = (float) ($src[$c] ?? 0); }

        // Carry the legacy single wallet only if the target has none. Since
        // users.wallet_number is usually UNIQUE, free it from the source before
        // assigning it to the target inside the same transaction.
        $carriedWalletNumber = false;
        if (tableHasColumn($db, 'users', 'wallet_number')) {
            $tgtHasWallet = trim((string) ($tgt['wallet_number'] ?? '')) !== '';
            $srcHasWallet = trim((string) ($src['wallet_number'] ?? '')) !== '';
            if (!$tgtHasWallet && $srcHasWallet) {
                $db->prepare("UPDATE users SET wallet_number = NULL, wallet_name = NULL WHERE id = ?")->execute([$sourceId]);
                $carriedWalletNumber = true;
                $sets[] = 'wallet_method = ?'; $params[] = $src['wallet_method'] ?? null;
                $sets[] = 'wallet_name = ?';   $params[] = $src['wallet_name'] ?? null;
                $sets[] = 'wallet_number = ?'; $params[] = $src['wallet_number'] ?? null;
            }
        }
        if ($sets) {
            $params[] = $targetId;
            $db->prepare("UPDATE users SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);
        }

        // Per-method wallets: copy any the target lacks, then drop the source's.
        // Best-effort — a wallet-table quirk must never abort the balance transfer.
        if (tableExists($db, 'user_wallets')) {
            try {
                $db->prepare("INSERT IGNORE INTO user_wallets (user_id, method, acc_name, acc_number, created_at)
                              SELECT ?, method, acc_name, acc_number, created_at FROM user_wallets WHERE user_id = ?")
                   ->execute([$targetId, $sourceId]);
                $db->prepare("DELETE FROM user_wallets WHERE user_id = ?")->execute([$sourceId]);
            } catch (Throwable $e) { error_log('waizMergeUserAccounts: wallet move failed: ' . $e->getMessage()); }
        }

        // Spin balance (best-effort).
        if (tableExists($db, 'user_spin_state')) {
            try {
                $sp = $db->prepare("SELECT spins, coins FROM user_spin_state WHERE user_id = ?");
                $sp->execute([$sourceId]);
                $srcSpinRow = $sp->fetch(PDO::FETCH_ASSOC) ?: [];
                $srcSpins = (int) ($srcSpinRow['spins'] ?? 0);
                $srcCoins = (float) ($srcSpinRow['coins'] ?? 0);
                if ($srcSpins > 0 || $srcCoins > 0) {
                    $db->prepare("INSERT INTO user_spin_state (user_id, spins, coins) VALUES (?, ?, ?)
                                  ON DUPLICATE KEY UPDATE spins = spins + VALUES(spins), coins = coins + VALUES(coins)")
                       ->execute([$targetId, $srcSpins, $srcCoins]);
                    $db->prepare("UPDATE user_spin_state SET spins = 0, coins = 0 WHERE user_id = ?")->execute([$sourceId]);
                }
            } catch (Throwable $e) { error_log('waizMergeUserAccounts: spin move failed: ' . $e->getMessage()); }
        }

        // Move account-owned records so history, claims, submissions, support, and
        // wallet/cash logs continue to appear under the Telegram Mini App account.
        $simpleUserTables = [
            'monetag_app_claims', 'earn_activity_log', 'earn_withdrawals',
            'level_max_requests', 'notifications', 'points_history', 'posts',
            'ranking_15day_results', 'ranking_history', 'ranking_participants',
            'redeem_transactions', 'support_messages', 'support_threads',
            'task_submissions', 'user_quiz_sessions', 'user_xp_log',
            'waiz_bet_answers', 'waiz_bet_chat', 'waiz_bet_transactions',
            'waiz_cash_progress', 'waiz_cash_transactions', 'waiz_code_claims',
            'waiz_deposits', 'waiz_email_broadcast_recipients',
            'withdrawal_proofs',
        ];
        foreach ($simpleUserTables as $table) {
            if (tableExists($db, $table) && tableHasColumn($db, $table, 'user_id')) {
                try {
                    $db->prepare("UPDATE `$table` SET user_id = ? WHERE user_id = ?")
                       ->execute([$targetId, $sourceId]);
                } catch (Throwable $e) {
                    error_log("waizMergeUserAccounts: could not move {$table}.user_id: " . $e->getMessage());
                }
            }
        }

        // Unique/composite per-user state tables need merge-or-drop handling.
        if (tableExists($db, 'user_rank_claims')) {
            try {
                $db->prepare("INSERT IGNORE INTO user_rank_claims (user_id, rank_key, claimed_at)
                              SELECT ?, rank_key, claimed_at FROM user_rank_claims WHERE user_id = ?")
                   ->execute([$targetId, $sourceId]);
                $db->prepare("DELETE FROM user_rank_claims WHERE user_id = ?")->execute([$sourceId]);
            } catch (Throwable $e) {
                error_log('waizMergeUserAccounts: rank claims move failed: ' . $e->getMessage());
            }
        }
        if (tableExists($db, 'user_daily_missions')) {
            try {
                $db->prepare("INSERT INTO user_daily_missions
                              (user_id, mission_date, checkin_done, exp_progress, correct_answers, waiz_codes, ad_watches, get_codes, last_ad_at, ads_watched, stars, claimed_mask, created_at, updated_at)
                              SELECT ?, mission_date, checkin_done, exp_progress, correct_answers, waiz_codes, ad_watches, get_codes, last_ad_at, ads_watched, stars, claimed_mask, created_at, updated_at
                              FROM user_daily_missions WHERE user_id = ?
                              ON DUPLICATE KEY UPDATE
                                checkin_done = GREATEST(checkin_done, VALUES(checkin_done)),
                                exp_progress = GREATEST(exp_progress, VALUES(exp_progress)),
                                correct_answers = GREATEST(correct_answers, VALUES(correct_answers)),
                                waiz_codes = GREATEST(waiz_codes, VALUES(waiz_codes)),
                                ad_watches = GREATEST(ad_watches, VALUES(ad_watches)),
                                get_codes = GREATEST(get_codes, VALUES(get_codes)),
                                ads_watched = GREATEST(ads_watched, VALUES(ads_watched)),
                                stars = GREATEST(stars, VALUES(stars)),
                                claimed_mask = claimed_mask | VALUES(claimed_mask),
                                updated_at = NOW()")
                   ->execute([$targetId, $sourceId]);
                $db->prepare("DELETE FROM user_daily_missions WHERE user_id = ?")->execute([$sourceId]);
            } catch (Throwable $e) {
                error_log('waizMergeUserAccounts: daily missions move failed: ' . $e->getMessage());
            }
        }
        if (tableExists($db, 'user_daily_ad_counts')) {
            try {
                $db->prepare("INSERT INTO user_daily_ad_counts (user_id, count_date, ad_count, updated_at)
                              SELECT ?, count_date, ad_count, updated_at FROM user_daily_ad_counts WHERE user_id = ?
                              ON DUPLICATE KEY UPDATE ad_count = ad_count + VALUES(ad_count), updated_at = NOW()")
                   ->execute([$targetId, $sourceId]);
                $db->prepare("DELETE FROM user_daily_ad_counts WHERE user_id = ?")->execute([$sourceId]);
            } catch (Throwable $e) {
                error_log('waizMergeUserAccounts: daily ad counts move failed: ' . $e->getMessage());
            }
        }

        // Re-point the source's downline to the target (best-effort).
        try {
        if (tableHasColumn($db, 'users', 'referred_by')) {
            $db->prepare("UPDATE users SET referred_by = ? WHERE referred_by = ? AND id <> ?")
               ->execute([$targetId, $sourceId, $targetId]);
        }
        if (tableExists($db, 'referrals')) {
            foreach (['referrer_id', 'referred_id'] as $col) {
                if (tableHasColumn($db, 'referrals', $col)) {
                    $db->prepare("UPDATE referrals SET `$col` = ? WHERE `$col` = ? AND referrer_id <> referred_id")
                       ->execute([$targetId, $sourceId]);
                }
            }
            if (tableHasColumn($db, 'referrals', 'referrer_id') && tableHasColumn($db, 'referrals', 'referred_id')) {
                $db->prepare("DELETE FROM referrals WHERE referrer_id = referred_id")->execute();
            }
        }
        } catch (Throwable $e) { error_log('waizMergeUserAccounts: downline move failed: ' . $e->getMessage()); }
        if (tableExists($db, 'referral_level_rewards')) {
            foreach (['referrer_id', 'referred_id'] as $col) {
                if (tableHasColumn($db, 'referral_level_rewards', $col)) {
                    try {
                        $db->prepare("UPDATE IGNORE referral_level_rewards SET `$col` = ? WHERE `$col` = ?")
                           ->execute([$targetId, $sourceId]);
                    } catch (Throwable $e) {}
                }
            }
            if (tableHasColumn($db, 'referral_level_rewards', 'referrer_id') && tableHasColumn($db, 'referral_level_rewards', 'referred_id')) {
                $db->prepare("DELETE FROM referral_level_rewards WHERE referrer_id = referred_id")->execute();
            }
        }
        if (tableExists($db, 'dashboard_activity_logs') && tableHasColumn($db, 'dashboard_activity_logs', 'actor_user_id')) {
            try {
                $db->prepare("UPDATE dashboard_activity_logs SET actor_user_id = ? WHERE actor_user_id = ?")
                   ->execute([$targetId, $sourceId]);
            } catch (Throwable $e) { error_log('waizMergeUserAccounts: activity-log move failed: ' . $e->getMessage()); }
        }
        waizMergeReferenceColumnsBestEffort($db, $sourceId, $targetId);

        // Deactivate the source so it can never earn or be reused.
        $deact = ['merged_into = ?', 'status = ?', 'last_seen = NOW()'];
        $deactParams = [$targetId, 'merged'];
        foreach (array_merge($intCols, $decCols) as $c) { $deact[] = "`$c` = 0"; }
        if (tableHasColumn($db, 'users', 'wallet_number') && !$carriedWalletNumber) { $deact[] = 'wallet_number = NULL'; $deact[] = 'wallet_name = NULL'; }
        foreach (['telegram_id', 'tg_user_id'] as $c) { if (tableHasColumn($db, 'users', $c)) { $deact[] = "`$c` = NULL"; } }
        if (tableHasColumn($db, 'users', 'email')) { $deact[] = 'email = NULL'; }
        if (tableHasColumn($db, 'users', 'google_id')) { $deact[] = 'google_id = NULL'; }
        if (tableHasColumn($db, 'users', 'auth_provider')) { $deact[] = "auth_provider = 'merged'"; }
        if (tableHasColumn($db, 'users', 'password')) { $deact[] = 'password = ?'; $deactParams[] = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT); }
        $deactParams[] = $sourceId;
        $db->prepare("UPDATE users SET " . implode(', ', $deact) . " WHERE id = ?")->execute($deactParams);
        try {
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$sourceId]);
        } catch (Throwable $e) {
            error_log('waizMergeUserAccounts: source user row kept as merged: ' . $e->getMessage());
        }

        if ($ownTx) $db->commit();

        // Best-effort audit trail.
        if ($mergedWaizCash > 0 && function_exists('insertWaizCashTransaction')) {
            try { insertWaizCashTransaction($db, $targetId, $mergedWaizCash, 'transfer_merge', 'Merged from account #' . $sourceId); } catch (Throwable $e) {}
        }

        return [
            'success' => true,
            'msg' => 'Account transferred. Your balances were combined.',
            'source_id' => $sourceId,
            'merged_points' => $mergedPoints,
            'merged_waiz_cash' => $mergedWaizCash,
        ];
    } catch (Throwable $e) {
        if ($ownTx && $db->inTransaction()) { $db->rollBack(); }
        error_log('waizMergeUserAccounts error: ' . $e->getMessage());
        return ['success' => false, 'msg' => 'Could not transfer the account. Please try again.'];
    }
}}

if (!function_exists('waizMergeLegacyAccountIntoMiniApp')) {
function waizMergeLegacyAccountIntoMiniApp(int $sourceId, int $targetUserId): array {
    if ($sourceId <= 0 || $targetUserId <= 0) return ['success' => false, 'msg' => 'Invalid accounts.'];
    $legacy = getDB();
    $mini = getMiniAppDB();
    if (!$mini) return ['success' => false, 'msg' => 'Could not reach the Telegram Mini App account right now. Please try again.'];

    try {
        $legacy->beginTransaction();
        $srcStmt = $legacy->prepare("SELECT * FROM users WHERE id = ? FOR UPDATE");
        $srcStmt->execute([$sourceId]);
        $src = $srcStmt->fetch(PDO::FETCH_ASSOC);
        if (!$src) {
            $legacy->rollBack();
            return ['success' => false, 'msg' => 'Old account not found.'];
        }
        if (!empty($src['merged_into']) || strtolower((string) ($src['status'] ?? '')) === 'merged') {
            $legacy->rollBack();
            return ['success' => true, 'already' => true, 'msg' => 'This account was already transferred.'];
        }

        $targetStmt = $mini->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $targetStmt->execute([$targetUserId]);
        $target = $targetStmt->fetch(PDO::FETCH_ASSOC);
        if (!$target) {
            $legacy->rollBack();
            return ['success' => false, 'msg' => 'Telegram Mini App account not found. Open the Mini App once, then try again.'];
        }

        $mergedPoints = (int) ($src['points'] ?? 0);
        $mergedWaizCash = (float) ($src['waiz_cash'] ?? 0);
        $mergedXp = (int) ($src['xp'] ?? 0);
        $mergedBrainpass = (int) ($src['brainpass'] ?? 0);
        $mergedTokens = (int) ($src['tokens'] ?? 0);

        $sets = [];
        $params = [];
        foreach (['points' => $mergedPoints, 'xp' => $mergedXp, 'brainpass' => $mergedBrainpass, 'tokens' => $mergedTokens] as $col => $value) {
            if (tableHasColumn($mini, 'users', $col)) {
                $sets[] = "`$col` = `$col` + ?";
                $params[] = $value;
            }
        }
        if (tableHasColumn($mini, 'users', 'waiz_cash')) {
            $sets[] = "waiz_cash = waiz_cash + ?";
            $params[] = $mergedWaizCash;
        }
        if (tableHasColumn($mini, 'users', 'wallet_number') && trim((string) ($target['wallet_number'] ?? '')) === '' && trim((string) ($src['wallet_number'] ?? '')) !== '') {
            $sets[] = 'wallet_method = ?'; $params[] = $src['wallet_method'] ?? null;
            $sets[] = 'wallet_name = ?'; $params[] = $src['wallet_name'] ?? null;
            $sets[] = 'wallet_number = ?'; $params[] = $src['wallet_number'] ?? null;
        }
        if ($sets) {
            $params[] = $targetUserId;
            $mini->prepare("UPDATE users SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);
        }

        if (tableExists($mini, 'points_history') && tableHasColumn($mini, 'points_history', 'user_id')) {
            try {
                $mini->prepare("
                    INSERT INTO points_history (user_id, source, points, status, reason_detail, created_at)
                    VALUES (?, 'Legacy Account Transfer', ?, 'success', ?, NOW())
                ")->execute([$targetUserId, $mergedPoints, 'Transferred from old account #' . $sourceId]);
            } catch (Throwable $e) {}
        }
        if ($mergedWaizCash > 0 && function_exists('insertWaizCashTransaction')) {
            try { insertWaizCashTransaction($mini, $targetUserId, $mergedWaizCash, 'transfer_merge', 'Transferred from old account #' . $sourceId); } catch (Throwable $e) {}
        }

        $copyTables = array_values(array_unique(array_merge(
            ['redeem_transactions', 'points_history', 'waiz_cash_transactions'],
            array_intersect(waizUserIdTables($legacy), waizUserIdTables($mini))
        )));
        $copiedTables = [];
        foreach ($copyTables as $table) {
            if (!tableExists($legacy, $table) || !tableExists($mini, $table) || !tableHasColumn($legacy, $table, 'user_id') || !tableHasColumn($mini, $table, 'user_id')) continue;
            try {
                $rows = $legacy->prepare("SELECT * FROM `$table` WHERE user_id = ?");
                $rows->execute([$sourceId]);
                $copiedAny = false;
                foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    unset($row['id']);
                    $row['user_id'] = $targetUserId;
                    $cols = array_values(array_filter(array_keys($row), static fn($c) => tableHasColumn($mini, $table, $c)));
                    if (!$cols) continue;
                    $placeholders = implode(',', array_fill(0, count($cols), '?'));
                    $colSql = implode(',', array_map(static fn($c) => "`$c`", $cols));
                    $vals = array_map(static fn($c) => $row[$c], $cols);
                    $mini->prepare("INSERT IGNORE INTO `$table` ($colSql) VALUES ($placeholders)")->execute($vals);
                    $copiedAny = true;
                }
                if ($copiedAny) $copiedTables[] = $table;
            } catch (Throwable $e) {
                error_log("waizMergeLegacyAccountIntoMiniApp: could not copy {$table}: " . $e->getMessage());
            }
        }

        waizDeleteUserRowsBestEffort($legacy, $sourceId, $copyTables);

        $deact = ['merged_into = ?', 'status = ?', 'last_seen = NOW()'];
        $deactParams = [$targetUserId, 'merged'];
        foreach (['points', 'tokens', 'xp', 'brainpass', 'waiz_cash'] as $col) {
            if (tableHasColumn($legacy, 'users', $col)) $deact[] = "`$col` = 0";
        }
        if (tableHasColumn($legacy, 'users', 'wallet_number')) {
            $deact[] = 'wallet_number = NULL';
            if (tableHasColumn($legacy, 'users', 'wallet_name')) $deact[] = 'wallet_name = NULL';
        }
        if (tableHasColumn($legacy, 'users', 'email')) $deact[] = 'email = NULL';
        if (tableHasColumn($legacy, 'users', 'google_id')) $deact[] = 'google_id = NULL';
        if (tableHasColumn($legacy, 'users', 'auth_provider')) $deact[] = "auth_provider = 'merged'";
        if (tableHasColumn($legacy, 'users', 'password')) { $deact[] = 'password = ?'; $deactParams[] = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT); }
        $deactParams[] = $sourceId;
        $legacy->prepare("UPDATE users SET " . implode(', ', $deact) . " WHERE id = ?")->execute($deactParams);
        try {
            $legacy->prepare("DELETE FROM users WHERE id = ?")->execute([$sourceId]);
        } catch (Throwable $e) {
            error_log('waizMergeLegacyAccountIntoMiniApp: old user row kept as merged: ' . $e->getMessage());
        }
        $legacy->commit();

        return [
            'success' => true,
            'msg' => 'Account transferred. Your balances and available history were combined in the Telegram Mini App.',
            'source_id' => $sourceId,
            'merged_points' => $mergedPoints,
            'merged_waiz_cash' => $mergedWaizCash,
        ];
    } catch (Throwable $e) {
        if ($legacy->inTransaction()) $legacy->rollBack();
        error_log('waizMergeLegacyAccountIntoMiniApp error: ' . $e->getMessage());
        return ['success' => false, 'msg' => 'Could not transfer the account. Please try again.'];
    }
}}

if (!function_exists('waizRedeemTransferToken')) {
function waizRedeemTransferToken(string $token, int $targetUserId): array {
    $token = preg_replace('/[^a-f0-9]/i', '', $token);
    if ($token === '' || $targetUserId <= 0) return ['success' => false, 'msg' => 'Invalid transfer link.'];
    $db = getDB();
    $row = waizLookupTransferToken($db, $token);
    if (!$row) return ['success' => false, 'msg' => 'This transfer link has expired or was already used.'];
    $res = waizMergeUserAccounts($db, (int) $row['user_id'], $targetUserId);
    if (!empty($res['success'])) {
        $db->prepare("UPDATE waiz_transfer_tokens SET used_at = NOW(), merged_into = ? WHERE token = ?")
           ->execute([$targetUserId, $token]);
    }
    return $res;
}}

if (!function_exists('waizUserIdTables')) {
function waizUserIdTables(PDO $db): array {
    $tables = [];
    try {
        $stmt = $db->query('SHOW TABLES');
        foreach ($stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [] as $table) {
            $table = (string) $table;
            if ($table !== 'users' && tableHasColumn($db, $table, 'user_id')) {
                $tables[] = $table;
            }
        }
    } catch (Throwable $e) {}
    return $tables;
}}

if (!function_exists('waizDeleteUserRowsBestEffort')) {
function waizDeleteUserRowsBestEffort(PDO $db, int $userId, array $tables): void {
    foreach (array_unique($tables) as $table) {
        if ($table === 'users' || !tableExists($db, $table) || !tableHasColumn($db, $table, 'user_id')) continue;
        try {
            $db->prepare("DELETE FROM `$table` WHERE user_id = ?")->execute([$userId]);
        } catch (Throwable $e) {
            error_log("waizDeleteUserRowsBestEffort: {$table}: " . $e->getMessage());
        }
    }
}}

if (!function_exists('waizApplyTransferFromInitData')) {
function waizApplyTransferFromInitData(string $initData, int $targetUserId): ?array {
    if ($initData === '' || $targetUserId <= 0 || !function_exists('verifyTelegramMiniAppInitData')) return null;
    $verified = verifyTelegramMiniAppInitData($initData);
    if (empty($verified['success'])) return null;
    $sp = trim((string) ($verified['start_param'] ?? ''));
    if (stripos($sp, 'xfer') !== 0) return null;
    return waizRedeemTransferToken(substr($sp, 4), $targetUserId);
}}

// Weekly + Monthly Rankings (they replaced the Weekly Keys Ranking on 2026-09-11).
require_once __DIR__ . '/shared/learnify-rankings.php';
?>

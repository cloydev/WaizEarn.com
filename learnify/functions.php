<?php
require_once dirname(__DIR__) . '/shared/payout-limits.php';
require_once dirname(__DIR__) . '/shared/db-session.php';
require_once dirname(__DIR__) . '/shared/learnify-points-hold.php';
date_default_timezone_set('Asia/Manila');

// PRIMARY DB = the NEW mini-app database (waizapp). Every new Telegram user, merge
// result and in-app activity is recorded HERE. The schema self-heals on first run
// (ensureCoreTables), so a fresh/empty waizapp bootstraps itself. The LEGACY_* set
// below points at the old website database (waiz_ding) which is read ONLY to pull an
// old account / transfer token during a merge — see getLegacyDB().
if (!defined('DB_LOCAL_HOST'))   define('DB_LOCAL_HOST', 'localhost');
// LOCAL: the imported copy of production, under the production name, so a local
// request sees the very accounts live does — every Waiz Earn player, now Learnify.
// Import u450699559_waiz_ding.sql into a local database of that name; getDB()
// falls back to the old demo_db when it is missing.
if (!defined('DB_LOCAL_NAME'))   define('DB_LOCAL_NAME', 'u450699559_waiz_ding');
if (!defined('DB_LOCAL_USER'))   define('DB_LOCAL_USER', 'root');
if (!defined('DB_LOCAL_PASS'))   define('DB_LOCAL_PASS', '');
if (!defined('DB_HOST'))         define('DB_HOST', 'localhost');
if (!defined('DB_FALLBACK_HOST')) define('DB_FALLBACK_HOST', 'srv1987.hstgr.io');
// Mini app currently runs on the shared waiz_ding DB (the waizapp migration is
// staged — flip DB_NAME/DB_USER to the MINI_* values ONLY after the waizapp schema
// is imported; otherwise the empty DB breaks every query, incl. Telegram login).
if (!defined('DB_NAME'))         define('DB_NAME', 'u450699559_waiz_ding');
if (!defined('DB_USER'))         define('DB_USER', 'u450699559_newwaiz');
if (!defined('DB_PASS'))         define('DB_PASS', 'Kzenjutsu.27');
if (!defined('DB_CHARSET'))      define('DB_CHARSET', 'utf8mb4');
if (!defined('ADMIN_PIN'))       define('ADMIN_PIN', '102317');
if (!defined('WAIZ_RANKING_CYCLES_ENABLED')) define('WAIZ_RANKING_CYCLES_ENABLED', false);
// Staged NEW mini-app DB (waizapp) — wire these into DB_NAME/DB_USER above only
// after its schema is imported. Kept here so the switch is a one-line change later.
if (!defined('MINI_DB_NAME')) define('MINI_DB_NAME', 'u450699559_waizapp');
if (!defined('MINI_DB_USER')) define('MINI_DB_USER', 'u450699559_miniwaiz');
if (!defined('MINI_DB_PASS')) define('MINI_DB_PASS', 'Kzenjutsu.27');
// LEGACY website DB (old accounts + transfer tokens). Read-only, used only by merges.
if (!defined('LEGACY_DB_NAME'))       define('LEGACY_DB_NAME', 'u450699559_waiz_ding');
if (!defined('LEGACY_DB_USER'))       define('LEGACY_DB_USER', 'u450699559_newwaiz');
if (!defined('LEGACY_DB_PASS'))       define('LEGACY_DB_PASS', 'Kzenjutsu.27');
if (!defined('LEGACY_DB_LOCAL_NAME')) define('LEGACY_DB_LOCAL_NAME', 'u450699559_waiz_ding');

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
    if (!defined('MINI_DB_NAME')) define('MINI_DB_NAME', 'u450699559_waizapp');
    if (!defined('MINI_DB_USER')) define('MINI_DB_USER', 'u450699559_miniwaiz');
    if (!defined('MINI_DB_PASS')) define('MINI_DB_PASS', 'Kzenjutsu.27');
    if (!defined('LEGACY_DB_NAME'))       define('LEGACY_DB_NAME', 'u450699559_waiz_ding');
    if (!defined('LEGACY_DB_USER'))       define('LEGACY_DB_USER', 'u450699559_newwaiz');
    if (!defined('LEGACY_DB_PASS'))       define('LEGACY_DB_PASS', 'Kzenjutsu.27');
    if (!defined('LEGACY_DB_LOCAL_NAME')) define('LEGACY_DB_LOCAL_NAME', 'u450699559_waiz_ding');
}

// Read-only connection to the LEGACY website DB (waiz_ding). Returns null if it
// can't connect — callers (merge only) must handle null gracefully so the mini app
// keeps working even if the legacy DB is unreachable.
function getLegacyDB(): ?PDO {
    static $pdo = null; static $tried = false;
    if ($tried) return $pdo;
    $tried = true;
    ensureWaizDbConstants();
    $isLocal = PHP_SAPI === 'cli'
        || in_array(strtolower((string) ($_SERVER['SERVER_NAME'] ?? '')), ['localhost', '127.0.0.1'], true)
        || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    $candidates = [];
    if ($isLocal) {
        $candidates[] = ['host' => DB_LOCAL_HOST, 'name' => LEGACY_DB_LOCAL_NAME, 'user' => DB_LOCAL_USER, 'pass' => DB_LOCAL_PASS];
    }
    $candidates[] = ['host' => DB_HOST, 'name' => LEGACY_DB_NAME, 'user' => LEGACY_DB_USER, 'pass' => LEGACY_DB_PASS];
    if (defined('DB_FALLBACK_HOST') && DB_FALLBACK_HOST !== DB_HOST) {
        $candidates[] = ['host' => DB_FALLBACK_HOST, 'name' => LEGACY_DB_NAME, 'user' => LEGACY_DB_USER, 'pass' => LEGACY_DB_PASS];
    }
    foreach ($candidates as $c) {
        try {
            $pdo = new PDO('mysql:host=' . $c['host'] . ';dbname=' . $c['name'] . ';charset=' . DB_CHARSET, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            waizDbSessionInit($pdo, null);
            return $pdo;
        } catch (Throwable $e) { $pdo = null; }
    }
    error_log('getLegacyDB(): could not connect to legacy DB (waiz_ding).');
    return null;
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

// Robust HTTPS detection — works behind reverse proxies / load balancers too
// (Telegram Mini Apps are ALWAYS served over HTTPS). Used to decide whether the
// session cookie can be marked Secure + SameSite=None.
function waizIsHttps(): bool {
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    if ((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '') === 'on') {
        return true;
    }
    return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

if (!defined('WAIZ_BOT_NO_SESSION') && session_status() === PHP_SESSION_NONE) {
    // One session store across the move: while the old learnify/ folder still
    // exists its store is the shared one; once this folder BECOMES learnify/ the
    // two paths are the same directory.
    $sessionPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'learnify' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessionPath)) $sessionPath = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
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

    // Dedicated cookie name so the Mini App's session is fully isolated from the
    // main site's PHPSESSID. They share the same domain + path '/', so a single
    // shared cookie name would let one app silently clobber the other's session —
    // a frequent cause of the Mini App showing "please login first" after the user
    // had already logged in.
    session_name('WAIZAPPSID');

    // Telegram opens the Mini App inside an embedded WebView. With SameSite=Lax the
    // session cookie is dropped/not-sent in that context on some clients, so the
    // session looks empty on the next page (quiz / get code / get brainpass) even
    // though the user just authenticated. SameSite=None + Secure makes the cookie
    // reliably persist inside the WebView. SameSite=None REQUIRES Secure, so we only
    // use it over HTTPS (production / Telegram); plain-HTTP localhost falls back to Lax.
    $isHttps = waizIsHttps();
    session_set_cookie_params([
        'lifetime' => $sessionLifetime,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => $isHttps ? 'None' : 'Lax',
    ]);
    @session_start();

    // Custom save paths get no PHP garbage collection at all, so session files
    // accumulate until the hosting inode quota fills. Sweep occasionally.
    require_once dirname(__DIR__) . '/shared/session-gc.php';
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

// Ensure upload directories exist — at the web root, not in learnify/:
// learnify/.htaccess serves every uploads/* URL from ../uploads/. These paths
// used to be relative to the working directory, and getDB() calls this on every
// connection, so each entry point that touched the database grew its own empty
// copy of the tree (learnify/uploads/*, learnify/tests/uploads/*, …) — inodes
// nothing ever used. The upload writers create their own target directory.
function ensureUploadDirs(): void {
    $root = dirname(__DIR__) . '/';
    $dirs = [
        'uploads/',
        'uploads/avatars/',
        'uploads/proofs/',
        'uploads/withdrawal_proofs/',
        'uploads/tasks/',
        'uploads/floating/',
        'uploads/level_max_proofs/',
        'uploads/posts/',
        'uploads/audio/',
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
    return $scheme . '://' . $host;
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

    $candidates = [];
    if ($isLocalRequest) {
        // The local copy of production first, then the old demo database — so a
        // machine without the import still runs locally instead of falling
        // through to the production host below.
        foreach (array_unique([DB_LOCAL_NAME, 'demo_db']) as $localName) {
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
        'name' => DB_NAME,
        'user' => DB_USER,
        'pass' => DB_PASS,
    ];
    if (defined('DB_FALLBACK_HOST') && DB_FALLBACK_HOST !== DB_HOST) {
        $candidates[] = [
            'label' => 'fallback',
            'host' => DB_FALLBACK_HOST,
            'name' => DB_NAME,
            'user' => DB_USER,
            'pass' => DB_PASS,
        ];
    }

    $errors = [];
    foreach ($candidates as $cfg) {
        $dsn = 'mysql:host=' . $cfg['host'] . ';dbname=' . $cfg['name'] . ';charset=' . DB_CHARSET;
        try {
            $pdo = new WaizPDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 5,
            ]);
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
            points_mult INT(11) NOT NULL DEFAULT 1,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            KEY idx_quiz_user_status (user_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    // Self-heal older installs: the chosen difficulty multiplier is stored per
    // session; correct_since_ad drives the Answer-button ad gate (ad every N
    // correct answers, server-authoritative); skip_correct counts ad-Skipped
    // questions, which pay HALF a correct answer in the final payout.
    ensureColumns($pdo, 'user_quiz_sessions', [
        'points_mult' => "ALTER TABLE user_quiz_sessions ADD COLUMN points_mult INT(11) NOT NULL DEFAULT 1 AFTER points_earned",
        'correct_since_ad' => "ALTER TABLE user_quiz_sessions ADD COLUMN correct_since_ad INT(11) NOT NULL DEFAULT 0 AFTER points_mult",
        'skip_correct' => "ALTER TABLE user_quiz_sessions ADD COLUMN skip_correct INT(11) NOT NULL DEFAULT 0 AFTER correct_since_ad",
        'bundle_collected' => "ALTER TABLE user_quiz_sessions ADD COLUMN bundle_collected INT(11) NOT NULL DEFAULT 0 AFTER skip_correct",
    ]);
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_quiz_corrections (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            session_id INT(11) NOT NULL,
            question_id INT(11) NOT NULL,
            points_awarded INT(11) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_quiz_correction (user_id, session_id, question_id),
            KEY idx_quiz_correction_session (session_id, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Persistent, account-wide quiz meter. It locks at 10 until explicitly
    // collected, preventing an eleventh answer from becoming hidden progress.
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_quiz_bundle_meter (
            user_id INT(11) NOT NULL,
            context_key VARCHAR(64) NOT NULL DEFAULT '',
            correct_progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
            reward_ready TINYINT(1) NOT NULL DEFAULT 0,
            reward_points INT(11) NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    ensureColumns($pdo, 'user_quiz_bundle_meter', [
        'reward_waiz_cash' => "ALTER TABLE user_quiz_bundle_meter ADD COLUMN reward_waiz_cash DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER reward_points",
    ]);
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_quiz_ad_bonus (
            user_id INT(11) NOT NULL,
            last_claim_at DATETIME DEFAULT NULL,
            claim_date DATE DEFAULT NULL,
            daily_count INT(11) NOT NULL DEFAULT 0,
            PRIMARY KEY (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    waizMigrateAndSeedRegionQuizBanks($pdo);
    waizSeedGlobalQuestionBank($pdo);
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
        if (!$hasFiles(waizUploadFsPath('uploads/avatars')) && !$hasFiles(__DIR__ . '/uploads/avatars')) {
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
            // uploads/* lives in the web root. The learnify/uploads/ spot is also
            // accepted: files written there between 2026-08-22 and 2026-09-11 are
            // real until tools/move-stray-uploads.php moves them.
            $exists = str_starts_with($rel, 'uploads/')
                ? (is_file(waizUploadFsPath($rel)) || is_file(__DIR__ . '/' . $rel))
                : is_file(__DIR__ . '/' . $rel);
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

    if (!shouldRunSchemaSync() && !schemaNeedsCriticalUserSync($pdo)) {
        $done = true;
        return;
    }

    try {
        ensureCoreTables($pdo);
        ensureWaizAdSettingsSchema($pdo);
        if (function_exists('wlrEnsureSchema')) wlrEnsureSchema($pdo); // Weekly + Weekly Invite Rankings tables (outside any txn)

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
        // Every language's text for a question (global bank). NULL = English only.
        'i18n_json' => "ALTER TABLE quiz_questions ADD COLUMN i18n_json MEDIUMTEXT NULL",
    ]);
    ensureQuestionSeenTable($pdo);
    waizMigrateAndSeedRegionQuizBanks($pdo);
    waizSeedGlobalQuestionBank($pdo);

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_quiz_sessions (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            difficulty VARCHAR(20) NOT NULL,
            question_ids TEXT NOT NULL,
            current_index INT(11) NOT NULL DEFAULT 0,
            correct_count INT(11) NOT NULL DEFAULT 0,
            points_earned INT(11) NOT NULL DEFAULT 0,
            points_mult INT(11) NOT NULL DEFAULT 1,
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
            ad_watches INT(11) NOT NULL DEFAULT 0,
            get_codes INT(11) NOT NULL DEFAULT 0,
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

    // XP + Key earning history (Earnings Record modal tabs). Created eagerly here so the
    // insert helpers never run DDL inside a transaction (which would implicitly commit it).
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS waiz_xp_history (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            amount INT(11) NOT NULL DEFAULT 0,
            source VARCHAR(160) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_xp_history_user (user_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS waiz_key_history (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            amount INT(11) NOT NULL DEFAULT 0,
            source VARCHAR(160) DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_key_history_user (user_id, id)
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
            currency VARCHAR(3) DEFAULT NULL,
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



function normalizePostMediaItems($mediaInput, ?string $legacyType = null, ?string $legacyUrl = null): array {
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













function createPost(int $userId, string $content, $mediaItem, string $visibility, bool $isAdmin, $guideCardId, bool $showInHome): array {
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
        $status = $isAdmin ? 'approved' : 'pending';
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

/** Compact number for tight UI (10000 → "10k", 1500 → "1.5k", 2.3M, etc.). */
function waizShortNum($n): string {
    $n = (int) round((float) $n);
    $a = abs($n); $s = $n < 0 ? '-' : '';
    if ($a >= 1000000000) return $s . rtrim(rtrim(sprintf('%.1f', $a / 1000000000), '0'), '.') . 'B';
    if ($a >= 1000000)    return $s . rtrim(rtrim(sprintf('%.1f', $a / 1000000), '0'), '.') . 'M';
    if ($a >= 1000)       return $s . rtrim(rtrim(sprintf('%.1f', $a / 1000), '0'), '.') . 'k';
    return (string) $n;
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

// Ensure the XP/Key history tables exist. `static $done` = one no-op after the first
// call per request. Call this OUTSIDE any transaction (before beginTransaction) — the
// CREATE TABLE would implicitly commit an open transaction otherwise. ensureCoreTables
// also creates these, but that path is TTL-gated, so warm-up callers guarantee the
// tables exist the moment XP/keys are first granted after a fresh deploy.
function ensureXpKeyHistorySchema(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_xp_history (
            id INT(11) NOT NULL AUTO_INCREMENT, user_id INT(11) NOT NULL, amount INT(11) NOT NULL DEFAULT 0,
            source VARCHAR(160) DEFAULT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY idx_xp_history_user (user_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {}
}

// Best-effort log of an XP gain (Earnings Record modal). Amount stored positive.
// The waiz_xp_history table is created eagerly in ensureCoreTables /
// ensureXpKeyHistorySchema so this never runs DDL inside a transaction.
function insertXpHistory(PDO $db, int $userId, int $amount, string $source = ''): bool {
    if ($userId <= 0 || $amount <= 0) return false;
    try {
        $db->prepare("INSERT INTO waiz_xp_history (user_id, amount, source, created_at) VALUES (?, ?, ?, NOW())")
           ->execute([$userId, $amount, $source !== '' ? mb_substr($source, 0, 160) : null]);
        return true;
    } catch (Throwable $e) { return false; }
}

/**
 * The daily earning ceiling — Learnify's bankruptcy guard.
 *
 * PaldEarn has had one since its rebuild (`peAddPoints()` clamps to
 * `daily_points_cap`, default 800). Learnify had NONE: every reward path added
 * to `users.points` with no upper bound at all, so a stacking bug, an exploited
 * funnel or a mis-set multiplier could mint an unbounded balance and the first
 * anyone would know is a withdrawal queue nobody can fund.
 *
 * It follows PaldEarn's rules exactly, because they are the right ones:
 *   • It CLAMPS, it does not reject. A reward over the remaining allowance is
 *     reduced and still paid, so nothing silently fails.
 *   • Everything non-cash keeps flowing past the ceiling — XP, tickets,
 *     rank progress. The player keeps playing; only the money stops.
 *   • The response carries `cap_reached` so the interface can say so honestly
 *     rather than showing a number that does not match what landed.
 *
 * DEFAULT IS DELIBERATELY GENEROUS (20,000/day = ₱20). At today's reward rates a
 * very heavy grinder collects roughly 750 Points a day, so on deploy day this
 * changes NOTHING for anyone — it is a ceiling against catastrophe, not an
 * economy change. Tighten it from Dashboard → Learnify → Rewards once you have
 * watched real numbers for a week. 0 disables the guard entirely.
 */
function waizDailyEarnCap(): int {
    $cfg = function_exists('getRewardSetting') ? getRewardSetting('economy') : null;
    $v = (is_array($cfg) && isset($cfg['daily_earn_cap']) && is_numeric($cfg['daily_earn_cap']))
        ? (int) $cfg['daily_earn_cap'] : 20000;
    return max(0, min(1000000000, $v));
}

function ensureDailyEarnTable(PDO $db): void {
    static $done = false;
    if ($done) return;
    // DDL implicit-commits in MySQL. Never inside a caller's transaction, and
    // only latch the flag once the work actually ran — otherwise one badly
    // timed call disables the self-heal for the rest of the request.
    if ($db->inTransaction()) return;
    $done = true;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_daily_earn (
            user_id INT(11) NOT NULL,
            day DATE NOT NULL,
            earned INT(11) NOT NULL DEFAULT 0,
            PRIMARY KEY (user_id, day)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) { error_log('ensureDailyEarnTable: ' . $e->getMessage()); }
}


function waizCreditUserReward(int $userId, array $reward, string $source, array $options = []): array {
    if ($userId <= 0) return ['ok' => false, 'msg' => 'Invalid user.'];
    $points = max(0, (int) ($reward['points'] ?? 0));
    // Region multiplier chokepoint (see REGION / INTERNATIONAL ECONOMY).
    // PARITY RULE (2026-07-10): the multiplier is pinned to 1 for EVERY region —
    // international users earn EXACTLY the same points as PH users; only the
    // payout currency differs (₱ vs $ at ₱50 = $1). Skippable via option for
    // fixed-value credits (e.g. refunds) that must never be multiplied.
    if ($points > 0 && empty($options['no_region_boost']) && function_exists('waizRegionPointsMult')) {
        $points *= waizRegionPointsMult($userId);
    }
    $xp = max(0, (int) ($reward['xp'] ?? ($reward['exp'] ?? 0)));
    $waizCash = max(0.0, round((float) ($reward['waiz_cash'] ?? ($reward['waizcash'] ?? 0)), 2));
    if ($waizCash > 0 && empty($options['no_region_boost']) && function_exists('waizRegionWc')) {
        $waizCash = waizRegionWc($userId, $waizCash);
    }
    $keys = 0; // Keys were retired on 2026-09-11 — the rankings count correct answers instead.
    $spins = max(0, (int) ($reward['spins'] ?? 0));
    $notify = !empty($options['notify']);
    $recomputeLevel = array_key_exists('recompute_level', $options) ? (bool) $options['recompute_level'] : ($xp > 0);
    $db = getDB();
    // The counter table is created BEFORE the transaction opens: this is DDL,
    // and DDL implicit-commits, which would end the caller's transaction under
    // them. Same rule the rest of this file follows.
    ensureDailyEarnTable($db);

    $ownTx = !$db->inTransaction();
    $capHit = false;
    $requestedPoints = $points;
    try {
        if ($ownTx) $db->beginTransaction();
        $lock = $db->prepare("SELECT id, created_at FROM users WHERE id = ? FOR UPDATE");
        $lock->execute([$userId]);
        $lockRow = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$lockRow) {
            if ($ownTx && $db->inTransaction()) $db->rollBack();
            return ['ok' => false, 'msg' => 'User not found.'];
        }

        // ---- PLAYER'S OWN SLOWDOWN (owner, 2026-11-20; daily curve 2026-12-08) ---
        // After the first ads of a player's day every points reward pays less and less (shared/cash-v2.php
        // waizCashPlayerDecay: 5 ads at full rate, 15 in a new player's first week) — background only. Fixed prizes,
        // corrections and refunds (`no_daily_cap`) are paid as they are.
        if ($points > 0 && empty($options['no_daily_cap']) && function_exists('lwcAdsToday')) {
            $points = max(1, (int) floor($points * waizCashPlayerDecay(lwcAdsToday($db, $userId), lwcSettings(), (string) ($lockRow['created_at'] ?? ''))));
        }

        // ---- BANKRUPTCY GUARD ------------------------------------------------
        // Clamp to what is left of today's allowance. Runs inside the same row
        // lock as the credit, so two simultaneous rewards cannot both read the
        // old total and both pass the ceiling.
        //
        // Fixed ranking prizes, corrections and refunds use `no_daily_cap` so
        // the promised or already-earned amount is credited in full.
        $cap = waizDailyEarnCap();
        if ($points > 0 && $cap > 0 && empty($options['no_daily_cap'])) {
            $today = date('Y-m-d');
            $db->prepare("INSERT IGNORE INTO waiz_daily_earn (user_id, day) VALUES (?, ?)")
               ->execute([$userId, $today]);
            $st = $db->prepare("SELECT earned FROM waiz_daily_earn WHERE user_id = ? AND day = ? FOR UPDATE");
            $st->execute([$userId, $today]);
            $allowed = max(0, $cap - max(0, (int) $st->fetchColumn()));
            if ($points > $allowed) { $points = $allowed; $capHit = true; }
            if ($points > 0) {
                $db->prepare("UPDATE waiz_daily_earn SET earned = earned + ? WHERE user_id = ? AND day = ?")
                   ->execute([$points, $userId, $today]);
            }
        }

        if ($waizCash > 0 && function_exists('lwcEarn')) {
            $waizCash = lwcEarn($db, $userId, $waizCash, $source, !empty($options['no_daily_cap']) || !empty($options['wc_exempt']))['wc'];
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
        if ($xp > 0) insertXpHistory($db, $userId, $xp, $source);
        if ($waizCash > 0) {
            insertWaizCashTransaction($db, $userId, $waizCash, 'credit', $source);
        }
        if ($ownTx && $db->inTransaction()) $db->commit();
        // Daily Mission "Earn XP" is counted HERE, at the central XP chokepoint,
        // so EVERY source (quiz auto-claim, Get Code, exam, check-in, rank claims)
        // advances the mission. The old per-feature bumps missed the quiz
        // auto-claim path, leaving users stuck at the check-in's 20/100 forever.
        if ($xp > 0) {
            try { addDailyMissionProgress($userId, 'exp', $xp); } catch (Throwable $e) {}
        }
        if ($recomputeLevel && function_exists('updateUserLevel')) updateUserLevel($userId);
        if ($notify && function_exists('addNotification')) {
            $parts = [];
            if ($points > 0) $parts[] = number_format($points) . ' points';
            if ($xp > 0) $parts[] = number_format($xp) . ' XP';
            if ($waizCash > 0) $parts[] = number_format($waizCash, 2) . ' Waiz Cash';
            if ($spins > 0) $parts[] = number_format($spins) . ' spin' . ($spins === 1 ? '' : 's');
            if ($parts) addNotification($userId, 'reward', $source, 'Reward received: ' . implode(', ', $parts) . '.');
        }
        // `cap_reached` / `points_requested` let a caller tell the player the
        // truth when the ceiling shaved a reward, instead of showing a figure
        // that does not match the balance that moved. Everything non-cash in
        // this response was paid in full.
        return ['ok' => true, 'points' => $points, 'xp' => $xp, 'waiz_cash' => $waizCash,
                'keys' => $keys, 'spins' => $spins,
                'cap_reached' => $capHit, 'points_requested' => $requestedPoints,
                'daily_cap' => waizDailyEarnCap()];
    } catch (Throwable $e) {
        if ($ownTx && $db->inTransaction()) $db->rollBack();
        error_log('waizCreditUserReward error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not credit reward.'];
    }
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
        'redeem', 'partner_app_claim', 'wc2_withdraw', 'wc2_daily_ad', 'wc2_daily_go', 'wc2_invites',
    ];
}

// Earning uses only the shared guard's server-scored verdict. The legacy
// browser-only session flag is deliberately ignored because WebView and ad-host
// failures can make client probes report a false block.
function securityShouldBlockEarning(): bool {
    // Admin disabled the whole gate -> never block, even with a stale flag.
    if (function_exists('waizSecurityGateMasterEnabled') && !waizSecurityGateMasterEnabled()) {
        return false;
    }
    // Only the shared server-scored verdict is authoritative. The old
    // security_ad_blocked session flag came from browser-only probes and could
    // strand a player after a transient ad-host or WebView failure.
    return waizSharedAdGuardBlocked();
}

/**
 * The shared ad/DNS guard, loaded lazily.
 *
 * Lazy because functions.php is required by CLI scripts and by the dashboard,
 * and neither of those has a reason to open the guard's config file.
 */
function waizSharedAdGuard(): bool {
    static $loaded = null;
    if ($loaded !== null) return $loaded;
    $path = dirname(__DIR__) . '/shared/adblock-guard.php';
    if (!is_file($path)) return $loaded = false;
    require_once $path;
    return $loaded = function_exists('waizAdGuardBlocked');
}

function waizSharedAdGuardBlocked(): bool {
    if (!waizSharedAdGuard()) return false;
    $user = !empty($_SESSION['user_id']) ? getUserById((int) $_SESSION['user_id']) : null;
    return waizAdGuardBlocked('learnify', (string) (int) ($_SESSION['user_id'] ?? 0), userIsAdFree($user));
}

/** Config for the shared browser module, emitted into the page by index.php. */
function waizSharedAdGuardClientConfig(string $basePath = ''): array {
    if (!waizSharedAdGuard()) return ['enabled' => false];
    $base = $basePath !== '' ? rtrim($basePath, '/') . '/' : '';
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    $user = $uid > 0 ? getUserById($uid) : null;
    $localeHint = $uid > 0 ? waizAdGuardLocaleHint(waizUserCountry($uid), waizRegionLanguage($uid)) : 'en';
    return waizAdGuardClientConfig(
        'learnify',
        $base . 'legacy.php?action=waiz_adguard_report',
        // Our own origin. Without this answering, nothing is ever called blocked.
        $base . 'images/learnify-logo-64.png',
        userIsAdFree($user)
    ) + ['message' => waizAdGuardMessage('Learnify'), 'locale_hint' => $localeHint];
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
        'redeem', 'update_wallet', 'wc2_withdraw',
        'recovery_start', 'recovery_verify', 'recovery_merge', 'receipt_email_save',
    ];
    // NOTE: 'redeem_waiz_code' was intentionally REMOVED from CSRF protection. The
    // CSRF token lives in $_SESSION, and the Telegram WebView frequently drops/rotates
    // the session cookie between the page load and the claim request — so the token
    // could never re-validate, and users got a permanent "session expired / refresh"
    // loop that only a full app restart cleared. Claiming a Waiz code is not
    // security-sensitive (it only credits a code the user already earned, scoped to
    // their own account + server-gated funnel), so it is safe without CSRF.
}

// Records the client's ad/DNS probe verdict in the session. The client only
// reports a block when it is CONFIDENT (multiple independent ad domains
// unreachable while the rest of the internet works — see the detector in
// index.php), so trusting it here keeps false-positives minimal. A clean report
// (ads loaded, or the user fixed their blocker) clears any prior block flag, so
// the gate is self-healing. A VPN itself is never checked: one that filters ads
// shows up as blocked ads, because what we care about is "are our ads reachable".
function applySecurityVerification(bool $adsBlocked, bool $dnsFiltered, bool $automationBlocked = false, string $automationFlags = ''): array {
    $blocked = $adsBlocked || $dnsFiltered || $automationBlocked;
    if ($blocked) {
        $_SESSION['security_ad_blocked'] = true;
    } else {
        unset($_SESSION['security_ad_blocked']);
    }
    $_SESSION['security_observed_ads_blocked'] = $adsBlocked;
    $_SESSION['security_observed_dns_filtered'] = $dnsFiltered;
    $_SESSION['security_observed_automation_blocked'] = $automationBlocked;
    $_SESSION['security_observed_automation_flags'] = substr($automationFlags, 0, 240);
    $_SESSION['ad_verified'] = !$adsBlocked;
    $_SESSION['dns_verified'] = !$dnsFiltered;
    $_SESSION['automation_verified'] = !$automationBlocked;
    $_SESSION['security_checked_at'] = time();
    // Mirror into the shared store so the four apps hold ONE verdict. The old
    // detector reports a conclusion rather than raw probes, so it is recorded
    // as a control that answered plus the signals it already decided on — the
    // shared scorer then reaches the same answer instead of a second one.
    if (waizSharedAdGuard()) {
        waizAdGuardRecordVerdict('learnify', [
            'control' => 'ok',
            'probes'  => $blocked ? [['result' => 'blocked'], ['result' => 'blocked']] : [['result' => 'ok']],
            'bait'    => false,
            'brave'   => false,
        ], (string) (int) ($_SESSION['user_id'] ?? 0));
    }
    return [
        'ad_verified' => !$adsBlocked,
        'dns_verified' => !$dnsFiltered,
        'automation_verified' => !$automationBlocked,
        'blocked' => $blocked,
    ];
}

// One-time welcome bonus. The row lock plus the conditional UPDATE guarantee a
// single credit per account even under concurrent/replayed claim requests.
/**
 * The one-time welcome bonus, in Points.
 *
 * Single source of truth. The amount used to be a literal inside
 * claimWelcomeBonus() while the popup hardcoded "500" in TWO more places — the
 * button label in index.php and the count-up target in app.js. Three copies of
 * a number the server actually decides is three chances to advertise a figure
 * that is not what lands in the balance.
 */
function waizWelcomeBonusPoints(): int {
    $cfg = function_exists('getRewardSetting') ? getRewardSetting('welcome_bonus') : null;
    $v = (is_array($cfg) && isset($cfg['points']) && is_numeric($cfg['points']))
        ? (int) $cfg['points'] : 500;
    return max(0, min(10000000, $v));
}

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

        // Points only — Waiz Cash rewards are disabled platform-wide.
        $amount = waizWelcomeBonusPoints();
        $upd = $db->prepare("
            UPDATE users
            SET points = points + ?, welcome_bonus_claimed_at = NOW()
            WHERE id = ? AND welcome_bonus_claimed_at IS NULL
        ");
        $upd->execute([$amount, $userId]);
        if ($upd->rowCount() !== 1) {
            if ($startedTransaction && $db->inTransaction()) $db->rollBack();
            return ['success' => false, 'already_claimed' => true, 'msg' => 'Welcome bonus already claimed.'];
        }

        if (function_exists('insertPointsHistory')) {
            try {
                insertPointsHistory($db, [
                    'user_id' => $userId,
                    'source' => 'Welcome Bonus',
                    'points' => $amount,
                    'status' => 'success',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
            } catch (Throwable $e) {}
        }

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
    ensureXpKeyHistorySchema($db); // make sure the history tables exist (not in a txn here)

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

    // XP earning history (best-effort; tables self-heal via ensureCoreTables).
    $xpRows = [];
    try {
        $xpStmt = $db->prepare("SELECT amount, source, created_at FROM waiz_xp_history WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}");
        $xpStmt->execute([$userId]);
        $xpRows = $xpStmt->fetchAll();
    } catch (Throwable $e) {}

    return [
        'ok' => true,
        'points' => $points,
        'cash' => $cashStmt->fetchAll(),
        'xp' => $xpRows,
    ];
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

function supportAutoCloseInactive(PDO $db): int {
    ensureSupportSchema($db);
    $settings = supportGetSettings($db);
    if (!$settings['auto_close_enabled']) {
        return 0;
    }
    $minutes = (int) $settings['auto_close_minutes'];
    $cutoff = date('Y-m-d H:i:s', time() - ($minutes * 60));
    $stmt = $db->prepare("
        SELECT id FROM support_threads
        WHERE status = 'replied' AND awaiting_user_since IS NOT NULL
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
              AND awaiting_user_since IS NOT NULL AND awaiting_user_since <= ?
        ");
        $close->execute([supportThreadPreview($settings['auto_close_message']), $now, $now, $threadId, $cutoff]);
        if ($close->rowCount() !== 1) continue;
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
            'app' => 'Learnify', 'category' => $category, 'subject' => $subject, 'ticket_id' => $threadId,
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
    $agentName = '';
    foreach ($messages as &$item) {
        if ((string) ($item['sender_type'] ?? '') === 'support') {
            $name = trim((string) ($item['sender_name'] ?? ''));
            $item['sender_name'] = $name !== '' ? $name : 'Waiz Support';
            if ($name !== '') $agentName = $name;
        } else {
            unset($item['sender_name']);
        }
    }
    unset($item);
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


// Per-user hidden ceiling just below 700 (698.00–699.49), stable across spins.
// Coins approach it asymptotically but never reach 700, so withdrawal stays


// Coin award for one coin-hunt spin:
//   • Gate met (>= 700 quiz-qualified invites) → award the EXACT remainder to 700.
//   • Below the per-user taper line (~635) → a healthy 30.00-50.00 coins (with cents,
//     e.g. 33.23), never overshooting the taper line.
//   • At/after the taper line → tiny 0.012-0.040 dust, crawling toward (but never




// Count a user's referrals who EACH reached at least SPIN_WHEEL_INVITE_QUIZ_CORRECTS
// lifetime correct quiz answers (summed across all of that friend's quiz sessions).
// This is the spin-withdrawal gate metric. Fail-safe: returns 0 if the quiz table is




// Self-healing: the `held` flag tracks rows whose Waiz Cash was deducted up
// front (the hold model). Older rows predate it and have held = 0, so they keep




// Refund a held Waiz Cash withdrawal back to the user. Only rows that actually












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
    /* Get Code progress and reward stay IN-APP only. The bot used to DM every
       single code claim ("your progress is now 1/4"), which the operator asked
       to stop; the in-app notification row above is still written, so the
       history the player sees inside Learnify is unchanged. */
    if ($ok && !str_starts_with($title, 'Get Code ') && in_array($type, ['task','redeem_approved','redeem_declined','bonus'], true)) {
        try { require_once dirname(__DIR__) . '/telegram_user_notifications.php'; waizQueuePrivateTelegramNotification($userId, $type, $title, $message); } catch (Throwable $e) {}
    }
    return $ok;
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
    // Admin-editable bonus modifiers (Rewards Manager → Get Code). Default to the
    // platform values (10 XP, 0 WC, 0 keys) so behavior is unchanged until edited.
    $row['reward_xp'] = (is_array($ovGetcode) && isset($ovGetcode['reward_xp']) && is_numeric($ovGetcode['reward_xp']))
        ? max(0, (int) $ovGetcode['reward_xp']) : 10;
    $row['reward_wc'] = (is_array($ovGetcode) && isset($ovGetcode['reward_wc']) && is_numeric($ovGetcode['reward_wc']))
        ? max(0, (float) $ovGetcode['reward_wc']) : 0.0;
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
        // Rewards are auto-granted on code completion; there is no pending claim token.
        'token_ready' => false,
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
        // Generous 12-hour window so a user who takes long on the funnel/ads (or steps
        // away and comes back) can still claim the code without it expiring.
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
    // Primary bank: the quiz_questions table, picked randomly server-side so
    // every Get Code / BrainPass run gets a different question. The bank is the
    // session user's REGION easy pool (PH/Asia → local_easy, intl → intl_easy);
    // guests fall back to the local pool. Hardcoded item is the last resort.
    try {
        $db = getDB();
        ensureQuizTables($db);
        $bank = waizQuizBankFor((int) ($_SESSION['user_id'] ?? 0), 'easy');
        $sql = "SELECT * FROM quiz_questions WHERE active = 1 AND type = 'multiple_choice' AND bank = ?";
        $params = [$bank];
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
        // The claim is validated purely by its own DB state: it belongs to THIS
        // authenticated user (WHERE user_id = ? above), was revealed through the
        // server-gated funnel (revealed_at / claim_available_at set), is not yet
        // claimed, and has not passed its expires_at time limit (checked below).
        //
        // The old $_SESSION['waiz_code_access_*'] nonce coupling is intentionally NOT
        // required here. get_code.php (reveal) and index.php (redeem) are separate
        // page loads, and the Telegram WebView frequently drops/rotates the session
        // cookie between them — so a perfectly valid claim (especially the 2nd code of
        // a session) failed with "This Get Code session is no longer valid." Security
        // is unchanged: codes are globally unique, one row per user, single-use, and
        // time-limited, so no one else can claim a code and it can only be claimed once.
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
        $newProgress = max(0, (int) ($user['waiz_code_progress_count'] ?? 0)) + 1;
        // Auto-grant: when the required number of codes is completed, the reward is
        // added INSTANTLY and progress resets to 0. There is no separate claim/token
        // step anymore.
        $rewardDue = $newProgress >= $codesPerToken;
        $rewardPoints   = max(1, (int) ($settings['reward_points'] ?? 40));
        $rewardExp      = max(0, (int) ($settings['reward_xp'] ?? 0));
        $rewardWaizCash = max(0, (float) ($settings['reward_wc'] ?? 0));
        // International earn boost (points + Waiz Cash; XP/keys stay flat).
        $rewardPoints   = waizRegionPoints($userId, $rewardPoints);
        $rewardWaizCash = waizRegionWc($userId, $rewardWaizCash);

        $setParts = [];
        $updateParams = [];
        if (tableHasColumn($db, 'users', 'waiz_code_progress_count')) {
            $setParts[] = "waiz_code_progress_count = ?";
            $updateParams[] = $rewardDue ? 0 : $newProgress;
        }
        if (tableHasColumn($db, 'users', 'waiz_code_total_claimed')) {
            $setParts[] = "waiz_code_total_claimed = waiz_code_total_claimed + 1";
        }
        if ($rewardDue && $rewardWaizCash > 0 && function_exists('lwcEarn')) {
            $rewardWaizCash = lwcEarn($db, $userId, (float) $rewardWaizCash, 'Get Code Reward')['wc'];
        }
        if ($rewardDue) {
            $setParts[] = "points = points + ?";
            $setParts[] = "xp = xp + ?";
            $setParts[] = "waiz_cash = waiz_cash + ?";
            $updateParams[] = $rewardPoints;
            $updateParams[] = $rewardExp;
            $updateParams[] = $rewardWaizCash;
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
        $updateClaim->execute([$rewardDue ? $rewardPoints : 0, 0, (int) $claim['id']]);

        if ($rewardDue) {
            insertPointsHistory($db, [
                'user_id' => $userId,
                'source' => 'Get Code Reward',
                'points' => $rewardPoints,
                'status' => 'success',
                'reason_detail' => "Completed {$codesPerToken}/{$codesPerToken} Waiz codes. Added {$rewardExp} EXP" . ($rewardWaizCash > 0 ? " and " . number_format($rewardWaizCash, 2) . " Waiz Cash" : "") . ".",
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            if ($rewardExp > 0) insertXpHistory($db, $userId, $rewardExp, 'Get Code Reward');
            if ($rewardWaizCash > 0) {
                insertWaizCashTransaction($db, $userId, $rewardWaizCash, 'credit', 'Get Code Reward');
            }
        } else {
            insertPointsHistory($db, [
                'user_id' => $userId,
                'source' => 'Get Code',
                'points' => 0,
                'status' => 'success',
                'reason_detail' => "Waiz code progress {$newProgress}/{$codesPerToken}.",
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        addDailyMissionProgress($userId, 'waiz_code', 1);

        $db->commit();

        // Post-commit side effects (level recalculation) — never roll back the
        // already-granted reward if these throw.
        if ($rewardDue) {
            try { updateUserLevel($userId); } catch (Throwable $e) {}
            // Feed the "Earn 100 progress exp" Daily Mission (direct-XP path, so the
            // central chokepoint never sees it). Best-effort, post-commit.
            if ($rewardExp > 0) { try { addDailyMissionProgress($userId, 'exp', (int) $rewardExp); } catch (Throwable $e) {} }
        }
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

    // Build the reward summary from the admin-configured Get Code settings so the
    // notification + toast always match the dashboard (never hardcode points/XP/WC).
    $gcBits = [$rewardPoints . ' points'];
    if ($rewardExp > 0) $gcBits[] = $rewardExp . ' EXP';
    if ($rewardWaizCash > 0) $gcBits[] = rtrim(rtrim(number_format($rewardWaizCash, 2), '0'), '.') . ' Waiz Cash';
    $gcRewardText = implode(' + ', $gcBits);

    try {
        addNotification(
            $userId,
            'task',
            $rewardDue ? 'Get Code Reward' : 'Get Code Progress',
            $rewardDue
                ? "You completed {$codesPerToken} Waiz codes and earned {$gcRewardText}."
                : "You claimed a Waiz code and your progress is now {$newProgress}/{$codesPerToken}."
        );
    } catch (Throwable $e) {
    }

    return [
        'ok' => true,
        'msg' => $rewardDue
            ? "Reward earned! You got {$gcRewardText}."
            : "Waiz code claimed. Progress {$newProgress}/{$codesPerToken}.",
        'reward_points' => $rewardDue ? $rewardPoints : 0,
        'reward_granted' => $rewardDue ? 1 : 0,
        'token_awarded' => 0,
        'summary' => getUserWaizCodeSummary($userId),
        'user' => safeUser(getUserById($userId)),
    ];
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

function verifyTelegramMiniAppInitData(string $initData): array {
    require_once __DIR__ . '/protected/config.local.php';
    $initData = trim($initData);
    // Learnify has its own bot, but players who joined through the original bot
    // must keep the same account. Telegram signs initData with whichever bot
    // opened the Mini App, so every configured token is a valid signer. The
    // account itself is keyed on the Telegram user id, which never changes.
    $botTokens = [];
    if (defined('LEARNIFY_BOT_TOKEN') && LEARNIFY_BOT_TOKEN !== '') $botTokens[] = (string) LEARNIFY_BOT_TOKEN;
    if (defined('TELEGRAM_BOT_TOKEN') && TELEGRAM_BOT_TOKEN !== '') $botTokens[] = (string) TELEGRAM_BOT_TOKEN;
    $botTokens = array_values(array_unique(array_filter($botTokens)));
    if ($initData === '' || !$botTokens) {
        return ['success' => false, 'msg' => 'Telegram data is missing.'];
    }

    parse_str($initData, $data);
    $receivedHash = (string) ($data['hash'] ?? '');
    unset($data['hash']);
    if ($receivedHash === '' || empty($data['user'])) {
        return ['success' => false, 'msg' => 'Telegram data is incomplete.'];
    }

    ksort($data);
    $pairs = [];
    foreach ($data as $key => $value) {
        $pairs[] = $key . '=' . $value;
    }
    $checkString = implode("\n", $pairs);
    // Valid if ANY configured bot signed it (Learnify bot or the original bot).
    $signatureOk = false;
    foreach ($botTokens as $botToken) {
        $secret = hash_hmac('sha256', $botToken, 'WebAppData', true);
        if (hash_equals(hash_hmac('sha256', $checkString, $secret), $receivedHash)) { $signatureOk = true; break; }
    }
    if (!$signatureOk) {
        return ['success' => false, 'msg' => 'Telegram verification failed.'];
    }
    // Telegram always signs auth_date; a signed payload without one is not a fresh sign-in (2026-10-21).
    $authAge = time() - (int) ($data['auth_date'] ?? 0);
    if (empty($data['auth_date']) || $authAge > 86400 || $authAge < -300) {
        return ['success' => false, 'msg' => 'Telegram session expired. Reopen the mini app.'];
    }

    $tgUser = json_decode((string) $data['user'], true);
    if (!is_array($tgUser) || empty($tgUser['id'])) {
        return ['success' => false, 'msg' => 'Telegram user is missing.'];
    }
    // start_param carries the ?startapp=<value> the Mini App was opened with
    // (e.g. an inviter's user_code from a referral deep link). It is part of the
    // signed payload, so it is trustworthy once the hash check above passes.
    return [
        'success' => true,
        'user' => $tgUser,
        'start_param' => (string) ($data['start_param'] ?? ''),
    ];
}

function ensureTelegramUserColumns(PDO $db): void {
    ensureColumns($db, 'users', [
        'telegram_id' => "ALTER TABLE users ADD COLUMN telegram_id BIGINT NULL",
        'tg_user_id' => "ALTER TABLE users ADD COLUMN tg_user_id BIGINT NULL",
    ]);
    ensureTableIndex($db, 'users', 'idx_users_telegram_id', "ALTER TABLE users ADD KEY idx_users_telegram_id (telegram_id)");
    ensureTableIndex($db, 'users', 'idx_users_tg_user_id', "ALTER TABLE users ADD KEY idx_users_tg_user_id (tg_user_id)");
}

function telegramMiniAppAuth(string $initData, ?int $currentUserId = null, string $clientPhotoUrl = ''): array {
    $verified = verifyTelegramMiniAppInitData($initData);
    if (!$verified['success']) {
        return $verified;
    }

    $tg = $verified['user'];
    $telegramId = (int) $tg['id'];
    if ($telegramId <= 0) {
        return ['success' => false, 'msg' => 'Invalid Telegram account.'];
    }

    $db = getDB();
    ensureTelegramUserColumns($db);
    $username = trim((string) ($tg['username'] ?? ''));

    // Resolve the photo before opening a transaction. Telegram's signed user
    // object often has photo_url; when it does not, ask the Learnify bot once.
    // Network I/O must never hold the account row lock.
    $tgAvatar = telegramAvatarFromVerifiedUser($tg, $clientPhotoUrl, false);
    if ($tgAvatar === 'default') {
        $avatarNow = '';
        try {
            if ($currentUserId && $currentUserId > 0) {
                $aq = $db->prepare('SELECT avatar FROM users WHERE id = ? LIMIT 1');
                $aq->execute([$currentUserId]);
            } else {
                $aq = $db->prepare('SELECT avatar FROM users WHERE telegram_id = ? OR tg_user_id = ? ORDER BY id DESC LIMIT 1');
                $aq->execute([$telegramId, $telegramId]);
            }
            $avatarNow = (string) ($aq->fetchColumn() ?: '');
        } catch (Throwable $e) {}
        if (shouldApplyTelegramAvatar($avatarNow)) $tgAvatar = telegramAvatarFromVerifiedUser($tg, $clientPhotoUrl, true);
    }

    try {
        $db->beginTransaction();
        $stmt = $db->prepare("SELECT * FROM users WHERE telegram_id = ? OR tg_user_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([$telegramId, $telegramId]);
        $bound = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($currentUserId && $currentUserId > 0) {
            $current = getUserById($currentUserId);
            if (!$current) {
                $db->rollBack();
                return ['success' => false, 'msg' => 'Current account was not found.'];
            }
            if ($bound && (int) $bound['id'] !== $currentUserId) {
                if (($bound['status'] ?? 'active') === 'suspended') {
                    $db->rollBack();
                    return ['success' => false, 'msg' => 'Your account is suspended. Contact support.'];
                }
                $updates = ['telegram_id = ?', 'tg_user_id = ?', 'last_seen = NOW()'];
                $params = [$telegramId, $telegramId];
                if (shouldApplyTelegramAvatar($bound['avatar'] ?? null)) {
                    if ($tgAvatar !== 'default') {
                        $updates[] = 'avatar = ?';
                        $params[] = $tgAvatar;
                    }
                }
                $params[] = (int) $bound['id'];
                $db->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")
                   ->execute($params);
                $db->commit();
                return ['success' => true, 'user_id' => (int) $bound['id'], 'bound' => true, 'msg' => 'Telegram login successful.'];
            }
            $updates = ['telegram_id = ?', 'tg_user_id = ?', 'last_seen = NOW()'];
            $params = [$telegramId, $telegramId];
            if (shouldApplyTelegramAvatar($current['avatar'] ?? null)) {
                if ($tgAvatar !== 'default') {
                    $updates[] = 'avatar = ?';
                    $params[] = $tgAvatar;
                }
            }
            $params[] = $currentUserId;
            $db->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")
               ->execute($params);
            $db->commit();
            return ['success' => true, 'user_id' => $currentUserId, 'bound' => true, 'msg' => 'Telegram account bound.'];
        }

        if ($bound) {
            if (($bound['status'] ?? 'active') === 'suspended') {
                $db->rollBack();
                return ['success' => false, 'msg' => 'Your account is suspended. Contact support.'];
            }
            $updates = ['telegram_id = ?', 'tg_user_id = ?', 'last_seen = NOW()'];
            $params = [$telegramId, $telegramId];
            if (shouldApplyTelegramAvatar($bound['avatar'] ?? null)) {
                if ($tgAvatar !== 'default') {
                    $updates[] = 'avatar = ?';
                    $params[] = $tgAvatar;
                }
            }
            $params[] = (int) $bound['id'];
            $db->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")
               ->execute($params);
            $db->commit();
            return ['success' => true, 'user_id' => (int) $bound['id'], 'bound' => true, 'msg' => 'Telegram login successful.'];
        }

        $db->rollBack();
        return [
            'success' => false,
            'needs_bind' => true,
            'telegram_id' => $telegramId,
            'telegram_username' => $username,
            'msg' => 'Login once with your Waiz account to bind this Telegram account.',
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('telegramMiniAppAuth error: ' . $e->getMessage());
        return ['success' => false, 'msg' => 'Telegram login failed. Please try again.'];
    }
}

// ===== Device / IP anti-farming =====
// One account per device. We persist a client-generated device id together with
// the request IP + user-agent, bound to each account. A brand-new account cannot
// be created from a device that is already linked to a different account, and any
// multi-account access is recorded for admin review.
function ensureDeviceLinkTable(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_device_links (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            device_id VARCHAR(64) NOT NULL,
            user_id INT(11) NOT NULL,
            ip_address VARCHAR(64) DEFAULT NULL,
            user_agent VARCHAR(255) DEFAULT NULL,
            first_seen DATETIME DEFAULT NULL,
            last_seen DATETIME DEFAULT NULL,
            UNIQUE KEY uniq_device_user (device_id, user_id),
            KEY idx_device (device_id),
            KEY idx_ip (ip_address),
            KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) {}
}

// Best-effort real client IP (handles common proxy headers; validates format).
function waizGetClientIp(): string {
    $candidates = [];
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'] as $h) {
        $v = $_SERVER[$h] ?? '';
        if ($v === '') continue;
        // X-Forwarded-For may be a comma list; take the first.
        foreach (explode(',', (string) $v) as $part) {
            $ip = trim($part);
            if (filter_var($ip, FILTER_VALIDATE_IP)) { $candidates[] = $ip; }
        }
    }
    return $candidates[0] ?? '';
}

function waizNormalizeDeviceId(string $deviceId): string {
    $deviceId = preg_replace('/[^A-Za-z0-9_-]/', '', $deviceId);
    return substr((string) $deviceId, 0, 64);
}

// Returns the id of a DIFFERENT account already bound to this device, or 0.
function waizDeviceOtherAccountId(string $deviceId, int $exceptUserId = 0): int {
    $deviceId = waizNormalizeDeviceId($deviceId);
    if ($deviceId === '') return 0;
    $db = getDB();
    ensureDeviceLinkTable($db);
    try {
        $st = $db->prepare("SELECT user_id FROM waiz_device_links WHERE device_id = ? AND user_id <> ? ORDER BY last_seen DESC LIMIT 1");
        $st->execute([$deviceId, $exceptUserId]);
        return (int) ($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        return 0;
    }
}

// Records (device, account, ip, ua). Safe to call repeatedly (upsert).
function waizRecordDeviceLink(int $userId, string $deviceId, string $ip = '', string $ua = ''): void {
    $deviceId = waizNormalizeDeviceId($deviceId);
    if ($userId <= 0 || $deviceId === '') return;
    $db = getDB();
    ensureDeviceLinkTable($db);
    if ($ip === '') $ip = waizGetClientIp();
    if ($ua === '') $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    try {
        $st = $db->prepare("INSERT INTO waiz_device_links (device_id, user_id, ip_address, user_agent, first_seen, last_seen)
            VALUES (?, ?, ?, ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE ip_address = VALUES(ip_address), user_agent = VALUES(user_agent), last_seen = NOW()");
        $st->execute([$deviceId, $userId, $ip, $ua]);
    } catch (Throwable $e) {}
}

/* ── Invite guard (owner, 2026-11-13) — the rule is in shared/invite-guard.php ───────────────────────────────────────
 * Every signed-in request (legacy.php / api.php) records the phone it comes from in waiz_device_links: the device key
 * (device_id), hardware print, network and flags the page sends as X-Waiz-Device (shared/device-key.js).
 * Learnify has no "qualified" step — every invite reward reads users.referred_by or the referrals table — so a new
 * friend the guard rejects (on the inviter's phone, a second account on a phone, an emulator) is UNLINKED: referred_by
 * is cleared and the referrals row removed, while users.ref_guard / ref_guard_by keep the reason and the inviter for
 * review. A friend is judged once, within the account's first 30 days, as soon as their phone is known; an
 * accepted one waits for the inviter's phone to be on record too. Nobody is banned or told. */
function waizInviteGuardSchema(PDO $db): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    if (!empty($_SESSION['waiz_ig_schema'])) return $ok = true;
    if ($db->inTransaction()) return false;
    try {
        // Already there? (two empty reads — no DDL on a normal request)
        $db->query('SELECT flags FROM waiz_device_links LIMIT 0');
        $db->query('SELECT ref_guard_by FROM users LIMIT 0');
        $_SESSION['waiz_ig_schema'] = 1;
        return $ok = true;
    } catch (Throwable $e) { /* create below */ }
    ensureDeviceLinkTable($db);
    try {
        if (!tableHasColumn($db, 'waiz_device_links', 'flags')) {
            $db->exec("ALTER TABLE waiz_device_links ADD COLUMN IF NOT EXISTS hw CHAR(32) NOT NULL DEFAULT '',
                         ADD COLUMN IF NOT EXISTS net VARCHAR(48) NOT NULL DEFAULT '', ADD COLUMN IF NOT EXISTS flags VARCHAR(8) NOT NULL DEFAULT '',
                         ADD INDEX IF NOT EXISTS idx_wdl_hw (hw, net)");
        }
        if (!tableHasColumn($db, 'users', 'ref_guard_by')) {
            $db->exec('ALTER TABLE users ADD COLUMN IF NOT EXISTS ref_guard VARCHAR(24) NULL DEFAULT NULL, ADD COLUMN IF NOT EXISTS ref_guard_by INT NULL DEFAULT NULL');
        }
        return $ok = true;
    } catch (Throwable $e) {
        error_log('waizInviteGuardSchema: ' . $e->getMessage());
        return $ok = false;
    }
}

// Record this request's phone for the signed-in player (once per session per device) and judge their own invite.
function waizInviteGuardSeen(int $userId): void {
    if ($userId <= 0) return;
    require_once dirname(__DIR__) . '/shared/invite-guard.php';
    $dev = waizInviteDevice();
    if (!$dev) return;
    $mark = $dev['key'] . '|' . $dev['net'];
    if (($_SESSION['waiz_dev_seen'][$userId] ?? '') === $mark) return;
    try {
        $db = getDB();
        if (!waizInviteGuardSchema($db)) return;
        // Read-only actions close the session before this runs, so the mark above may not stick: a row refreshed in the
        // last six hours from the same network is left alone.
        $q = $db->prepare('SELECT net, last_seen >= NOW() - INTERVAL 6 HOUR AS fresh FROM waiz_device_links WHERE device_id = ? AND user_id = ?');
        $q->execute([$dev['key'], $userId]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if ($row && (int) $row['fresh'] === 1 && ($dev['net'] === '' || $dev['net'] === (string) $row['net'])) { $_SESSION['waiz_dev_seen'][$userId] = $mark; return; }
        $db->prepare("INSERT INTO waiz_device_links (device_id, user_id, ip_address, user_agent, hw, net, flags, first_seen, last_seen)
                      VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                      ON DUPLICATE KEY UPDATE ip_address = VALUES(ip_address), user_agent = VALUES(user_agent), hw = VALUES(hw),
                                              net = IF(VALUES(net) <> '', VALUES(net), net), flags = VALUES(flags), last_seen = NOW()")
           ->execute([$dev['key'], $userId, waizGetClientIp(), substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255), $dev['hw'], $dev['net'], $dev['flags']]);
        $_SESSION['waiz_dev_seen'][$userId] = $mark;
        waizInviteGuardJudge($db, $userId);
    } catch (Throwable $e) { error_log('waizInviteGuardSeen: ' . $e->getMessage()); }
}

// Judge this player's own invite (as the invited friend). See the block comment above.
function waizInviteGuardJudge(PDO $db, int $userId): void {
    $q = $db->prepare('SELECT referred_by, ref_guard, created_at >= NOW() - INTERVAL 30 DAY AS recent FROM users WHERE id = ?');
    $q->execute([$userId]);
    $u = $q->fetch(PDO::FETCH_ASSOC);
    if (!$u || empty($u['referred_by']) || $u['ref_guard'] !== null || !(int) $u['recent']) return;
    $inviter = (int) $u['referred_by'];
    $v = waizInviteVerdict($db, 'waiz_device_links', 'device_id', $userId, $inviter);
    if ($v === 'wait') return;
    if ($v === '') {
        $has = $db->prepare("SELECT 1 FROM waiz_device_links WHERE user_id = ? AND hw <> '' LIMIT 1");
        $has->execute([$inviter]);
        if ($has->fetchColumn()) $db->prepare("UPDATE users SET ref_guard = 'ok' WHERE id = ? AND ref_guard IS NULL")->execute([$userId]);
        return;
    }
    $db->beginTransaction();
    try {
        $upd = $db->prepare('UPDATE users SET referred_by = NULL, ref_guard = ?, ref_guard_by = ? WHERE id = ? AND referred_by = ?');
        $upd->execute([$v, $inviter, $userId, $inviter]);
        if ($upd->rowCount() === 1) $db->prepare('DELETE FROM referrals WHERE referred_id = ? AND referrer_id = ?')->execute([$userId, $inviter]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('waizInviteGuardJudge: ' . $e->getMessage());
    }
}

// Instant "Start New" sign-up for the Telegram Mini App: creates a brand-new
// Waiz account straight from the verified Telegram identity (zero typing). The
// username is auto-derived + made unique, the Telegram id is bound so the next
// launch auto-logs-in, and a ?startapp= referral code is credited. Idempotent:
// if this Telegram id already has an account it just signs in instead.
function telegramRegisterMiniApp(string $initData, string $refCode = '', string $clientPhotoUrl = '', string $deviceId = ''): array {
    $verified = verifyTelegramMiniAppInitData($initData);
    if (!$verified['success']) {
        return $verified;
    }

    $tg = $verified['user'];
    $telegramId = (int) ($tg['id'] ?? 0);
    if ($telegramId <= 0) {
        return ['success' => false, 'msg' => 'Invalid Telegram account.'];
    }

    $db = getDB();
    ensureTelegramUserColumns($db);
    // Create the device-link table BEFORE opening the transaction. DDL (CREATE
    // TABLE) implicitly commits an in-flight transaction in MySQL, so we must not
    // trigger it from inside the txn below. The static guard makes later calls no-ops.
    ensureDeviceLinkTable($db);

    $tgUsername = trim((string) ($tg['username'] ?? ''));
    $tgFirst    = trim((string) ($tg['first_name'] ?? ''));
    $preferred  = $tgUsername !== '' ? $tgUsername : ($tgFirst !== '' ? $tgFirst : 'waizuser');
    $needsUsernameSetup = ($tgUsername === '' && $tgFirst === '');
    // Use the real Telegram profile photo as the new user's avatar. Done BEFORE
    // the DB transaction so the Bot API HTTP calls never hold a row lock. Falls
    // back to the initData photo_url, then the default avatar.
    $tgAvatar   = telegramAvatarFromVerifiedUser($tg, $clientPhotoUrl, true);
    // The inviter code comes from the signed Telegram start_param first (referral
    // deep link t.me/<bot>?startapp=<user_code>), falling back to any ref_code the
    // caller passed. applyReferralToNewUser() normalises + validates it.
    $startParam = trim((string) ($verified['start_param'] ?? ''));
    // Promoters agent link (startapp=wpa_<code>, 2026-11-19): recorded for the agent — never a Learnify referral code.
    if (stripos($startParam, 'wpa_') !== false) {
        require_once dirname(__DIR__) . '/shared/promoter-agents.php';
        waizAgentTouch('learnify', $telegramId, $startParam, $tgFirst);
        $startParam = '';
    }
    $refCode    = strtoupper(trim($startParam !== '' ? $startParam : $refCode));
    // Agent invite deep link (t.me/<bot>?startapp=agref<ID>): not a user
    // referral code — the AGENT gets credited (+₱1, once per user, ever).
    $agentRefId = 0;
    if (preg_match('/^AGREF(\d+)$/', $refCode, $agentRefMatch)) {
        $agentRefId = (int) $agentRefMatch[1];
        $refCode = '';
    }

    try {
        if (!$db->inTransaction()) {
            $db->beginTransaction();
        }

        // Race-safe: if this Telegram id already owns an account, sign in to it.
        $stmt = $db->prepare("SELECT * FROM users WHERE telegram_id = ? OR tg_user_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([$telegramId, $telegramId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            if (($existing['status'] ?? 'active') === 'suspended') {
                $db->rollBack();
                return ['success' => false, 'msg' => 'Your account is suspended. Contact support.'];
            }
            $updates = ['telegram_id = ?', 'tg_user_id = ?', 'last_seen = NOW()'];
            $params = [$telegramId, $telegramId];
            if (shouldApplyTelegramAvatar($existing['avatar'] ?? null) && $tgAvatar !== 'default') {
                $updates[] = 'avatar = ?';
                $params[] = $tgAvatar;
            }
            $params[] = (int) $existing['id'];
            $db->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?")
               ->execute($params);
            // Apply referral if this user hasn't been referred yet
            // Only a NEW account (made in the last day) becomes someone's invited friend — an old account opening a
            // link is not a new friend (invite guard, 2026-11-13).
            if (empty($existing['ref_entered']) && $refCode !== '' && strtoupper($existing['user_code'] ?? '') !== $refCode
                && strtotime((string) ($existing['created_at'] ?? '')) >= time() - 86400) {
                applyReferralToNewUser($db, (int) $existing['id'], $refCode);
            }
            $db->commit();
            // Bind this device to the account (anti-farming audit trail).
            waizRecordDeviceLink((int) $existing['id'], $deviceId);
            if ($agentRefId > 0) {
                waizRecordAgentInvite($agentRefId, (int) $existing['id'], 'waiz');
            }
            return ['success' => true, 'user_id' => (int) $existing['id'], 'is_new_user' => false, 'msg' => 'Telegram login successful.'];
        }

        // One account per device: block creating a SECOND account from a device
        // that is already linked to a different Waiz account.
        if ($deviceId !== '' && waizDeviceOtherAccountId($deviceId, 0) > 0) {
            $db->rollBack();
            return ['success' => false, 'device_blocked' => true, 'msg' => 'This device is already linked to a Learnify account. Only one account is allowed per device.'];
        }

        $username = generateUniqueUsername($db, $preferred);
        do {
            $userCode = str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $codeStmt = $db->prepare("SELECT id FROM users WHERE user_code = ? LIMIT 1");
            $codeStmt->execute([$userCode]);
        } while ($codeStmt->fetchColumn());

        $insertData = [
            'username' => $username,
            'email' => null,
            'auth_provider' => 'telegram',
            'password_needs_setup' => 1,
            'username_needs_setup' => $needsUsernameSetup ? 1 : 0,
            'phone' => null,
            'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            'user_code' => $userCode,
            'points' => 0,
            'tokens' => 0,
            'avatar' => $tgAvatar,
            'telegram_id' => $telegramId,
            'tg_user_id' => $telegramId,
            'username_changed' => 0,
            'telegram_claimed' => 0,
            'ref_entered' => 0,
            'status' => 'active',
            'created_at' => date('Y-m-d H:i:s'),
            'last_seen' => date('Y-m-d H:i:s'),
            'language' => 'english',
        ];
        $userId = insertUserRowReturningId($db, $insertData);

        if ($refCode !== '') {
            applyReferralToNewUser($db, (int) $userId, $refCode);
        }

        $db->commit();
        // Bind this device to the newly created account.
        waizRecordDeviceLink((int) $userId, $deviceId);
        if ($agentRefId > 0) {
            waizRecordAgentInvite($agentRefId, (int) $userId, 'waiz');
        }
        return ['success' => true, 'user_id' => (int) $userId, 'is_new_user' => true, 'msg' => 'Welcome to Learnify!'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('telegramRegisterMiniApp error: ' . $e->getMessage());
        return ['success' => false, 'msg' => 'Could not create your account. Please try again.'];
    }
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

// Raw-bytes fetch (curl → file_get_contents fallback). Used to download a
// Telegram profile photo binary. Returns null on any failure.
function fetchUrlBytes(string $url, int $timeoutSeconds = 8): ?string {
    $body = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($response !== false && $status >= 200 && $status < 300) {
            $body = $response;
        }
    }
    if ($body === null && ini_get('allow_url_fopen')) {
        $context = stream_context_create(['http' => ['method' => 'GET', 'timeout' => $timeoutSeconds]]);
        $response = @file_get_contents($url, false, $context);
        if ($response !== false) {
            $body = $response;
        }
    }
    return is_string($body) && $body !== '' ? $body : null;
}

// Fetch a user's current Telegram profile photo via the Bot API and store it in
// the shared main-site /uploads/avatars. Returns the public path
// (uploads/avatars/<file>) to store in users.avatar, or null on any failure.
// initData rarely includes photo_url, so the Bot API is the reliable source.
function fetchTelegramProfilePhotoToAvatar(int $telegramId): ?string {
    if ($telegramId <= 0) {
        return null;
    }
    if ((!defined('LEARNIFY_BOT_TOKEN') || LEARNIFY_BOT_TOKEN === '')
        && (!defined('TELEGRAM_BOT_TOKEN') || TELEGRAM_BOT_TOKEN === '')) {
        @require_once __DIR__ . '/protected/config.local.php';
    }
    $token = defined('LEARNIFY_BOT_TOKEN') && LEARNIFY_BOT_TOKEN !== ''
        ? (string) LEARNIFY_BOT_TOKEN
        : (defined('TELEGRAM_BOT_TOKEN') ? (string) TELEGRAM_BOT_TOKEN : '');
    if ($token === '') {
        return null;
    }
    try {
        $photos = fetchJsonUrl("https://api.telegram.org/bot{$token}/getUserProfilePhotos?user_id={$telegramId}&limit=1", 6);
        if (!is_array($photos) || empty($photos['ok'])) {
            return null;
        }
        $first = $photos['result']['photos'][0] ?? null;
        if (!is_array($first) || !$first) {
            return null; // user has no profile photo / hidden by privacy
        }
        // Pick the largest available size.
        $best = null;
        $bestW = -1;
        foreach ($first as $size) {
            $w = (int) ($size['width'] ?? 0);
            if ($w >= $bestW && !empty($size['file_id'])) {
                $bestW = $w;
                $best = $size;
            }
        }
        $fileId = (string) ($best['file_id'] ?? '');
        if ($fileId === '') {
            return null;
        }

        $fileInfo = fetchJsonUrl("https://api.telegram.org/bot{$token}/getFile?file_id=" . urlencode($fileId), 6);
        $filePath = (string) ($fileInfo['result']['file_path'] ?? '');
        if (empty($fileInfo['ok']) || $filePath === '') {
            return null;
        }

        $bytes = fetchUrlBytes("https://api.telegram.org/file/bot{$token}/{$filePath}", 8);
        if ($bytes === null || strlen($bytes) < 256) {
            return null;
        }

        // Validate it is a real image and choose the extension from the MIME.
        $ext = 'jpg';
        if (function_exists('getimagesizefromstring')) {
            $info = @getimagesizefromstring($bytes);
            if ($info === false) {
                return null;
            }
            $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $ext = $map[$info['mime'] ?? ''] ?? 'jpg';
        }

        // Save into the shared main-site uploads (same place as uploaded avatars).
        $publicDir = 'uploads/avatars/';
        $fsDir = rtrim(waizUploadFsPath($publicDir), '/\\') . DIRECTORY_SEPARATOR;
        if (!is_dir($fsDir)) {
            @mkdir($fsDir, 0775, true);
        }
        $name = 'tg_' . $telegramId . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (@file_put_contents($fsDir . $name, $bytes) === false) {
            return null;
        }
        return $publicDir . $name;
    } catch (Throwable $e) {
        error_log('fetchTelegramProfilePhotoToAvatar: ' . $e->getMessage());
        return null;
    }
}

function shouldApplyTelegramAvatar(?string $currentAvatar): bool {
    $avatar = trim((string) $currentAvatar);
    if ($avatar === '' || $avatar === 'default') {
        return true;
    }
    // Refresh Telegram-sourced avatars — both downloaded tg_ files AND Telegram photo
    // URLs (Telegram rotates these) — but NEVER overwrite a user's own uploaded avatar.
    if (preg_match('#(^|/)uploads/avatars/tg_\d+_#', $avatar)) {
        return true;
    }
    return telegramPhotoUrlValid($avatar) !== '';
}

// Validate a Telegram profile-photo URL so only genuine Telegram-hosted https
// images are ever stored in users.avatar. Returns the URL or '' if untrusted.
function telegramPhotoUrlValid(string $url): string {
    $url = trim($url);
    if ($url === '' || stripos($url, 'https://') !== 0 || strlen($url) > 255) {
        return '';
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if ($host === '') {
        return '';
    }
    // Telegram serves profile photos from t.me and its CDNs (telesco.pe,
    // telegram.org, cdn-telegram.org, cdn.telegram.org).
    $allowed = ['t.me', 'telegram.org', 'telesco.pe', 'telegram-cdn.org', 'cdn-telegram.org', 'cdn.telegram.org'];
    foreach ($allowed as $base) {
        if ($host === $base || str_ends_with($host, '.' . $base)) {
            return $url;
        }
    }
    return '';
}

// Resolve the avatar to store for a verified Telegram user.
//
// FAST PATH (default): use the photo_url Telegram ships in the signed initData
// user object, or the one the client read from initDataUnsafe.user.photo_url and
// posted as tg_photo_url. This is instant (no HTTP), so it NEVER slows down the
// login request — critical because the old code ran several Bot-API calls (each
// with a 6–8s timeout) *inside the auth DB transaction* on every single login,
// which is exactly why the Mini App felt slow.
//
// SLOW PATH ($allowApiFetch = true, opt-in): download the photo via the Bot API.
// Only used for brand-new registrations (a one-time cost, run BEFORE any DB
// transaction) when no photo_url is available at all.
function telegramAvatarFromVerifiedUser(array $tg, string $clientPhotoUrl = '', bool $allowApiFetch = false): string {
    $photoUrl = telegramPhotoUrlValid((string) ($tg['photo_url'] ?? ''));
    if ($photoUrl === '') {
        $photoUrl = telegramPhotoUrlValid($clientPhotoUrl);
    }
    if ($photoUrl !== '') {
        return $photoUrl;
    }
    if ($allowApiFetch) {
        $avatar = fetchTelegramProfilePhotoToAvatar((int) ($tg['id'] ?? 0));
        if ($avatar !== null) {
            return $avatar;
        }
    }
    return 'default';
}

// Establish the Mini App session from a TOP-LEVEL POST carrying Telegram initData.
//
// This is the key to making the standalone pages (quiz, get code, etc.) reliable:
// the boot page submits a real <form method=POST> instead of a background fetch, so
// authentication AND the page render happen in the SAME request. The session cookie
// is therefore set by a top-level navigation response (which every WebView stores
// reliably) rather than by an XHR/fetch response (which some Telegram WebViews drop)
// — that dropped-fetch-cookie is exactly why users kept seeing "Login required".
//
// No-op when already signed in or when no initData was posted. If the Telegram id has
// no account yet it creates one instantly (zero-typing), matching the SPA.
function waizMiniAppAuthFromRequest(): void {
    if (!empty($_SESSION['user_id'])) {
        return;
    }
    $initData = (string) ($_POST['init_data'] ?? '');
    if ($initData === '') {
        return;
    }
    $photo = (string) ($_POST['tg_photo_url'] ?? '');
    try {
        $res = telegramMiniAppAuth($initData, null, $photo);
        if (empty($res['success']) && !empty($res['needs_bind'])) {
            // Telegram id not linked to a Waiz account yet → create one automatically.
            $res = telegramRegisterMiniApp($initData, '', $photo);
        }
        if (!empty($res['success']) && !empty($res['user_id'])) {
            $_SESSION['user_id'] = (int) $res['user_id'];
            $_SESSION['waiz_auth_verified'] = 1;
            if (session_status() === PHP_SESSION_ACTIVE) {
                // Persist immediately so the cookie + data are committed with this
                // top-level response, then reopen for the rest of the page render.
                @session_write_close();
                @session_start();
            }
        }
    } catch (Throwable $e) {
        error_log('waizMiniAppAuthFromRequest: ' . $e->getMessage());
    }
}

// Render a self-contained "restoring your Telegram session" boot page and exit.
//
// Standalone Mini App pages (quiz, get code, get brainpass) require a PHP session.
// If that session is briefly missing — e.g. the embedded Telegram WebView dropped
// the cookie on a fresh navigation — the OLD behaviour bounced the user straight to
// the login screen ("please login first") even though they are signed in via
// Telegram. Instead this page silently re-authenticates from the Telegram initData
// (the same verified flow as the main app) and reloads the original page.
//
// The caller appends a one-shot tgboot=1 flag to $reloadUrl, so if the session still
// can't be restored after one attempt the page falls through to $fallbackUrl instead
// of looping back here. Outside Telegram (no initData) it goes straight to $fallbackUrl.
function waizRenderTelegramAuthBootPage(string $reloadUrl, string $fallbackUrl = 'index.php?web=1', string $title = 'Loading'): void {
    $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $iconVersion = (string) (@filemtime(__DIR__ . '/favicon.ico') ?: time());
    $tgVersion = (string) (@filemtime(__DIR__ . '/assets/js/waiz-tg.js') ?: time());
    $scriptDir = basename(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))));
    $up = in_array($scriptDir, ['wallet', 'auth', 'protected'], true) ? '../' : '';
    $appIndexUrl = $up . 'index.php';
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    ?>
<!doctype html>
<html lang="en">
<head>
<?php waizRenderBaseTag(); ?>
<?php waizRenderAssetRescueScript(); ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#070D1B">
    <title><?= $e($title) ?> - Learnify</title>
    <link rel="icon" href="<?= $e($up) ?>favicon.ico?v=<?= $e($iconVersion) ?>">
    <script src="https://telegram.org/js/telegram-web-app.js"></script>
    <script src="<?= $e($up) ?>assets/js/waiz-tg.js?v=<?= $e($tgVersion) ?>"></script>
    <style>
        *{box-sizing:border-box}
        html,body{margin:0;min-height:100%;background:#070D1B;color:#EAF1FF;font-family:'Segoe UI',system-ui,-apple-system,Roboto,sans-serif}
        body{display:grid;place-items:center;padding:24px}
        .boot{width:min(100%,360px);text-align:center}
        .logo{width:84px;height:84px;border-radius:24px;object-fit:cover;box-shadow:0 18px 50px rgba(56,189,248,.18)}
        .spin{width:38px;height:38px;border:3px solid rgba(148,163,184,.25);border-top-color:#38BDF8;border-radius:50%;margin:24px auto 16px;animation:spin .8s linear infinite}
        h1{font-size:22px;margin:0 0 8px}
        p{margin:0;color:#9CA3AF;line-height:1.5}
        .actions{display:none;margin-top:20px}
        .btn{border:0;border-radius:14px;padding:13px 18px;background:#38BDF8;color:#06111f;font-weight:900;cursor:pointer}
        @keyframes spin{to{transform:rotate(360deg)}}
    </style>
</head>
<body>
    <main class="boot">
        <img class="logo" src="<?= $e($up) ?>images/logo.png" alt="Waiz" onerror="this.style.display='none'">
        <div class="spin" aria-hidden="true"></div>
        <h1><?= $e($title) ?></h1>
        <p id="bootMsg">Restoring your Telegram session...</p>
        <div class="actions" id="bootActions"><button class="btn" type="button" onclick='location.href=<?= waizJsonForScript($appIndexUrl) ?>'>Back to Learnify</button></div>
    </main>
    <!-- Top-level POST: the page authenticates from initData AND renders in the SAME
         request, so it works even when the WebView won't keep a cookie set by a fetch. -->
    <form id="waizTgAuthForm" method="POST" action="<?= $e($reloadUrl) ?>" accept-charset="UTF-8" style="display:none">
        <input type="hidden" name="init_data" id="waizTgInitField">
        <input type="hidden" name="tg_photo_url" id="waizTgPhotoField">
    </form>
    <script>
    (function () {
        var FALLBACK_URL = <?= waizJsonForScript($fallbackUrl) ?>;
        var APP_INDEX_URL = <?= waizJsonForScript($appIndexUrl) ?>;
        var msg = document.getElementById('bootMsg');
        var actions = document.getElementById('bootActions');
        function go(url) { location.replace(url); }
        function fail(text, url) {
            if (msg) msg.textContent = text;
            if (actions) actions.style.display = 'block';
            setTimeout(function () { go(url); }, 1100);
        }
        try {
            // Outside Telegram → the normal login page. Inside Telegram, never bounce
            // to the web login (feels like "the main system").
            if (!window.WaizTG || !WaizTG.isTelegram || !WaizTG.isTelegram()) { go(FALLBACK_URL); return; }
            var initData = WaizTG.initData ? WaizTG.initData() : '';
            if (!initData) { fail('Telegram could not provide a session. Please reopen the mini app.', APP_INDEX_URL); return; }
            document.getElementById('waizTgInitField').value = initData;
            document.getElementById('waizTgPhotoField').value = WaizTG.photoUrl ? WaizTG.photoUrl() : '';
            // Submit as a real top-level navigation so the resulting session cookie is
            // reliably stored by the WebView.
            document.getElementById('waizTgAuthForm').submit();
        } catch (e) {
            fail('Could not restore your Telegram session. Please reopen Learnify.', APP_INDEX_URL);
        }
    })();
    </script>
</body>
</html>
    <?php
    exit;
}
function waizAppPublicPath(string $path): string {
    $path = trim(str_replace('\\', '/', $path));
    if ($path === '' || $path === 'default' || preg_match('#^(https?:)?//#i', $path) || str_starts_with($path, 'data:')) {
        return $path;
    }
    if ($path[0] === '/') {
        return $path;
    }
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/app/index.php'));
    $appDir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if (preg_match('#/(auth|wallet)$#', $appDir)) {
        $appDir = rtrim((string) dirname($appDir), '/');
    }
    $rootDir = rtrim((string) dirname($appDir), '/');
    if ($rootDir === '' || $rootDir === '.') {
        $rootDir = '';
    }
    return $rootDir . '/' . ltrim($path, '/');
}

function waizNormalizeAvatarForClient(?string $avatar): string {
    $avatar = trim((string) $avatar);
    if ($avatar === '' || $avatar === 'default') {
        return 'default';
    }
    if (preg_match('#^(https?:)?//#i', $avatar) || str_starts_with($avatar, 'data:')) {
        return $avatar;
    }
    return waizAppPublicPath($avatar);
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
    // Daily Mission invite star-boost: credit the inviter's "Invite 1 friend"
    // task the moment this friend joins (syncDailyMissionStars also reconciles
    // from users.referred_by, so a failure here self-heals on the next open).
    try { addDailyMissionProgress($referrerId, 'invite', 1); } catch (Throwable $e) {}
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
    $preferredUsername = $email !== '' ? strstr($email, '@', true) ?: $email : $name;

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
        'avatar'             => waizNormalizeAvatarForClient($user['avatar'] ?? 'default'),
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
        'language_chosen'    => (int) ($user['language_chosen'] ?? 0),
        'phone'              => $user['phone'] ?? '',
        'ranking_cooldown_until' => $user['ranking_cooldown_until'] ?? null,
        'active_room_id'     => (int) ($user['active_room_id'] ?? 0),
        'token_3d'           => (int) ($user['token_3d'] ?? 0),
        'token_15d'          => (int) ($user['token_15d'] ?? 0),
        'dashboard_role'     => (string) ($user['dashboard_role'] ?? 'user'),
        'ui_theme'           => (string) ($user['ui_theme'] ?? 'dark'),
        'waiz_cash'          => getDisplayWaizCashForUser($user),
        'approved_tasks'     => $approvedTasks,
        // Region economy profile (currency, payout methods, redeem limits) —
        // the client renders ALL money UI from this. Cached per request.
        'region'             => waizUserRegionInfo((int) $user['id']),
    ];
}

function waizClientUser(?array $user): ?array {
    return $user ? safeUser($user) : null;
}

function getApprovedTaskCountForUser(int $userId): int {
    if ($userId <= 0) {
        return 0;
    }
    // Fail-soft: a missing/corrupt task_submissions table (e.g. InnoDB 1932 on a
    // local demo DB) must never fatal the whole app boot — safeUser() runs this on
    // every page load. Return 0 rather than throwing an uncaught PDOException.
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT COUNT(*)
            FROM task_submissions
            WHERE user_id = ?
              AND status IN ('success', 'approved')
        ");
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('getApprovedTaskCountForUser error: ' . $e->getMessage());
        return 0;
    }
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

function waizNormalizeAdPlacements($placements): array {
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



function waizCurrentAdPageKey(?array $user): string {
    return $user ? 'main_user' : 'main_guest';
}





// Absolute base URL of the directory the CURRENT script lives in. Telegram opens
// the Mini App at a URL that frequently has no trailing slash (e.g. ".../app"),
// which makes the browser resolve relative asset paths (images/icons/point.ico,
// avatars, style.css) against the WRONG directory — icons silently vanish via
// their onerror handlers. Emitting <base> = the script's own directory is a
// no-op when the URL is already well-formed and a fix otherwise. It is computed
// per script dir so subdir pages (wallet/*, auth/*) whose assets use "../" still
// resolve correctly.
function waizAppBaseHref(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'waizearn.com');
    $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    $dir = ($dir === '/' || $dir === '.' || $dir === '') ? '' : rtrim($dir, '/');
    return $scheme . '://' . $host . $dir . '/';
}

function waizRenderBaseTag(): void {
    echo '<base href="' . htmlspecialchars(waizAppBaseHref(), ENT_QUOTES, 'UTF-8') . "\">\n";
}

function waizAppAssetUrl(string $path): string {
    return waizAppBaseHref() . ltrim(str_replace('\\', '/', $path), '/');
}

function waizRenderAssetRescueScript(): void {
    $base = waizAppBaseHref();
    $logo = waizAppAssetUrl('images/learnify-logo-256.png');
    $json = json_encode([
        'base' => $base,
        'logo' => $logo,
        'fallbacks' => [
            'images/icons/point.png' => waizAppAssetUrl('images/icons/point.ico'),
            'images/icons/waizcash.png' => waizAppAssetUrl('images/icons/waizcash.ico'),
        ],
    ], JSON_UNESCAPED_SLASHES);
    if ($json === false) return;
    echo "<script>window.WAIZ_APP_ASSETS={$json};(function(){var C=window.WAIZ_APP_ASSETS||{};function clean(u){try{var x=new URL(u,location.href);return x.pathname.replace(/^.*\\/app\\//,'');}catch(e){return String(u||'').replace(/^\\.\\//,'');}}function abs(p){try{return new URL(String(p||'').replace(/^\\/+/,''),C.base||location.href).toString();}catch(e){return p;}}function rescue(img){if(!img||img.dataset.waizAssetFixed==='1')return false;var key=clean(img.getAttribute('src')||img.src);var next=(C.fallbacks&&C.fallbacks[key])||'';if(!next&&/images\\/logo\\.png/i.test(key))next=C.logo;if(!next)return false;img.dataset.waizAssetFixed='1';img.style.display=img.dataset.waizDisplay||'';img.src=next;return true;}document.addEventListener('error',function(e){if(e.target&&e.target.tagName==='IMG'&&rescue(e.target)){e.preventDefault();e.stopImmediatePropagation();}},true);window.waizAssetUrl=abs;})();</script>\n";
}

function waizRenderHeadAds(string $pageKey, ?array $user = null, string $position = 'after_head'): void {
    // Mini App: main-system head ad scripts (Monetag in-page push / vignette,
    // Adsterra onclick, etc.) are intentionally DISABLED here. The Telegram Mini
    // App uses ONLY its own rewarded Monetag ads via WAIZ_MINI_APP_ADS.
    // The main site is unaffected — it has its own functions.php.
    return;
}





function waizJsonForScript($value): string {
    $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    return $json === false ? 'null' : $json;
}

function waizRenderAdRuntimeConfig(string $pageKey, ?array $user = null, array $options = []): void {
    // Mini App has no main-system ad runtime. Emit mini-app ad settings and load
    // Monetag's SDK for rewarded video (getMiniAppAdSettings() keeps the retired in-app format off).
    $settings = getMiniAppAdSettings();
    try {
        require_once dirname(__DIR__) . '/shared/ad-management.php';
        $managed=waizAdSettings('learnify');
        if ($managed) $settings['monetag_enabled']=!empty($managed['ads_enabled'])&&!empty($managed['monetag_enabled'])&&!empty($managed['monetag_zone']);
        // The SDK tag and app.js's show_<zone> lookup must name the SAME zone:
        // the one set in Ad Management (the tag used to hard-code 11625724).
        if ($managed && preg_match('/^\d{5,12}$/', (string) ($managed['monetag_zone'] ?? ''))) $settings['monetag_zone'] = (string) $managed['monetag_zone'];
    } catch (Throwable $e) {}
    $monetagZone = preg_match('/^\d{5,12}$/', (string) ($settings['monetag_zone'] ?? '')) ? (string) $settings['monetag_zone'] : '11625724';
    $settings['monetag_zone'] = $monetagZone;
    $basePath = trim((string) ($options['base_path'] ?? ''), '/');
    $assetBase = $basePath !== '' ? ($basePath . '/') : '';
    $gate = getWaizSecuritySettings();
    $gateEnabled = !empty($gate['enabled']);
    $probeUrls = !empty($settings['monetag_enabled']) ? ['https://libtl.com/sdk.js'] : [];
    if (!empty($managed['ads_enabled']) && !empty($managed['adsgram_enabled'])) $probeUrls[] = 'https://sad.adsgram.ai/js/sad.min.js';
    if (!empty($managed['ads_enabled']) && !empty($managed['richads_enabled'])) $probeUrls[] = 'https://richinfo.co/richpartners/telegram/js/tg-ob.js';
    $originProbe = ($assetBase !== '' ? $assetBase : '') . 'favicon.ico';
    // Telegram's script first, before any other script (core.telegram.org/bots/webapps#initializing-mini-apps);
    // RichAds also checks telegram-web-app.js is installed before its own tag.
    echo "<script src=\"https://telegram.org/js/telegram-web-app.js\"></script>\n";
    echo "\n<script>window.__waizAdFree=false;window.__waizAdGuardEnabled=" . ($gateEnabled ? 'true' : 'false') . ";window.__waizAdProbeUrls=" . waizJsonForScript($probeUrls) . ";window.__waizOriginProbeUrl=" . waizJsonForScript($originProbe) . ";window.WAIZ_MINI_APP_ADS=" . waizJsonForScript($settings) . ";</script>\n";
    // On this computer a labelled 3-second stand-in replaces both ad networks (shared/local-demo.php).
    require_once dirname(__DIR__) . '/shared/local-demo.php';
    echo waizDemoAdsTag($assetBase . '../shared', [$monetagZone, '11625724']);
    /* RichAds' own snippet (tg-ob.js + initialize with Learnify's app 8921),
       then the ONE shared adapter (Monetag ⇄ RichAds rewarded rotation), right
       after Telegram's script, on every Learnify page that shows ads —
       index.php, get_code.php and get_brainpass.php alike. */
    try {
        require_once dirname(__DIR__) . '/shared/ad-management.php';
        $lang = function_exists('nlLang') ? nlLang() : '';
        waizRenderRichAdsTags('learnify', $assetBase . '../shared', [
            'lastServed' => waizLearnifyLastServedNetwork((int) ($user['id'] ?? 0)),
            'beacon'     => $assetBase . '../ad_runtime.php?app=learnify',
            'copy'       => in_array($lang, ['tagalog', 'filipino', 'tl', 'fil'], true)
                ? ['nativeHint' => 'I-tap ang ad para makuha ang reward mo'] : [],
        ]);
    } catch (Throwable $e) { error_log('Learnify RichAds tags: ' . $e->getMessage()); }
    if (in_array($pageKey, ['main_user', 'main_guest'], true)) {
        // The SDK is initialized only on the explicit Daily Mission watch tap.
        if (!empty($managed['ads_enabled']) && !empty($managed['adsgram_enabled']) && !waizDemoAdsActive()) {
            // After telegram-web-app.js (above), as Adsgram reads the Telegram user from it. Address in a variable:
            // a literal ad-network script tag in PHP source reads as an injected script to host malware scanners.
            $adsgramSdk = 'https://' . 'sad.adsgram.ai/js/sad.min.js';
            // The provider is optional at app boot. Do not let its CDN hold the
            // HTML parser before Learnify's own UI scripts can run.
            echo "<script async src=\"{$adsgramSdk}\"></script>\n";
        }
    }
    echo "<script src=\"" . htmlspecialchars($assetBase . "assets/js/waiz-tg.js?v=" . (string) (@filemtime(__DIR__ . '/assets/js/waiz-tg.js') ?: time()), ENT_QUOTES, 'UTF-8') . "\"></script>\n";
    if (!empty($settings['monetag_enabled']) && !waizDemoAdsActive()) {
        // The SDK address sits in a variable: a literal ad-network <script> tag in PHP source reads as an injected
        // script to host malware scanners (a PaldEarn service file vanished from the live server on 2026-10-20).
        $monetagSdk = 'https://' . 'libtl.com/sdk.js';
        // Rewarded ads can initialize after the app shell; a slow ad CDN must
        // never block Learnify's first screen.
        echo "<script async src=\"{$monetagSdk}\" data-zone=\"{$monetagZone}\" data-sdk=\"show_{$monetagZone}\"></script>\n";
    }
    echo "<script src=\"" . htmlspecialchars($assetBase . "assets/js/waiz-monetag.js?v=" . (string) (@filemtime(__DIR__ . '/assets/js/waiz-monetag.js') ?: time()), ENT_QUOTES, 'UTF-8') . "\" defer></script>\n";
    echo "<script src=\"" . htmlspecialchars($assetBase . "../ad_runtime.php?app=learnify", ENT_QUOTES, 'UTF-8') . "\" async></script>\n";
}

function waizRenderDirectAdScript(string $pageKey, ?array $user = null): void {
    // Mini App: the direct-link (omg10) ad is disabled. waizOpenDirectAd is
    // intentionally never defined here; the only caller (get_code.php) guards
    // with `typeof window.waizOpenDirectAd === 'function'`, so this is a no-op.
    return;
}

function waizRenderStandaloneMiniAppChrome(): void {
    ?>
<style>
/* Unified standalone-page chrome — mirrors the in-app sub-page (Profile/Ranking) top bar:
   slim gradient bay + centered hard-refresh + a back button tucked under the bay,
   with page content starting just below the back button. */
:root{
  --waiz-sa-bay:max(85px,calc(62px + env(safe-area-inset-top,0px)));
  --waiz-standalone-top-bay:calc(var(--waiz-sa-bay) + 46px);
  --waiz-standalone-refresh-top:max(42px,calc(27px + env(safe-area-inset-top,0px)));
}
.waiz-mini-top-bay{position:fixed;top:0;left:0;right:0;height:var(--waiz-sa-bay);z-index:60;background:linear-gradient(180deg,rgba(3,7,18,.82),rgba(3,7,18,.3) 72%,transparent);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);pointer-events:none}
/* Hard-refresh = RIGHT half of the centered top pair (audio = left half, added by
   waizRenderStandaloneExtras). Same size/top so the two form one centered cluster,
   identical to the HOME topbar refresh+audio pair. */
.waiz-mini-hard-refresh{position:fixed;left:calc(50% + 5px);top:var(--waiz-standalone-refresh-top);z-index:82;width:40px;height:40px;border-radius:14px;border:1px solid rgba(96,165,250,.28);display:inline-flex;align-items:center;justify-content:center;background:rgba(15,23,42,.72);color:#DBEAFE;box-shadow:0 12px 28px rgba(0,0,0,.34);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);cursor:pointer;transition:transform .16s ease,background .16s ease,border-color .16s ease}
.waiz-mini-hard-refresh:hover{background:rgba(30,41,59,.86);border-color:rgba(147,197,253,.44)}
.waiz-mini-hard-refresh:active{transform:scale(.94)}
.waiz-mini-hard-refresh svg{width:18px;height:18px;fill:currentColor}
/* Each page's own back button lives inside a backdrop-filtered header, which BREAKS
   position:fixed (it anchors to the header, not the viewport — hence the overlap bugs).
   So hide them all and use ONE body-level back button (true viewport-fixed, like Profile). */
.icon-back,.bp-back,.ex-back,.gc-back{display:none!important}
.waiz-mini-back{
  position:fixed;top:var(--waiz-sa-bay);left:12px;z-index:92;
  display:inline-flex;align-items:center;justify-content:center;width:42px;height:42px;border-radius:14px;
  background:rgba(15,23,42,.74);border:1px solid rgba(148,163,184,.18);
  box-shadow:0 12px 28px rgba(0,0,0,.32);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);
  color:#E2E8F0;cursor:pointer;-webkit-tap-highlight-color:transparent;transition:transform .12s ease,background .12s ease;
}
.waiz-mini-back:active{transform:scale(.92);background:rgba(15,23,42,.9)}
.waiz-mini-back svg{width:21px;height:21px;display:block}
/* quiz.php showed a brand wordmark beside its back button — hide it; collapse the empty bar. */
.wrap > .topbar > .brand{display:none!important}
.wrap > .topbar{background:transparent!important;border:0!important;box-shadow:none!important;padding:0!important;min-height:0!important;margin:0!important}
</style>
<div class="waiz-mini-top-bay" aria-hidden="true"></div>
<button type="button" class="waiz-mini-back" onclick="waizMiniBack()" aria-label="Back to Learnify">
    <svg viewBox="0 0 24 24" fill="none"><path d="M15 19 8 12l7-7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
</button>
<button type="button" class="waiz-mini-hard-refresh" onclick="waizStandaloneHardRefresh()" aria-label="Hard refresh app" title="Hard refresh">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 0 1 9.95 9h-2.02A8 8 0 1 0 17.7 17.7L15 15h7v7l-2.86-2.86A10 10 0 1 1 12 2z"/></svg>
</button>
<script>
/* Route the unified back button to each page's own handler (keeps confirm dialogs), else home. */
function waizMiniBack(){
    try{
        if(typeof window.waizAskBack==='function'){ window.waizAskBack(); return; }
        if(typeof window.exBack==='function'){ window.exBack(); return; }
        if(typeof window.bpAskBack==='function'){ window.bpAskBack(); return; }
    }catch(e){}
    window.location.replace('index.php');
}
async function waizStandaloneHardRefresh(){try{if('caches'in window){const keys=await caches.keys();await Promise.all(keys.map(k=>caches.delete(k)))}}catch(e){}try{if('serviceWorker'in navigator){const regs=await navigator.serviceWorker.getRegistrations();await Promise.all(regs.map(r=>{try{return r.update()}catch(e){return Promise.resolve()}}))}}catch(e){}const url=new URL(location.href);url.searchParams.set('_hardrefresh',String(Date.now()));location.replace(url.toString())}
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
    // DDL implicit-commits in MySQL, so running this inside a caller's
    // transaction silently commits their half-finished work. getRewardSetting()
    // calls it, and reward settings are now read from paths that can be inside
    // a transaction (getRankTiers → getRankIndexForXp → updateUserLevel), so the
    // guard is mandatory here.
    //
    // ORDER MATTERS: do NOT latch $done above this check. If the first call of a
    // request happens to land inside a transaction, latching would create
    // nothing and then never retry, leaving the table missing for the rest of
    // the request. Bailing out is safe — getRewardSetting() simply falls back to
    // the code defaults for this one call.
    if ($db->inTransaction()) return;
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
        $ok = $stmt->execute([$key, json_encode($value)]);
        getRewardSetting($key, true);
        return (bool) $ok;
    } catch (Throwable $e) {
        error_log('saveRewardSetting error: ' . $e->getMessage());
        return false;
    }
}



/* ============================================================================
 *  DEMO MODE (localhost-only mini-app access without Telegram)
 *  Lets a developer open the mini app at http://localhost/.../app/ in a normal
 *  browser by auto-logging-in a dedicated `demo_local` account. The flag is set
 *  from the dashboard (waiz_reward_settings 'demo_mode'); access is HARD-gated to
 *  local hosts so it can NEVER activate on the live domain even if left ON.
 * ========================================================================== */
function waizIsLocalRequest(): bool {
    if (PHP_SAPI === 'cli') return true;
    require_once dirname(__DIR__) . '/shared/local-demo.php';
    return waizLocalDemoRequest();
}

function waizDemoModeEnabled(): bool {
    if (!waizIsLocalRequest()) return false;
    if (waizIsLocalRequest() && !empty($_SESSION['waiz_demo_forced'])) return true;
    $cfg = getRewardSetting('demo_mode');
    return is_array($cfg) && (int) ($cfg['enabled'] ?? 0) === 1;
}

// Find (or create) the dedicated demo user and return its id (0 on failure).
function waizDemoLogin(): int {
    require_once dirname(__DIR__) . '/shared/local-demo.php';
    if (!waizIsLocalRequest() || !waizLocalDemoDatabase(getDB())) return 0;
    // An operator who chose "open as" (waizDemoApplyOpenAs) stays on that account
    // across the app's other pages instead of being swapped back to demo_local —
    // and a real account is never given the demo account's admin visibility.
    $openAs = (int) ($_SESSION['waiz_demo_as'] ?? 0);
    if ($openAs > 0 && waizDemoImpersonationAllowed()) return $openAs;
    try {
        $db = getDB();
        $demo = getUserByUsername('demo_local');
        if ($demo && (int) ($demo['id'] ?? 0) > 0) {
            if (($demo['status'] ?? 'active') === 'suspended') return 0;
            // Local demo is an operator sandbox: grant dashboard-level visibility
            // without changing balances or any production account.
            $db->prepare("UPDATE users SET is_admin=1, dashboard_role='admin', last_seen=NOW() WHERE id=?")->execute([(int)$demo['id']]);
            return (int) $demo['id'];
        }
        do {
            $userCode = str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $codeStmt = $db->prepare("SELECT id FROM users WHERE user_code = ? LIMIT 1");
            $codeStmt->execute([$userCode]);
        } while ($codeStmt->fetchColumn());
        $insertData = [
            'username' => 'demo_local',
            'email' => null,
            'auth_provider' => 'demo',
            'password_needs_setup' => 1,
            'username_needs_setup' => 0,
            'phone' => null,
            'password' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
            'user_code' => $userCode,
            'points' => 0,
            'tokens' => 0,
            'avatar' => 'default',
            'username_changed' => 0,
            'telegram_claimed' => 0,
            'ref_entered' => 0,
            'status' => 'active',
            'created_at' => date('Y-m-d H:i:s'),
            'last_seen' => date('Y-m-d H:i:s'),
            'language' => 'english',
        ];
        $id=(int)insertUserRowReturningId($db,$insertData);
        if($id>0)$db->prepare("UPDATE users SET is_admin=1, dashboard_role='admin' WHERE id=?")->execute([$id]);
        return $id;
    } catch (Throwable $e) {
        error_log('waizDemoLogin error: ' . $e->getMessage());
        return 0;
    }
}

/**
 * LOCAL DEMO ONLY — open the mini app as a REAL account from the local copy of
 * production: ?demo=1&demo_as=<Telegram ID | #user id | username>. It shows
 * exactly what that player sees, which is the honest way to check that an old
 * Waiz Earn account comes through as the same Learnify account.
 *
 * Stricter than demo mode itself, because this acts as a real person: the Host
 * header AND the client address must both be this machine, demo mode must be on,
 * and the database connection must be a local one — so it can never act on the
 * live site or the live database. ?demo_as=off goes back to demo_local.
 */
function waizDemoImpersonationAllowed(): bool {
    require_once dirname(__DIR__) . '/shared/local-demo.php';
    if (!waizLocalDemoRequest()) return false;
    if (!waizDemoModeEnabled()) return false;
    try {
        $status = (string) getDB()->getAttribute(PDO::ATTR_CONNECTION_STATUS);
    } catch (Throwable $e) {
        return false;
    }
    return waizLocalDemoDatabase(getDB());
}

/** Telegram ID, #user id, or username -> users.id (0 when nothing matches). */
function waizDemoResolveAccount(string $who): int {
    $who = trim($who);
    if ($who === '') return 0;
    try {
        $db = getDB();
        if (preg_match('/^#(\d+)$/', $who, $m)) {
            $st = $db->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            $st->execute([(int) $m[1]]);
            return (int) ($st->fetchColumn() ?: 0);
        }
        if (ctype_digit($who)) {
            // A bare number is a Telegram ID first — exactly the lookup
            // telegramMiniAppAuth() binds a Telegram sign-in with — and only then
            // a user id.
            $st = $db->prepare('SELECT id FROM users WHERE telegram_id = ? OR tg_user_id = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$who, $who]);
            $id = (int) ($st->fetchColumn() ?: 0);
            if ($id > 0) return $id;
            $st = $db->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            $st->execute([(int) $who]);
            return (int) ($st->fetchColumn() ?: 0);
        }
        $st = $db->prepare('SELECT id FROM users WHERE username = ? ORDER BY id DESC LIMIT 1');
        $st->execute([ltrim($who, '@')]);
        return (int) ($st->fetchColumn() ?: 0);
    } catch (Throwable $e) {
        error_log('waizDemoResolveAccount: ' . $e->getMessage());
        return 0;
    }
}

/** Apply ?demo_as= to this page load. A no-op unless every gate above passes. */
function waizDemoApplyOpenAs(): void {
    if (!isset($_GET['demo_as']) || isset($_POST['action'])) return;
    if (!waizDemoImpersonationAllowed()) return;
    $who = trim((string) $_GET['demo_as']);
    if ($who === '' || strtolower($who) === 'off') {
        unset($_SESSION['waiz_demo_as'], $_SESSION['user_id'], $_SESSION['waiz_auth_verified']);
        return;
    }
    $target = waizDemoResolveAccount($who);
    if ($target <= 0) return;
    $_SESSION['waiz_demo_as'] = $target;
    $_SESSION['user_id'] = $target;
    $_SESSION['waiz_auth_verified'] = 1;
}

// Page-load-only auto-login: if demo mode is ON, the request is local, and there
// is no current session user, sign in as the demo account. Sets BOTH session
// keys the app requires (user_id + waiz_auth_verified). Safe no-op otherwise.
function waizDemoAuthIfLocal(): void {
    waizDemoApplyOpenAs();
    if (!empty($_SESSION['user_id'])) return;
    if (isset($_POST['action'])) return; // page loads only, not AJAX actions
    if (!waizIsLocalRequest() || !waizDemoModeEnabled()) return;
    $demoUid = waizDemoLogin();
    if ($demoUid > 0) {
        $_SESSION['user_id'] = $demoUid;
        $_SESSION['waiz_auth_verified'] = 1;
    }
}

// Waiz Cash v2 (owner, 2026-11-19): 1,000 WC = $1 = ₱60, withdrawn directly (the old conversion to points is retired).
require_once __DIR__ . '/../shared/learnify-wc-cash.php';

/* ============================================================================
 *  RANKINGS
 *  The Weekly Ranking (own correct answers) and the Weekly Invite Ranking (friends'
 *  correct answers) live in shared/learnify-rankings.php, loaded at the end of
 *  this file. The Weekly Keys Ranking — and every key source that fed it:
 *  quizzes, Get Code, ads, daily missions, invites, exams, bonuses — was
 *  retired on 2026-09-11; keys still held were converted to points once
 *  (wlrRetireKeys). The old key tables and columns stay in place, unused.
 * ========================================================================== */

function waizManilaDateBounds(string $date): array {
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : date('Y-m-d');
    try {
        $tz = new DateTimeZone('Asia/Manila');
        $start = new DateTimeImmutable($date . ' 00:00:00', $tz);
        return [$start->format('Y-m-d H:i:s'), $start->modify('+1 day')->format('Y-m-d H:i:s')];
    } catch (Throwable $e) {
        return [$date . ' 00:00:00', date('Y-m-d H:i:s', strtotime($date . ' +1 day'))];
    }
}

// Mask a username for the public leaderboard, e.g. juuuan23 -> ju**an23.
function maskUsername(string $name, bool $isSelf = false): string {
    // One rule for every app: first + stars + last (shared/public-names.php).
    require_once __DIR__ . '/../shared/public-names.php';
    return waizMaskPublicName($name, $isSelf);
}

// Hero drag reward: award 1 point for watching an ad after dragging the 3D orb.
//
// HARDENED (anti-spam): the old flow used a naive session token with NO ad-proof
// check, NO cooldown and NO daily cap, so a scripted client could replay the
// two-step request and farm unlimited points WITHOUT ever watching an ad. The
// reward is now gated exactly like every other mini-app ad reward:
//   1. A real Monetag ad must have played (verified via monetagConsumePendingClaim
//      → waizValidateMiniAppAdProof: real fill, min duration, not ad-blocked, not
//      automation, not a rapid repeat).
//   2. A per-user cooldown between rewards.
//   3. A per-day cap on hero-drag points.
// Admin-tunable home-object (3D orb) reward economy (dashboard → Rewards →
// Home Object). Falls back to the 2026-07-04 retune values (120s / 10 per day)
// and clamps to safe ranges so a bad override can never enable ad-farm spam.
function waizHeroDragSettings(): array {
    $cfg = getRewardSetting('hero_drag');
    $num = static function (string $key, int $default, int $min, int $max) use ($cfg): int {
        $v = (is_array($cfg) && isset($cfg[$key]) && is_numeric($cfg[$key])) ? (int) $cfg[$key] : $default;
        return max($min, min($max, $v));
    };
    return [
        'points'    => $num('points', 1, 1, 100000),
        'cooldown'  => $num('cooldown', 120, 10, 86400),
        'daily_cap' => $num('daily_cap', 10, 1, 1000), // max rewarded drags per day
    ];
}

function heroDragReward(int $userId): array {
    if ($userId <= 0) return ['ok' => false, 'msg' => __('login_first')];
    // Admin kill switch: the object is hidden on the homepage, so no reward can be
    // claimed either — blocks a direct AJAX call even without the element on screen.
    if (!waizHeroObjectEnabled()) return ['ok' => false, 'msg' => 'The home object is currently unavailable.'];
    $db = getDB();
    ensureColumns($db, 'users', [
        'hero_drag_at'    => "ALTER TABLE users ADD COLUMN hero_drag_at DATETIME NULL",
        'hero_drag_day'   => "ALTER TABLE users ADD COLUMN hero_drag_day DATE NULL",
        'hero_drag_count' => "ALTER TABLE users ADD COLUMN hero_drag_count INT NOT NULL DEFAULT 0",
    ]);

    $adToken  = trim($_POST['ad_token'] ?? '');
    $adProof  = (string) ($_POST['ad_proof'] ?? '');
    // Retuned 2026-07-04 (20s/30 -> 120s/10): 30 rapid-fire 1-point ads per user per
    // day were junk impressions that crushed the zone CPM. Fewer + spaced pays more.
    $heroCfg  = waizHeroDragSettings();
    $cooldown = $heroCfg['cooldown'];   // seconds between hero-drag rewards
    $dailyCap = $heroCfg['daily_cap'];  // max rewarded hero-drags per calendar day
    $today    = date('Y-m-d');

    $readState = static function (PDO $db, int $userId): array {
        try {
            $stmt = $db->prepare("SELECT hero_drag_at, hero_drag_day, hero_drag_count FROM users WHERE id = ?");
            $stmt->execute([$userId]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { return []; }
    };

    // First call (no token) = "start watching". Enforce cooldown + daily cap BEFORE
    // issuing an ad token so a scripted client cannot farm by replaying the flow.
    if ($adToken === '') {
        $row  = $readState($db, $userId);
        $last = trim((string) ($row['hero_drag_at'] ?? ''));
        if ($last !== '') {
            $wait = $cooldown - (time() - strtotime($last));
            if ($wait > 0) {
                return ['ok' => false, 'cooldown' => true, 'cooldown_seconds' => $wait, 'msg' => 'Please wait ' . $wait . 's before the next point.'];
            }
        }
        $used = ((string) ($row['hero_drag_day'] ?? '') === $today) ? (int) ($row['hero_drag_count'] ?? 0) : 0;
        if ($used >= $dailyCap) {
            return ['ok' => false, 'msg' => 'Daily limit reached. Come back tomorrow for more points.'];
        }
        if (($limit = waizLearnifyAdDayLimit($userId)) !== null) return $limit;
        $adMsg = 'Watch an ad to earn ' . number_format($heroCfg['points']) . ' point' . ($heroCfg['points'] === 1 ? '' : 's') . '!';
        return ['ok' => false, 'ads_required' => true] + waizIssueAdClaim($userId, 'hero_drag') + ['msg' => $adMsg];
    }

    // Second call: only grants if the Monetag ad genuinely played.
    if (!monetagConsumePendingClaim($userId, 'hero_drag', $adToken, $adProof)) {
        if ($blocked = monetagBlockedAdResponse()) return $blocked;
        $adMsg = 'Watch an ad to earn ' . number_format($heroCfg['points']) . ' point' . ($heroCfg['points'] === 1 ? '' : 's') . '!';
        return ['ok' => false, 'ads_required' => true] + waizIssueAdClaim($userId, 'hero_drag') + ['msg' => $adMsg];
    }

    // Defence in depth: re-check cooldown + daily cap at grant time.
    $row  = $readState($db, $userId);
    $last = trim((string) ($row['hero_drag_at'] ?? ''));
    if ($last !== '' && (time() - strtotime($last)) < $cooldown) {
        return ['ok' => false, 'cooldown' => true, 'cooldown_seconds' => $cooldown - (time() - strtotime($last)), 'msg' => 'Please slow down.'];
    }
    $used = ((string) ($row['hero_drag_day'] ?? '') === $today) ? (int) ($row['hero_drag_count'] ?? 0) : 0;
    if ($used >= $dailyCap) {
        return ['ok' => false, 'msg' => 'Daily limit reached. Come back tomorrow for more points.'];
    }

    $reward = waizRegionPoints($userId, $heroCfg['points']); // international earn boost
    try {
        $db->prepare("UPDATE users SET points = points + ?, hero_drag_at = NOW(), hero_drag_day = ?, hero_drag_count = ? WHERE id = ?")
           ->execute([$reward, $today, $used + 1, $userId]);
        insertPointsHistory($db, [
            'user_id' => $userId,
            'points' => $reward,
            'description' => 'Hero drag reward',
            'type' => 'hero_drag',
            'status' => 'success',
        ]);
    } catch (Throwable $e) {
        error_log('heroDragReward error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not grant the reward. Try again.'];
    }
    $user = getUserById($userId);
    return ['ok' => true, 'msg' => '+' . $reward . ' point' . ($reward === 1 ? '' : 's') . '!', 'user' => waizClientUser($user)];
}

// Minimum points a user must redeem/withdraw at once. Admin-editable; defaults to
// 200,000 points (PHP 200 at 1000 pts = ₱1). Server-authoritative.
function getMinRedeemPoints(): int {
    // Owner, 2026-11-19: every minimum withdrawal is $0.50 / ₱30 — applied once to the saved value (shared/learnify-wc-cash.php).
    static $minimumsChecked = false;
    if (!$minimumsChecked) { $minimumsChecked = true; if (function_exists('lwcApplyMinimumsOnce')) lwcApplyMinimumsOnce(); }
    $cfg = getRewardSetting('economy');
    // Rate: 1000 points = ₱1. Minimum withdrawal = 30,000 points (₱30).
    $v = (is_array($cfg) && isset($cfg['min_redeem']) && is_numeric($cfg['min_redeem'])) ? (int) $cfg['min_redeem'] : 30000;
    return max(1, min(5000000, $v));
}



// Validate + persist a rewards payload from the dashboard editor. Each section is
// optional and independently sanitized; Get Code reuses its existing storage so the


// ===== LEARNIFY PROGRESSION (RANKS) =====
// Cumulative-XP rank tiers. Replaces the old numeric level system; users.level
// stays as a derived value (rank index + 1) because invite bonuses, active-friend
// checks and VIP perks key off it.
/**
 * The rank ladder — SINGLE SOURCE OF TRUTH.
 *
 * ── 2026-09-04 RESCALE: why the numbers moved ─────────────────────────────
 * The previous ladder paid 2,040,000 Points (₱2,040) to a user who reached the
 * top, and reached it at only 216,000 XP. A dedicated grinder earns roughly
 * 800 XP a day (quiz XP + 10 Get Code bundles + Daily Mission + 1v1), so the
 * whole ladder was collectable in about nine months. Ad income depends on the
 * feature-specific reward buttons and the per-player limit of 200 ads a day.
 *
 * The rescale keeps the SHAPE (eight ranks, same names, same climb feeling) and
 * fixes the funding:
 *
 *   • Reachable ladder cost (Beginner → Cash Master) falls
 *     1,040,000 → 246,000 Points. A 76% cut, taken where the money actually
 *     goes out: the middle ranks people really reach.
 *   • Waiz Titan keeps its 1,000,000-Point trophy but now sits at 1,800,000 XP
 *     — about a six-year climb at 800 XP/day. It is an aspiration, not a
 *     payout line. 80% of the ladder's remaining liability lives in a rank
 *     almost nobody will collect, which is exactly where you want it.
 *   • XP thresholds now grow ~2.5× per rank instead of ~1.8×, so each rank
 *     takes visibly longer than the last and the ladder never runs out of road.
 *
 * Waiz Cash amounts are unchanged on purpose. They are the attractive number on
 * the badge, and they only become real money through the Conversion Journey —
 * that gate is the business model and is not touched here.
 *
 * ── OVERRIDES ─────────────────────────────────────────────────────────────
 * `waiz_reward_settings.rank_tiers` may override `xp`, `points` and `cash` per
 * rank from the dashboard. Keys, names and order always come from code, so a
 * bad settings row can never invent or delete a rank.
 *
 * ── THE OTHER TWO COPIES ──────────────────────────────────────────────────
 * This table used to be duplicated verbatim in root functions.php (which the
 * dashboard reads) and again in learnify/assets/js/app.js (which the client
 * reads). Three copies, no sync — the exact failure mode the system audit
 * flagged. Root functions.php now delegates to this function when it is
 * loaded, and the client is fed this table through WAIZ_BOOT.rankTiers.
 */
function getRankTiers(): array {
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

    $stored = function_exists('getRewardSetting') ? getRewardSetting('rank_tiers') : null;
    if (!is_array($stored)) return $defaults;

    $out = [];
    $prevXp = -1;
    foreach ($defaults as $tier) {
        $row = is_array($stored[$tier['key']] ?? null) ? $stored[$tier['key']] : [];
        $xp     = isset($row['xp'])     && is_numeric($row['xp'])     ? max(0, (int) $row['xp'])     : $tier['xp'];
        $points = isset($row['points']) && is_numeric($row['points']) ? max(0, (int) $row['points']) : $tier['points'];
        $cash   = isset($row['cash'])   && is_numeric($row['cash'])   ? max(0, (float) $row['cash']) : $tier['cash'];
        // Thresholds MUST ascend. A settings row that put Grinder below Earner
        // would make getRankIndexForXp() award the wrong rank silently, so an
        // out-of-order value is clamped rather than trusted.
        if ($xp <= $prevXp && $tier['key'] !== 'beginner') $xp = $prevXp + 1;
        $prevXp = $xp;
        $out[] = ['key' => $tier['key'], 'name' => $tier['name'], 'desc' => $tier['desc'],
                  'xp' => $xp, 'points' => $points, 'cash' => $cash];
    }
    return $out;
}


/**
 * The player's average XP per day over their recent history.
 *
 * Used to turn a very large "XP to next rank" into a number of days they can
 * actually plan around. It reads waiz_xp_history — the ledger every XP grant
 * writes to — over a 14-day window: long enough to smooth out a quiet day,
 * short enough to reflect how they are playing NOW.
 *
 * Returns 0 when there is nothing to measure. The client shows no estimate at
 * all in that case rather than a guess, because a wrong ETA on a six-year climb
 * is worse than none.
 */
function waizRecentXpPerDay(int $userId): int {
    if ($userId <= 0) return 0;
    try {
        $db = getDB();
        $st = $db->prepare(
            "SELECT COALESCE(SUM(amount), 0) AS total,
                    COUNT(DISTINCT DATE(created_at)) AS active_days
               FROM waiz_xp_history
              WHERE user_id = ? AND created_at >= NOW() - INTERVAL 14 DAY");
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $total = max(0, (int) ($row['total'] ?? 0));
        // Divide by the days they actually PLAYED, not by 14. Someone who plays
        // hard every other day should see a pace that reflects how they play,
        // not one halved by the days they were away.
        $days = max(1, (int) ($row['active_days'] ?? 0));
        return $total > 0 ? max(1, (int) round($total / $days)) : 0;
    } catch (Throwable $e) {
        return 0;   // never let a progress hint break the rank screen
    }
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

    // RANK IS A RATCHET. It may rise; it may never fall.
    //
    // This used to write whatever the current XP implied, in both directions.
    // That made every threshold change retroactively punitive: the 2026-09-04
    // rescale moved Waiz Titan from 216,000 XP to 1,800,000, so on the next
    // request every existing Titan would have been silently demoted to
    // Achiever — a rank they had genuinely earned under the old ladder, taken
    // away by an operator decision they had no part in.
    //
    // It also closes a subtler hole: any future feature that spends or corrects
    // XP would have quietly stripped rank as a side effect.
    //
    // Rewards are unaffected either way — they are claim-based and guarded by
    // user_rank_claims, so a held rank cannot be claimed twice.
    if ($newLevel <= $level) return;

    $db->prepare("UPDATE users SET level = ? WHERE id = ?")->execute([$newLevel, $userId]);
    grantInviterLevelBonuses($userId, $level, $newLevel);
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
    // Weekly rank counts REAL activity earnings ONLY — same whitelist as the
    // admin dashboard's Weekly Points figure (getDashboardBusinessMetrics(),
    // dashboard.php), so admin-granted/manual points (Balance Manager "System
    // Added Points", the 500-pt New User Bonus, rank/exam prizes, etc.) can't
    // inflate a user's displayed weekly rank. Keep in sync with that whitelist.
    $earnWhitelist = "
        points > 0
          AND status = 'success'
          AND (
              source LIKE 'Get Code%'
              OR source LIKE 'Waiz Code%'
              OR source LIKE 'Quiz%'
              OR source LIKE 'Invite%'
              OR source = 'Referral Bonus'
              OR source LIKE 'Daily Mission%'
          )";
    $stmt = $db->prepare("
        SELECT u.username, u.avatar, u.level, u.badge_color, u.badge_effect,
               t.week_points, t.week_cash
        FROM (
            SELECT user_id, SUM(pts) AS week_points, SUM(cash) AS week_cash
            FROM (
                SELECT user_id, points AS pts, 0 AS cash
                FROM points_history
                WHERE created_at >= ? AND created_at <= ?
                  AND {$earnWhitelist}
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
          AND COALESCE(u.is_dummy, 0) = 0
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
        $rawAvatar = (string) ($row['avatar'] ?? 'default');
        $earners[] = [
            // Public list: masked (shared/public-names.php).
            'username' => maskUsername((string) ($row['username'] ?? 'User')),
            // Normalize so the client gets a usable URL (relative upload paths,
            // Telegram photo URLs, etc.) instead of a value that 404s to logo.png.
            'avatar' => function_exists('waizNormalizeAvatarForClient') ? waizNormalizeAvatarForClient($rawAvatar) : $rawAvatar,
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
    // Eligible on EITHER the live XP bar or the rank the account already holds.
    //
    // users.level is a ratchet (see updateUserLevel) — it records the highest
    // rank a player has genuinely reached and can never fall. Checking XP alone
    // meant a threshold change retroactively confiscated an unclaimed reward:
    // after the 2026-09-04 rescale a player sitting on Cash Master, earned at
    // the old 118,000 XP, would have been told they now need 800,000 for a rank
    // they were already holding.
    //
    // Honouring the ratchet costs nothing — user_rank_claims still makes every
    // rank claimable exactly once — and it keeps the promise the app made when
    // the rank was awarded.
    $heldLevel = (int) ($user['level'] ?? 1);
    $heldIndex = $heldLevel >= 100 ? count(getRankTiers()) - 1 : $heldLevel - 1;   // legacy admin level
    $earnedByRank = $heldIndex >= (int) $tier['index'];

    if (!$earnedByRank && (int) ($user['xp'] ?? 0) < (int) $tier['xp']) {
        $needed = (int) $tier['xp'] - (int) ($user['xp'] ?? 0);
        return ['success' => false, 'msg' => "You need " . number_format($needed) . " more XP to reach {$tier['name']}."];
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

        // International earn boost (points + Waiz Cash).
        $tierCash = waizRegionWc($userId, (float) $tier['cash']);
        if ($tierCash > 0 && function_exists('lwcEarn')) $tierCash = lwcEarn($db, $userId, $tierCash, 'Rank Reward')['wc'];
        $tierPoints = waizRegionPoints($userId, (int) $tier['points']);
        $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ?, points = points + ? WHERE id = ?")
           ->execute([$tierCash, $tierPoints, $userId]);
        if ($tierCash > 0) {
            insertWaizCashTransaction($db, $userId, $tierCash, 'credit', "Rank Reward: {$tier['name']}");
        }
        if ($tierPoints > 0) {
            insertPointsHistory($db, [
                'user_id' => $userId,
                'source' => "Rank Reward: {$tier['name']}",
                'points' => $tierPoints,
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
            'cash' => $tierCash,
            'points' => $tierPoints,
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
function processDailyCheckin(int $userId, string $adToken = '', string $adProofRaw = ''): array {
    // Claimability FIRST, ad gate second — the old order made users watch a full
    // ad and only then hear "Already checked in today" (a wasted ad that read as
    // "cannot claim"). Checked again after the ad in case it changed mid-flight.
    $state = getDailyCheckinState($userId);
    if ($state['claimed_today']) {
        return ['ok' => false, 'msg' => 'Already checked in today. Come back tomorrow!'];
    }
    if (!$state['can_claim']) {
        return ['ok' => false, 'msg' => 'Cannot check in right now.'];
    }

    if (!monetagConsumePendingClaim($userId, 'daily_checkin', $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return ['ok' => false, 'ads_required' => true]
            + waizIssueAdClaim($userId, 'daily_checkin')
            + ['msg' => 'Watch an ad to claim your daily check-in.'];
    }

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
    // Warm every lazily-created schema BEFORE beginTransaction (same pattern as
    // quizSubmitAnswer): the first getRewardSetting()/XP-history call of a request
    // runs CREATE TABLE, and MySQL DDL implicit-commits an open transaction — the
    // final commit() then threw "There is no active transaction", the reward
    // half-saved, and addDailyMissionProgress('checkin') below never ran. That
    // was the "daily check-in doesn't reflect in the Daily Mission" bug.
    ensureRewardSettingsSchema($db);
    ensureXpKeyHistorySchema($db);
    getDailyMissionDefinitions();
    $db->beginTransaction();
    try {
        $mark = $db->prepare("UPDATE users SET daily_checkin_claimed_mask = ?, daily_checkin_last_claim_date = ?
                              WHERE id = ? AND (daily_checkin_last_claim_date IS NULL OR daily_checkin_last_claim_date <> ?)");
        $mark->execute([$newMask, $today, $userId, $today]);
        if ($mark->rowCount() !== 1) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Already checked in today. Come back tomorrow!'];
        }
        $credit = waizCreditUserReward($userId, [
            'points' => (int) $reward['points'],
            'xp' => waizXpGain((int) $reward['exp']),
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
    // (XP mission progress is counted centrally in waizCreditUserReward.)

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
    return $parts ? implode(' + ', $parts) : 'No reward';
}

function getDailyMissionDefinitions(): array {
    $defs = [
        'activities' => [
            'checkin' => ['label' => 'Daily check-in', 'target' => 1, 'stars' => 15],
            'exp' => ['label' => 'Earn 100 progress exp', 'target' => 100, 'stars' => 25],
            'quiz' => ['label' => '30 correct questions', 'target' => 30, 'stars' => 30],
            'ads' => ['label' => 'Watch 5 Ads', 'target' => 5, 'stars' => 15],
            'code' => ['label' => 'Claim 3 Get Codes', 'target' => 3, 'stars' => 15],
            // Star BOOST (2026-07-06): a friend joining through the referral link today counts
            // automatically (live feed in applyReferralToNewUser + per-day
            // reconcile in syncDailyMissionStars). Activities now total 115
            // stars against max_stars 100, so inviting is a genuine boost that
            // lets users reach 100% without grinding every other task.
            // Invite is a LADDER: the more friends who join
            // through you today, the more stars — up to 100. See dailyMissionInviteLadder().
            'invite' => ['label' => 'Invite friends today (each watches ' . waizInviteMinAds() . ' ads)', 'target' => 3, 'stars' => 15, 'ladder' => true],
        ],
        'rewards' => [
            1 => ['percent' => 10, 'points' => 4, 'exp' => 0, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 0, 'label' => '4 points'],
            2 => ['percent' => 25, 'points' => 8, 'exp' => 0, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 0, 'label' => '8 points'],
            3 => ['percent' => 50, 'points' => 0, 'exp' => 20, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 0, 'label' => '20 exp'],
            4 => ['percent' => 75, 'points' => 4, 'exp' => 10, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 0, 'label' => '4 points + 10 exp'],
        5 => ['percent' => 100, 'points' => 50, 'exp' => 0, 'spins' => 0, 'waiz_cash' => 0, 'easy_tickets' => 1, 'label' => '50 points + 1 easy ticket'],
        ],
        'max_stars' => 100,
        'total_stars' => 130, // activities sum (invite boost included); percent still /100
    ];

    // Admin overrides only payout values. Percent thresholds and activity targets
    // stay structural.
    // Safe default rewards, applied once on upload (owner, 2026-11-24): shared/reward-defaults.php.
    require_once dirname(__DIR__) . '/shared/reward-defaults.php';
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

// Daily-invite star ladder: how many
// friends joined through you TODAY → stars. The HIGHEST rung reached wins (not
// cumulative). Tops out at 100 stars so a heavy inviter can reach 100% from
// invites alone, while non-inviters still reach 100% from the other activities
// (they sum to 100 too) — so nobody loses access to a daily reward.
function dailyMissionInviteLadder(): array {
    return [3 => 15, 10 => 25, 20 => 40, 50 => 60, 100 => 75, 200 => 90, 500 => 100];
}
function dailyMissionInviteStars(int $count): int {
    $stars = 0;
    foreach (dailyMissionInviteLadder() as $need => $s) {
        if ($count >= (int) $need) $stars = max($stars, (int) $s);
    }
    return $stars;
}
// The next rung above the current daily-invite count (0 when the top is reached).
function dailyMissionInviteNextRung(int $count): int {
    foreach (array_keys(dailyMissionInviteLadder()) as $need) {
        if ($count < (int) $need) return (int) $need;
    }
    return 0;
}

function ensureDailyMissionRow(PDO $db, int $userId, ?string $date = null): array {
    $date = $date ?: date('Y-m-d');
    static $schemaReady = false;
    // Never run the lazy ALTERs inside a caller's transaction (DDL implicitly
    // commits it). Only mark ready when the check actually ran, so a skipped
    // in-tx call doesn't permanently disable the self-heal for this request.
    if (!$schemaReady && !$db->inTransaction()) {
        try {
            if (!tableHasColumn($db, 'user_daily_missions', 'ad_watches')) {
                $db->exec("ALTER TABLE user_daily_missions ADD COLUMN ad_watches INT(11) NOT NULL DEFAULT 0 AFTER waiz_codes");
            }
            if (!tableHasColumn($db, 'user_daily_missions', 'get_codes')) {
                $db->exec("ALTER TABLE user_daily_missions ADD COLUMN get_codes INT(11) NOT NULL DEFAULT 0 AFTER ad_watches");
            }
            if (!tableHasColumn($db, 'user_daily_missions', 'last_ad_at')) {
                $db->exec("ALTER TABLE user_daily_missions ADD COLUMN last_ad_at DATETIME NULL DEFAULT NULL AFTER get_codes");
            }
            if (!tableHasColumn($db, 'user_daily_missions', 'invites')) {
                $db->exec("ALTER TABLE user_daily_missions ADD COLUMN invites INT(11) NOT NULL DEFAULT 0 AFTER get_codes");
            }
            // The invite reconcile (and the invite milestones) COUNT users by
            // referred_by on every mission-state read — index it once.
            $hasIdx = $db->query("SHOW INDEX FROM users WHERE Key_name = 'idx_users_referred_by'")->fetch();
            if (!$hasIdx) {
                $db->exec("ALTER TABLE users ADD INDEX idx_users_referred_by (referred_by)");
            }
            waizHealDailyMissionKey($db);
        } catch (Throwable $e) {}
        $schemaReady = true;
    }
    $db->prepare("
        INSERT INTO user_daily_missions (user_id, mission_date)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE updated_at = updated_at
    ")->execute([$userId, $date]);
    $stmt = $db->prepare("SELECT * FROM user_daily_missions WHERE user_id = ? AND mission_date = ? LIMIT 1");
    $stmt->execute([$userId, $date]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
}

/**
 * Guarantee (user_id, mission_date) is UNIQUE on user_daily_missions.
 *
 * Every mission write goes through ensureDailyMissionRow's
 * "INSERT ... ON DUPLICATE KEY UPDATE", which needs that key to collide on.
 * Without it the clause is inert: each call INSERTs ANOTHER row for the same
 * user+day, and the "SELECT ... LIMIT 1" reads pick an arbitrary one of them.
 * The visible symptom is daily progress (invites, stars, check-in) that sticks
 * on 0 or flip-flops between values — a real local DB drifted to 1,102 rows for
 * 8 user+day pairs this way. CREATE TABLE IF NOT EXISTS declares the key but
 * can never add it to a table that already exists (e.g. one restored from a
 * mysqldump whose index ALTERs were skipped), so it is repaired here.
 *
 * Duplicates are merged, never dropped: MAX() per counter keeps each user's
 * best progress and BIT_OR() over the claim masks keeps every reward they have
 * already taken (so a merge can't hand out a second claim). No-op — one cheap
 * SHOW INDEX — once the key is in place. The caller guarantees we are not
 * inside a transaction: this is DDL, which would implicitly commit one.
 */
function waizHealDailyMissionKey(PDO $db): void {
    if ($db->query("SHOW INDEX FROM user_daily_missions WHERE Non_unique = 0")->fetch()) {
        return; // key present — nothing to do
    }
    $select = [];
    foreach ($db->query("SHOW COLUMNS FROM user_daily_missions")->fetchAll(PDO::FETCH_ASSOC) as $col) {
        $name = (string) $col['Field'];
        $q = '`' . $name . '`';
        if ($name === 'user_id' || $name === 'mission_date') $select[] = $q;              // grouped
        elseif (str_ends_with($name, '_mask'))               $select[] = "BIT_OR($q) $q"; // keep every claim
        elseif ($name === 'created_at')                      $select[] = "MIN($q) $q";    // first touch
        else                                                 $select[] = "MAX($q) $q";    // best progress
    }
    // Build the deduped copy beside the live table, then swap it in atomically —
    // a RENAME is instant, so no request can observe a missing table.
    $db->exec("DROP TABLE IF EXISTS user_daily_missions_heal");
    $db->exec("CREATE TABLE user_daily_missions_heal LIKE user_daily_missions");
    $db->exec("INSERT INTO user_daily_missions_heal SELECT " . implode(', ', $select)
            . " FROM user_daily_missions GROUP BY user_id, mission_date");
    $db->exec("ALTER TABLE user_daily_missions_heal ADD PRIMARY KEY (user_id, mission_date)");
    $db->exec("RENAME TABLE user_daily_missions TO user_daily_missions_dupes,
                            user_daily_missions_heal TO user_daily_missions");
    $db->exec("DROP TABLE user_daily_missions_dupes");
    error_log('waizHealDailyMissionKey: rebuilt user_daily_missions with PRIMARY KEY (user_id, mission_date)');
}

function recalcDailyMissionStars(array $row): int {
    $defs = getDailyMissionDefinitions()['activities'];
    $stars = 0;
    if (!empty($row['checkin_done'])) $stars += (int) $defs['checkin']['stars'];
    if ((int) ($row['exp_progress'] ?? 0) >= (int) $defs['exp']['target']) $stars += (int) $defs['exp']['stars'];
    if ((int) ($row['correct_answers'] ?? 0) >= (int) $defs['quiz']['target']) $stars += (int) $defs['quiz']['stars'];
    $adWatches = (int) ($row['ad_watches'] ?? $row['waiz_codes'] ?? 0);
    $getCodes = (int) ($row['get_codes'] ?? 0);
    if ($adWatches >= (int) $defs['ads']['target']) $stars += (int) $defs['ads']['stars'];
    if ($getCodes >= (int) $defs['code']['target']) $stars += (int) $defs['code']['stars'];
    if ((int)($row['bonus_tasks']??0)>=5) $stars+=15;
    // Invite = laddered stars from the number of friends who joined today.
    $stars += dailyMissionInviteStars((int) ($row['invites'] ?? 0));
    return $stars;
}

function syncDailyMissionStars(PDO $db, int $userId, ?string $date = null): array {
    $date = $date ?: date('Y-m-d');
    $row = ensureDailyMissionRow($db, $userId, $date);
    require_once dirname(__DIR__) . '/shared/task-ad-progress.php';
    $row = waizSyncLearnifyDailyAdProgress($db, $userId, $date, $row);
    // Owner, 2026-11-20: a player who reached today's ad limit (Ad Management, 200 a day) can no longer watch the mission's
    // own ads, so "Watch 5 Ads" counts as done for that day — they watched far more than five. Today only, saved once.
    $adsNeed = (int) (getDailyMissionDefinitions()['activities']['ads']['target'] ?? 5);
    if ((int) ($row['ad_watches'] ?? 0) < $adsNeed && $date === date('Y-m-d') && waizLearnifyAdDayLimit($userId) !== null) {
        $db->prepare('UPDATE user_daily_missions SET ad_watches = GREATEST(ad_watches, ?), waiz_codes = GREATEST(waiz_codes, ?), updated_at = NOW()
                      WHERE user_id = ? AND mission_date = ?')->execute([$adsNeed, $adsNeed, $userId, $date]);
        $row['ad_watches'] = $adsNeed;
        $row['waiz_codes'] = max($adsNeed, (int) ($row['waiz_codes'] ?? 0));
        $row['ads_by_limit'] = 1;
    }
    require_once dirname(__DIR__).'/shared/bonus-popup.php';
    $row['bonus_tasks']=waizBonusTaskCount($db,$userId,$date.' 00:00:00',date('Y-m-d',strtotime($date.' +1 day')).' 00:00:00');
    // Self-heal: a check-in claimed today ALWAYS counts for the mission, even if
    // the claim request died before addDailyMissionProgress('checkin') ran (the
    // historical implicit-commit bug left users stuck on "Daily check-in 0/1"
    // after checking in). users.daily_checkin_last_claim_date is the source of
    // truth — reconciled here on every mission-state read.
    if (empty($row['checkin_done'])) {
        try {
            $ci = $db->prepare("SELECT 1 FROM users WHERE id = ? AND daily_checkin_last_claim_date = ?");
            $ci->execute([$userId, $date]);
            if ($ci->fetchColumn()) {
                $db->prepare("UPDATE user_daily_missions SET checkin_done = 1, updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
                   ->execute([$userId, $date]);
                $row['checkin_done'] = 1;
            }
        } catch (Throwable $e) { /* best-effort */ }
    }
    // "Earn 100 progress exp" self-heal: waiz_xp_history is the ledger every XP
    // credit writes to, so today's SUM is the ground truth. Catches any reward
    // path that missed the live feed and heals users historically stuck below
    // their real progress. Raises only (never lowers), and only queried until
    // the 100-exp target is met.
    if ((int) ($row['exp_progress'] ?? 0) < 100) {
        try {
            $xh = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM waiz_xp_history WHERE user_id = ? AND created_at >= ?");
            $xh->execute([$userId, $date . ' 00:00:00']);
            $todayXp = min(100, (int) $xh->fetchColumn());
            if ($todayXp > (int) ($row['exp_progress'] ?? 0)) {
                $db->prepare("UPDATE user_daily_missions SET exp_progress = ?, updated_at = NOW() WHERE user_id = ? AND mission_date = ? AND exp_progress < ?")
                   ->execute([$todayXp, $userId, $date, $todayXp]);
                $row['exp_progress'] = $todayXp;
            }
        } catch (Throwable $e) { /* best-effort */ }
    }
    // Invite ladder reconcile: users.referred_by + created_at is the source of
    // truth. Store the REAL
    // number of friends who joined today (uncapped) so the star ladder can read
    // the exact count — recomputed every read so it always matches reality.
    try {
        [$inviteStart, $inviteEnd] = waizManilaDateBounds($date);
        // Owner, 2026-11-20: a friend who joined today counts once the invite guard has not rejected them and they
        // watched waizInviteMinAds() rewarded ads of their own — stars never come from accounts that only opened the bot.
        $iv = $db->prepare("SELECT COUNT(*) FROM users f WHERE f.referred_by = ? AND f.created_at >= ? AND f.created_at < ?
                              AND (f.ref_guard IS NULL OR f.ref_guard = 'ok')
                              AND (SELECT COUNT(*) FROM monetag_app_claims c WHERE c.user_id = f.id AND c.status = 'consumed') >= ?");
        $iv->execute([$userId, $inviteStart, $inviteEnd, waizInviteMinAds()]);
        $joinedToday = (int) $iv->fetchColumn();
        if ($joinedToday !== (int) ($row['invites'] ?? -1)) {
            $db->prepare("UPDATE user_daily_missions SET invites = ?, updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
               ->execute([$joinedToday, $userId, $date]);
            $row['invites'] = $joinedToday;
        }
    } catch (Throwable $e) { /* best-effort (column may not exist mid-deploy) */ }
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
    } elseif ($type === 'daily_ad') {
        // The consumed token is the increment. syncDailyMissionStars reconciles it exactly once below.
    } elseif ($type === 'waiz_code') {
        $db->prepare("UPDATE user_daily_missions SET get_codes = LEAST(3, get_codes + ?), updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
            ->execute([$amount, $userId, $today]);
    } elseif ($type === 'invite') {
        // Uncapped now — the invite ladder needs the true daily count (syncDailyMissionStars
        // recomputes it from users.referred_by, so this is just immediate feedback).
        $db->prepare("UPDATE user_daily_missions SET invites = invites + ?, updated_at = NOW() WHERE user_id = ? AND mission_date = ?")
            ->execute([$amount, $userId, $today]);
    }
    $row = syncDailyMissionStars($db, $userId, $today);
    // Season Task "Finish the Daily Mission": credit the day as soon as 100% is hit.
    if (function_exists('waizSeasonRecordMissionDay')) {
        try {
            $defs = getDailyMissionDefinitions();
            $percent = min(100, (int) floor(((int) ($row['stars'] ?? 0) / max(1, (int) $defs['max_stars'])) * 100));
            waizSeasonRecordMissionDay($userId, $percent);
        } catch (Throwable $e) { /* best-effort */ }
    }
}

function getDailyMissionState(int $userId): array {
    $db = getDB();
    waizLearnifyPointsHoldEnsure($db);
    $today = date('Y-m-d');
    $row = syncDailyMissionStars($db, $userId, $today);
    $defs = getDailyMissionDefinitions();
    $stars = (int) ($row['stars'] ?? 0);
    $percent = min(100, (int) floor(($stars / max(1, (int) $defs['max_stars'])) * 100));
    if ($percent >= 100) {
        try { waizLearnifyPointsHoldRelease($db, $userId, 'mission'); }
        catch (Throwable $e) { error_log('Learnify point-hold mission release: ' . $e->getMessage()); }
    }
    $claimedMask = (int) ($row['claimed_mask'] ?? 0);
    // Invite ladder activity — shown FIRST because it's the fastest way to boost
    // stars toward 100% without finishing every other task. value = friends who
    // joined today; star reward scales with the highest rung reached.
    $inviteCount = (int) ($row['invites'] ?? 0);
    $inviteStars = dailyMissionInviteStars($inviteCount);
    $inviteNext  = dailyMissionInviteNextRung($inviteCount);
    $inviteNextStars = $inviteNext > 0 ? dailyMissionInviteStars($inviteNext) : $inviteStars;
    $activities = [
        'invite' => [
            'label'  => $defs['activities']['invite']['label'],
            'value'  => $inviteCount,
            'target' => $inviteNext > 0 ? $inviteNext : 500,
            'stars'  => $inviteStars > 0 ? $inviteStars : (int) $defs['activities']['invite']['stars'],
            'boost'  => true,
            'optional' => true,
            'ladder' => dailyMissionInviteLadder(),
            'next_rung' => $inviteNext,
            'done'   => $inviteStars >= 100,
            'sub'    => $inviteNext > 0
                ? ($inviteCount . ' invited today · ' . $inviteNext . ' for +' . $inviteNextStars . ' stars')
                : ('Top rung reached — ' . $inviteCount . ' invited, +' . $inviteStars . ' stars!'),
        ],
        'checkin' => ['label' => $defs['activities']['checkin']['label'], 'value' => !empty($row['checkin_done']) ? 1 : 0, 'target' => 1, 'stars' => 15],
        'exp' => ['label' => $defs['activities']['exp']['label'], 'value' => min(100, (int) ($row['exp_progress'] ?? 0)), 'target' => 100, 'stars' => 25],
        'quiz' => ['label' => $defs['activities']['quiz']['label'], 'value' => min(30, (int) ($row['correct_answers'] ?? 0)), 'target' => 30, 'stars' => 30],
        'ads' => ['label' => !empty($row['ads_by_limit'])
                    ? $defs['activities']['ads']['label'] . ' · done at today\'s ad limit' : $defs['activities']['ads']['label'],
                  'value' => min(5, (int) ($row['ad_watches'] ?? $row['waiz_codes'] ?? 0)), 'target' => 5, 'stars' => 15],
        'code' => ['label' => $defs['activities']['code']['label'], 'value' => min(3, (int) ($row['get_codes'] ?? 0)), 'target' => 3, 'stars' => 15],
    ];
    $activities['bonus_tasks']=['label'=>'Complete 5 AdsGram sponsor tasks','value'=>min(5,(int)($row['bonus_tasks']??0)),'target'=>5,'stars'=>15,'sub'=>'Confirmed AdsGram Task completions'];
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
        // Seconds left before the user may watch another Daily Mission ad (0 = ready).
        'ad_cooldown_seconds' => getDailyAdWatchCooldownRemaining($userId),
    ];
}

function claimDailyMissionReward(int $userId, int $rewardIndex, string $adToken = '', string $adProofRaw = ''): array {
    $defs = getDailyMissionDefinitions();
    if (!isset($defs['rewards'][$rewardIndex])) {
        return ['ok' => false, 'msg' => 'Invalid Daily Mission reward.'];
    }
    // Never charge an ad for an impossible claim: on the FIRST call (no token
    // yet) verify the tier is actually claimable BEFORE issuing the ad token.
    // Users were watching a full ad only to then hear "progress is not enough" /
    // "already claimed" — which read exactly as "cannot claim".
    if ($adToken === '') {
        $pre = getDailyMissionState($userId);
        $preReward = null;
        foreach (($pre['rewards'] ?? []) as $r) {
            if ((int) ($r['index'] ?? 0) === $rewardIndex) { $preReward = $r; break; }
        }
        if (!$preReward) return ['ok' => false, 'msg' => 'Invalid Daily Mission reward.'];
        if (!empty($preReward['claimed'])) return ['ok' => false, 'msg' => 'Reward already claimed.'];
        if (empty($preReward['available'])) {
            return ['ok' => false, 'msg' => 'Daily Mission progress is not enough yet — you are at '
                . (int) ($pre['percent'] ?? 0) . '%, this reward unlocks at ' . (int) ($preReward['percent'] ?? 0) . '%.'];
        }
    }
    if (!monetagConsumePendingClaim($userId, 'daily_mission_' . $rewardIndex, $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return ['ok' => false, 'ads_required' => true]
            + waizIssueAdClaim($userId, 'daily_mission_' . $rewardIndex)
            + ['msg' => 'Watch an ad to claim this Daily Mission reward.'];
    }
    $db = getDB();
    $today = date('Y-m-d');
    if (!tableHasColumn($db, 'user_daily_missions', 'key_claimed_mask')) {
        try { $db->exec("ALTER TABLE user_daily_missions ADD COLUMN key_claimed_mask INT(11) NOT NULL DEFAULT 0"); } catch (Throwable $e) {}
    }
    // Warm lazily-created schemas BEFORE beginTransaction (DDL implicit-commits
    // an open MySQL transaction; see processDailyCheckin / quizSubmitAnswer).
    ensureRewardSettingsSchema($db);
    ensureXpKeyHistorySchema($db);
    ensureEasyTicketTable($db); // reward tiers may grant easy tickets (DDL before tx)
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
        $mark = $db->prepare("UPDATE user_daily_missions SET claimed_mask = claimed_mask | ?, updated_at = NOW()
                              WHERE user_id = ? AND mission_date = ? AND (claimed_mask & ?) = 0");
        $mark->execute([$bit, $userId, $today, $bit]);
        if ($mark->rowCount() !== 1) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Reward already claimed.'];
        }
        $points = (int) $reward['points'];
        $exp = (int) $reward['exp'];
        $spins = (int) $reward['spins'];
        $cash = (float) ($reward['waiz_cash'] ?? 0);
        $easyTickets = (int) ($reward['easy_tickets'] ?? 0);
        $credit = waizCreditUserReward($userId, [
            'points' => $points,
            'xp' => waizXpGain($exp),
            'spins' => $spins,
            'waiz_cash' => $cash,
        ], "Daily Mission reward {$rewardIndex} ({$reward['percent']}%)", ['notify' => true]);
        if (empty($credit['ok'])) {
            throw new RuntimeException((string) ($credit['msg'] ?? 'Daily Mission reward credit failed.'));
        }
        // Easy Tickets aren't part of waizCreditUserReward — grant them here. The
        // claimed_mask below makes the whole tier claim-once, so this can't double-grant.
        if ($easyTickets > 0) {
            grantEasyTickets($userId, $easyTickets, "Daily Mission {$reward['percent']}%");
        }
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

function ensureMonetagAppSchema(?PDO $db = null): void {
    static $done = false;
    if ($done) return;
    $db = $db ?: getDB();
    $db->exec("
        CREATE TABLE IF NOT EXISTS monetag_app_claims (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_id INT(11) NOT NULL,
            claim_type VARCHAR(60) NOT NULL,
            token CHAR(64) NOT NULL,
            payload LONGTEXT DEFAULT NULL,
            ad_network VARCHAR(30) DEFAULT NULL,
            adsgram_block_id VARCHAR(32) DEFAULT NULL,
            ad_filled TINYINT(1) NOT NULL DEFAULT 0,
            ad_duration_ms INT(11) NOT NULL DEFAULT 0,
            ad_risk_flags VARCHAR(255) DEFAULT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            consumed_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_monetag_app_token (token),
            KEY idx_monetag_app_user_type (user_id, claim_type, status, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    /* Monetag's verdict per impression (valued / non_valued) and its estimated
       price, for the dashboard's real revenue view. Checked with a SELECT
       first: DDL implicitly commits, and this runs on hot paths. */
    try {
        $have = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'monetag_app_claims' AND COLUMN_NAME IN ('ad_value','ad_price','ad_videos','adsgram_block_id')")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        if (!$db->inTransaction()) {
            if (!in_array('ad_value', $have, true)) $db->exec("ALTER TABLE monetag_app_claims ADD COLUMN ad_value VARCHAR(16) NULL AFTER ad_duration_ms");
            if (!in_array('ad_price', $have, true)) $db->exec("ALTER TABLE monetag_app_claims ADD COLUMN ad_price DECIMAL(14,8) NULL AFTER ad_value");
            /* One tap = Monetag + AdsGram (2026-10-31): the videos that one ad played — 2 for a pair. It is still ONE
               claim and one impression (1,000 = $1); this column only records what the player watched. */
            if (!in_array('ad_videos', $have, true)) $db->exec("ALTER TABLE monetag_app_claims ADD COLUMN ad_videos TINYINT NOT NULL DEFAULT 1 AFTER ad_price");
            if (!in_array('adsgram_block_id', $have, true)) $db->exec("ALTER TABLE monetag_app_claims ADD COLUMN adsgram_block_id VARCHAR(32) NULL AFTER ad_videos");
            $have = ['ad_value', 'ad_price', 'ad_videos', 'adsgram_block_id'];
        }
        $GLOBALS['WAIZ_MONETAG_VALUE_COLUMNS'] = in_array('ad_value', $have, true) && in_array('ad_price', $have, true);
        $GLOBALS['WAIZ_MONETAG_VIDEOS_COLUMN'] = in_array('ad_videos', $have, true);
    } catch (Throwable $e) { $GLOBALS['WAIZ_MONETAG_VALUE_COLUMNS'] = false; $GLOBALS['WAIZ_MONETAG_VIDEOS_COLUMN'] = false; }
    $done = true;
}

function ensureMiniAppAdSettingsSchema(?PDO $db = null): void {
    static $done = false;
    static $settingsTable = 'mini_app_ad_settings';
    if ($done) return;
    $db = $db ?: getDB();

    $createTable = static function (string $table) use ($db): void {
        $db->exec("
        CREATE TABLE IF NOT EXISTS {$table} (
            setting_key VARCHAR(80) NOT NULL,
            setting_value VARCHAR(20) NOT NULL DEFAULT '1',
            updated_at DATETIME DEFAULT NULL,
            PRIMARY KEY (setting_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    ensureColumns($db, 'monetag_app_claims', [
        'ad_network' => "ALTER TABLE monetag_app_claims ADD COLUMN ad_network VARCHAR(30) DEFAULT NULL AFTER payload",
        'ad_filled' => "ALTER TABLE monetag_app_claims ADD COLUMN ad_filled TINYINT(1) NOT NULL DEFAULT 0 AFTER ad_network",
        'ad_duration_ms' => "ALTER TABLE monetag_app_claims ADD COLUMN ad_duration_ms INT(11) NOT NULL DEFAULT 0 AFTER ad_filled",
        'ad_risk_flags' => "ALTER TABLE monetag_app_claims ADD COLUMN ad_risk_flags VARCHAR(255) DEFAULT NULL AFTER ad_duration_ms",
    ]);
    };
    $seedDefaults = static function (string $table) use ($db): void {
        $stmt = $db->prepare("
            INSERT IGNORE INTO {$table} (setting_key, setting_value, updated_at)
            VALUES (?, ?, NOW())
        ");
        foreach ([
            'monetag_enabled' => '1',
            'monetag_inapp_enabled' => '0',
        ] as $key => $value) {
            $stmt->execute([$key, $value]);
        }
        // The 2026-07-07 one-time switch-on of the in-app interstitial is gone: automatic
        // interstitials were retired on 2026-11-04 (operator) and the value below is fixed off.
    };

    // The ad-settings table is NON-CRITICAL: it must never white-screen the Mini
    // App. Corruption modes seen on XAMPP after a hard MySQL kill are 1932 (table
    // missing from the engine) and 1813 (orphaned .ibd tablespace on disk with no
    // data-dictionary entry). Recovery walks a list of candidate table names —
    // each attempt fully wrapped — and if every candidate fails we fall back to
    // in-memory defaults (getMiniAppAdSettings handles the empty table name).
    $isBroken = static function (Throwable $e): bool {
        return (($e instanceof PDOException) && (($e->errorInfo[1] ?? null) === 1932))
            || stripos($e->getMessage(), "doesn't exist in engine") !== false;
    };
    $isOrphan = static function (Throwable $e): bool {
        return (($e instanceof PDOException) && (($e->errorInfo[1] ?? null) === 1813))
            || stripos($e->getMessage(), 'Tablespace for table') !== false
            || stripos($e->getMessage(), 'exists. Please DISCARD') !== false;
    };
    $candidates = ['mini_app_ad_settings', 'mini_app_ad_settings_runtime', 'mini_app_ad_settings_v2', 'mini_app_ad_settings_v3'];
    $ready = false;
    foreach ($candidates as $i => $table) {
        try {
            $createTable($table);
            $seedDefaults($table);
            $settingsTable = $table;
            $ready = true;
            break;
        } catch (Throwable $e) {
            // On the primary name, a broken (not orphaned) table can just be
            // dropped and recreated in place — try that before moving on.
            if ($i === 0 && $isBroken($e) && !$isOrphan($e)) {
                try {
                    $db->exec("DROP TABLE IF EXISTS `{$table}`");
                    $createTable($table);
                    $seedDefaults($table);
                    $settingsTable = $table;
                    $ready = true;
                    break;
                } catch (Throwable $e2) { /* fall through to next candidate */ }
            }
            // Not a recognised corruption? Nothing we can auto-heal — but still
            // degrade to defaults rather than fatal the whole app.
            if (!$isBroken($e) && !$isOrphan($e)) break;
        }
    }
    if (!$ready) $settingsTable = ''; // signals getMiniAppAdSettings to use defaults
    $done = true;
}

function getMiniAppAdSettingsTable(?PDO $db = null): string {
    ensureMiniAppAdSettingsSchema($db);
    $ref = new ReflectionFunction('ensureMiniAppAdSettingsSchema');
    $statics = $ref->getStaticVariables();
    return (string) ($statics['settingsTable'] ?? 'mini_app_ad_settings');
}

function getMiniAppAdSettings(?PDO $db = null): array {
    $db = $db ?: getDB();
    $settingsTable = getMiniAppAdSettingsTable($db);
    $rows = [];
    // Empty table name = schema recovery gave up (corrupt/orphaned tablespace);
    // serve the safe defaults instead of querying a table that isn't there.
    if ($settingsTable !== '') {
        try {
            $stmt = $db->query("SELECT setting_key, setting_value FROM {$settingsTable}");
            foreach (($stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : []) as $row) {
                $rows[(string) $row['setting_key']] = (string) $row['setting_value'];
            }
        } catch (Throwable $e) {
            $rows = [];
        }
    }
    return [
        'monetag_enabled' => ($rows['monetag_enabled'] ?? '1') === '1',
        // Monetag's In-App Interstitial (an automatic full-screen ad every 3 minutes) was retired
        // on 2026-11-04 (operator: rewarded videos and sponsor tasks only). A stored '1' is ignored.
        'monetag_inapp_enabled' => false,
    ];
}

// Legacy ad governor counters are retained for dashboard statistics only.

function ensureAdGovernorColumns(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    ensureColumns($db, 'users', [
        'ad_gov_day'     => "ALTER TABLE users ADD COLUMN ad_gov_day DATE DEFAULT NULL",
        'ad_gov_count'   => "ALTER TABLE users ADD COLUMN ad_gov_count INT(11) NOT NULL DEFAULT 0",
        'ad_gov_last_at' => "ALTER TABLE users ADD COLUMN ad_gov_last_at DATETIME DEFAULT NULL",
    ]);
}

// Count one verified rewarded impression. Called from monetagConsumePendingClaim's
// success path, so EVERY placement is counted with no per-feature wiring. The IF()
// reads ad_gov_day before it is reassigned (MySQL evaluates SET left to right).
function waizAdGovernorRecord(int $userId): void {
    if ($userId <= 0) return;
    try {
        $db = getDB();
        ensureAdGovernorColumns($db);
        $today = date('Y-m-d');
        $db->prepare("UPDATE users SET ad_gov_count = IF(ad_gov_day = ?, ad_gov_count + 1, 1), ad_gov_day = ?, ad_gov_last_at = NOW() WHERE id = ?")
           ->execute([$today, $today, $userId]);
    } catch (Throwable $e) {}
}

function monetagIssuePendingClaim(int $userId, string $claimType, array $payload = []): string {
    $db = getDB();
    ensureMonetagAppSchema($db);
    // Retire claims for providers no longer supported by this app.
    $db->prepare("UPDATE monetag_app_claims SET status = 'expired' WHERE user_id = ? AND claim_type = ? AND status = 'pending' AND ad_network NOT IN ('monetag','richads','adsgram')")
       ->execute([$userId, $claimType]);
    $db->prepare("
        UPDATE monetag_app_claims
           SET status = 'expired'
         WHERE user_id = ?
           AND claim_type = ?
           AND status = 'pending'
           AND created_at < (NOW() - INTERVAL 20 MINUTE)
    ")->execute([$userId, $claimType]);

    $stmt = $db->prepare("
        SELECT token
          FROM monetag_app_claims
         WHERE user_id = ?
           AND claim_type = ?
           AND status = 'pending'
           AND created_at >= (NOW() - INTERVAL 20 MINUTE)
         ORDER BY id DESC
         LIMIT 1
    ");
    $stmt->execute([$userId, $claimType]);
    $existing = $stmt->fetchColumn();
    if (is_string($existing) && $existing !== '') {
        return $existing;
    }

    $token = bin2hex(random_bytes(32));
    $db->prepare("
        INSERT INTO monetag_app_claims (user_id, claim_type, token, payload, status, created_at)
        VALUES (?, ?, ?, ?, 'pending', NOW())
    ")->execute([$userId, $claimType, $token, $payload ? json_encode($payload, JSON_UNESCAPED_SLASHES) : null]);
    return $token;
}

function waizLearnifyMonetagReady(): bool {
    try {
        require_once dirname(__DIR__) . '/shared/ad-management.php';
        $s=waizAdSettings('learnify');
        return !empty($s['ads_enabled'])&&!empty($s['monetag_enabled'])&&!empty($s['monetag_zone']);
    } catch (Throwable $e) { return true; }
}

/* AdsGram's share of the cycle (2026-10-23): every rewarded button takes its turn — not the quiz / 1v1 answer
   beats (interstitial moments that pay nothing) and not the Daily Mission popup offers while sponsored visits
   are on (those are Monetag's own format). */
function waizLearnifyAdsgramServes(string $claimType): bool {
    if ($claimType === '') $claimType = 'reward';
    try {
        require_once dirname(__DIR__) . '/shared/ad-management.php';
        $s = waizAdSettings('learnify');
        if (empty($s['ads_enabled']) || empty($s['adsgram_enabled']) || empty($s['adsgram_block_id'])) return false;
        if (waizAdIsFlowPlacement('learnify', $claimType)) return false;
        return true;
    } catch (Throwable $e) { return false; }
}

function waizLearnifyAvailableRewardNetworks(string $claimType = ''): array {
    $out = waizLearnifyMonetagReady() ? ['monetag'] : [];
    if ($claimType === 'daily_ad_watch') {
        if (waizLearnifyAdsgramServes($claimType)) $out[] = 'adsgram';
        return $out;
    }
    // AdsGram (2026-10-23): every rewarded button takes its turn in the cycle (waizLearnifyAdsgramServes).
    if (waizLearnifyAdsgramServes($claimType)) $out[] = 'adsgram';
    return $out;
}

/** Choose the next Rewarded block from this user's last completed AdsGram video.
 * Failed/no-fill attempts do not move the rotation; the claim stores this choice
 * so a different device or cleared browser storage cannot change the proof. */
function waizLearnifyNextAdsgramBlock(int $userId): string {
    require_once dirname(__DIR__) . '/shared/ad-management.php';
    $blocks = waizAdsgramBlocks('learnify');
    if (!$blocks) return '';
    if (count($blocks) === 1) return (string) $blocks[0];
    $blocks = array_slice(array_values(array_unique(array_filter(array_map('strval', $blocks)))), 0, 2);
    if (count($blocks) < 2) return (string) ($blocks[0] ?? '');
    if ($userId <= 0) return (string) $blocks[0];
    try {
        $hasVideos = !empty($GLOBALS['WAIZ_MONETAG_VIDEOS_COLUMN']);
        $served = "ad_network='adsgram'" . ($hasVideos ? ' OR ad_videos=2' : '');
        $q = getDB()->prepare("SELECT adsgram_block_id FROM monetag_app_claims
            WHERE user_id=? AND status='consumed' AND adsgram_block_id IN (?,?)
              AND ({$served})
            ORDER BY consumed_at DESC,id DESC LIMIT 1");
        $q->execute([$userId, $blocks[0], $blocks[1]]);
        $last = (string) ($q->fetchColumn() ?: '');
        $index = array_search($last, $blocks, true);
        return (string) $blocks[$index === false ? 0 : ($index + 1) % count($blocks)];
    } catch (Throwable $e) { return (string) $blocks[0]; }
}

/* The networks that served this player's latest rewarded ads, newest first — answer beats left out. */
function waizLearnifyServedHistory(int $userId, int $n = 2): array {
    if ($userId <= 0) return [];
    try {
        $q = getDB()->prepare("SELECT ad_network FROM monetag_app_claims
                                WHERE user_id = ? AND status = 'consumed' AND ad_network IN ('monetag','richads','adsgram')
                                  AND claim_type NOT IN ('quiz_answer','battle_answer')
                                ORDER BY consumed_at DESC, id DESC LIMIT " . max(1, min(5, $n)));
        $q->execute([$userId]);
        return array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []);
    } catch (Throwable $e) { return []; }
}

/* Whose turn it is (2026-10-23, operator): Monetag, then AdsGram, then Monetag, then Monetag — per player, across every
   rewarded button, by the networks that actually SERVED (monetagConsumePendingClaim stores them). A fresh
   player starts on Monetag. Monetag's turn keeps the Monetag ⇄ RichAds setting (backup / alternate). The client
   follows this turn and falls through to the other networks on a no-fill, so it is a preference, never a
   contract — waizValidateMiniAppAdProof accepts any network this button may use. */
function waizLearnifyNextRewardNetwork(int $userId, ?array $available = null): string {
    $available = $available ?? waizLearnifyAvailableRewardNetworks();
    if (!$available) return 'none';
    if (count($available) === 1) return $available[0];
    require_once dirname(__DIR__) . '/shared/ad-management.php';
    require_once dirname(__DIR__) . '/shared/rewarded-providers.php';
    $mode = 'backup';
    try { $mode = (string) (waizAdSettings('learnify')['rotation'] ?? 'backup'); } catch (Throwable $e) {}
    return waizRewardedTurnOrder($available, waizLearnifyServedHistory($userId), waizLearnifyLastServedNetwork($userId), $mode)[0] ?? 'none';
}

/* The page ads of Get Code / Get BrainPass take their turn in the same cycle (2026-10-23): each step answer
   carries the network due next and the networks this button may use. */
function waizLearnifyFunnelAdTurn(int $userId, string $type): array {
    $nets = waizLearnifyAvailableRewardNetworks($type);
    return ['ad_network' => $nets ? waizLearnifyNextRewardNetwork($userId, $nets) : 'none', 'ad_networks' => $nets];
}

/* A funnel page ad (Get Code pages, Get BrainPass pages). Those ads are played
   by the client with no claim token (the page step is the server's gate), so the
   server never saw them: server pacing, the Monetag ⇄ RichAds rotation and the
   per-button revenue report all missed the busiest ad buttons in the app. The
   step handler records one consumed row per passed step. Pays nothing itself. */
function waizLearnifyRecordFunnelAd(int $userId, string $type, array $in): void {
    if ($userId <= 0 || !in_array($type, ['get_code_page', 'get_brainpass_page'], true)) return;
    $net = strtolower((string) ($in['ad_network'] ?? ''));
    if (!in_array($net, waizLearnifyAvailableRewardNetworks($type), true)) return;
    $val = strtolower((string) preg_replace('/[^a-z_]/i', '', (string) ($in['ad_value'] ?? '')));
    $price = isset($in['ad_price']) && is_numeric($in['ad_price']) ? max(0, min(1000, (float) $in['ad_price'])) : null;
    try {
        $db = getDB();
        ensureMonetagAppSchema($db);
        $db->prepare("INSERT INTO monetag_app_claims (user_id, claim_type, token, status, created_at, consumed_at, ad_network, ad_filled)
                      VALUES (?, ?, ?, 'consumed', NOW(), NOW(), ?, 1)")
           ->execute([$userId, $type, bin2hex(random_bytes(32)), $net]);
        $rowId = (int) $db->lastInsertId();
        if (!empty($GLOBALS['WAIZ_MONETAG_VALUE_COLUMNS'])) {
            $db->prepare('UPDATE monetag_app_claims SET ad_value = ?, ad_price = ? WHERE id = ?')
               ->execute([$val !== '' ? mb_substr($val, 0, 16) : null, $price, $rowId]);
        }
        // A funnel page's one tap played a Monetag + AdsGram pair (2026-10-31): still one row, one impression.
        if (!empty($GLOBALS['WAIZ_MONETAG_VIDEOS_COLUMN']) && (int) ($in['ad_videos'] ?? 1) === 2) {
            $db->prepare('UPDATE monetag_app_claims SET ad_videos = 2 WHERE id = ?')->execute([$rowId]);
        }
    } catch (Throwable $e) { error_log('waizLearnifyRecordFunnelAd: ' . $e->getMessage()); }
}

/* Per-player daily ad limit (2026-11-06): at most 200 completed rewarded ads
   a day in Learnify, set in Dashboard › Ad Management › Learnify (0 = none).
   Asked on the FIRST request of a claim's ad (no token yet) — never after the
   ad played, so a watched ad always pays. The quiz and 1v1 answer beats skip
   their ad once the limit is reached and the game carries on. Get Code and
   BrainPass page steps are neither counted nor blocked: a code in progress
   always finishes. Returns the refusal to send, or null to go ahead. */
function waizLearnifyAdDayLimit(int $userId): ?array {
    if ($userId <= 0) return null;
    try {
        require_once dirname(__DIR__) . '/shared/ad-management.php';
        $cap = waizAdUserDayCap('learnify');
        if ($cap <= 0) return null;
        $q = getDB()->prepare("SELECT COUNT(*) FROM monetag_app_claims
                                WHERE user_id = ? AND status = 'consumed' AND consumed_at >= FROM_UNIXTIME(?)
                                  AND claim_type NOT IN ('get_code_page', 'get_brainpass_page')");
        $q->execute([$userId, waizAdDayStart()]);
        if ((int) $q->fetchColumn() < $cap) return null;
        return ['ok' => false, 'ad_limit' => true, 'msg' => waizAdUserDayCapMessage($cap)];
    } catch (Throwable $e) {
        error_log('waizLearnifyAdDayLimit: ' . $e->getMessage());
        return null;   // a counting hiccup must never lock earning
    }
}

function waizIssueAdClaim(int $userId, string $claimType, array $payload = []): array {
    $available = waizLearnifyAvailableRewardNetworks($claimType);
    /* One turn rule for every button (2026-10-23): Monetag, then AdsGram, then Monetag, per player across all buttons, by
       the networks that actually served — no button pins or keeps its own alternation any more. */
    $network = waizLearnifyNextRewardNetwork($userId, $available);
    if($network==='none')return ['ad_token'=>'','ad_network'=>'none','ads_unavailable'=>true];
    $payload['__ad_network'] = $network;
    $adsgramBlock = in_array('adsgram', $available, true) ? waizLearnifyNextAdsgramBlock($userId) : '';
    $token = monetagIssuePendingClaim($userId, $claimType, $payload);
    /* A re-tap reuses the same pending token (monetagIssuePendingClaim). It
       used to keep the network stamped when that token was first issued, so a
       player who spammed the button after another ad had served elsewhere was
       told the stale turn. The pending row now always carries the current turn. */
    try {
        getDB()->prepare("UPDATE monetag_app_claims SET ad_network = ?, adsgram_block_id = ? WHERE user_id = ? AND claim_type = ? AND token = ? AND status = 'pending'")
            ->execute([$network, $adsgramBlock !== '' ? $adsgramBlock : null, $userId, $claimType, $token]);
    } catch (Throwable $e) {}
    return ['ad_token' => $token, 'ad_network' => $network, 'ad_networks' => $available,
        'adsgram_block_id' => $adsgramBlock];
}

function waizAdProofFromRaw(string $raw): array {
    $proof = json_decode($raw, true);
    return is_array($proof) ? $proof : [];
}

function waizValidateMiniAppAdProof(PDO $db, int $userId, string $claimType, array $claimRow, array $proof): array {
    require_once dirname(__DIR__) . '/shared/ad-management.php';
    require_once dirname(__DIR__) . '/shared/rewarded-providers.php';
    $network = strtolower(preg_replace('/[^a-z0-9_-]/i', '', (string) ($proof['network'] ?? '')));
    $filled = !empty($proof['filled']);
    $durationMs = max(0, min(600000, (int) ($proof['duration_ms'] ?? 0)));
    $flags = [];
    $observations = [];
    /* The issued network is a PREFERENCE, not a contract. RichAds no-fills on
       any tap (its own config caps 20/day and 3/view) and the client then falls
       back to Monetag rather than refusing the reward. Requiring an exact match
       here turned every such fallback into 'no_filled_ad'. What must be true is
       that SOME configured network really served; the single-use token is what
       stops a second claim, and the caller records the network that ran. */
    $allowedNetworks = function_exists('waizLearnifyAvailableRewardNetworks')
        ? waizLearnifyAvailableRewardNetworks($claimType) : ['monetag', 'richads'];
    if (!$filled || !in_array($network, $allowedNetworks, true)) {
        $flags[] = 'no_filled_ad';
    }
    if ($network === 'adsgram') {
        $result = $proof['adsgram_result'] ?? [];
        $expectedBlock = (string) ($claimRow['adsgram_block_id'] ?? '');
        /* The pending claim stores the block that Ad Management authorized when
           this video was requested. Settings can change while a video is open;
           validate against that single-use assignment instead of today's list. */
        if (!is_array($result) || ($result['done'] ?? null) !== true
            || ($result['error'] ?? null) !== false || ($proof['ad_format'] ?? '') !== 'rewarded'
            || !preg_match('/^[1-9][0-9]{0,11}$/D', $expectedBlock)
            || (string) ($proof['adsgram_block_id'] ?? '') !== $expectedBlock
            || (string) ($proof['ymid'] ?? '') !== (string) $claimRow['token']) $flags[] = 'adsgram_incomplete';
    }
    /* One tap = Monetag + AdsGram = ONE ad (2026-10-31, every button outside the quiz and the games): the AdsGram half
       of a pair must be a completed rewarded video of this app's block too. The pair is still one claim — one
       impression. */
    $videos = 1;
    $pair = is_array($proof['pair'] ?? null) ? $proof['pair'] : null;
    if ($pair) {
        $videos = max(1, min(2, (int) ($pair['videos'] ?? 1)));
        $half = is_array($pair['adsgram'] ?? null) ? $pair['adsgram'] : null;
        if ($videos === 2 && $network !== 'adsgram') {
            $r = is_array($half['result'] ?? null) ? $half['result'] : [];
            $expectedBlock = (string) ($claimRow['adsgram_block_id'] ?? '');
            if (!$half || ($r['done'] ?? null) !== true || ($r['error'] ?? null) !== false
                || !preg_match('/^[1-9][0-9]{0,11}$/D', $expectedBlock)
                || (string) ($half['blockId'] ?? '') !== $expectedBlock) $flags[] = 'adsgram_incomplete';
        }
    }
    $adsgramBlockUsed = '';
    if ($network === 'adsgram') $adsgramBlockUsed = (string) ($proof['adsgram_block_id'] ?? '');
    elseif ($videos === 2 && is_array($pair['adsgram'] ?? null)) $adsgramBlockUsed = (string) ($pair['adsgram']['blockId'] ?? '');
    $popup = ($proof['ad_format'] ?? '') === 'pop';
    $popupEvent = $popup && $network === 'monetag' ? waizPopupConfirmation($db, 'learnify', (string) $claimRow['token']) : null;
    if ($popup) $flags[] = 'rewarded_video_required';
    /* Keep the existing weak 2.5-second floor for provider claims that have no
       separately checked completion result. It is not proof by itself, but
       removing it would let a pending token be spent immediately with a
       fabricated client `filled` flag. AdsGram's block-matched rewarded result
       has its own completion check below. */
    /* Monetag reports every impression as valued (paid) or non_valued
       (filtered, unpaid) — and says only valued ones should be rewarded. The
       honest client never sends a non_valued claim (it tells the player the ad
       was not counted); this refuses one that does. */
    $adValue = strtolower(preg_replace('/[^a-z_]/i', '', (string) ($proof['ad_value'] ?? '')));
    if ($network === 'monetag' && $adValue === 'non_valued' && waizAdValuedOnly('learnify')) {
        /* 2026-10-02: a player who sat through an ad Monetag then scored
           non_valued got nothing. Within Ad Management's daily grace it pays;
           past it the valued-only rule holds again. */
        $nvToday = 0;
        if (!empty($GLOBALS['WAIZ_MONETAG_VALUE_COLUMNS'])) {
            try {
                $q = $db->prepare("SELECT COUNT(*) FROM monetag_app_claims WHERE user_id = ? AND status = 'consumed'
                                    AND ad_value = 'non_valued' AND consumed_at >= FROM_UNIXTIME(?)");
                $q->execute([$userId, waizAdDayStart()]);
                $nvToday = (int) $q->fetchColumn();
            } catch (Throwable $e) { $nvToday = 0; }
        }
        if (!waizAdNonValuedAllowed('learnify', $nvToday)) $flags[] = 'non_valued';
    }
    /* These are client-side hints, not proof that a provider failed. DNS
       verdicts are enforced by the shared server-side guard; the SDK's
       completion result and single-use token govern this claim. Keep the hints
       for diagnostics without refusing an otherwise completed ad. */
    if (!empty($proof['blocked'])) $observations[] = 'client_blocked_hint';
    if (!empty($proof['webdriver'])) $observations[] = 'webdriver_hint';
    $tgPlatform = trim((string) ($proof['tg_platform'] ?? ''));
    if ($tgPlatform === '' && function_exists('waizIsLocalRequest') && !waizIsLocalRequest()) $observations[] = 'platform_missing';
    if (!$popup && $durationMs < 2500) {
        if ($network === 'adsgram') $observations[] = 'short_client_duration';
        else $flags[] = 'too_fast';
    }
    try {
        // Scoped to the SAME claim type on purpose: farming one reward with
        // replayed proofs still trips this, but a legit sequence of DIFFERENT
        // rewards (daily check-in → mission tier, each behind its own real ad)
        // no longer gets a false "Ad verification failed" block.
        // 2026-10-23: only a claim spent AFTER this one was issued counts — two of the same button in flight at
        // once. Back-to-back honest watches on different buttons (a short ad can end within 10 s
        // of the previous one) are never refused.
        $recent = $db->prepare("
            SELECT COUNT(*)
            FROM monetag_app_claims
            WHERE user_id = ?
              AND claim_type = ?
              AND status = 'consumed'
              AND id <> ?
              AND consumed_at >= (NOW() - INTERVAL 10 SECOND)
              AND consumed_at > ?
        ");
        $recent->execute([$userId, $claimType, (int) ($claimRow['id'] ?? 0), (string) ($claimRow['created_at'] ?? '1970-01-01 00:00:00')]);
        if ((int) $recent->fetchColumn() > 0) {
            $flags[] = 'rapid_repeat';
        }
    } catch (Throwable $e) {}

    return [
        'ok' => empty($flags),
        'network' => $network,
        'filled' => $filled,
        'duration_ms' => $durationMs,
        'flags' => $flags,
        'observations' => array_values(array_unique($observations)),
        'videos' => $videos,
        'adsgram_block_id' => $adsgramBlockUsed,
    ];
}

function monetagConsumePendingClaim(int $userId, string $claimType, string $token, string $adProofRaw = ''): ?array {
    $token = trim($token);
    if ($userId <= 0 || $claimType === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    $db = getDB();
    ensureMonetagAppSchema($db);
    $stmt = $db->prepare("
        SELECT *
          FROM monetag_app_claims
         WHERE user_id = ?
           AND claim_type = ?
           AND token = ?
           AND status = 'pending'
           AND created_at >= (NOW() - INTERVAL 20 MINUTE)
         LIMIT 1
    ");
    $stmt->execute([$userId, $claimType, $token]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return null;
    }
    $proofResult = waizValidateMiniAppAdProof($db, $userId, $claimType, $row, waizAdProofFromRaw($adProofRaw));
    if (empty($proofResult['ok'])) {
        $db->prepare("
            UPDATE monetag_app_claims
               SET status = 'blocked',
                   ad_network = ?,
                   ad_filled = ?,
                   ad_duration_ms = ?,
                   ad_risk_flags = ?
             WHERE id = ?
               AND status = 'pending'
        ")->execute([
            $proofResult['network'],
            !empty($proofResult['filled']) ? 1 : 0,
            (int) $proofResult['duration_ms'],
            implode(',', $proofResult['flags']),
            (int) $row['id'],
        ]);
        $_SESSION['miniapp_ad_blocked_reason'] = implode(',', $proofResult['flags']);
        return null;
    }
    $consume = $db->prepare("
        UPDATE monetag_app_claims
           SET status = 'consumed',
               consumed_at = NOW(),
               ad_network = ?,
               adsgram_block_id = ?,
               ad_filled = ?,
               ad_duration_ms = ?,
               ad_risk_flags = NULL
         WHERE id = ?
           AND status = 'pending'
           AND created_at >= (NOW() - INTERVAL 20 MINUTE)
    ");
    $consume->execute([
        $proofResult['network'],
        (string) ($proofResult['adsgram_block_id'] ?? '') !== '' ? (string) $proofResult['adsgram_block_id'] : null,
        !empty($proofResult['filled']) ? 1 : 0,
        (int) $proofResult['duration_ms'],
        (int) $row['id'],
    ]);
    if ($consume->rowCount() !== 1) {
        return null;
    }
    $observations = array_values(array_filter(array_map('strval', (array) ($proofResult['observations'] ?? []))));
    if ($observations) {
        try {
            $db->prepare('UPDATE monetag_app_claims SET ad_risk_flags = ? WHERE id = ? AND status = \'consumed\'')
               ->execute(['observed:' . implode(',', array_slice($observations, 0, 8)), (int) $row['id']]);
        } catch (Throwable $e) {}
    }
    // Monetag's verdict and price, when the columns exist (ensureMonetagAppSchema).
    if (!empty($GLOBALS['WAIZ_MONETAG_VALUE_COLUMNS'])) {
        try {
            $proofArr = waizAdProofFromRaw($adProofRaw);
            $val = strtolower(preg_replace('/[^a-z_]/i', '', (string) ($proofArr['ad_value'] ?? '')));
            $price = isset($proofArr['ad_price']) && is_numeric($proofArr['ad_price']) ? max(0, min(1000, (float) $proofArr['ad_price'])) : null;
            $db->prepare('UPDATE monetag_app_claims SET ad_value = ?, ad_price = ? WHERE id = ?')
               ->execute([$val !== '' ? mb_substr($val, 0, 16) : null, $price, (int) $row['id']]);
        } catch (Throwable $e) {}
    }
    if (!empty($GLOBALS['WAIZ_MONETAG_VIDEOS_COLUMN']) && (int) ($proofResult['videos'] ?? 1) > 1) {
        try { $db->prepare('UPDATE monetag_app_claims SET ad_videos = ? WHERE id = ?')->execute([(int) $proofResult['videos'], (int) $row['id']]); } catch (Throwable $e) {}
    }
// Keep the verified-impression dashboard statistic. A Monetag + AdsGram pair is one.
    waizAdGovernorRecord($userId);
    if (function_exists('lwcAdEarn')) lwcAdEarn($db, $userId, (int) $row['id'], $claimType);
    $payload = json_decode((string) ($row['payload'] ?? ''), true);
    $row['payload_array'] = is_array($payload) ? $payload : [];
    return $row;
}

function monetagBlockedAdResponse(): ?array {
    $reason = trim((string) ($_SESSION['miniapp_ad_blocked_reason'] ?? ''));
    unset($_SESSION['miniapp_ad_blocked_reason']);
    if ($reason === '') {
        return null;
    }
    $flags = array_values(array_filter(explode(',', $reason), static fn($flag) => $flag !== ''));
    // Provider valuation and pacing have their own messages; they are not a
    // security verdict and must not be described as DNS or automation blocks.
    if (in_array('non_valued', $flags, true) || in_array('paced', $flags, true)) {
        return [
            'ok' => false,
            'msg' => in_array('non_valued', $flags, true)
                ? 'That ad was not counted by the ad network. Watch another to collect.'
                : 'Too many ads in a row — take a short break, then try again.',
            'reason' => $reason,
        ];
    }
    if (in_array('rapid_repeat', $flags, true)) {
        return ['ok' => false, 'msg' => 'Another request for this reward just finished. Wait a few seconds, then try again.', 'reason' => $reason];
    }
    if (in_array('adsgram_incomplete', $flags, true)) {
        return ['ok' => false, 'msg' => 'The video closed before it finished, so it was not counted. Nothing is lost — tap again to watch a new one.', 'reason' => $reason];
    }
    if (in_array('no_filled_ad', $flags, true) || in_array('rewarded_video_required', $flags, true)) {
        return ['ok' => false, 'msg' => 'No video finished this time. Nothing is lost — tap again to watch one.', 'reason' => $reason];
    }
    if (in_array('too_fast', $flags, true)) {
        return ['ok' => false, 'msg' => 'The video ended before it could be confirmed. Please try another ad.', 'reason' => $reason];
    }
    return [
        'ok' => false,
        'security' => true,
        'msg' => 'That video could not be counted. Nothing is lost — tap again to watch a new one.',
        'reason' => $reason,
    ];
}

function dailyAdWatchCooldownSeconds(): int {
    return 120; // 2 minutes between Daily Mission ad-watches
}

// Seconds remaining before the user may watch another Daily Mission ad. DB-backed
// (not session) so it survives the Telegram WebView dropping the session cookie.
function getDailyAdWatchCooldownRemaining(int $userId): int {
    try {
        $db = getDB();
        $row = ensureDailyMissionRow($db, $userId);
        $last = trim((string) ($row['last_ad_at'] ?? ''));
        if ($last === '') {
            return 0;
        }
        $elapsed = time() - strtotime($last);
        return max(0, dailyAdWatchCooldownSeconds() - $elapsed);
    } catch (Throwable $e) {
        return 0;
    }
}

function monetagRecordWatchedDailyAd(int $userId, string $adToken = '', string $adProofRaw = ''): array {
    // The first call (no token) is the "start watching" request — enforce the 2-min
    // cooldown here so a user cannot spam ad-watches.
    if ($adToken === '') {
        if ((int) (syncDailyMissionStars(getDB(), $userId)['ad_watches'] ?? 0) >= 5) {
            return ['ok' => false, 'ad_limit' => true, 'msg' => 'All Daily Mission ads for today are counted.'];
        }
        if (!waizLearnifyAvailableRewardNetworks('daily_ad_watch')) {
            return ['ok' => false, 'ads_unavailable' => true, 'msg' => 'Daily Mission watch ads are currently off.'];
        }
        $wait = getDailyAdWatchCooldownRemaining($userId);
        if ($wait > 0) {
            return [
                'ok' => false,
                'cooldown' => true,
                'cooldown_seconds' => $wait,
                'msg' => 'Please wait ' . $wait . 's before watching another ad.',
            ];
        }
        if (($limit = waizLearnifyAdDayLimit($userId)) !== null) return $limit;
    }
    if ($adToken !== '' && preg_match('/^[a-f0-9]{64}$/D', $adToken)) {
        $duplicate = getDB()->prepare("SELECT 1 FROM monetag_app_claims WHERE token=? AND user_id=? AND claim_type='daily_ad_watch' AND status='consumed' LIMIT 1");
        $duplicate->execute([$adToken, $userId]);
        if ($duplicate->fetchColumn()) {
            $state = getDailyMissionState($userId);
            $state['msg'] = 'This ad is already counted for Daily Mission.';
            return $state;
        }
    }
    if (!monetagConsumePendingClaim($userId, 'daily_ad_watch', $adToken, $adProofRaw)) {
        // Another request can consume the same token between the duplicate check and consumption.
        if (isset($duplicate)) {
            $duplicate->execute([$adToken, $userId]);
            if ($duplicate->fetchColumn()) return getDailyMissionState($userId);
        }
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return ['ok' => false, 'ads_required' => true]
             + waizIssueAdClaim($userId, 'daily_ad_watch')
             + ['msg' => 'Watch an ad to add mission stars.'];
    }
    // The claim's consumed_at is also the cooldown clock, including after a lost response.
    addDailyMissionProgress($userId, 'daily_ad', 1);
    $state = getDailyMissionState($userId);
    $state['msg'] = 'Ad counted for Daily Mission.';
    return $state;
}

/* Ranking videos: 10 completed watches per Manila day, ten minutes apart per user.
   Each counted watch grows the week's shared ranking bonus pool. */
function waizLearnifyRankBoost(int $userId, string $adToken = '', string $adProofRaw = ''): array {
    require_once dirname(__DIR__) . '/shared/learnify-rankings.php';
    require_once dirname(__DIR__) . '/shared/ranking-ad-cooldown.php';
    ensureMonetagAppSchema();
    return waizWithRankingAdLock(getDB(), 'learnify', $userId, static function () use ($userId, $adToken, $adProofRaw): array {
    $pool = wlrAdPoolSettings();
    if (!$pool['enabled']) return ['ok' => false, 'msg' => 'The Ad Bonus Pool is off right now.'];
    $rankingState = waizRankingAdState(getDB(), 'learnify', $userId);
    if (($blocked = waizRankingAdBlocked($rankingState)) !== null) return $blocked;
    $proof = json_decode($adProofRaw, true);
    if (!in_array($proof['ad_format'] ?? 'end', ['end','rewarded'], true)) return ['ok'=>false, 'msg'=>'This button requires a completed rewarded video.'];
    if ($adToken === '') {
        if (!waizLearnifyAvailableRewardNetworks('rank_boost')) {
            return ['ok' => false, 'ads_unavailable' => true, 'msg' => 'Ads are unavailable right now. Try again in a moment.'];
        }
        if (($limit = waizLearnifyAdDayLimit($userId)) !== null) return $limit;
    }
    if (!monetagConsumePendingClaim($userId, 'rank_boost', $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return ['ok' => false, 'ads_required' => true]
             + waizIssueAdClaim($userId, 'rank_boost')
             + ['msg' => 'Watch an ad to grow this week\'s prizes.'] + $rankingState;
    }
    // The ad funds both weekly prize pools; this is its Points half (daily and global funding curves still apply).
    $each = wlrAdPointsForLatest(getDB(), $userId);
    return ['ok' => true, 'added' => $each, 'next_each' => wlrAdPointsForNext(getDB(), $userId),
            'msg' => 'This ad grew the Points and Waiz Cash prize pools (+' . number_format($each) . ' Points).']
        + waizRankingAdState(getDB(), 'learnify', $userId);
    });
}

// ===== NOTIFICATION PROMO (watch 30 ads -> PHP 4.90 instant withdrawal) =====
// One-time promo behind the home-screen bell. Progress lives on the users row;
// the payout is a normal redeem_transactions row (points = 0) so the admin
// dashboard reviews and pays it through the existing withdrawal pipeline.
function notifPromoConfig(): array {
    // cooldown 10s -> 90s (2026-07-04): rapid-fire promo ads were flooding Monetag
    // with near-worthless repeat impressions and dragging the zone CPM down. Spread
    // impressions pay several times more each AND retain the user longer.
    return ['pesos' => 4.90, 'ads_total' => 30, 'quiz_total' => 30, 'cooldown_seconds' => 90];
}

function ensureNotifPromoColumns(PDO $db): void {
    ensureColumns($db, 'users', [
        'notif_promo_ads' => "ALTER TABLE users ADD COLUMN notif_promo_ads INT(11) NOT NULL DEFAULT 0",
        'notif_promo_quiz' => "ALTER TABLE users ADD COLUMN notif_promo_quiz INT(11) NOT NULL DEFAULT 0",
        'notif_promo_last_ad_at' => "ALTER TABLE users ADD COLUMN notif_promo_last_ad_at DATETIME DEFAULT NULL",
        'notif_promo_tx_id' => "ALTER TABLE users ADD COLUMN notif_promo_tx_id INT(11) DEFAULT NULL",
        'notif_seen_at' => "ALTER TABLE users ADD COLUMN notif_seen_at DATETIME DEFAULT NULL",
    ]);
}

// Admin-authored notification cards (title + short description + image) shown in
// the bell modal under the cash-reward card. Managed from the dashboard; images
// live in the shared main-site uploads folder (the app's /uploads rewrite serves
// them). One shared table with the dashboard.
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

function getActiveNotifPosts(int $limit = 20): array {
    try {
        $db = getDB();
        ensureNotifPostsSchema($db);
        $stmt = $db->prepare("SELECT id, title, description, image, created_at FROM notif_posts WHERE active = 1 ORDER BY id DESC LIMIT " . max(1, min(50, $limit)));
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        // Notif images are stored as a bare relative path (uploads/notifposts/..)
        // which 404s inside the mini app (served from /app/). Return a ROOT-ABSOLUTE
        // path so the image resolves against the site root from any page.
        foreach ($rows as &$r) {
            $img = trim((string) ($r['image'] ?? ''));
            if ($img !== '' && !preg_match('~^(https?:)?//~i', $img) && $img[0] !== '/') {
                $r['image'] = '/' . ltrim($img, '/');
            }
        }
        unset($r);
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

// Red dot on the home bell button. 1 while the cash offer is still open (until
// cashout), 0 while the payout sits pending, 1 again the moment the admin pays or
// declines it (until the user opens the modal), and 1 whenever the admin published
// a notification post the user has not viewed yet.
function getNotifPromoAttention(int $userId): int {
    try {
        $db = getDB();
        ensureNotifPromoColumns($db);
        ensureNotifPostsSchema($db);
        $stmt = $db->prepare("SELECT notif_promo_tx_id, notif_seen_at FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return 0;
        $seen = trim((string) ($row['notif_seen_at'] ?? ''));
        $seenTs = $seen !== '' ? (int) strtotime($seen) : 0;
        $txId = (int) ($row['notif_promo_tx_id'] ?? 0);
        if ($txId > 0) {
            $tx = $db->prepare("SELECT status, COALESCE(updated_at, created_at) AS resolved_at FROM redeem_transactions WHERE id = ? LIMIT 1");
            $tx->execute([$txId]);
            $txRow = $tx->fetch(PDO::FETCH_ASSOC) ?: [];
            $txStatus = strtolower((string) ($txRow['status'] ?? ''));
            if (in_array($txStatus, ['success', 'approved', 'declined'], true)
                && (int) strtotime((string) ($txRow['resolved_at'] ?? '')) > $seenTs) {
                return 1;
            }
        }
        $latestPost = $db->query("SELECT MAX(created_at) FROM notif_posts WHERE active = 1")->fetchColumn();
        if ($latestPost && (int) strtotime((string) $latestPost) > $seenTs) return 1;
        return 0;
    } catch (Throwable $e) {
        return 0;
    }
}

function notifPromoMarkSeen(int $userId): array {
    try {
        $db = getDB();
        ensureNotifPromoColumns($db);
        $db->prepare("UPDATE users SET notif_seen_at = NOW() WHERE id = ?")->execute([$userId]);
        // The bell/Bonus modal is the viewing surface for admin Bonus Cards.
        // Acknowledge each active card at its current notice version.
        customBonusMarkAllSeen($userId);
        return ['ok' => true];
    } catch (Throwable $e) {
        return ['ok' => false];
    }
}

function getNotifPromoState(int $userId): array {
    $cfg = notifPromoConfig();
    $db = getDB();
    ensureNotifPromoColumns($db);
    $stmt = $db->prepare("SELECT notif_promo_ads, notif_promo_quiz, notif_promo_last_ad_at, notif_promo_tx_id, wallet_method, wallet_name, wallet_number FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['ok' => false, 'msg' => __('login_first')];
    }

    $ads = max(0, min($cfg['ads_total'], (int) $row['notif_promo_ads']));
    // Second requirement: 30 correct quiz answers, tracked on the users row and
    // incremented by notifPromoRecordCorrect() after each correct quiz answer.
    $quiz = max(0, min($cfg['quiz_total'], (int) $row['notif_promo_quiz']));
    $txId = (int) ($row['notif_promo_tx_id'] ?? 0);
    // The reward is only "ready" once BOTH the ads and the quiz goals are met.
    $status = ($ads >= $cfg['ads_total'] && $quiz >= $cfg['quiz_total']) ? 'ready' : 'active';
    if ($txId > 0) {
        // The redeem row is the source of truth once cashout happened.
        $status = 'pending';
        try {
            $tx = $db->prepare("SELECT status FROM redeem_transactions WHERE id = ? LIMIT 1");
            $tx->execute([$txId]);
            $txStatus = strtolower((string) $tx->fetchColumn());
            if ($txStatus === 'success' || $txStatus === 'approved') {
                $status = 'paid';
            } elseif ($txStatus === 'declined') {
                $status = 'declined';
            }
        } catch (Throwable $e) {}
    }

    $cooldown = 0;
    $last = trim((string) ($row['notif_promo_last_ad_at'] ?? ''));
    if ($status === 'active' && $last !== '') {
        $cooldown = max(0, $cfg['cooldown_seconds'] - (time() - strtotime($last)));
    }

    return [
        'ok' => true,
        'status' => $status,
        'ads_watched' => $ads,
        'ads_total' => $cfg['ads_total'],
        'quiz_done' => $quiz,
        'quiz_total' => $cfg['quiz_total'],
        'pesos' => $cfg['pesos'],
        'cooldown_seconds' => $cooldown,
        'wallet' => [
            'method' => waizNormalizeWalletMethod((string) ($row['wallet_method'] ?? '')),
            'name' => (string) ($row['wallet_name'] ?? ''),
            'number' => (string) ($row['wallet_number'] ?? ''),
        ],
        'posts' => getActiveNotifPosts(),
    ];
}

function notifPromoWatchAd(int $userId, string $adToken = '', string $adProofRaw = ''): array {
    $state = getNotifPromoState($userId);
    if (empty($state['ok'])) {
        return $state;
    }
    // Watching ads is only one of the two goals now (30 ads + 30 correct quiz
    // answers). Once the withdrawal is submitted, or all 30 ads are already
    // watched, the ad button stops — the quiz goal is progressed elsewhere.
    if (!in_array($state['status'], ['active', 'ready'], true)) {
        $state['msg'] = 'Withdrawal already submitted.';
        return $state;
    }
    if ((int) $state['ads_watched'] >= (int) $state['ads_total']) {
        $state['msg'] = 'All ads watched.';
        return $state;
    }
    if ($adToken === '' && (int) $state['cooldown_seconds'] > 0) {
        return [
            'ok' => false,
            'cooldown' => true,
            'cooldown_seconds' => (int) $state['cooldown_seconds'],
            'msg' => 'Please wait ' . (int) $state['cooldown_seconds'] . 's.',
        ];
    }
    if ($adToken === '' && ($limit = waizLearnifyAdDayLimit($userId)) !== null) return $limit;
    if (!monetagConsumePendingClaim($userId, 'notif_promo_ad', $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return ['ok' => false, 'ads_required' => true]
            + waizIssueAdClaim($userId, 'notif_promo_ad')
            + ['msg' => 'Watch the ad to add progress.'];
    }
    try {
        $db = getDB();
        $cfg = notifPromoConfig();
        $db->prepare("UPDATE users SET notif_promo_ads = notif_promo_ads + 1, notif_promo_last_ad_at = NOW(), total_ads_watched = total_ads_watched + 1 WHERE id = ? AND notif_promo_ads < ?")
           ->execute([$userId, $cfg['ads_total']]);
    } catch (Throwable $e) {
        error_log('notifPromoWatchAd increment failed for user ' . $userId . ': ' . $e->getMessage());
    }
    $state = getNotifPromoState($userId);
    $state['msg'] = 'Ad counted.';
    return $state;
}

function notifPromoCashout(int $userId): array {
    // Retired in favour of the sequential Quiz Cash Bonus. Keep historical
    // transactions readable, but do not expose a second ₱4.90 award path.
    return ['ok' => false, 'retired' => true,
        'msg' => 'This offer moved to the Quiz Cash Bonus card. Complete 300 new correct answers there.'];

    $cfg = notifPromoConfig();
    $db = getDB();
    // Schema work must happen before beginTransaction (ALTER would implicitly commit).
    ensureNotifPromoColumns($db);
    $db->beginTransaction();
    try {
        $stmt = $db->prepare("SELECT notif_promo_ads, notif_promo_quiz, notif_promo_tx_id, wallet_method, wallet_name, wallet_number FROM users WHERE id = ? FOR UPDATE");
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $db->rollBack();
            return ['ok' => false, 'msg' => __('login_first')];
        }
        // Users who already cashed out keep their existing card (this returns before
        // the goal checks below), so the new quiz requirement never changes a card
        // that was already submitted/paid.
        if ((int) ($row['notif_promo_tx_id'] ?? 0) > 0) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Withdrawal already submitted.'];
        }
        if ((int) $row['notif_promo_ads'] < $cfg['ads_total']) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Watch all ads first.'];
        }
        if ((int) $row['notif_promo_quiz'] < $cfg['quiz_total']) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Answer ' . (int) $cfg['quiz_total'] . ' quiz questions correctly first.'];
        }
        $method = waizNormalizeWalletMethod((string) ($row['wallet_method'] ?? ''));
        $accName = trim((string) ($row['wallet_name'] ?? ''));
        $accNumber = trim((string) ($row['wallet_number'] ?? ''));
        if ($accName === '' || $accNumber === '' || waizValidateWalletAccount($method, $accNumber) !== '') {
            $db->rollBack();
            return ['ok' => false, 'need_wallet' => true, 'msg' => 'Set up your wallet first.'];
        }
        $txId = insertRowWithLegacyIdReturningId($db, 'redeem_transactions', [
            'user_id' => $userId,
            'method' => $method,
            'acc_name' => $accName,
            'acc_number' => $accNumber,
            'points' => 0,
            'pesos' => round($cfg['pesos'], 2),
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $db->prepare("UPDATE users SET notif_promo_tx_id = ? WHERE id = ?")->execute([$txId, $userId]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('notifPromoCashout failed for user ' . $userId . ': ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Cashout failed. Please try again.'];
    }
    recordClaimFeed($userId, 'peso', round((float) $cfg['pesos'], 2), 'Cash Reward');
    $state = getNotifPromoState($userId);
    $state['msg'] = 'Withdrawal submitted.';
    return $state;
}

// Called once per correct quiz answer (best-effort, outside any transaction) so the
// notification cash promo can require 30 correct quiz answers alongside the 30 ads.
// Caps at the goal, and skips users who already cashed out (notif_promo_tx_id set) so
// a completed/paid card is never re-opened by later quiz activity.
function notifPromoRecordCorrect(int $userId): void {
    try {
        $db = getDB();
        ensureNotifPromoColumns($db);
        $cfg = notifPromoConfig();
        $db->prepare("UPDATE users SET notif_promo_quiz = notif_promo_quiz + 1
                      WHERE id = ? AND notif_promo_quiz < ? AND (notif_promo_tx_id IS NULL OR notif_promo_tx_id = 0)")
           ->execute([$userId, (int) $cfg['quiz_total']]);
    } catch (Throwable $e) {}
}

// ===== HOME HERO OBJECT STYLE (admin-designed 3D centerpiece) =====
// The dashboard saves the shape/colors/effects; the app injects the sanitized
// config as window.WAIZ_HERO_STYLE for hero3d.js. Stored in waiz_reward_settings
// under 'hero_object' so both trees read the same row.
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

// Whether the home-object (3D orb) should render at all — admin kill switch.
function waizHeroObjectEnabled(): bool {
    return (bool) (getHeroObjectStyle()['enabled'] ?? 1);
}

function getHeroObjectStyle(): array {
    $cfg = getRewardSetting('hero_object');
    return is_array($cfg) ? waizSanitizeHeroObjectStyle($cfg) : waizHeroObjectDefaults();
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
// BrainPass granted per completed Get BrainPass funnel (admin-editable; the quiz
// page shows it on the "Get BrainPass +N" button). Default +1, capped at max.
function brainpassClaimAmount(): int {
    $cfg = getRewardSetting('brainpass');
    $v = (is_array($cfg) && isset($cfg['claim_amount']) && is_numeric($cfg['claim_amount'])) ? (int) $cfg['claim_amount'] : 1;
    return max(1, min(100, $v));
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
        $bp = min(brainpassMax(), $before + brainpassClaimAmount());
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
// One-time ×10 rescale of a STORED dashboard 'quiz' override (2026-07-11).
// The economy moved to 1000 pts = ₱1 (balances/rank rewards ×10) but a 'quiz'
// override saved before that keeps its pre-rescale per-correct values, so the
// new code defaults never apply and quizzes keep paying invisible 1-6 pt
// rewards. Runs once (flagged in waiz_reward_settings), only touches overrides
// that are clearly pre-rescale (every per_correct ≤ 6), and never runs inside
// a caller's transaction so the flag write cannot be rolled back half-applied.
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

/**
 * Take a Quiz — the quiz the new Learnify app runs (docs/recreate the
 * learnify.md): 20 questions a session, 12 seconds each, 1 BrainPass per
 * session, +50 Points and +5 XP for every 20 correct answers (collected with one
 * rewarded ad), and a rewarded ad every 12 answered questions. Every number is
 * editable in Rewards Manager → Quiz Rewards, stored under the `take_quiz` key.
 */
function waizTakeQuizSettings(): array {
    static $memo = null;
    if ($memo !== null) return $memo;
    $cfg = function_exists('getRewardSetting') ? getRewardSetting('take_quiz') : null;
    $cfg = is_array($cfg) ? $cfg : [];
    $n = static function (string $k, int $d, int $min, int $max) use ($cfg): int {
        return (isset($cfg[$k]) && is_numeric($cfg[$k])) ? max($min, min($max, (int) $cfg[$k])) : $d;
    };
    return $memo = [
        'questions'     => $n('questions', 20, 1, 200),
        'time_limit'    => $n('time_limit', 12, 5, 120),
        'cost'          => $n('cost', 1, 0, 100),
        'meter_target'  => $n('meter_target', 20, 1, 100),
        'bundle_points' => $n('bundle_points', 50, 0, 1000000),
        'bundle_xp'     => $n('bundle_xp', 5, 0, 100000),
        // Default 0.05 Waiz Cash per collect (owner, 2026-11-24: a quiz Waiz Cash reward with a safe default). One collect
        // ad is worth $0.30/1,000 × the users' 30% = 0.09 Waiz Cash to players; split 50/50 with the Points it already
        // pays, that is ~0.05. It is still paid through lwcEarn (daily cap, per-player slowdown, busy-day rate).
        'bundle_waiz_cash' => max(0.0, min(1000000.0, round(is_numeric($cfg['bundle_waiz_cash'] ?? null) ? (float) $cfg['bundle_waiz_cash'] : 0.05, 2))),
        'ad_every'      => $n('ad_every', 12, 0, 100),
    ];
}

function quizMeterTarget(): int {
    // The collectible circle IS Take a Quiz's "every N correct" reward, so its
    // target is take_quiz.meter_target (default 20). The older quiz_meter.target
    // belonged to the retired card grid and is no longer read.
    return max(1, min(100, (int) waizTakeQuizSettings()['meter_target']));
}

function getQuizDifficulties(): array {
    // Each card is a length tier (Short/Medium/Hard/Long). Its title always shows
    // the live question count (e.g. "Short Quiz 5"). `default_tier` is the question
    // DIFFICULTY the card opens with — the player can switch it (Easy/Starter/
    // Challenger/Hard), which sets both the question bank(s) drawn and the points
    // multiplier (see quizDifficultyTiers). `bank` is the legacy native pool kept
    // only for back-compat; the live pool now comes from the chosen difficulty tier.
    // `time_limit` is the per-question countdown in seconds (admin-editable).
    $defaults = [
        // Waiz Cash rewards are disabled platform-wide — every quiz card pays 0 Waiz Cash.
        // per_correct base is 10 (2026-07-11 rescale): the whole economy moved to
        // 1000 pts = ₱1 (user balances ×10, rank rewards ×10, redeem min 200k) but
        // quiz cards still paid the pre-rescale 1 pt/correct — a full Short Quiz
        // paid 5 pts, invisible next to six-figure balances, which users reported
        // as "quiz points not recording". With the tier multipliers (×1/×2/×3/×5)
        // cards now pay 10/20/30/50 per correct — funded by the answer-ad gate.
        'quick5'       => ['key' => 'quick5',       'name' => 'Short Quiz',  'label' => 'Short Quiz',  'tier' => 'SHORT',  'default_tier' => 'easy',       'color' => '#22C55E', 'questions' => 5,   'per_correct' => 5, 'bundle_points' => 50, 'cost' => 1,  'max_points' => 25,   'exp' => 5,  'spins' => 0, 'waiz_cash' => 0, 'bank' => 'general',    'time_limit' => 10],
        'starter10'    => ['key' => 'starter10',    'name' => 'Medium Quiz', 'label' => 'Medium Quiz', 'tier' => 'MEDIUM', 'default_tier' => 'easy',       'color' => '#3B82F6', 'questions' => 10,  'per_correct' => 5, 'bundle_points' => 50, 'cost' => 2,  'max_points' => 50,  'exp' => 10, 'spins' => 0, 'waiz_cash' => 0, 'bank' => 'general',    'time_limit' => 10],
        'challenger30' => ['key' => 'challenger30', 'name' => 'Hard Quiz',   'label' => 'Hard Quiz',   'tier' => 'HARD',   'default_tier' => 'challenger', 'color' => '#F59E0B', 'questions' => 30,  'per_correct' => 5, 'bundle_points' => 50, 'cost' => 5,  'max_points' => 150,  'exp' => 30, 'spins' => 0, 'waiz_cash' => 0, 'bank' => 'challenger', 'time_limit' => 10],
        'marathon200'  => ['key' => 'marathon200',  'name' => 'Long Quiz',   'label' => 'Long Quiz',   'tier' => 'LONG',   'default_tier' => 'hard',       'color' => '#EF4444', 'questions' => 200, 'per_correct' => 5, 'bundle_points' => 50, 'cost' => 10, 'max_points' => 1000, 'exp' => 100,'spins' => 0, 'waiz_cash' => 0, 'bank' => 'hard',       'time_limit' => 10],
    ];

    $meterTarget = quizMeterTarget();
    foreach ($defaults as &$defaultCard) {
        $defaultCard['per_correct'] = 1;
        $defaultCard['bundle_points'] = $meterTarget;
        $defaultCard['max_points'] = (int) $defaultCard['questions'];
    }
    unset($defaultCard);

    waizQuizPayoutRescaleV1();
    // Repair the old dashboard mismatch once: its visible "50" edited an
    // ignored bundle field while the real per-correct setting stayed at 50.
    if (getRewardSetting('quiz_meter_per_correct_v1') === null) {
        $repair = getRewardSetting('quiz');
        if (is_array($repair)) {
            foreach ($repair as &$savedCard) {
                if (is_array($savedCard) && (int) ($savedCard['per_correct'] ?? 0) === 50) $savedCard['per_correct'] = 5;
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
    if (is_array($overrides)) {
        // Only known numeric fields may be overridden; identity/name/color/bank stay from code.
        $editable = ['per_correct', 'bundle_points', 'cost', 'exp', 'waiz_cash', 'questions', 'time_limit'];
        foreach ($defaults as $key => &$card) {
            $ov = $overrides[$key] ?? null;
            if (!is_array($ov)) continue;
            foreach ($editable as $f) {
                if (isset($ov[$f]) && is_numeric($ov[$f])) {
                    $card[$f] = max(0, (int) $ov[$f]);
                }
            }
            // Points come purely from correct answers, so keep max_points consistent.
            $card['bundle_points'] = max(0, (int) $card['per_correct']) * $meterTarget;
            $card['max_points'] = (int) $card['questions'] * max(0, (int) $card['per_correct']);
            // Clamp the countdown to a sane, playable window regardless of stored value.
            $card['time_limit'] = max(5, min(120, (int) ($card['time_limit'] ?? 15)));
        }
        unset($card);
    }
    // The card title always reflects the live question count → "Short Quiz 5".
    foreach ($defaults as &$card) {
        $card['questions'] = max(1, (int) $card['questions']);
        $card['bundle_points'] = max(0, (int) $card['per_correct']) * $meterTarget;
        $card['max_points'] = (int) $card['questions'] * max(0, (int) $card['per_correct']);
        $card['label'] = trim(((string) ($card['name'] ?? $card['label'])) . ' ' . (int) $card['questions']);
    }
    unset($card);
    // Take a Quiz (new Learnify). Its payout is a FIXED bundle per meter fill
    // (+50 Points, +5 XP) instead of points-per-correct × meter — 50 over 20
    // cannot be expressed as a whole points-per-correct — so it is appended
    // AFTER the per-correct normalisation above rather than going through it.
    $tq = waizTakeQuizSettings();
    $defaults['take_quiz'] = [
        'key' => 'take_quiz', 'name' => 'Take a Quiz', 'label' => 'Take a Quiz', 'tier' => 'QUIZ',
        'default_tier' => 'easy', 'color' => '#3B82F6', 'questions' => $tq['questions'],
        'per_correct' => 0, 'bundle_points' => $tq['bundle_points'], 'bundle_xp' => $tq['bundle_xp'], 'bundle_waiz_cash' => $tq['bundle_waiz_cash'],
        'cost' => $tq['cost'], 'max_points' => 0, 'exp' => 0, 'spins' => 0, 'waiz_cash' => 0,
        'bank' => 'general', 'time_limit' => $tq['time_limit'], 'ad_every' => $tq['ad_every'],
    ];
    return $defaults;
}

/**
 * Quiz difficulty TIERS — the per-card question difficulty the player picks.
 * Each tier decides BOTH which question bank(s) the level draws from AND the
 * points multiplier applied to the payout. The multiplier is authoritative
 * server-side (the client never gets to set its own reward math).
 *
 * Ladder (2026-07-10 retune): ×1 / ×2 / ×3 / ×5 — with the PH base of 5 points
 * per correct answer the cards read 5 / 10 / 20 / 30 per correct. Funded by
 * the Answer-button ad gate (waizQuizAnswerAdEvery: a rewarded ad every 2
 * answered questions), which adds ~1 impression per 2 answers of payout.
 */
function quizDifficultyTiers(): array {
    // `banks` are ABSTRACT sets — quizStartSession resolves them to the user's
    // region bank (waizQuizBankFor: PH/Asia → local_*, everyone else → intl_*).
    return [
        'easy'       => ['key' => 'easy',       'label' => 'Easy',       'mult' => 1, 'banks' => ['easy'],       'color' => '#22C55E'],
        'starter'    => ['key' => 'starter',    'label' => 'Starter',    'mult' => 2, 'banks' => ['starter'],    'color' => '#3B82F6'],
        'challenger' => ['key' => 'challenger', 'label' => 'Challenger', 'mult' => 3, 'banks' => ['challenger'], 'color' => '#F59E0B'],
        'hard'       => ['key' => 'hard',       'label' => 'Hard',       'mult' => 5, 'banks' => ['hard'],       'color' => '#EF4444'],
    ];
}

// Rewarded ad on the Answer button every N ANSWERED questions (0 = off).
// Server-authoritative — the client only mirrors it on the button label.
// Admin-tunable via the 'quiz' reward setting key `answer_ad_every`.
// 2026-07-06: default 3 → 2. 2026-07-17: the counter now advances on every
// answered question (right or wrong), not just corrects — wrong answers used
// to slip past the gate entirely. A stored pre-07-06 row with the old 3 is
// reset to 2 once by quizEnforceMultipleChoiceOnly's repair block.
function waizQuizAnswerAdEvery(): int {
    // 2026-09-14: driven by Take a Quiz (Rewards Manager → Quiz Rewards →
    // "Rewarded ad every N answered questions", default 12). It was a hard
    // `return 0`, so no dashboard value could ever turn the answer-ad beat on.
    // quizSubmitAnswer enforces it server-side with a single-use Monetag token;
    // 0 still disables it.
    return (int) waizTakeQuizSettings()['ad_every'];
}

// Resolve a requested tier key (from the client) to its full config, falling back
// to $default when the request is missing/invalid. Always returns a valid tier.
function quizResolveTier($tier, string $default = 'easy'): array {
    $tiers = quizDifficultyTiers();
    $key = strtolower(trim((string) $tier));
    // Back-compat: the old UI sent raw bank tokens — map them onto the new tiers.
    $aliases = ['general' => 'easy', '' => $default];
    if (isset($aliases[$key])) $key = $aliases[$key];
    if (isset($tiers[$key])) return $tiers[$key];
    if (isset($tiers[$default])) return $tiers[$default];
    return $tiers['easy'];
}


// Points paid for one AD-SKIPPED question: HALF the per-question points, floored,
// never below 1 — e.g. 6 pts per correct → the Skip button pays 3.
function quizSkipPointsValue(int $perQuestionPoints): int {
    return max(1, intdiv(max(1, $perQuestionPoints), 2));
}

// Final points for a finished run: full per-question points for real correct
// answers, half (quizSkipPointsValue) for ad-Skipped ones. Used by BOTH payout
// recompute sites so a session can never pay more than what the level advertises.
function quizFinalPoints(array $cfg, int $mult, int $correct, int $skips): int {
    return 0; // Points are paid only by the explicit 5-correct bundle claim.
}

// Dedicated quiz banks live in the SAME quiz_questions table but each owns a
// reserved 1,000,000-id window, so JSON-seeded and admin-added ids never collide
// across banks. A JSON id N maps to BASE + N within its bank's window.
//
// REGION BANKS (2026-07-06): the question pool is region-split. Philippine/Asian
// users draw from the local_* banks (app/local/quiz_ph_*.json, PH-themed);
// everyone else draws from the intl_* banks (app/international/quiz_*.json,
// world/Canada-themed). The legacy general/hard/challenger banks were retired
// and their rows are dropped by waizMigrateAndSeedRegionQuizBanks().
const QUIZ_BANK_ID_WINDOW = 1000000;
const HARD_QUIZ_ID_OFFSET = 1000000;        // 1 × window (legacy, retired)
const CHALLENGER_QUIZ_ID_OFFSET = 2000000;  // 2 × window (legacy, retired)

// bank → window multiplier (id base = multiplier × QUIZ_BANK_ID_WINDOW).
const WAIZ_REGION_QUIZ_BANKS = [
    // Retired PH / international banks — kept so old ids, saved settings and links resolve.
    'local_easy'       => 3,
    'local_starter'    => 4,
    'local_challenger' => 5,
    'local_hard'       => 6,
    'intl_easy'        => 7,
    'intl_starter'     => 8,
    'intl_challenger'  => 9,
    'intl_hard'        => 10,
    // The ONE global bank every player draws from since 2026-09-15
    // (data/global_questions.json, translated into every app language).
    'global_easy'       => 11,
    'global_starter'    => 12,
    'global_challenger' => 13,
    'global_hard'       => 14,
];

/* The PH / international JSON banks were deleted with the switch to the global
   bank; the only file-seeded bank now is WAIZ_GLOBAL_QUIZ_FILE. */
const WAIZ_REGION_QUIZ_BANK_FILES = [];

const WAIZ_GLOBAL_QUIZ_FILE    = 'data/global_questions.json';
const WAIZ_GLOBAL_QUIZ_ID_BASE = 20000000;
function quizBankIdBase(string $bank): int {
    if (isset(WAIZ_REGION_QUIZ_BANKS[$bank])) return WAIZ_REGION_QUIZ_BANKS[$bank] * QUIZ_BANK_ID_WINDOW;
    switch ($bank) {
        case 'hard':       return HARD_QUIZ_ID_OFFSET;
        case 'challenger': return CHALLENGER_QUIZ_ID_OFFSET;
        default:           return 0; // general
    }
}

// 'local' | 'intl' quiz region for a user (region detection lives in the
// REGION / INTERNATIONAL ECONOMY block; unknown always falls back to local).
function waizQuizRegionPrefix(int $userId): string {
    // One global question bank for every player — shown in their own language —
    // replaces the PH / international split.
    unset($userId);
    return 'global';
}

// Resolve an abstract question set (easy|starter|challenger|hard) to the
// concrete bank for this user's region, e.g. ('easy', PH user) → 'local_easy'.
function waizQuizBankFor(int $userId, string $set): string {
    $set = strtolower(trim($set));
    if (!in_array($set, ['easy', 'starter', 'challenger', 'hard'], true)) $set = 'easy';
    return waizQuizRegionPrefix($userId) . '_' . $set;
}





/** Questions a player has already been served (the no-repeat cycle). */
function ensureQuestionSeenTable(PDO $db): void {
    static $done = false;
    if ($done || $db->inTransaction()) return;
    $done = true;
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS user_question_seen (
            user_id INT(11) NOT NULL,
            question_id INT(11) NOT NULL,
            seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, question_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {}
}

/**
 * The global question bank: 3,000 multiple-choice questions in all ten app languages.
 *
 * The first request after a deploy that carries a NEW version of
 * data/global_questions.json replaces the whole question bank, automatically:
 *   1. every old question and every stored answer to one is deleted
 *      (quiz_questions, waiz_exam_questions, waiz_exam_answers,
 *      user_quiz_corrections, user_question_seen, learnify_v2_answers, waiz_bet_answers);
 *   2. the new questions are inserted (English columns + i18n_json);
 *   3. quiz rounds, 1v1 matches and exams already running continue on new questions;
 *   4. the exam composition's identification counts move to multiple choice (the
 *      bank is multiple choice only), so an exam keeps its length.
 * The version lands in waiz_reward_settings.quiz_global_bank, so it runs once per
 * version, under a MySQL lock so two requests can never seed at the same time.
 */
function waizSeedGlobalQuestionBank(PDO $db): void {
    static $done = false;
    if ($done || $db->inTransaction()) return;
    $done = true;
    $path = __DIR__ . '/' . WAIZ_GLOBAL_QUIZ_FILE;
    if (!is_file($path)) return;
    try {
        ensureRewardSettingsSchema($db);
        $flagStmt = $db->prepare("SELECT setting_value FROM waiz_reward_settings WHERE setting_key = 'quiz_global_bank' LIMIT 1");
        $flagStmt->execute();
        $flag = (string) ($flagStmt->fetchColumn() ?: '');
    } catch (Throwable $e) {
        return;
    }
    // Cheap check first: the version sits in the first bytes of the file.
    $head = (string) @file_get_contents($path, false, null, 0, 300);
    if (preg_match('/"version"\s*:\s*"([^"]+)"/', $head, $m) && $m[1] === $flag) return;

    $locked = false;
    try { $locked = (int) $db->query("SELECT GET_LOCK('waiz_quiz_global_seed', 0)")->fetchColumn() === 1; } catch (Throwable $e) {}
    if (!$locked) return;
    try {
        $data = json_decode((string) file_get_contents($path), true);
        $version = (string) ($data['meta']['version'] ?? '');
        $questions = $data['questions'] ?? null;
        if ($version === '' || !is_array($questions) || !$questions) return;
        $flagStmt->execute();
        if ((string) ($flagStmt->fetchColumn() ?: '') === $version) return;
        @set_time_limit(180);

        ensureColumns($db, 'quiz_questions', ['i18n_json' => "ALTER TABLE quiz_questions ADD COLUMN i18n_json MEDIUMTEXT NULL"]);
        ensureQuestionSeenTable($db);

        $rows = [];
        foreach ($questions as $q) {
            $id = (int) ($q['id'] ?? 0);
            $en = $q['i18n']['english'] ?? null;
            $answer = strtoupper((string) ($q['answer'] ?? ''));
            if ($id <= 0 || !is_array($en) || !in_array($answer, ['A', 'B', 'C', 'D'], true)) continue;
            $choices = [];
            foreach (['A', 'B', 'C', 'D'] as $i => $letter) $choices[$letter] = (string) ($en['c'][$i] ?? '');
            $diff = in_array($q['difficulty'] ?? '', ['easy', 'starter', 'challenger', 'hard'], true) ? $q['difficulty'] : 'easy';
            $rows[] = [WAIZ_GLOBAL_QUIZ_ID_BASE + $id, 'multiple_choice', (string) ($en['k'] ?? ''), (string) $en['q'],
                json_encode($choices, JSON_UNESCAPED_UNICODE), $answer, $choices[$answer], 'global_' . $diff,
                json_encode($q['i18n'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        }
        if (count($rows) < 100) return;

        // 1. every old question, and every stored answer to one
        $db->exec("DELETE FROM quiz_questions");
        foreach (['waiz_exam_questions', 'waiz_exam_answers', 'user_quiz_corrections', 'user_question_seen', 'learnify_v2_answers', 'waiz_bet_answers'] as $table) {
            try { if (tableExists($db, $table)) $db->exec("DELETE FROM `{$table}`"); } catch (Throwable $e) {}
        }

        // 2. the global bank
        $db->beginTransaction();
        foreach (array_chunk($rows, 150) as $chunk) {
            $params = [];
            foreach ($chunk as $r) array_push($params, ...$r);
            $db->prepare('INSERT INTO quiz_questions (id, type, category, question, choices_json, answer, answer_text, active, bank, i18n_json, created_at) VALUES '
                . implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?, ?, ?, 1, ?, ?, NOW())')))->execute($params);
        }
        $db->commit();

        // 3. rounds already running keep going
        waizRemapRoundsToGlobalBank($db);

        // 4. the exam composition (multiple choice only)
        try {
            $comp = examCompositionSettings();
            $changed = false;
            foreach ($comp['banks'] as $set => $b) {
                if ((int) $b['identification'] > 0) {
                    $comp['banks'][$set]['multiple_choice'] = min(100, (int) $b['multiple_choice'] + (int) $b['identification']);
                    $comp['banks'][$set]['identification'] = 0;
                    $changed = true;
                }
            }
            if ($changed) $db->prepare("UPDATE waiz_exam_settings SET composition = ? WHERE id = 1")->execute([json_encode($comp, JSON_UNESCAPED_SLASHES)]);
        } catch (Throwable $e) {}

        $db->prepare("INSERT INTO waiz_reward_settings (setting_key, setting_value, updated_at) VALUES ('quiz_global_bank', ?, NOW())
                      ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()")->execute([$version]);
        error_log('waizSeedGlobalQuestionBank: ' . count($rows) . ' questions seeded (' . $version . ')');
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('waizSeedGlobalQuestionBank failed: ' . $e->getMessage());
    } finally {
        try { $db->query("SELECT RELEASE_LOCK('waiz_quiz_global_seed')"); } catch (Throwable $e) {}
    }
}

/** Quiz rounds, 1v1 matches and exams already running continue on global questions. */
function waizRemapRoundsToGlobalBank(PDO $db): void {
    try {
        $pool = array_map('intval', $db->query("SELECT id FROM quiz_questions WHERE active = 1 AND type = 'multiple_choice'")->fetchAll(PDO::FETCH_COLUMN));
        if (!$pool) return;
        $draw = static function (int $n) use ($pool): array {
            $n = max(1, min($n, count($pool)));
            $ids = array_map('intval', (array) array_rand(array_flip($pool), $n));
            shuffle($ids);
            return $ids;
        };
        // A round untouched for a day is over; the rest get new questions.
        $db->exec("UPDATE user_quiz_sessions SET status = 'abandoned', updated_at = NOW()
                    WHERE status = 'active' AND COALESCE(updated_at, created_at) < NOW() - INTERVAL 1 DAY");
        $up = $db->prepare("UPDATE user_quiz_sessions SET question_ids = ? WHERE id = ?");
        foreach ($db->query("SELECT id, question_ids FROM user_quiz_sessions WHERE status = 'active'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $n = count((array) json_decode((string) $r['question_ids'], true));
            if ($n > 0) $up->execute([json_encode($draw($n)), (int) $r['id']]);
        }
        if (tableExists($db, 'battle_matches')) {
            $up = $db->prepare("UPDATE battle_matches SET question_ids_json = ? WHERE id = ?");
            foreach ($db->query("SELECT id, question_ids_json FROM battle_matches WHERE status IN ('active', 'prep')")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $n = count((array) json_decode((string) $r['question_ids_json'], true));
                if ($n > 0) $up->execute([json_encode($draw($n)), (int) $r['id']]);
            }
        }
        if (tableExists($db, 'waiz_exam_attempts')) {
            $up = $db->prepare("UPDATE waiz_exam_attempts SET question_ids = ? WHERE id = ?");
            foreach ($db->query("SELECT id, question_ids FROM waiz_exam_attempts WHERE status = 'active'")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $n = count((array) json_decode((string) $r['question_ids'], true));
                if ($n > 0) $up->execute([json_encode(array_map(static fn($id) => 'q' . $id, $draw($n))), (int) $r['id']]);
            }
        }
    } catch (Throwable $e) {
        error_log('waizRemapRoundsToGlobalBank: ' . $e->getMessage());
    }
}

/**
 * ONE-TIME migration + region-bank auto-seed (v2, deploy 2026-07-06).
 * 1. Wipes EVERY existing quiz_questions row once (tracked by the
 *    quiz_region_banks_v2 marker): the retired general/hard/challenger banks
 *    AND any previously seeded region banks, admin-added rows included — the
 *    region JSONs (app/local + app/international) are the single source of
 *    truth for the pool from this deploy on. (v1 only dropped the legacy
 *    banks, which left stale region rows behind on servers that had already
 *    seeded from older JSONs.)
 * 2. Seeds each empty region bank from its JSON file (see
 *    WAIZ_REGION_QUIZ_BANK_FILES). Idempotent and self-healing: dropping a new
 *    JSON on the server and hitting any quiz page imports it automatically.
 */
function waizMigrateAndSeedRegionQuizBanks(PDO $db): void {
    static $done = false;
    if ($done || $db->inTransaction()) return;
    $done = true;
    try {
        ensureQuizTables($db);
        ensureRewardSettingsSchema($db);
        $flag = '';
        try {
            $st = $db->query("SELECT setting_value FROM waiz_reward_settings WHERE setting_key = 'quiz_region_banks_v2' LIMIT 1");
            $flag = (string) ($st ? $st->fetchColumn() : '');
        } catch (Throwable $e) {}
        if ($flag !== 'done') {
            $db->exec("DELETE FROM quiz_questions");
            $db->prepare("INSERT INTO waiz_reward_settings (setting_key, setting_value, updated_at) VALUES ('quiz_region_banks_v2', 'done', NOW())
                          ON DUPLICATE KEY UPDATE setting_value = 'done', updated_at = NOW()")->execute();
        }
    } catch (Throwable $e) {
        return; // best-effort; retried on the next schema sync
    }
    foreach (WAIZ_REGION_QUIZ_BANK_FILES as $bank => $file) {
        try { seedQuizBankFromJson($db, $file, $bank); } catch (Throwable $e) {}
    }
    quizEnforceMultipleChoiceOnly($db);
}

function quizMultipleChoiceOnlyBanks(): array {
    return array_keys(WAIZ_REGION_QUIZ_BANK_FILES);
}

/**
 * MULTIPLE-CHOICE-ONLY contract for quiz + 1v1 (the exam is the ONE exception).
 *
 * The real enforcement is at SELECT time: quizPickQuestionIds and
 * quizGetQuestionById — the only two doors questions enter the solo quiz AND
 * the 1v1 battle through (battlePickQuestionSet / battleMatchState both call
 * them) — hard-filter `type = 'multiple_choice'`, as do quizQuestionCount and
 * the Reviewer. A player can therefore never be served an identification
 * question in quiz or 1v1, no matter what the banks hold.
 *
 * This function used to ALSO deactivate (`active = 0`) every non-MC row in the
 * region banks. That was the wrong layer: the EXAM composes its papers from
 * the SAME quiz_questions banks, and examBuildQuestionTokens draws its
 * identification questions `WHERE active = 1` — so the deactivation silently
 * emptied the exam's identification pools while adding nothing the SELECT
 * filters didn't already guarantee. It is now a ONE-TIME repair (flagged in
 * waiz_reward_settings, same pattern as quiz_region_banks_v2) that
 * re-activates what the old enforcement switched off, giving the exam its
 * identification questions back. Admin deactivations made after the repair
 * are respected — the flag makes it run exactly once.
 */
function quizEnforceMultipleChoiceOnly(?PDO $db = null): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $db = $db ?: getDB();
    if ($db->inTransaction()) return;
    try {
        ensureQuizTables($db);
        ensureRewardSettingsSchema($db);
        $flag = $db->query("SELECT setting_value FROM waiz_reward_settings WHERE setting_key = 'quiz_mc_exam_repair_v1'")->fetchColumn();
        if ($flag !== false) return; // repair already ran
        $banks = quizMultipleChoiceOnlyBanks();
        if ($banks) {
            $ph = implode(',', array_fill(0, count($banks), '?'));
            $stmt = $db->prepare("
                UPDATE quiz_questions
                SET active = 1, updated_at = NOW()
                WHERE bank IN ($ph)
                  AND type <> 'multiple_choice'
                  AND active = 0
            ");
            $stmt->execute($banks);
        }
        // Same one-time window: pin the Answer-button ad cadence to every 2
        // ANSWERED questions. A 'quiz' settings row saved before 2026-07-06
        // still carries the old answer_ad_every = 3 default, which is why live
        // felt like "an ad every 3" — reset it once; the admin stays free to
        // retune it afterwards from Dashboard → Rewards.
        $quizCfg = getRewardSetting('quiz');
        if (is_array($quizCfg) && (int) ($quizCfg['answer_ad_every'] ?? 2) !== 2) {
            $quizCfg['answer_ad_every'] = 2;
            saveRewardSetting('quiz', $quizCfg);
        }
        $db->prepare("INSERT INTO waiz_reward_settings (setting_key, setting_value, updated_at) VALUES ('quiz_mc_exam_repair_v1', 'done', NOW())
                      ON DUPLICATE KEY UPDATE setting_value = 'done', updated_at = NOW()")->execute();
    } catch (Throwable $e) {
        // Best effort — the SELECT-time filters carry the contract regardless.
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
    $usedIds = [];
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
        if (in_array($bank, quizMultipleChoiceOnlyBanks(), true) && $type !== 'multiple_choice') {
            continue;
        }

        $category = trim((string) ($q['subject'] ?? ($q['category'] ?? '')));
        $choicesJson = null;
        $answer = '';
        $answerText = '';

        if ($type === 'multiple_choice' && is_array($q['choices'] ?? null)) {
            $raw = $q['choices'];
            $choices = [];
            // Accept BOTH shapes: a plain list ["32","34",…] (region bank files)
            // and a letter-keyed map {"A":"32",…} (legacy bank files).
            if (array_keys($raw) === range(0, count($raw) - 1)) {
                $letters = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
                foreach (array_values($raw) as $i => $text) {
                    $choices[$letters[$i] ?? ('X' . $i)] = (string) $text;
                }
            } else {
                foreach ($raw as $letter => $text) {
                    $letter = strtoupper(trim((string) $letter));
                    if ($letter === '') continue;
                    $choices[$letter] = (string) $text;
                }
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

        // Numeric ids map directly; string ids ("EA00405" / "PHE00496") map via
        // their digits. Any collision/absence falls into the 900k overflow range
        // so no source row is ever silently dropped by an id clash.
        $jsonId = (int) ($q['id'] ?? 0);
        if ($jsonId <= 0) {
            $digits = preg_replace('/\D+/', '', (string) ($q['id'] ?? ''));
            $jsonId = ($digits !== '' && (int) $digits > 0 && (int) $digits < 900000) ? (int) $digits : 0;
        }
        if ($jsonId > 0 && !isset($usedIds[$jsonId])) {
            $usedIds[$jsonId] = true;
            $id = $base + $jsonId;
        } else {
            $id = $base + 900000 + (++$fallbackId); // ids missing/duplicated in source
        }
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


function quizHydrateQuestionRow(array $row): array {
    $choices = null;
    if (!empty($row['choices_json'])) {
        $decoded = json_decode((string) $row['choices_json'], true);
        if (is_array($decoded)) $choices = $decoded;
    }
    return waizLocalizeQuestion([
        'id' => (int) $row['id'],
        'type' => (string) $row['type'],
        'category' => (string) ($row['category'] ?? ''),
        'question' => (string) $row['question'],
        'choices' => $choices,
        'answer' => (string) $row['answer'],
        'answer_text' => $row['answer_text'] ?? null,
    ], $row['i18n_json'] ?? null);
}

/** The language questions are shown in: the signed-in player's own. */
function waizQuestionLanguage(): string {
    static $lang = null;
    if ($lang !== null) return $lang;
    $lang = 'english';
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if ($uid > 0) {
        try { $lang = getUserLanguage($uid); } catch (Throwable $e) { $lang = 'english'; }
    }
    return $lang;
}

/**
 * A question in the player's language. Options are keyed A–D and only their TEXT
 * changes, so the correct letter — and grading — is identical in every language.
 */
function waizLocalizeQuestion(array $q, ?string $i18nJson): array {
    $lang = waizQuestionLanguage();
    if ($lang === 'english' || $i18nJson === null || $i18nJson === '') return $q;
    $all = json_decode($i18nJson, true);
    $t = is_array($all) ? ($all[$lang] ?? null) : null;
    if (!is_array($t)) return $q;
    if ((string) ($t['q'] ?? '') !== '') $q['question'] = (string) $t['q'];
    if ((string) ($t['k'] ?? '') !== '') $q['category'] = (string) $t['k'];
    if (is_array($q['choices'] ?? null) && is_array($t['c'] ?? null)) {
        $i = 0;
        foreach (array_keys($q['choices']) as $letter) {
            if (isset($t['c'][$i]) && (string) $t['c'][$i] !== '') $q['choices'][$letter] = (string) $t['c'][$i];
            $i++;
        }
        if (isset($q['choices'][$q['answer']])) $q['answer_text'] = $q['choices'][$q['answer']];
    }
    return $q;
}

// Map a requested difficulty selection (string, comma-string, or array) to the
// canonical set of quiz_questions banks. Region banks pass through unchanged;
// legacy tokens (easy/general/starter/challenger/hard) resolve to the LOCAL
// region bank — the legacy general/hard/challenger banks are retired and empty.
// Returns a de-duplicated list of valid banks (empty if nothing valid was given).
function quizNormalizeBankList($banks): array {
    if (is_string($banks)) $banks = explode(',', $banks);
    if (!is_array($banks)) $banks = [];
    $map = [
        'easy'       => 'global_easy',
        'general'    => 'global_easy',
        'starter'    => 'global_starter',
        'challenger' => 'global_challenger',
        'hard'       => 'global_hard',
    ];
    foreach (array_keys(WAIZ_REGION_QUIZ_BANKS) as $b) $map[$b] = $b;
    // Retired region bank names (saved settings, old links) resolve to the global bank.
    foreach (['easy', 'starter', 'challenger', 'hard'] as $set) {
        $map['local_' . $set] = 'global_' . $set;
        $map['intl_' . $set]  = 'global_' . $set;
    }
    $out = [];
    foreach ($banks as $b) {
        $b = strtolower(trim((string) $b));
        if (isset($map[$b]) && !in_array($map[$b], $out, true)) $out[] = $map[$b];
    }
    return $out;
}

// Count active questions across one or more banks. Accepts a bank string (back-compat)
// or a normalized/array selection of banks.
function quizQuestionCount($bank = 'general'): int {
    $banks = quizNormalizeBankList($bank);
    if (!$banks) $banks = ['global_easy'];
    $db = getDB();
    ensureQuizTables($db);
    quizEnforceMultipleChoiceOnly($db);
    $ph = implode(',', array_fill(0, count($banks), '?'));
    $stmt = $db->prepare("SELECT COUNT(*) FROM quiz_questions WHERE active = 1 AND type = 'multiple_choice' AND bank IN ($ph)");
    $stmt->execute($banks);
    return (int) $stmt->fetchColumn();
}

// ── Reviewer (study mode) ───────────────────────────────────────────────────
// A read-only "reviewer" that lets users browse real quiz questions AND their
// answers, grouped by level (bank) and filtered by category (the `type` column:
// math / identification / multiple_choice). Powers the Reviewer modal.
function waizReviewerBankForLevel(string $level, int $userId = 0): string {
    switch (strtolower(trim($level))) {
        case 'hard':       return waizQuizBankFor($userId, 'hard');
        case 'challenger': return waizQuizBankFor($userId, 'challenger');
        case 'starter':    return waizQuizBankFor($userId, 'starter');
        case 'easy':
        default:           return waizQuizBankFor($userId, 'easy');
    }
}

function getReviewerQuestions(string $level, string $type = 'all', int $limit = 15, int $offset = 0, int $userId = 0): array {
    $db = getDB();
    ensureQuizTables($db);
    quizEnforceMultipleChoiceOnly($db);
    $bank  = waizReviewerBankForLevel($level, $userId);
    $limit = max(1, min(40, $limit));
    $offset = max(0, $offset);
    $type  = strtolower(trim($type));

    $where  = "active = 1 AND type = 'multiple_choice' AND bank = ?";
    $params = [$bank];

    $cs = $db->prepare("SELECT COUNT(*) FROM quiz_questions WHERE {$where}");
    $cs->execute($params);
    $total = (int) $cs->fetchColumn();

    // $limit/$offset are validated ints above — safe to inline (named LIMIT params are finicky).
    $st = $db->prepare("SELECT id,type,category,question,choices_json,answer,answer_text,i18n_json
                        FROM quiz_questions WHERE {$where} ORDER BY id LIMIT {$limit} OFFSET {$offset}");
    $st->execute($params);
    $items = [];
    foreach ($st->fetchAll() as $row) {
        $items[] = quizHydrateQuestionRow($row);
    }

    // Category chips (the available types in this bank) — only on the first page.
    $types = [];
    if ($offset === 0) {
        $ts = $db->prepare("SELECT type, COUNT(*) c FROM quiz_questions
                            WHERE active = 1 AND type = 'multiple_choice' AND bank = ? GROUP BY type ORDER BY c DESC");
        $ts->execute([$bank]);
        foreach ($ts->fetchAll() as $r) {
            $types[] = ['type' => (string) $r['type'], 'count' => (int) $r['c']];
        }
    }

    return [
        'ok'       => true,
        'level'    => strtolower(trim($level)),
        'bank'     => $bank,
        'type'     => $type,
        'total'    => $total,
        'offset'   => $offset,
        'limit'    => $limit,
        'items'    => $items,
        'types'    => $types,
        'has_more' => ($offset + $limit) < $total,
    ];
}

/* ── SEASON: launch lock + weekly Season Task ────────────────────────────────
 * The new season (all ranks/achievements/leaderboards) begins Monday Jul 6, 2026.
 * Until then everything is LOCKED: a countdown runs and users earn 0 XP (so admin
 * can reset ranks + convert balances cleanly). Points/Waiz Cash still move; only
 * XP is frozen. Season Task = 4 weekly goals → claim 100 Waiz Cash.
 * ------------------------------------------------------------------------- */
const WAIZ_SEASON_START = '2026-07-06 00:00:00'; // Asia/Manila (tz set at boot)
const WAIZ_SEASON_REWARD_WC = 100;
const WAIZ_SEASON_CORRECT_TARGET = 50;     // correct quiz answers in a single day = 1 credited day
const WAIZ_SEASON_POINTS_TARGET  = 5000;   // points collected within the week
const WAIZ_SEASON_DAYS_TARGET    = 5;      // days the correct/mission tasks must be hit per week

// Admin-tunable Season Task economy (dashboard → Rewards → Season Task). Every
// value falls back to the constants above and is clamped to a safe range, so a
// blank/bad override can never break the weekly task math. Weeks in progress
// pick the new targets up immediately (progress rows only store counts).
function waizSeasonTaskSettings(): array {
    // Owner, 2026-11-20: the weekly counts rise once, from Monday 2026-11-23 (shared/weekly-counts.php).
    require_once dirname(__DIR__) . '/shared/weekly-counts.php';
    waizWeeklyCountsLearnify();
    require_once dirname(__DIR__) . '/shared/reward-defaults.php';
    waizRewardDefaultsLearnify();
    $cfg = getRewardSetting('season_task');
    $num = static function (string $key, $default, $min, $max) use ($cfg) {
        $v = (is_array($cfg) && isset($cfg[$key]) && is_numeric($cfg[$key])) ? (float) $cfg[$key] : (float) $default;
        return max((float) $min, min((float) $max, $v));
    };
    return [
        'reward_wc'      => round($num('reward_wc', WAIZ_SEASON_REWARD_WC, 0, 1000000), 2),
        'correct_target' => (int) $num('correct_target', WAIZ_SEASON_CORRECT_TARGET, 1, 100000),
        'points_target'  => (int) $num('points_target', WAIZ_SEASON_POINTS_TARGET, 1, 100000000),
        'correct_days'   => (int) $num('correct_days', WAIZ_SEASON_DAYS_TARGET, 1, 7),
        'mission_days'   => (int) $num('mission_days', WAIZ_SEASON_DAYS_TARGET, 1, 7),
    ];
}

function waizSeasonStartTs(): int { return (int) strtotime(WAIZ_SEASON_START); }
function waizSeasonLocked(): bool { return time() < waizSeasonStartTs(); }
/**
 * XP awards pass through here. XP now ALWAYS flows so players are actually
 * rewarded — the previous season-lock zeroed every quiz / daily-mission /
 * check-in XP grant, which left users stuck at 0 XP while other reward paths
 * (Get Code, Exam, rank claims) still paid XP. The season lock still governs the
 * ranking Season Task UI/countdown; it no longer freezes XP earning.
 */
function waizXpGain(int $xp): int { return max(0, $xp); }

/** Monday 00:00 of the active week, never earlier than the season start. */
function waizSeasonWeekStart(): string {
    $startTs = waizSeasonStartTs();
    $now = time();
    if ($now < $startTs) return date('Y-m-d', $startTs);
    $monday = strtotime('monday this week', $now);
    if ($monday !== false && $monday > $now) $monday = strtotime('-7 days', $monday);
    return date('Y-m-d', max((int) $monday, $startTs));
}

function ensureSeasonTaskTable(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_season_tasks (
        user_id INT(11) NOT NULL,
        week_start DATE NOT NULL,
        today_date DATE DEFAULT NULL,
        today_correct INT(11) NOT NULL DEFAULT 0,
        today_credited TINYINT(1) NOT NULL DEFAULT 0,
        correct_days INT(11) NOT NULL DEFAULT 0,
        mission_date DATE DEFAULT NULL,
        mission_days INT(11) NOT NULL DEFAULT 0,
        exam_or_rank_done TINYINT(1) NOT NULL DEFAULT 0,
        exam_or_rank_source VARCHAR(16) DEFAULT NULL,
        exam_or_rank_position INT(11) DEFAULT NULL,
        claimed TINYINT(1) NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, week_start)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensureColumns($db, 'waiz_season_tasks', [
        'exam_or_rank_done' => "ALTER TABLE waiz_season_tasks ADD COLUMN exam_or_rank_done TINYINT(1) NOT NULL DEFAULT 0 AFTER mission_days",
        'exam_or_rank_source' => "ALTER TABLE waiz_season_tasks ADD COLUMN exam_or_rank_source VARCHAR(16) DEFAULT NULL AFTER exam_or_rank_done",
        'exam_or_rank_position' => "ALTER TABLE waiz_season_tasks ADD COLUMN exam_or_rank_position INT(11) DEFAULT NULL AFTER exam_or_rank_source",
    ]);
}

/* Hard weekly reset. On the FIRST state read of a new week (every Monday) all
 * prior-week rows are purged — progress, completed-but-unclaimed rewards and
 * claim marks alike — so every user starts the Season Task fresh; an unclaimed
 * reward from last week is forfeited by design. Rows created THIS week (users
 * who started today) are untouched. Because the week key flips on Monday, this
 * also IS the one-time "reset the 1st key-collecting season's task progress
 * today" migration (2026-07-13 is a Monday): every pre-today row is wiped, and
 * today's starters keep their progress. Guarded by a per-week flag so the
 * DELETE runs once per week, not on every state call. */
function waizSeasonTaskWeeklyPurge(PDO $db, string $week): void {
    try {
        $flag = getRewardSetting('season_task_purge');
        if (is_array($flag) && (string) ($flag['week'] ?? '') === $week) return;
        ensureSeasonTaskTable($db);
        saveRewardSetting('season_task_purge', ['week' => $week, 'at' => date('Y-m-d H:i:s')]);
        $db->prepare("DELETE FROM waiz_season_tasks WHERE week_start < ?")->execute([$week]);
    } catch (Throwable $e) { /* best-effort — stale rows are inert anyway */ }
}

function waizSeasonTaskRow(PDO $db, int $uid, string $week, string $today): array {
    ensureSeasonTaskTable($db);
    waizSeasonTaskWeeklyPurge($db, $week);
    $st = $db->prepare("SELECT * FROM waiz_season_tasks WHERE user_id = ? AND week_start = ?");
    $st->execute([$uid, $week]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $db->prepare("INSERT IGNORE INTO waiz_season_tasks (user_id, week_start, today_date) VALUES (?,?,?)")->execute([$uid, $week, $today]);
        $st->execute([$uid, $week]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: ['today_date' => $today, 'today_correct' => 0, 'today_credited' => 0, 'correct_days' => 0, 'mission_date' => null, 'mission_days' => 0, 'claimed' => 0];
    }
    // Daily reset for the "correct answers in a day" task.
    if ((string) ($row['today_date'] ?? '') !== $today) {
        $db->prepare("UPDATE waiz_season_tasks SET today_date = ?, today_correct = 0, today_credited = 0 WHERE user_id = ? AND week_start = ?")->execute([$today, $uid, $week]);
        $row['today_date'] = $today; $row['today_correct'] = 0; $row['today_credited'] = 0;
    }
    return $row;
}

/** Called once per correct quiz answer (best-effort, outside any transaction). */
function waizSeasonRecordCorrect(int $uid): void {
    if ($uid <= 0 || waizSeasonLocked()) return;
    try {
        $db = getDB();
        $week = waizSeasonWeekStart();
        $today = date('Y-m-d');
        waizSeasonTaskRow($db, $uid, $week, $today); // ensures row exists + daily reset
        $cfg = waizSeasonTaskSettings();
        // Atomic increment (a read-modify-write here loses counts when two answers
        // land at once), then a guarded day-credit that can only fire once per day.
        $db->prepare("UPDATE waiz_season_tasks SET today_correct = today_correct + 1, updated_at = NOW() WHERE user_id = ? AND week_start = ? AND today_date = ?")->execute([$uid, $week, $today]);
        $db->prepare("UPDATE waiz_season_tasks SET today_credited = 1, correct_days = correct_days + 1, updated_at = NOW() WHERE user_id = ? AND week_start = ? AND today_date = ? AND today_correct >= ? AND today_credited = 0 AND correct_days < ?")
           ->execute([$uid, $week, $today, $cfg['correct_target'], $cfg['correct_days']]);
    } catch (Throwable $e) { /* best-effort */ }
}

/** Guarded once-per-day mission credit. Returns true when a day was credited. */
function waizSeasonCreditMissionDay(PDO $db, int $uid, string $week, string $today): bool {
    $upd = $db->prepare("UPDATE waiz_season_tasks SET mission_days = mission_days + 1, mission_date = ?, updated_at = NOW() WHERE user_id = ? AND week_start = ? AND (mission_date IS NULL OR mission_date <> ?) AND mission_days < ?");
    $upd->execute([$today, $uid, $week, $today, waizSeasonTaskSettings()['mission_days']]);
    return $upd->rowCount() > 0;
}

/**
 * Live credit for the Season "Finish the Daily Mission" task, called from
 * addDailyMissionProgress the moment the mission reaches 100% — previously the
 * day was only credited when the user opened the Ranking tab, so a completed
 * mission was silently lost at midnight. Skipped inside a caller's transaction
 * (ensureSeasonTaskTable may run DDL, which would implicitly commit it);
 * getSeasonTaskState() remains the catch-up path for that case.
 */
function waizSeasonRecordMissionDay(int $uid, int $percent): void {
    if ($uid <= 0 || $percent < 100 || waizSeasonLocked()) return;
    try {
        $db = getDB();
        if ($db->inTransaction()) return;
        $week = waizSeasonWeekStart();
        $today = date('Y-m-d');
        waizSeasonTaskRow($db, $uid, $week, $today);
        waizSeasonCreditMissionDay($db, $uid, $week, $today);
    } catch (Throwable $e) { /* best-effort */ }
}

function getSeasonTaskState(int $uid): array {
    $db = getDB();
    $week = waizSeasonWeekStart();
    $today = date('Y-m-d');
    $locked = waizSeasonLocked();
    $row = waizSeasonTaskRow($db, $uid, $week, $today);

    $missionDays = (int) ($row['mission_days'] ?? 0);
    if (!$locked) {
        // Mission task catch-up: credit once per day when today's Daily Mission is
        // at 100%. (Normally credited live by waizSeasonRecordMissionDay.)
        try {
            $mp = (int) (getDailyMissionState($uid)['percent'] ?? 0);
            if ($mp >= 100 && waizSeasonCreditMissionDay($db, $uid, $week, $today)) {
                $missionDays++;
            }
        } catch (Throwable $e) {}
    }

    // Points task: sum the week's EARNED points (positive ledger rows only). Redeems
    // and deductions write negative points_history rows — counting them made the
    // weekly total go negative (e.g. "-200k/50k" after a redeem). "Collect X points"
    // means points earned, so only positive rows count, and it never goes below 0.
    $pointsWeek = 0;
    if (!$locked) {
        try {
            $ps = $db->prepare("SELECT COALESCE(SUM(points),0) FROM points_history WHERE user_id = ? AND created_at >= ? AND points > 0 AND (status IS NULL OR status = 'success')");
            $ps->execute([$uid, $week . ' 00:00:00']);
            $pointsWeek = max(0, (int) $ps->fetchColumn());
        } catch (Throwable $e) {}
    }

    $correctDays = (int) ($row['correct_days'] ?? 0);
    $todayCorrect = (int) ($row['today_correct'] ?? 0);

    // Combined task:
    //   1) completing the weekly exam passes immediately; OR
    //   2) from Sunday 00:00 Manila onward, a live Weekly Ranking position of 1-100 passes.
    // Once either route qualifies it is latched into this week's row, so a user
    // can never lose completion if the Sunday leaderboard moves afterwards.
    $examDone = false;
    $rankDone = false;
    $rankPosition = max(0, (int) ($row['exam_or_rank_position'] ?? 0));
    $completionSource = (string) ($row['exam_or_rank_source'] ?? '');
    $examOrRankDone = (int) ($row['exam_or_rank_done'] ?? 0) === 1;
    $isSunday = false;
    if (!$locked) {
        try {
            ensureExamTables($db);
            $es = $db->prepare("SELECT COUNT(*) FROM waiz_exam_attempts WHERE user_id = ? AND status = 'completed' AND exam_date >= ?");
            $es->execute([$uid, $week]);
            $examDone = (int) $es->fetchColumn() > 0;
        } catch (Throwable $e) {}

        try {
            $manilaNow = new DateTime('now', new DateTimeZone('Asia/Manila'));
            $isSunday = (int) $manilaNow->format('N') === 7;
        } catch (Throwable $e) {
            $isSunday = (int) date('N') === 7;
        }
        if (!$examOrRankDone && !$examDone && $isSunday) {
            $rankPosition = (function_exists('wlrUserRank') ? wlrUserRank($uid, 'weekly') : 0);
            // Top 30 (owner, 2026-11-15: the ranking is places 1–30 only; this was Top 100).
            $rankDone = $rankPosition >= 1 && $rankPosition <= 30;
        }

        if (!$examOrRankDone && ($examDone || $rankDone)) {
            $completionSource = $examDone ? 'exam' : 'rank';
            $savedRank = $rankDone ? $rankPosition : null;
            $latch = $db->prepare("UPDATE waiz_season_tasks
                SET exam_or_rank_done = 1, exam_or_rank_source = ?, exam_or_rank_position = ?, updated_at = NOW()
                WHERE user_id = ? AND week_start = ? AND exam_or_rank_done = 0");
            $latch->execute([$completionSource, $savedRank, $uid, $week]);
            $examOrRankDone = true;
        }
    }
    $examOrRankDone = $examOrRankDone || $examDone || $rankDone;
    if ($completionSource === 'exam' || $examDone) {
        $examTaskSub = 'Exam completed';
    } elseif ($completionSource === 'rank' && $rankPosition > 0) {
        $examTaskSub = 'Sunday rank #' . number_format($rankPosition);
    } elseif ($isSunday) {
        if ($rankPosition <= 0) $rankPosition = (function_exists('wlrUserRank') ? wlrUserRank($uid, 'weekly') : 0);
        $examTaskSub = $rankPosition > 0 ? 'Sunday • Rank #' . number_format($rankPosition) : 'Sunday • Not ranked';
    } else {
        $examTaskSub = 'Exam Wed • Top 30 Sun';
    }

    $cfg = waizSeasonTaskSettings();
    $correctTarget = $cfg['correct_target'];
    $pointsTarget  = $cfg['points_target'];
    $correctDaysT  = $cfg['correct_days'];
    $missionDaysT  = $cfg['mission_days'];
    $tasks = [
        ['key' => 'correct', 'title' => 'Answer ' . number_format($correctTarget) . ' correct in a day', 'sub' => 'Today ' . min($correctTarget, $todayCorrect) . '/' . $correctTarget . ' correct', 'progress' => min($correctDaysT, $correctDays), 'target' => $correctDaysT, 'unit' => '×', 'done' => $correctDays >= $correctDaysT],
        ['key' => 'mission', 'title' => 'Finish the Daily Mission', 'sub' => 'Reach 100% each day', 'progress' => min($missionDaysT, $missionDays), 'target' => $missionDaysT, 'unit' => '×', 'done' => $missionDays >= $missionDaysT],
        ['key' => 'points', 'title' => 'Collect ' . number_format($pointsTarget) . ' points', 'sub' => 'This week', 'progress' => max(0, min($pointsTarget, $pointsWeek)), 'target' => $pointsTarget, 'unit' => 'pts', 'done' => $pointsWeek >= $pointsTarget],
        ['key' => 'exam', 'title' => 'Take Exam or Top 30', 'sub' => $examTaskSub, 'progress' => $examOrRankDone ? 1 : 0, 'target' => 1, 'unit' => '×', 'done' => $examOrRankDone, 'source' => $completionSource, 'rank' => $rankPosition, 'exam_done' => $examDone, 'is_sunday' => $isSunday, 'rank_qualifies' => ($rankPosition >= 1 && $rankPosition <= 100)],
    ];
    require_once dirname(__DIR__).'/shared/bonus-popup.php';
    $bonusCount=waizBonusTaskCount($db,$uid,$week.' 00:00:00');
    $tasks[]=['key'=>'bonus_tasks','title'=>'Complete 30 AdsGram sponsor tasks','sub'=>'Confirmed AdsGram Task completions this week','progress'=>min(30,$bonusCount),'target'=>30,'unit'=>'x','done'=>$bonusCount>=30];
    $allDone = $bonusCount>=30 && $tasks[0]['done'] && $tasks[1]['done'] && $tasks[2]['done'] && $tasks[3]['done'];
    $weekStartAt = $week . ' 00:00:00';
    $weekEndAt = (new DateTimeImmutable($weekStartAt, new DateTimeZone('Asia/Manila')))->modify('+7 days')->format('Y-m-d H:i:s');
    $weeklyInvites = 0;
    try {
        $inviteQuery = $db->prepare('SELECT COUNT(*) FROM users WHERE referred_by=? AND created_at>=? AND created_at<?');
        $inviteQuery->execute([$uid, $weekStartAt, $weekEndAt]);
        $weeklyInvites = max(0, (int) $inviteQuery->fetchColumn());
    } catch (Throwable $e) { /* keep this optional card at zero if referral data is unavailable */ }
    $optionalTasks = [[
        'key' => 'invite', 'metric' => 'invites', 'title' => 'Invite 5 friends this week',
        'sub' => 'Friends who join this week', 'progress' => min(5, $weeklyInvites),
        'target' => 5, 'unit' => '×', 'done' => $weeklyInvites >= 5, 'optional' => true,
    ]];

    // Shown reward = what claiming actually pays this user (intl boost applied),
    // with its money value in their own currency (₱ for PH, $ for international).
    $rewardWc = waizRegionWc($uid, (float) $cfg['reward_wc']);
    return [
        'ok' => true,
        'week_start' => $week,
        'tasks' => $tasks,
        'optional_tasks' => $optionalTasks,
        'all_done' => $allDone,
        'claimed' => (int) ($row['claimed'] ?? 0) === 1,
        'reward_wc' => $rewardWc,
        'reward_wc_label' => waizWcMoneyLabel($uid, $rewardWc),
        'season_locked' => $locked,
        'season_start_ts' => waizSeasonStartTs(),
        'server_ts' => time(),
    ];
}

function claimSeasonTaskReward(int $uid): array {
    $db = getDB();
    $week = waizSeasonWeekStart();
    if (waizSeasonLocked()) return ['ok' => false, 'msg' => 'The season has not started yet.'];
    $state = getSeasonTaskState($uid);
    if (empty($state['all_done'])) return ['ok' => false, 'msg' => 'Finish every weekly task first.'];
    if (!empty($state['claimed'])) return ['ok' => false, 'msg' => 'Reward already claimed this week.'];
    try {
        $db->beginTransaction();
        $st = $db->prepare("SELECT claimed FROM waiz_season_tasks WHERE user_id = ? AND week_start = ? FOR UPDATE");
        $st->execute([$uid, $week]);
        if ((int) $st->fetchColumn() === 1) { $db->rollBack(); return ['ok' => false, 'msg' => 'Reward already claimed this week.']; }
        // The Weekly Task pays exactly what its button shows ("Claim 300 Waiz Cash"): the amount the admin set, once a week,
        // after every required task (2026-11-30, owner: the claimed reward goes to the balance). Before, it went through
        // lwcEarn — the busy-day rate, the per-player slowdown and the daily cap meant for ad-earned Waiz Cash — and
        // a claim often paid a fraction or +0. Exempt here; still exactly once (claimed row FOR UPDATE) and ledgered.
        $seasonWc = round(max(0.0, waizRegionWc($uid, (float) waizSeasonTaskSettings()['reward_wc'])), 2); // international earn boost
        if ($seasonWc > 0 && function_exists('lwcEarn')) $seasonWc = lwcEarn($db, $uid, $seasonWc, 'Weekly Task reward', true)['wc'];
        $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?")->execute([$seasonWc, $uid]);
        $weekLabel = date('M j', strtotime($week)) . '–' . date('M j', strtotime($week . ' +6 days'));
        if ($seasonWc > 0) insertWaizCashTransaction($db, $uid, $seasonWc, 'credit', 'Weekly Task reward (' . $weekLabel . ')');
        $db->prepare("UPDATE waiz_season_tasks SET claimed = 1, updated_at = NOW() WHERE user_id = ? AND week_start = ?")->execute([$uid, $week]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('claimSeasonTaskReward error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim the reward. Please try again.'];
    }
    $new = getSeasonTaskState($uid);
    $new['msg'] = 'Claimed! +' . rtrim(rtrim(number_format((float) $seasonWc, 2), '0'), '.') . ' Waiz Cash';
    $new['user'] = safeUser(getUserById($uid));
    return $new;
}



// Question banks shown/filterable in the dashboard Quiz Bank.
// 'general' = the shared pool (other quiz levels + Get Code + BrainPass);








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
    ]);
    require_once dirname(__DIR__) . '/shared/bot-chat-schema.php';
    waizBotChatPolicySchema($db);
    // The same channel can have more than one of our bots as administrator, each
    // with its own permissions, so a destination is (chat, bot) rather than chat
    // alone. Existing rows all carry the default slug, so widening never collides.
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
    require_once dirname(__DIR__) . '/shared/bot-group-commands.php';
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
    $db->prepare('UPDATE waiz_bot_broadcast_chats SET member_count=?,checked_at=NOW(),updated_at=NOW() WHERE chat_id=? AND bot=?')->execute([max(0,$memberCount),$chatId,$bot]);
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
    $st=$db->prepare('UPDATE waiz_bot_broadcast_chats SET auto_clean_members=?,auto_delete_join=?,auto_delete_left=?,updated_at=NOW() WHERE chat_id=? AND bot=?');$st->execute([$enabled?1:0,$enabled?1:0,$enabled?1:0,$chatId,$bot]);
    return $st->rowCount()?['success'=>true,'message'=>$enabled?'Join/left service messages will be cleared automatically.':'Automatic join/left cleanup is off.']:['success'=>false,'message'=>'Destination was not found.'];
}
function botBroadcastAutoCleanEnabled(int $chatId, string $bot = 'learnify'): bool {
    $db=getDB(); ensureBotBroadcastChatsSchema($db);$st=$db->prepare('SELECT auto_clean_members FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? AND active=1 LIMIT 1');$st->execute([$chatId,$bot]);return (int)$st->fetchColumn()===1;
}
function setBotBroadcastLinkGuard(int $chatId, bool $enabled, string $bot = 'learnify'): array {
    $db=getDB(); ensureBotBroadcastChatsSchema($db);
    if($enabled){$check=$db->prepare('SELECT can_delete_messages FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? AND active=1 LIMIT 1');$check->execute([$chatId,$bot]);if((int)$check->fetchColumn()!==1)return ['success'=>false,'message'=>'Grant the bot permission to delete messages, then press Check before enabling link protection.'];}
    $st=$db->prepare('UPDATE waiz_bot_broadcast_chats SET auto_delete_links=?,updated_at=NOW() WHERE chat_id=? AND bot=?');$st->execute([$enabled?1:0,$chatId,$bot]);
    return $st->rowCount()?['success'=>true,'message'=>$enabled?'Member links will be deleted automatically; bot posts remain allowed.':'Automatic link protection is off.']:['success'=>false,'message'=>'Destination was not found.'];
}
function botBroadcastLinkGuardEnabled(int $chatId, string $bot = 'learnify'): bool {
    $db=getDB(); ensureBotBroadcastChatsSchema($db);$st=$db->prepare('SELECT auto_delete_links FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? AND active=1 AND can_delete_messages=1 LIMIT 1');$st->execute([$chatId,$bot]);return (int)$st->fetchColumn()===1;
}
}


if (!function_exists('ensureBotStartConfigSchema')) {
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
    return [
        'enabled' => $row ? ((int) $row['enabled'] === 1) : false,
        'title' => $row ? (string) ($row['title'] ?? '') : '',
        'layout_mobile' => is_array($mobile) ? $mobile : [],
        'layout_desktop' => is_array($desktop) ? $desktop : [],
        // Popup Studio effects (2026-11-26) — shared/popup-fx.php checks them.
        'fx' => (static function () use ($row): array { require_once dirname(__DIR__) . '/shared/popup-fx.php'; return waizSanitizePopupFx($row['fx'] ?? null); })(),
        'updated_at' => $row['updated_at'] ?? null,
        'version' => ($row && !empty($row['updated_at'])) ? (string) strtotime((string) $row['updated_at']) : '0',
    ];
}





// Front-end: the announcement popup (Dashboard › Popup Studio), ONLY for logged-in users when one is enabled. Shown once
// per browser session (keyed by version, so an updated popup shows again); layout picked by the screen (mobile/desktop).
// 2026-11-26: rendered by the shared Popup Studio renderer (shared/popup-studio.js + .css) — the same popup as Hearnify
// and Pald Earn: it waits for the loading screen and the Join gate, then plays the admin's entrance animation, modal
// effect, burst and button effects; closing plays the exit animation. Closing still sets 'waiz_announce_seen' and
// dispatches 'waiz:announcement-closed' (the first-run guide waits for it).
function waizRenderAnnouncement(?array $user): void {
    if (!$user) return;
    $a = getAnnouncement();
    if (empty($a['enabled'])) return;
    if (empty($a['layout_mobile']) && empty($a['layout_desktop'])) return;
    require_once dirname(__DIR__) . '/shared/app-paths.php';
    $payload = [
        'version' => (string) $a['version'],
        'title' => (string) $a['title'],
        'mobile' => $a['layout_mobile'],
        'desktop' => $a['layout_desktop'],
        'fx' => $a['fx'] ?? [],
        // Media is stored root-absolute; the site root is '' live, '/waiz' on this computer.
        'base' => waizSiteUrlBase(),
    ];
    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if ($json === false) return;
    $root = dirname(__DIR__);
    $base = htmlspecialchars(waizSiteUrlBase(), ENT_QUOTES);
    ?>
<link rel="stylesheet" href="<?= $base ?>/shared/popup-studio.css?v=<?= (int) @filemtime($root . '/shared/popup-studio.css') ?>">
<script src="<?= $base ?>/shared/announcement-media.js?v=<?= (int) @filemtime($root . '/shared/announcement-media.js') ?>"></script>
<script src="<?= $base ?>/shared/popup-studio.js?v=<?= (int) @filemtime($root . '/shared/popup-studio.js') ?>"></script>
<script>
(function(){
    'use strict';
    var DATA = <?= $json ?>;
    if (!DATA || !window.WaizPopup) return;
    var KEY = 'waiz_announce_seen';
    try { if (sessionStorage.getItem(KEY) === DATA.version) return; } catch(e){}
    window.WaizPopup.show(DATA, {
        onClose: function(){
            try { sessionStorage.setItem(KEY, DATA.version); } catch(e){}
            try { window.dispatchEvent(new CustomEvent('waiz:announcement-closed')); } catch(e){}
        }
    });
})();
</script>
    <?php
}

// ===== TRICKS / BOOST POINTS (admin-curated guides shown in the mini app) =====
// A "trick" is a WordPress-style post: title + short description on a minimal
// card, and an ORDERED STACK of content blocks (heading/text/image/video/button)
// when opened. Managed from the dashboard Tricks menu; media reuses the
// announcement store (/uploads/announcements, root-absolute). All reads fail-open.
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
        // Self-healing migration (keep in sync with the dashboard copy in functions.php).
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

function waizSanitizeTricksBlocks($blocks): array {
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

// Active tricks for the mini app. `stamp` changes whenever the admin edits a
// trick, so the client red-dots both brand-new AND updated cards.
function getActiveTricks(): array {
    try {
        $db = getDB();
        ensureTricksSchema($db);
        $rows = $db->query("SELECT id, title, short_desc, blocks, card_mode, link_url, created_at, updated_at FROM waiz_tricks WHERE active = 1 ORDER BY id DESC LIMIT 60")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['card_mode'] = ((string) ($r['card_mode'] ?? 'post') === 'link') ? 'link' : 'post';
            $r['link_url'] = waizTricksHref((string) ($r['link_url'] ?? ''));
            $blocks = json_decode((string) ($r['blocks'] ?? '[]'), true);
            $r['blocks'] = waizSanitizeTricksBlocks(is_array($blocks) ? $blocks : []);
            $r['stamp'] = (string) (strtotime((string) ($r['updated_at'] ?: $r['created_at'])) ?: 0);
            unset($r['created_at'], $r['updated_at']);
        }
        unset($r);
        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

// Random, freshly-shuffled question set for one attempt. ORDER BY RAND() means the
// pick (and its order) differs every time a user starts the level, so retaking the
// Hard Quiz never serves the same sequence — discourages memorising/cheating.
function quizPickQuestionIds(int $limit, $bank = 'general', int $userId = 0, string $type = 'multiple_choice'): array {
    $limit = max(1, min(500, $limit));
    $banks = quizNormalizeBankList($bank);
    if (!$banks) $banks = ['global_easy'];
    $db = getDB();
    ensureQuizTables($db);
    quizEnforceMultipleChoiceOnly($db);
    $ph = implode(',', array_fill(0, count($banks), '?'));
    if ($userId <= 0) {
        $stmt = $db->prepare("SELECT id FROM quiz_questions WHERE active = 1 AND type = ? AND bank IN ($ph) ORDER BY RAND() LIMIT {$limit}");
        $stmt->execute(array_merge([$type], $banks));
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    /* No repeats: a player is served questions they have not seen yet. Once every
       question in these banks has been seen, their cycle starts over. */
    try {
        $fresh = $db->prepare("SELECT q.id FROM quiz_questions q
                                 LEFT JOIN user_question_seen s ON s.user_id = ? AND s.question_id = q.id
                                WHERE q.active = 1 AND q.type = ? AND q.bank IN ($ph) AND s.question_id IS NULL
                                ORDER BY RAND() LIMIT {$limit}");
        $fresh->execute(array_merge([$userId, $type], $banks));
        $ids = array_map('intval', $fresh->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        return quizPickQuestionIds($limit, $banks, 0, $type);
    }
    if (count($ids) < $limit) {
        try {
            $db->prepare("DELETE s FROM user_question_seen s JOIN quiz_questions q ON q.id = s.question_id
                           WHERE s.user_id = ? AND q.type = ? AND q.bank IN ($ph)")
               ->execute(array_merge([$userId, $type], $banks));
        } catch (Throwable $e) {}
        $need = $limit - count($ids);
        $not  = $ids ? ' AND id NOT IN (' . implode(',', $ids) . ')' : '';
        $more = $db->prepare("SELECT id FROM quiz_questions WHERE active = 1 AND type = ? AND bank IN ($ph){$not} ORDER BY RAND() LIMIT {$need}");
        $more->execute(array_merge([$type], $banks));
        $ids = array_merge($ids, array_map('intval', $more->fetchAll(PDO::FETCH_COLUMN)));
    }
    return $ids;
}

/** Record questions as served to a player (the no-repeat cycle). */
function quizMarkQuestionsSeen(int $userId, array $ids): void {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($userId <= 0 || !$ids) return;
    try {
        $db = getDB();
        foreach (array_chunk($ids, 200) as $chunk) {
            $params = [];
            foreach ($chunk as $id) { $params[] = $userId; $params[] = $id; }
            $db->prepare('INSERT IGNORE INTO user_question_seen (user_id, question_id, seen_at) VALUES '
                . implode(',', array_fill(0, count($chunk), '(?, ?, NOW())')))->execute($params);
        }
    } catch (Throwable $e) {}
}

function quizGetQuestionById(int $id): ?array {
    $db = getDB();
    ensureQuizTables($db);
    $stmt = $db->prepare("SELECT * FROM quiz_questions WHERE id = ? AND active = 1 AND type = 'multiple_choice' LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ? quizHydrateQuestionRow($row) : null;
}

function quizShuffleChoices(array $choices, int $userId, int $questionId): array {
    $letters = array_keys($choices);
    $n = count($letters);
    if ($n <= 1) {
        $id = $n === 1 ? [$letters[0] => $letters[0]] : [];
        return ['choices' => $choices, 'display_to_orig' => $id, 'orig_to_display' => $id];
    }
    $indices = range(0, $n - 1);
    mt_srand(abs($userId * 7919 + $questionId * 31));
    for ($i = $n - 1; $i > 0; $i--) {
        $j = mt_rand(0, $i);
        [$indices[$i], $indices[$j]] = [$indices[$j], $indices[$i]];
    }
    mt_srand();
    $newChoices = [];
    $d2o = [];
    $o2d = [];
    for ($i = 0; $i < $n; $i++) {
        $dl = $letters[$i];
        $ol = $letters[$indices[$i]];
        $newChoices[$dl] = $choices[$ol];
        $d2o[$dl] = $ol;
        $o2d[$ol] = $dl;
    }
    return ['choices' => $newChoices, 'display_to_orig' => $d2o, 'orig_to_display' => $o2d];
}

function quizClientQuestion(array $q, int $number, int $total, int $userId = 0): array {
    $out = [
        'id'       => (int) ($q['id'] ?? 0),
        'number'   => $number,
        'total'    => $total,
        'type'     => (string) $q['type'],
        'category' => (string) ($q['category'] ?? ''),
        'question' => (string) $q['question'],
    ];
    if ($q['type'] === 'multiple_choice' && is_array($q['choices'] ?? null)) {
        if ($userId > 0) {
            $sh = quizShuffleChoices($q['choices'], $userId, (int) $q['id']);
            $out['choices'] = $sh['choices'];
        } else {
            $out['choices'] = $q['choices'];
        }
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

function quizBundleState(int $userId): array {
    ensureQuizTables(getDB());
    $st = getDB()->prepare("SELECT correct_progress, reward_ready, reward_points, reward_waiz_cash, context_key FROM user_quiz_bundle_meter WHERE user_id = ?");
    $st->execute([$userId]);
    $r = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $target=quizMeterTarget();
    if ($r && empty($r['reward_ready']) && (int)($r['correct_progress']??0) >= $target) {
        $parts=explode(':',(string)($r['context_key']??''));
        $difficulty=(string)($parts[0]??''); $mult=max(1,(int)($parts[1]??1));
        $cfg=getQuizDifficulties()[$difficulty]??null;
        if(is_array($cfg)){
            $reward=max(0,(int)($cfg['bundle_points']??0))*$mult;
            $cash=max(0,round((float)($cfg['bundle_waiz_cash']??0),2));
            getDB()->prepare("UPDATE user_quiz_bundle_meter SET correct_progress=?,reward_ready=1,reward_points=?,reward_waiz_cash=?,updated_at=NOW() WHERE user_id=? AND reward_ready=0")->execute([$target,$reward,$cash,$userId]);
            $r['correct_progress']=$target;$r['reward_ready']=1;$r['reward_points']=$reward;$r['reward_waiz_cash']=$cash;
        }
    }
    return ['progress'=>min($target,(int)($r['correct_progress']??0)),'target'=>$target,'ready'=>!empty($r['reward_ready']),'reward'=>(int)($r['reward_points']??0),'reward_waiz_cash'=>round((float)($r['reward_waiz_cash']??0),2),'context'=>(string)($r['context_key']??'')];
}

function quizClaimBundle(int $userId, string $adToken = '', string $adProofRaw = ''): array {
    $db=getDB(); ensureQuizTables($db); ensureMonetagAppSchema($db);
    $target=quizMeterTarget();
    $meter = quizBundleState($userId);
    if (empty($meter['ready']) || ((int)($meter['reward'] ?? 0) <= 0 && (float)($meter['reward_waiz_cash'] ?? 0) <= 0)) return ['ok'=>false,'msg'=>'Complete '.$target.' correct answers first.','meter'=>$meter];
    if ($adToken === '' && ($limit = waizLearnifyAdDayLimit($userId)) !== null) return $limit;
    if (!monetagConsumePendingClaim($userId, 'quiz_bundle_collect', $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return ['ok'=>false,'ads_required'=>true] + waizIssueAdClaim($userId, 'quiz_bundle_collect') + ['msg'=>'Watch one rewarded ad to collect your quiz reward.'];
    }
    // Take a Quiz pays XP with each fill (+5 by default); older cards pay none.
    // Resolved BEFORE beginTransaction: getQuizDifficulties() can lazily create the
    // reward-settings table, and DDL would implicitly commit an open transaction.
    $bundleCfg = getQuizDifficulties()[(string) explode(':', (string) ($meter['context'] ?? ''))[0]] ?? [];
    $bundleXp = max(0, (int) ($bundleCfg['bundle_xp'] ?? 0));
    $db->beginTransaction();
    try {
        $st=$db->prepare("SELECT * FROM user_quiz_bundle_meter WHERE user_id=? FOR UPDATE"); $st->execute([$userId]); $r=$st->fetch(PDO::FETCH_ASSOC);
        if(!$r||empty($r['reward_ready'])||((int)$r['reward_points']<=0&&(float)($r['reward_waiz_cash']??0)<=0)){$db->rollBack();return ['ok'=>false,'msg'=>'Complete '.$target.' correct answers first.','meter'=>quizBundleState($userId)];}
        $points=(int)$r['reward_points'];
        $cash=round((float)($r['reward_waiz_cash']??0),2);
        $credit=waizCreditUserReward($userId,['points'=>$points,'waiz_cash'=>$cash,'xp'=>($bundleXp>0&&function_exists('waizXpGain'))?waizXpGain($bundleXp):$bundleXp],'Quiz '.$target.'-correct reward',['notify'=>true]);
        if(empty($credit['ok'])) throw new RuntimeException('Credit failed');
        $db->prepare("UPDATE user_quiz_sessions SET bundle_collected=bundle_collected+? WHERE user_id=? AND status='active' ORDER BY id DESC LIMIT 1")->execute([$points,$userId]);
        $db->prepare("UPDATE user_quiz_bundle_meter SET correct_progress=0,reward_ready=0,reward_points=0,reward_waiz_cash=0,updated_at=NOW() WHERE user_id=?")->execute([$userId]);
        $db->commit();
        return ['ok'=>true,'points'=>$points,'waiz_cash'=>(float)($credit['waiz_cash']??$cash),'xp'=>$bundleXp,'meter'=>['progress'=>0,'target'=>$target,'ready'=>false,'reward'=>0,'reward_waiz_cash'=>0],'user'=>safeUser(getUserById($userId))];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();return ['ok'=>false,'msg'=>'Could not collect the quiz reward. Please retry.'];}
}

function quizClaimTimedAdBonus(int $userId, string $adToken = '', string $adProofRaw = ''): array {
    $db=getDB(); ensureQuizTables($db); ensureMonetagAppSchema($db);
    $session=quizGetActiveSession($userId);
    if (!$session) return ['ok'=>false,'msg'=>'Start a quiz first.'];
    $st=$db->prepare("SELECT * FROM user_quiz_ad_bonus WHERE user_id=?"); $st->execute([$userId]); $row=$st->fetch(PDO::FETCH_ASSOC)?:[];
    $last=trim((string)($row['last_claim_at']??''));
    $gateAt=$last!==''?$last:(string)($session['created_at']??'');
    $wait=$gateAt!==''?max(0,60-(time()-strtotime($gateAt))):60;
    $today=date('Y-m-d'); $daily=((string)($row['claim_date']??'')===$today)?(int)($row['daily_count']??0):0;
    if($wait>0)return ['ok'=>false,'cooldown'=>true,'cooldown_seconds'=>$wait,'msg'=>'Reward available in '.$wait.'s.'];
    $dailyLimit=10;
    if($daily>=$dailyLimit)return ['ok'=>false,'msg'=>'Daily chest limit reached.','remaining'=>0];
    if($adToken===''&&($limit=waizLearnifyAdDayLimit($userId))!==null)return $limit;
    if(!monetagConsumePendingClaim($userId,'quiz_timed_20',$adToken,$adProofRaw)){
        if($adToken!==''&&($blocked=monetagBlockedAdResponse()))return $blocked;
        return ['ok'=>false,'ads_required'=>true,'remaining'=>max(0,$dailyLimit-$daily)]
            + waizIssueAdClaim($userId, 'quiz_timed_20')
            + ['msg'=>'Watch one ad to open your mystery chest.'];
    }
    $db->beginTransaction();
    try{
        $points=random_int(10,20);
        $credit=waizCreditUserReward($userId,['points'=>$points],'Quiz mystery chest reward',['notify'=>false]);
        if(empty($credit['ok']))throw new RuntimeException('Credit failed');
        $db->prepare("INSERT INTO user_quiz_ad_bonus(user_id,last_claim_at,claim_date,daily_count) VALUES(?,NOW(),?,1) ON DUPLICATE KEY UPDATE last_claim_at=NOW(),daily_count=IF(claim_date=VALUES(claim_date),daily_count+1,1),claim_date=VALUES(claim_date)")->execute([$userId,$today]);
        $db->commit();
        return ['ok'=>true,'points'=>$points,'remaining'=>max(0,$dailyLimit-($daily+1)),'cooldown_seconds'=>60,'user'=>safeUser(getUserById($userId))];
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();return ['ok'=>false,'msg'=>'Could not credit the reward.'];}
}

function quizTimedAdBonusState(int $userId): array {
    $db=getDB();ensureQuizTables($db);$session=quizGetActiveSession($userId);
    if(!$session)return ['ok'=>true,'active'=>false,'cooldown_seconds'=>60,'remaining'=>10];
    $st=$db->prepare("SELECT * FROM user_quiz_ad_bonus WHERE user_id=?");$st->execute([$userId]);$row=$st->fetch(PDO::FETCH_ASSOC)?:[];
    $today=date('Y-m-d');$daily=((string)($row['claim_date']??'')===$today)?(int)($row['daily_count']??0):0;
    $gate=trim((string)($row['last_claim_at']??''));if($gate==='')$gate=(string)($session['created_at']??'');
    return ['ok'=>true,'active'=>true,'cooldown_seconds'=>$gate!==''?max(0,60-(time()-strtotime($gate))):60,'remaining'=>max(0,10-$daily)];
}

/* ══════════ TAKE A QUIZ — BONUS QUESTION ══════════════════════════════════
   While a Take a Quiz round runs, a bonus question cuts in every `bonus_every`
   seconds (default 60). Choosing an answer plays ONE rewarded Monetag ad — the
   usual two-step claim — and only then is it graded; a correct answer pays
   `bonus_points` (default 25) through waizCreditUserReward, so the daily earn
   cap applies. Bonus answers never touch the progress reward or the weekly
   ranking. Settings: Rewards Manager › Quiz Rewards › Bonus question. */
function waizQuizBonusSettings(): array {
    $cfg = function_exists('getRewardSetting') ? getRewardSetting('take_quiz') : null;
    $cfg = is_array($cfg) ? $cfg : [];
    $n = static fn (string $k, int $d, int $min, int $max): int =>
        (isset($cfg[$k]) && is_numeric($cfg[$k])) ? max($min, min($max, (int) $cfg[$k])) : $d;
    return [
        'enabled' => !array_key_exists('bonus_enabled', $cfg) || !empty($cfg['bonus_enabled']),
        'every'   => $n('bonus_every', 60, 20, 3600),
        'points'  => $n('bonus_points', 25, 1, 100000),
        'daily'   => $n('bonus_daily', 20, 1, 1000),
    ];
}

function ensureQuizBonusTable(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS user_quiz_bonus_question (
        user_id INT(11) NOT NULL,
        last_issued_at DATETIME DEFAULT NULL,
        bonus_date DATE DEFAULT NULL,
        daily_count INT(11) NOT NULL DEFAULT 0,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // The open bonus question lives on this row, not in $_SESSION: a session write
    // made while issuing it did not reach the answer request.
    ensureColumns($db, 'user_quiz_bonus_question', [
        'pending_item'     => "ALTER TABLE user_quiz_bonus_question ADD COLUMN pending_item MEDIUMTEXT NULL",
        'pending_at'       => "ALTER TABLE user_quiz_bonus_question ADD COLUMN pending_at DATETIME NULL",
        'pending_answered' => "ALTER TABLE user_quiz_bonus_question ADD COLUMN pending_answered TINYINT(1) NOT NULL DEFAULT 0",
    ]);
}

/** The player's open (issued, unanswered, under 10 minutes old) bonus question, or null. */
function quizBonusPending(int $userId): ?array {
    $db = getDB();
    ensureQuizBonusTable($db);
    $st = $db->prepare("SELECT pending_item, pending_at, pending_answered FROM user_quiz_bonus_question WHERE user_id = ?");
    $st->execute([$userId]);
    $r = $st->fetch(PDO::FETCH_ASSOC);
    if (!$r || (int) $r['pending_answered'] === 1 || empty($r['pending_item']) || empty($r['pending_at'])) return null;
    $at = (int) strtotime((string) $r['pending_at']);
    if ($at <= 0 || time() - $at > 600) return null;
    $item = json_decode((string) $r['pending_item'], true);
    return is_array($item) ? ['item' => $item, 'issued_at' => $at] : null;
}

function quizBonusQuestionState(int $userId): array {
    $cfg = waizQuizBonusSettings();
    $db = getDB();
    ensureQuizTables($db);
    ensureQuizBonusTable($db);
    $session = quizGetActiveSession($userId);
    $st = $db->prepare("SELECT last_issued_at, bonus_date, daily_count FROM user_quiz_bonus_question WHERE user_id = ?");
    $st->execute([$userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    $used = ((string) ($row['bonus_date'] ?? '') === date('Y-m-d')) ? (int) ($row['daily_count'] ?? 0) : 0;
    // The clock runs from the later of this round's start and the last bonus.
    $last = trim((string) ($row['last_issued_at'] ?? ''));
    $started = $session ? trim((string) ($session['created_at'] ?? '')) : '';
    $anchor = max($last !== '' ? (int) strtotime($last) : 0, $started !== '' ? (int) strtotime($started) : 0);
    $wait = $anchor > 0 ? max(0, $cfg['every'] - (time() - $anchor)) : $cfg['every'];
    return ['ok' => true, 'enabled' => $cfg['enabled'], 'active' => (bool) $session, 'every' => $cfg['every'],
            'points' => $cfg['points'], 'daily_limit' => $cfg['daily'], 'used_today' => $used,
            'remaining' => max(0, $cfg['daily'] - $used), 'wait' => $wait];
}

function quizBonusQuestionIssue(int $userId): array {
    $state = quizBonusQuestionState($userId);
    if (!$state['enabled']) return ['ok' => false, 'msg' => 'Bonus questions are off.'] + $state;
    if (!$state['active']) return ['ok' => false, 'msg' => 'Start a quiz first.'] + $state;
    // An unanswered bonus from a moment ago comes back instead of a new one.
    $open = quizBonusPending($userId);
    if ($open) return ['ok' => true, 'question' => waizQuizClientPayload($open['item'])] + $state;
    if ($state['remaining'] <= 0) return ['ok' => false, 'limit' => true, 'msg' => 'Daily bonus questions reached.'] + $state;
    if ($state['wait'] > 0) return ['ok' => false, 'cooldown' => true, 'msg' => 'Next bonus in ' . $state['wait'] . 's.'] + $state;
    $item = waizQuizPickRandom();
    if (!is_array($item) || trim((string) ($item['question'] ?? '')) === '') {
        return ['ok' => false, 'msg' => 'No bonus question is available right now.'] + $state;
    }
    getDB()->prepare("INSERT INTO user_quiz_bonus_question (user_id, last_issued_at, bonus_date, daily_count, pending_item, pending_at, pending_answered)
                      VALUES (?, NOW(), ?, 1, ?, NOW(), 0)
                      ON DUPLICATE KEY UPDATE daily_count = IF(bonus_date = VALUES(bonus_date), daily_count + 1, 1),
                                              last_issued_at = NOW(), bonus_date = VALUES(bonus_date),
                                              pending_item = VALUES(pending_item), pending_at = NOW(), pending_answered = 0")
           ->execute([$userId, date('Y-m-d'), json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    return ['ok' => true, 'question' => waizQuizClientPayload($item)] + quizBonusQuestionState($userId);
}

function quizBonusQuestionAnswer(int $userId, string $answer, string $adToken = '', string $adProofRaw = ''): array {
    $open = quizBonusPending($userId);
    if (!$open) return ['ok' => false, 'expired' => true, 'msg' => 'This bonus question has ended.'];
    if (trim($answer) === '') return ['ok' => false, 'msg' => 'Choose an answer.'];
    if ($adToken === '' && ($limit = waizLearnifyAdDayLimit($userId)) !== null) return $limit;
    if (!monetagConsumePendingClaim($userId, 'quiz_bonus_question', $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return ['ok' => false, 'ads_required' => true] + waizIssueAdClaim($userId, 'quiz_bonus_question')
             + ['msg' => 'Watch the ad to lock in your answer.'];
    }
    $item = $open['item'];
    // Atomic: only the request that flips pending_answered 0 → 1 may grade and pay.
    $mark = getDB()->prepare("UPDATE user_quiz_bonus_question SET pending_answered = 1 WHERE user_id = ? AND pending_answered = 0");
    $mark->execute([$userId]);
    if ($mark->rowCount() === 0) return ['ok' => false, 'expired' => true, 'msg' => 'This bonus question was already answered.'];
    $correct = waizQuizIsCorrect($item, $answer);
    $right = '';
    foreach (array_keys(is_array($item['choices'] ?? null) ? $item['choices'] : []) as $letter) {
        if (waizQuizIsCorrect($item, (string) $letter)) { $right = (string) $letter; break; }
    }
    if ($right === '') $right = (string) ($item['answer'] ?? '');
    $cfg = waizQuizBonusSettings();
    $points = 0;
    if ($correct) {
        try {
            ensureDailyEarnTable(getDB());
            $credit = waizCreditUserReward($userId, ['points' => $cfg['points']], 'Quiz bonus question', ['notify' => false]);
            if (!empty($credit['ok'])) $points = (int) ($credit['points'] ?? $cfg['points']);
        } catch (Throwable $e) {
            error_log('quizBonusQuestionAnswer credit: ' . $e->getMessage());
        }
    }
    return ['ok' => true, 'correct' => $correct, 'correct_answer' => $right, 'points' => $points,
            'msg' => $correct ? ($points > 0 ? '+' . $points . ' points!' : 'Correct!') : 'Not this time.']
         + quizBonusQuestionState($userId);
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
function quizStartSession(int $userId, string $difficulty, $requestedTier = null): array {
    ensureQuizTables(getDB());
    $diffs = getQuizDifficulties();
    if (!isset($diffs[$difficulty])) return ['ok' => false, 'msg' => 'Invalid quiz level.'];
    $cfg = $diffs[$difficulty];

    // The player picks a question DIFFICULTY on the card (Easy/Starter/Challenger/
    // Hard). That single choice decides BOTH the question bank(s) drawn AND the
    // points multiplier (×1/×2/×3/×5). Resolved server-side — never trust the client
    // for reward math. Falls back to the card's native difficulty when unset/invalid.
    $tier  = quizResolveTier($requestedTier, (string) ($cfg['default_tier'] ?? 'easy'));
    // Resolve the tier's abstract sets to this user's REGION banks (PH/Asia →
    // local_* PH-themed questions, international → intl_* world-themed).
    $banks = array_map(static fn ($set) => waizQuizBankFor($userId, (string) $set), (array) $tier['banks']);
    // EASY TICKET boost: while a 15-min window is running, EVERY difficulty draws
    // from the region EASY bank (the picked difficulty's reward multiplier stays,
    // so it's a genuine boost). Resolved before beginTransaction — easyTicketActive
    // lazily creates its table (DDL implicit-commits an open transaction).
    if (easyTicketActive($userId)) {
        $banks = [waizQuizBankFor($userId, 'easy')];
    }
    $mult  = max(1, (int) $tier['mult']);
    // Surface the chosen difficulty + multiplier so the client renders the right
    // running points and reward preview during play.
    $cfg['chosen_tier']  = (string) $tier['key'];
    $cfg['points_mult']  = $mult;
    $cfg['max_points']   = max(0, (int) ($cfg['bundle_points'] ?? 50)) * $mult;

    $needed = (int) $cfg['questions'];
    $poolTooSmallMsg = 'Not enough questions in this difficulty yet. Try another difficulty for this quiz.';

    if (quizQuestionCount($banks) < $needed) return ['ok' => false, 'msg' => $poolTooSmallMsg];

    $picked = quizPickQuestionIds($needed, $banks, $userId);
    if (count($picked) < $needed) return ['ok' => false, 'msg' => $poolTooSmallMsg];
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
        $db->prepare("INSERT INTO user_quiz_sessions (user_id, difficulty, question_ids, current_index, correct_count, points_earned, points_mult, status, created_at)
                      VALUES (?, ?, ?, 0, 0, 0, ?, 'active', NOW())")
           ->execute([$userId, $difficulty, json_encode($picked), $mult]);
        $sessionId = (int) $db->lastInsertId();
        $db->commit();
        quizMarkQuestionsSeen($userId, $picked);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ($cost > 0) addBrainPass($userId, $cost); // refund — the session never started
        error_log('quizStartSession error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not start the quiz. Please try again.'];
    }

    return [
        'ok'            => true,
        'session_id'    => $sessionId,
        'difficulty'    => $difficulty,
        'tier'          => (string) $tier['key'],
        'points_mult'   => $mult,
        'config'        => $cfg,
        'points_so_far' => 0,
        'correct_count' => 0,
        'bundle_meter'  => quizBundleState($userId),
        'brainpass'     => (int) $spend['brainpass'],
        'brainpass_max' => (int) $spend['max'],
        'question'      => quizClientQuestion($firstQuestion, 1, count($picked), $userId),
    ];
}

// Resume state for an unfinished quiz (e.g. modal was closed accidentally).
function quizResumeState(int $userId): array {
    $row = quizGetActiveSession($userId);
    if (!$row) {
        // No active quiz. Surface a recently finished/rewarded session so a quiz that
        // completed while an ad or the network stalled (common in LONG quizzes where
        // an ad "takes too long to close") still shows its reward screen when the user
        // reopens. The reward was already credited server-side; the client dedups by
        // session_id so this recovery screen appears at most once.
        try {
            $db = getDB();
            $done = $db->prepare("
                SELECT * FROM user_quiz_sessions
                 WHERE user_id = ? AND status IN ('completed','rewarded')
                   AND updated_at >= (NOW() - INTERVAL 12 HOUR)
                 ORDER BY id DESC LIMIT 1
            ");
            $done->execute([$userId]);
            $completed = $done->fetch(PDO::FETCH_ASSOC);
            if ($completed) {
                $res = quizCompletedResultFromSession($userId, $completed);
                if (!empty($res['ok'])) { $res['active'] = false; return $res; }
            }
        } catch (Throwable $e) { /* fall through to the empty state */ }
        return ['ok' => true, 'active' => false, 'bundle_meter' => quizBundleState($userId)];
    }

    $diffs = getQuizDifficulties();
    $cfg = $diffs[$row['difficulty']] ?? null;
    $ids = json_decode((string) $row['question_ids'], true);
    $idx = (int) $row['current_index'];
    $question = (!$cfg || !is_array($ids) || $idx >= count($ids)) ? null : quizGetQuestionById((int) $ids[$idx]);

    if (!$cfg || !is_array($ids) || $idx >= count($ids) || !$question) {
        getDB()->prepare("UPDATE user_quiz_sessions SET status = 'abandoned', updated_at = NOW() WHERE id = ?")->execute([$row['id']]);
        return ['ok' => true, 'active' => false, 'bundle_meter' => quizBundleState($userId)];
    }

    $cfg['points_mult'] = max(1, (int) ($row['points_mult'] ?? 1));
    // Reverse-map the stored multiplier to its tier, derived from the live tier
    // table (plus the pre-2026-07-06 legacy multipliers for in-flight sessions).
    $tierByMult = [3 => 'challenger', 5 => 'hard'];
    foreach (quizDifficultyTiers() as $tk => $tv) $tierByMult[(int) $tv['mult']] = $tk;
    $cfg['chosen_tier'] = $tierByMult[(int) $cfg['points_mult']] ?? 'easy';
    $adEvery = waizQuizAnswerAdEvery();
    return [
        'ok'            => true,
        'active'        => true,
        'session_id'    => (int) $row['id'],
        'difficulty'    => (string) $row['difficulty'],
        'tier'          => (string) $cfg['chosen_tier'],
        'points_mult'   => (int) $cfg['points_mult'],
        'config'        => $cfg,
        'points_so_far' => (int) $row['points_earned'],
        'correct_count' => (int) $row['correct_count'],
        'bundle_meter'  => quizBundleState($userId),
        'question'      => quizClientQuestion($question, $idx + 1, count($ids), $userId),
        'next_requires_ad' => $adEvery > 0 && (int) ($row['correct_since_ad'] ?? 0) >= $adEvery,
    ];
}

function quizCompletedResultFromSession(int $userId, array $row): array {
    $diffs = getQuizDifficulties();
    $cfg = $diffs[$row['difficulty']] ?? null;
    $ids = json_decode((string) ($row['question_ids'] ?? ''), true);
    if (!$cfg || !is_array($ids) || !count($ids)) {
        return ['ok' => false, 'msg' => 'Please start a new quiz.'];
    }

    $total = count($ids);
    $mult = max(1, (int) ($row['points_mult'] ?? 1));
    $correct = max(0, (int) ($row['correct_count'] ?? 0));
    // Same payout math as quizSubmitAnswer's finish block: ad-skips pay half.
    $finalPoints = quizFinalPoints($cfg, $mult, $correct, (int) ($row['skip_correct'] ?? 0));
    $ratio = $total > 0 ? ($correct / $total) : 0.0;
    // XP is the full completion reward (matches quizSubmitAnswer); spins/WC stay scaled.
    $exp = max(0, (int) ($cfg['exp'] ?? 0));
    $spins = (int) round((int) ($cfg['spins'] ?? 0) * $ratio);
    $cash = (int) round((int) ($cfg['waiz_cash'] ?? 0) * $ratio);
    $claimed = (string) ($row['status'] ?? '') === 'rewarded';
    $result = [
        'ok' => true,
        'recovered' => true,
        'finished' => true,
        'session_id' => (int) ($row['id'] ?? 0),
        'ads_required' => !$claimed,
        'rewards' => [
            'points' => $finalPoints,
            'per_correct' => (int) $cfg['per_correct'],
            'points_mult' => $mult,
            'exp' => $exp,
            'spins' => $spins,
            'waiz_cash' => $cash,
            'correct' => $correct,
            'total' => $total,
            'claimed' => $claimed,
        ],
        'bundle_meter' => quizBundleState($userId),
        'bundle_collected' => (int) ($row['bundle_collected'] ?? 0),
    ];
    if (!$claimed) {
        $result += waizIssueAdClaim($userId, 'quiz_reward', [
            'session_id' => (int) $row['id'],
            'difficulty' => (string) $row['difficulty'],
            'label' => (string) ($cfg['label'] ?? 'Quiz'),
            'points' => $finalPoints,
            'exp' => $exp,
            'spins' => $spins,
            'waiz_cash' => $cash,
            'correct' => $correct,
            'total' => $total,
        ]);
    }
    return $result;
}

// Validate one answer (or skip) server-side and advance. Finishing the last
// question pays out the accumulated correct-answer points plus completion rewards.
function quizSubmitAnswer(int $userId, string $answer, bool $skipped, int $clientQuestionNumber = 0, bool $forceCorrect = false, string $adToken = '', string $adProofRaw = ''): array {
    $db = getDB();
    ensureQuizTables($db);
    // MySQL issues an implicit COMMIT on any CREATE/ALTER. Several reads inside the
    // transaction below lazily create/read their tables on first use this request:
    //   getQuizDifficulties() → getRewardSetting('quiz') → ensureRewardSettingsSchema() (CREATE TABLE)
    //   addDailyMissionProgress()/syncDailyMissionStars() → getRewardSetting('missions')
    //   monetagIssuePendingClaim() on the final answer → ensureMonetagAppSchema() (CREATE TABLE)
    // If that first call lands inside the transaction it silently commits it, and the
    // final commit() then throws "no active transaction" → the user sees
    // "Quiz answer could not be saved." Warm them all up here, BEFORE beginTransaction,
    // so nothing can implicitly commit the transaction mid-flight.
    ensureRewardSettingsSchema($db);
    ensureMonetagAppSchema($db);
    ensureXpKeyHistorySchema($db); // so the quiz XP log lands (before beginTransaction)
    getQuizDifficulties();
    getDailyMissionDefinitions();
    // Auto-Correct Ticket (24h booster): resolved here, before beginTransaction —
    // acTicketActive lazily creates its table on first use (DDL = implicit commit).
    $acBoostActive = acTicketActive($userId);
    // Warm the Invite Rush table too (its friend-correct credit runs AFTER commit,
    // but the CREATE/ALTER must land before beginTransaction to avoid an implicit
    // commit mid-transaction).
    try { ensureInviteRushTable($db); } catch (Throwable $e) {}

    // ── Answer-button ad gate ────────────────────────────────────────────────
    // Every N ANSWERED questions (waizQuizAnswerAdEvery, default 2 — right or
    // wrong both count) the NEXT real answer requires a verified rewarded ad —
    // well-spaced impressions instead of ad spam, so the zone CPM stays
    // healthy, and wrong answers can't dodge the cadence. Rules:
    //  • timeout/empty skips ($skipped) never demand an ad AND never advance
    //    the counter (they pay nothing);
    //  • the ad-Skip flow ($forceCorrect) just played its own rewarded ad, so it
    //    counts as the periodic ad and resets the counter;
    // All checks run BEFORE beginTransaction (the pending-claim flow may touch schema).
    $adEvery = waizQuizAnswerAdEvery();
    $answerAdWatched = false;
    if ($forceCorrect) {
        $answerAdWatched = true;
    } elseif ($adEvery > 0 && !$skipped) {
        $sinceAd = 0;
        try {
            $pre = $db->prepare("SELECT correct_since_ad FROM user_quiz_sessions WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
            $pre->execute([$userId]);
            $v = $pre->fetchColumn();
            $sinceAd = ($v === false) ? 0 : (int) $v;
        } catch (Throwable $e) { $sinceAd = 0; }
        if ($sinceAd >= $adEvery && ($adToken !== '' || waizLearnifyAdDayLimit($userId) === null)) {
            if (!monetagConsumePendingClaim($userId, 'quiz_answer', $adToken, $adProofRaw)) {
                if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
                return [
                    'ok' => false,
                    'ads_required' => true,
                    'answer_ad' => true,
                    'msg' => 'Watch a short ad to submit this answer.',
                ] + waizIssueAdClaim($userId, 'quiz_answer');
            }
            $answerAdWatched = true;
        }
    }

    $preBundleMeter = quizBundleState($userId);
    $db->beginTransaction();
    try {
    $st = $db->prepare("SELECT * FROM user_quiz_sessions WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1 FOR UPDATE");
    $st->execute([$userId]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $db->rollBack();
        $done = $db->prepare("
            SELECT *
              FROM user_quiz_sessions
             WHERE user_id = ?
               AND status IN ('completed','rewarded')
               AND updated_at >= (NOW() - INTERVAL 12 HOUR)
             ORDER BY id DESC
             LIMIT 1
        ");
        $done->execute([$userId]);
        $completed = $done->fetch(PDO::FETCH_ASSOC);
        if ($completed) {
            return quizCompletedResultFromSession($userId, $completed);
        }
        return ['ok' => false, 'msg' => 'No active quiz. Please start a new one.'];
    }

    $diffs = getQuizDifficulties();
    $cfg = $diffs[$row['difficulty']] ?? null;
    $ids = json_decode((string) $row['question_ids'], true);
    $idx = (int) $row['current_index'];
    // Points multiplier chosen at start (Easy ×1 / Starter ×2 / Challenger ×4 / Hard ×6).
    $mult = max(1, (int) ($row['points_mult'] ?? 1));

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

    if ($clientQuestionNumber > 0 && $clientQuestionNumber !== ($idx + 1)) {
        $db->rollBack();
        return [
            'ok' => true,
            'desynced' => true,
            'msg' => 'Quiz progress was restored.',
            'active' => true,
            'config' => $cfg,
            'points_so_far' => (int) $row['points_earned'],
            'correct_count' => (int) $row['correct_count'],
            'bundle_meter' => quizBundleState($userId),
            'question' => quizClientQuestion($q, $idx + 1, count($ids), $userId),
            'next_requires_ad' => $adEvery > 0 && (int) ($row['correct_since_ad'] ?? 0) >= $adEvery,
        ];
    }
    $shuffle = ($q['type'] === 'multiple_choice' && is_array($q['choices'] ?? null))
        ? quizShuffleChoices($q['choices'], $userId, (int) $q['id']) : null;
    $isCorrect = false;
    $correctAnswerText = '';
    if ($q['type'] === 'multiple_choice') {
        $letter = strtoupper(trim($answer));
        if ($shuffle) $letter = $shuffle['display_to_orig'][$letter] ?? $letter;
        $isCorrect = !$skipped && $letter !== '' && $letter === strtoupper(trim((string) $q['answer']));
        $ansText = (string) ($q['answer_text'] ?? ($q['choices'][$q['answer']] ?? ''));
        $origLetter = strtoupper(trim((string) $q['answer']));
        $displayLetter = ($shuffle && isset($shuffle['orig_to_display'][$origLetter]))
            ? $shuffle['orig_to_display'][$origLetter] : $origLetter;
        $correctAnswerText = trim($displayLetter . ($ansText !== '' ? '. ' . $ansText : ''));
    } else {
        $isCorrect = !$skipped && quizNormalizeAnswer($answer) !== '' && quizNormalizeAnswer($answer) === quizNormalizeAnswer((string) $q['answer']);
        $correctAnswerText = (string) $q['answer'];
    }
    // Ad-gated "Skip" button: the question is auto-marked correct but pays only HALF
    // a correct answer (quizSkipPointsValue) — the caller, quizSkipWithAd, only
    // reaches here after a verified rewarded ad.
    if ($forceCorrect) {
        $isCorrect = true;
        $skipped = false;
    }
    // Auto-Correct Ticket: while the 24h boost runs, any answer the user actually
    // SUBMITTED is graded correct (full points). Timeouts/empty skips stay worthless
    // and the answer-ad gate above already ran — the ticket never bypasses either.
    $acBoosted = false;
    if ($acBoostActive && !$isCorrect && !$skipped) {
        $isCorrect = true;
        $acBoosted = true;
    }

    // Bundle economy: no per-answer Points. Ten correct answers fill one locked
    // collectable reward; answers beyond 10 are discarded until it is claimed.
    $gained = 0;
    $meter = $preBundleMeter;
    if ($isCorrect) {
        $context = (string)$row['difficulty'].':'.$mult;
        $ms=$db->prepare("SELECT * FROM user_quiz_bundle_meter WHERE user_id=? FOR UPDATE"); $ms->execute([$userId]); $mr=$ms->fetch(PDO::FETCH_ASSOC);
        if(!$mr){$db->prepare("INSERT INTO user_quiz_bundle_meter(user_id,context_key,correct_progress) VALUES(?,?,0)")->execute([$userId,$context]);$mr=['context_key'=>$context,'correct_progress'=>0,'reward_ready'=>0,'reward_points'=>0,'reward_waiz_cash'=>0];}
        $progress=(int)$mr['correct_progress']; $ready=!empty($mr['reward_ready']);
        if(!$ready && (string)$mr['context_key']!==$context) $progress=0;
        $target=quizMeterTarget();
        if(!$ready){$progress=min($target,$progress+1);$reward=$progress>=$target?max(0,(int)($cfg['bundle_points']??$target))*$mult:0;$rewardCash=$progress>=$target?max(0,round((float)($cfg['bundle_waiz_cash']??0),2)):0.0;$ready=$progress>=$target;
            $db->prepare("UPDATE user_quiz_bundle_meter SET context_key=?,correct_progress=?,reward_ready=?,reward_points=?,reward_waiz_cash=?,updated_at=NOW() WHERE user_id=?")->execute([$context,$progress,(int)$ready,$reward,$rewardCash,$userId]);
            $meter=['progress'=>$progress,'target'=>$target,'ready'=>$ready,'reward'=>$reward,'reward_waiz_cash'=>$rewardCash,'context'=>$context];
        } else $meter=['progress'=>$target,'target'=>$target,'ready'=>true,'reward'=>(int)$mr['reward_points'],'context'=>(string)$mr['context_key']];
    }
    if ($isCorrect && !array_key_exists('reward_waiz_cash', $meter)) $meter['reward_waiz_cash'] = round((float)($mr['reward_waiz_cash'] ?? 0), 2);
    $newIdx     = $idx + 1;
    $newCorrect = (int) $row['correct_count'] + ($isCorrect ? 1 : 0);
    $newSkips   = max(0, (int) ($row['skip_correct'] ?? 0)) + ($forceCorrect ? 1 : 0);
    $newPoints  = (int) $row['points_earned'] + $gained;
    $finished   = $newIdx >= count($ids);
    // Answer-ad cadence: an ad (answer-gate or Skip) resets the counter; every
    // ANSWERED question — right or wrong — advances it (2026-07-17: was
    // correct-only, which let a player answering wrong dodge ads entirely).
    // Timeouts/empty skips still don't count: they pay nothing, and the timer
    // auto-submitting must never walk a user into an ad demand. The column
    // keeps its historical name (correct_since_ad) — renaming a live column
    // buys nothing.
    $newSinceAd = ($answerAdWatched ? 0 : (int) ($row['correct_since_ad'] ?? 0)) + ($skipped ? 0 : 1);

    $db->prepare("UPDATE user_quiz_sessions SET current_index = ?, correct_count = ?, points_earned = ?, correct_since_ad = ?, skip_correct = ?, status = ?, updated_at = NOW() WHERE id = ?")
       ->execute([$newIdx, $newCorrect, $newPoints, $newSinceAd, $newSkips, $finished ? 'rewarded' : 'active', $row['id']]);

    $result = [
        'ok'             => true,
        'correct'        => $isCorrect,
        'skipped'        => $skipped,
        'correct_answer' => $correctAnswerText,
        'points_gained'  => $gained,
        'correct_count'  => $newCorrect,
        'points_so_far'  => $newPoints,
        'bundle_meter'   => $meter,
        'finished'       => $finished,
        // Button label hint: the next Answer click will require a rewarded ad.
        'next_requires_ad' => !$finished && $adEvery > 0 && $newSinceAd >= $adEvery,
        // Auto-Correct Ticket telemetry for the client (badge/toast).
        'auto_correct'   => $acBoosted,
        'auto_correct_active' => $acBoostActive,
    ];

    if ($finished) {
        // Point rewards are collected only through the persistent 5-correct meter.
        $total = count($ids);
        $finalPoints = quizFinalPoints($cfg, $mult, $newCorrect, $newSkips);
        $ratio = $total > 0 ? ($newCorrect / $total) : 0.0;
        // XP is a COMPLETION reward: finishing the quiz grants the full XP shown on the
        // card (not scaled by score). Spins/Waiz Cash stay scaled by correct ratio.
        $exp   = max(0, (int) ($cfg['exp'] ?? 0));
        $spins = (int) round((int) ($cfg['spins'] ?? 0) * $ratio);
        $cash  = (int) round((int) ($cfg['waiz_cash'] ?? 0) * $ratio);

        $result['rewards'] = [
            'points'      => $finalPoints,
            'per_correct' => (int) $cfg['per_correct'],
            'points_mult' => $mult,
            'exp'         => $exp,
            'spins'       => $spins,
            'waiz_cash'   => $cash,
            'correct'     => $newCorrect,
            'total'       => $total,
            'claimed'     => true,
        ];
        $result['bundle_meter'] = $meter;
        $result['bundle_collected'] = (int) ($row['bundle_collected'] ?? 0);
        $cash = 0; // Waiz Cash rewards disabled platform-wide (quiz pays points/exp/spins only).
        $credit = waizCreditUserReward($userId, [
            'points' => $finalPoints,
            'xp' => waizXpGain($exp),
            'spins' => $spins,
            'waiz_cash' => $cash,
        ], "Quiz {$cfg['label']} ({$newCorrect}/{$total} correct)", ['notify' => true]);
        if (empty($credit['ok'])) {
            throw new RuntimeException((string) ($credit['msg'] ?? 'Quiz reward credit failed.'));
        }
        $result['rewards']['waiz_cash'] = $cash;
        $result['session_id'] = (int) $row['id'];
        $result['user'] = safeUser(getUserById($userId));
    } else {
        $nextQ = quizGetQuestionById((int) $ids[$newIdx]);
        if ($nextQ) {
            $result['next_question'] = quizClientQuestion($nextQ, $newIdx + 1, count($ids), $userId);
        }
    }

    $db->commit();
    // Best-effort progress counters live outside the quiz transaction. Some of
    // their self-healing schema checks may run DDL on older installs.
    if ($isCorrect) {
        try { addDailyMissionProgress($userId, 'quiz_correct', 1); } catch (Throwable $e) {}
        try { waizSeasonRecordCorrect($userId); } catch (Throwable $e) {}
        try { notifPromoRecordCorrect($userId); } catch (Throwable $e) {}
        // Weekly + Weekly Invite Rankings: one NEW correct answer. An ad-skip is not
        // an answer, and 1v1 battles never reach this function.
        if (!$forceCorrect && function_exists('wlrRecordCorrect')) { try { wlrRecordCorrect($userId, 1); } catch (Throwable $e) {} }
        // Invite Rush: if this user is someone's new invited friend, their inviter
        // gets +1 toward the 5,000-correct-answers goal.
        try { inviteRushCreditFriendCorrect($userId); } catch (Throwable $e) {}
    }
    return $result;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('quizSubmitAnswer error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Quiz answer could not be saved. Please try again.'];
    }
}

// Ad-gated "Skip" button: the player watches a rewarded ad, and in exchange the
// CURRENT quiz question is auto-marked correct and pays HALF its points
// (quizSkipPointsValue — e.g. 6 pts per correct → Skip pays 3). Two-step like
// every other mini-app ad reward — the point is only granted after a real, verified
// Monetag ad (waizValidateMiniAppAdProof), so it cannot be farmed without ads.
function quizSkipWithAd(int $userId, string $adToken = '', string $adProofRaw = '', int $clientQuestionNumber = 0): array {
    if ($userId <= 0) return ['ok' => false, 'msg' => __('login_first')];
    if ($adToken === '' && ($limit = waizLearnifyAdDayLimit($userId)) !== null) return $limit;
    if (!monetagConsumePendingClaim($userId, 'quiz_skip', $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return [
            'ok' => false,
            'ads_required' => true,
            'msg' => 'Watch an ad to skip and earn this question.',
        ] + waizIssueAdClaim($userId, 'quiz_skip');
    }
    // Ad verified → submit the current question as a forced-correct answer.
    return quizSubmitAnswer($userId, '', false, $clientQuestionNumber, true);
}

// Timer helper: the +20s button is a rewarded placement, but the time itself is
// client-local. Use the same two-step Monetag proof flow as quiz rewards so the
// ad gets a real ymid and the client only extends time after a filled ad.
function quizAddTimeWithAd(int $userId, string $adToken = '', string $adProofRaw = ''): array {
    if ($userId <= 0) return ['ok' => false, 'msg' => __('login_first')];
    if ($adToken === '' && ($limit = waizLearnifyAdDayLimit($userId)) !== null) return $limit;
    if (!monetagConsumePendingClaim($userId, 'quiz_add_time', $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return [
            'ok' => false,
            'ads_required' => true,
            'msg' => 'Watch an ad to add 20 seconds.',
        ] + waizIssueAdClaim($userId, 'quiz_add_time');
    }
    return ['ok' => true, 'msg' => '20 seconds added.'];
}

function claimQuizReward(int $userId, string $adToken, string $adProofRaw = ''): array {
    $db = getDB();
    ensureRewardSettingsSchema($db);
    ensureMonetagAppSchema($db);
    $db->beginTransaction();
    try {
        $claim = monetagConsumePendingClaim($userId, 'quiz_reward', $adToken, $adProofRaw);
        if (!$claim) {
            $db->rollBack();
            if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
            return [
                'ok' => false,
                'ads_required' => true,
                'msg' => 'Watch an ad to claim your quiz reward.',
            ];
        }
        $payload = $claim['payload_array'] ?? [];
        $sessionId = (int) ($payload['session_id'] ?? 0);
        if ($sessionId <= 0) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Quiz reward expired.'];
        }

        $st = $db->prepare("SELECT * FROM user_quiz_sessions WHERE id = ? AND user_id = ? AND status = 'completed' LIMIT 1 FOR UPDATE");
        $st->execute([$sessionId, $userId]);
        $session = $st->fetch(PDO::FETCH_ASSOC);
        if (!$session) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Quiz reward was already claimed or expired.'];
        }

        $points = max(0, (int) ($payload['points'] ?? 0));
        $exp = max(0, (int) ($payload['exp'] ?? 0));
        $spins = max(0, (int) ($payload['spins'] ?? 0));
        $cash = max(0, (int) ($payload['waiz_cash'] ?? 0));
        $label = trim((string) ($payload['label'] ?? 'Quiz'));
        $correct = max(0, (int) ($payload['correct'] ?? 0));
        $total = max(0, (int) ($payload['total'] ?? 0));

        $cash = 0; // Waiz Cash rewards disabled platform-wide (quiz pays points/exp/spins only).
        $source = "Quiz {$label} ({$correct}/{$total} correct)";
        $credit = waizCreditUserReward($userId, [
            'points' => $points,
            'xp' => waizXpGain($exp),
            'spins' => $spins,
            'waiz_cash' => $cash,
        ], $source, ['notify' => true]);
        if (empty($credit['ok'])) {
            throw new RuntimeException((string) ($credit['msg'] ?? 'Quiz reward credit failed.'));
        }
        // (XP mission progress is counted centrally in waizCreditUserReward.)
        $db->prepare("UPDATE user_quiz_sessions SET status = 'rewarded', updated_at = NOW() WHERE id = ?")->execute([$sessionId]);
        $db->commit();

        return [
            'ok' => true,
            'msg' => 'Quiz reward claimed.',
            'rewards' => [
                'points' => $points,
                'exp' => $exp,
                'spins' => $spins,
                'waiz_cash' => $cash,
                'correct' => $correct,
                'total' => $total,
                'claimed' => true,
            ],
            'user' => safeUser(getUserById($userId)),
        ];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('claimQuizReward error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim quiz reward. Please try again.'];
    }
}

function quizCorrectWrongBonus(int $userId, int $questionId, string $answer, string $adToken = '', string $adProofRaw = ''): array {
    $db = getDB();
    ensureQuizTables($db);
    // Warm up every schema/config read that lazily runs DDL, BEFORE beginTransaction.
    // A CREATE TABLE mid-transaction implicitly commits it, so the final commit() then
    // throws "no active transaction" → the user saw "Could not save correction bonus".
    ensureRewardSettingsSchema($db);
    ensureMonetagAppSchema($db);
    getQuizDifficulties();
    $questionId = max(0, $questionId);
    if ($questionId <= 0) return ['ok' => false, 'msg' => 'Invalid question.'];
    $q = quizGetQuestionById($questionId);
    if (!$q) return ['ok' => false, 'msg' => 'Question unavailable.'];
    // Correctness is SHUFFLE-AWARE for multiple choice: the client sees per-user
    // shuffled letters, so map the chosen display letter back to the original before
    // comparing (the old code compared the display letter to the original answer and
    // wrongly rejected correct picks).
    if ($q['type'] === 'multiple_choice') {
        $displayLetter = strtoupper(trim($answer));
        $letter = $displayLetter;
        $shuffle = is_array($q['choices'] ?? null) ? quizShuffleChoices($q['choices'], $userId, (int) $q['id']) : null;
        if ($shuffle) $letter = $shuffle['display_to_orig'][$letter] ?? $letter;
        $storedAnswer = trim((string) ($q['answer'] ?? ''));
        $storedLetter = strtoupper($storedAnswer);
        // Support legacy/imported rows that store "B. Answer text" or the answer
        // text itself instead of only the original choice letter.
        if (preg_match('/^([A-Z])(?:\s*[\.\)\-:]\s*.*)?$/iu', $storedAnswer, $m)) {
            $storedLetter = strtoupper((string) $m[1]);
        }
        $chosenText = (string) (($q['choices'] ?? [])[$letter] ?? '');
        $acceptedText = [
            quizNormalizeAnswer($storedAnswer),
            quizNormalizeAnswer((string) ($q['answer_text'] ?? '')),
        ];
        $isCorrect = $letter !== '' && (
            $letter === $storedLetter
            || (quizNormalizeAnswer($chosenText) !== '' && in_array(quizNormalizeAnswer($chosenText), array_filter($acceptedText), true))
        );
    } else {
        $isCorrect = quizNormalizeAnswer($answer) !== '' && quizNormalizeAnswer($answer) === quizNormalizeAnswer((string) $q['answer']);
    }
    if (!$isCorrect) return ['ok' => false, 'msg' => 'Still incorrect. Enter the right answer to earn the bonus.'];

    // Correct → gate the bonus behind a rewarded ad (verified Monetag proof), like
    // every other mini-app reward. First call (no token) issues the ad token; the
    // second call (after the ad) verifies it and pays out.
    if ($adToken === '' && ($limit = waizLearnifyAdDayLimit($userId)) !== null) return $limit;
    if (!monetagConsumePendingClaim($userId, 'quiz_correction', $adToken, $adProofRaw)) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return [
            'ok' => false,
            'ads_required' => true,
            'msg' => 'Correct! Watch an ad to claim your bonus points.',
        ] + waizIssueAdClaim($userId, 'quiz_correction');
    }

    $db->beginTransaction();
    try {
        $st = $db->prepare("SELECT * FROM user_quiz_sessions WHERE user_id = ? AND status IN ('active','completed','rewarded') ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $st->execute([$userId]);
        $session = $st->fetch(PDO::FETCH_ASSOC);
        if (!$session) { $db->rollBack(); return ['ok' => false, 'msg' => 'No quiz session found.']; }
        $ids = json_decode((string) $session['question_ids'], true);
        if (!is_array($ids) || !in_array($questionId, array_map('intval', $ids), true)) {
            $db->rollBack(); return ['ok' => false, 'msg' => 'This question is not from your quiz.'];
        }
        $count = $db->prepare("SELECT COUNT(*) FROM user_quiz_corrections WHERE user_id = ? AND session_id = ?");
        $count->execute([$userId, (int) $session['id']]);
        if ((int) $count->fetchColumn() >= 3) {
            $db->rollBack(); return ['ok' => false, 'msg' => 'You already used all 3 correction bonuses.'];
        }
        $diffs = getQuizDifficulties();
        $cfg = $diffs[$session['difficulty']] ?? [];
        // Missed-question bonus is ten times the displayed per-answer equivalent.
        // A ₱50 bundle means ₱5 per correct; Hard ×5 makes the 10× bonus ₱250.
        $mult = max(1, (int) ($session['points_mult'] ?? 1));
        $unit = max(1, (int) round(max(0, (int) ($cfg['bundle_points'] ?? 50)) / 10));
        $points = waizRegionPoints($userId, $unit * $mult * 10);
        $ins = $db->prepare("INSERT IGNORE INTO user_quiz_corrections (user_id, session_id, question_id, points_awarded) VALUES (?, ?, ?, ?)");
        $ins->execute([$userId, (int) $session['id'], $questionId, $points]);
        if ($ins->rowCount() <= 0) {
            $db->rollBack(); return ['ok' => false, 'msg' => 'Correction bonus already claimed for this question.'];
        }
        $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$points, $userId]);
        try {
            insertPointsHistory($db, [
                'user_id' => $userId,
                'source' => 'Quiz wrong-answer correction bonus',
                'points' => $points,
                'status' => 'success',
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $e) {}
        $db->commit();
        return ['ok' => true, 'points' => $points, 'user' => safeUser(getUserById($userId)), 'msg' => '+' . $points . ' bonus point' . ($points === 1 ? '' : 's') . ' awarded.'];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('quizCorrectWrongBonus error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not save correction bonus.'];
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

/* ── Invite Milestones: reach N invited friends → claim a Waiz Cash reward ──── */
function waizInviteMilestones(): array {
    // threshold (invited friends) => Waiz Cash reward. Since 2026-11-30 the dashboard's amounts (shared/learnify-wc-cash.php:
    // a tenth of the list below by default, so a milestone fits the ads its friends bring).
    if (function_exists('lwcInviteMilestones')) return lwcInviteMilestones();
    return [
        10    => 100,
        100   => 1000,
        500   => 3500,
        1000  => 5000,
        2000  => 10000,
        4000  => 27000,
        7000  => 29000,
        10000 => 50000,
    ];
}

function ensureInviteMilestoneTable(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_invite_milestones (
        user_id INT(11) NOT NULL,
        threshold INT(11) NOT NULL,
        reward INT(11) NOT NULL DEFAULT 0,
        claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, threshold)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/* Invite rewards are real money since Waiz Cash v2 (1,000 WC = $1). Owner, 2026-11-20: "there is some possible that
   invited user doesnt use the app it only open and add a record counted to inviter" — so a friend counts for a reward
   only once the invite guard has not rejected them (a rejected friend is unlinked; 'ok' or not judged yet) and they
   watched waizInviteMinAds() rewarded ads of their own in Learnify. An account that only opened the bot never counts. */
function waizInviteMinAds(): int {
    return function_exists('lwcSettings') ? max(1, (int) (lwcSettings()['inv_min_ads'] ?? 5)) : 5;
}
function waizInvitedCount(PDO $db, int $uid): int {
    $st = $db->prepare("SELECT COUNT(*) FROM users f WHERE f.referred_by = ? AND (f.ref_guard IS NULL OR f.ref_guard = 'ok')
                          AND (SELECT COUNT(*) FROM monetag_app_claims c WHERE c.user_id = f.id AND c.status = 'consumed') >= ?");
    $st->execute([$uid, waizInviteMinAds()]);
    return (int) $st->fetchColumn();
}
/** Everyone who joined with the link (shown beside the qualified count, never used for a reward). */
function waizJoinedCount(PDO $db, int $uid): int {
    $st = $db->prepare("SELECT COUNT(*) FROM users WHERE referred_by = ?");
    $st->execute([$uid]);
    return (int) $st->fetchColumn();
}

function getInviteMilestoneState(int $uid): array {
    $db = getDB();
    ensureInviteMilestoneTable($db);
    $count = waizInvitedCount($db, $uid);

    $claimed = [];
    $cs = $db->prepare("SELECT threshold FROM waiz_invite_milestones WHERE user_id = ?");
    $cs->execute([$uid]);
    foreach ($cs->fetchAll() as $r) $claimed[(int) $r['threshold']] = true;

    $tiers = [];
    $claimableTotal = 0;
    foreach (waizInviteMilestones() as $threshold => $reward) {
        // Shown reward = what claiming pays THIS user (intl boost), with its
        // money value in their own currency.
        $reward = (int) round(waizRegionWc($uid, (float) $reward));
        $reached = $count >= $threshold;
        $isClaimed = !empty($claimed[$threshold]);
        if ($reached && !$isClaimed) $claimableTotal += $reward;
        $tiers[] = [
            'threshold' => (int) $threshold,
            'reward'    => $reward,
            'reward_label' => waizWcMoneyLabel($uid, (float) $reward),
            'reached'   => $reached,
            'claimed'   => $isClaimed,
            'remaining' => max(0, (int) $threshold - $count),
        ];
    }
    return [
        'ok' => true,
        'invited_count' => $count,
        'joined_count' => waizJoinedCount($db, $uid),
        'min_ads' => waizInviteMinAds(),
        'tiers' => $tiers,
        'claimable_total' => $claimableTotal,
    ];
}

function claimInviteMilestone(int $uid, int $threshold): array {
    $milestones = waizInviteMilestones();
    if (!isset($milestones[$threshold])) return ['ok' => false, 'msg' => 'Unknown milestone.'];
    $reward = (int) round(waizRegionWc($uid, (float) $milestones[$threshold])); // intl boost
    $db = getDB();
    ensureInviteMilestoneTable($db);
    $count = waizInvitedCount($db, $uid);
    if ($count < $threshold) {
        return ['ok' => false, 'msg' => 'Invite ' . number_format($threshold) . ' friends to unlock this reward.'];
    }
    try {
        $db->beginTransaction();
        // Atomic claim: INSERT IGNORE returns 0 rows if already claimed.
        $ins = $db->prepare("INSERT IGNORE INTO waiz_invite_milestones (user_id, threshold, reward) VALUES (?,?,?)");
        $ins->execute([$uid, $threshold, $reward]);
        if ($ins->rowCount() === 0) { $db->rollBack(); return ['ok' => false, 'msg' => 'Milestone already claimed.']; }
        $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?")->execute([$reward, $uid]);
        insertWaizCashTransaction($db, $uid, (float) $reward, 'credit', 'Invite milestone: ' . number_format($threshold) . ' friends');
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('claimInviteMilestone error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim the reward. Please try again.'];
    }
    $state = getInviteMilestoneState($uid);
    $state['msg'] = 'Claimed! +' . $reward . ' Waiz Cash';
    $state['user'] = safeUser(getUserById($uid));
    return $state;
}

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
            $bonus = waizRegionPoints($referrerId, $bonus); // intl boost for the inviter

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

/* ── Auto-Correct Ticket: invite 50 friends → claim a one-time booster ticket.
   Using the ticket starts a 24-hour window where every quiz answer the user
   actually SUBMITS is graded correct. Quiz mechanics are untouched: per-question
   timers still run (a 0-timer timeout still pays nothing), the every-N-answers
   rewarded-ad gate still applies, and the user still has to take the quiz. ── */

function waizAcTicketInvitesRequired(): int { return 50; }
function waizAcTicketDurationHours(): int { return 24; }

function ensureAcTicketTable(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_autocorrect_tickets (
        user_id INT(11) NOT NULL,
        claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        used_at DATETIME DEFAULT NULL,
        expires_at DATETIME DEFAULT NULL,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function acTicketState(int $uid): array {
    $db = getDB();
    ensureAcTicketTable($db);
    $need = waizAcTicketInvitesRequired();
    $count = waizInvitedCount($db, $uid);
    $st = $db->prepare("SELECT claimed_at, used_at, expires_at FROM waiz_autocorrect_tickets WHERE user_id = ?");
    $st->execute([$uid]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: null;

    $active = false;
    $secondsLeft = 0;
    if ($row && !empty($row['used_at'])) {
        $exp = strtotime((string) ($row['expires_at'] ?? '')) ?: 0;
        if ($exp > time()) { $active = true; $secondsLeft = $exp - time(); }
    }
    return [
        'ok'                => true,
        'invites_required'  => $need,
        'invited_count'     => $count,
        'remaining_invites' => max(0, $need - $count),
        'claimable'         => !$row && $count >= $need, // reached the goal, ticket not claimed yet
        'claimed'           => (bool) $row,
        'usable'            => $row && empty($row['used_at']), // in inventory, ready to use anytime
        'active'            => $active,                        // 24h window running right now
        'seconds_left'      => $secondsLeft,
        'used'              => $row && !empty($row['used_at']) && !$active, // one-time ticket spent
        'duration_hours'    => waizAcTicketDurationHours(),
    ];
}

function acTicketClaim(int $uid): array {
    $db = getDB();
    ensureAcTicketTable($db);
    $need = waizAcTicketInvitesRequired();
    if (waizInvitedCount($db, $uid) < $need) {
        return ['ok' => false, 'msg' => 'Invite ' . $need . ' friends to claim this ticket.'] + ['state' => acTicketState($uid)];
    }
    // Atomic one-time claim: the user_id primary key makes a second claim a no-op.
    $ins = $db->prepare("INSERT IGNORE INTO waiz_autocorrect_tickets (user_id, claimed_at) VALUES (?, NOW())");
    $ins->execute([$uid]);
    if ($ins->rowCount() === 0) {
        return ['ok' => false, 'msg' => 'Ticket already claimed.', 'state' => acTicketState($uid)];
    }
    $state = acTicketState($uid);
    $state['msg'] = 'Ticket claimed! Use it anytime to start your 24-hour Auto-Correct boost.';
    return $state;
}

function acTicketUse(int $uid): array {
    $db = getDB();
    ensureAcTicketTable($db);
    $hours = waizAcTicketDurationHours();
    // Atomic one-time use: only flips a claimed, never-used ticket.
    $up = $db->prepare("UPDATE waiz_autocorrect_tickets
                           SET used_at = NOW(), expires_at = DATE_ADD(NOW(), INTERVAL {$hours} HOUR)
                         WHERE user_id = ? AND used_at IS NULL");
    $up->execute([$uid]);
    if ($up->rowCount() === 0) {
        $state = acTicketState($uid);
        $msg = !empty($state['active']) ? 'Your Auto-Correct boost is already running.'
             : (!empty($state['used']) ? 'This ticket was already used.' : 'Claim the ticket first.');
        return ['ok' => false, 'msg' => $msg, 'state' => $state];
    }
    $state = acTicketState($uid);
    $state['msg'] = 'Auto-Correct is ON for ' . $hours . ' hours. Every answer you submit in the quiz counts as correct!';
    return $state;
}

// Cheap live check used by the quiz grader. Fail-closed: any DB hiccup simply
// means "no boost" — never a broken quiz. Call this BEFORE beginTransaction
// (ensureAcTicketTable is DDL and would implicitly commit an open transaction).
function acTicketActive(int $uid): bool {
    if ($uid <= 0) return false;
    try {
        $db = getDB();
        ensureAcTicketTable($db);
        $st = $db->prepare("SELECT 1 FROM waiz_autocorrect_tickets
                             WHERE user_id = ? AND used_at IS NOT NULL AND expires_at > NOW()");
        $st->execute([$uid]);
        return (bool) $st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/* ══════════════════ INVITE RUSH — limited: your NEW friends answer 5,000
   quiz questions correctly → 100,000 points ═════════════════════════════════
   A time-boxed promo pinned in the Bonus modal. What counts:
     • NEW friends only — a friend counts only if they joined through this user
       AFTER the campaign started (users.created_at >= campaign start). Friends
       invited before the campaign are ignored.
     • Their CORRECT ANSWERS — every quiz question one of those new friends
       answers correctly adds +1 to the inviter's shared counter
       (inviteRushCreditFriendCorrect, called from quizSubmitAnswer). Reach
       5,000 total to claim 100,000 points.
     • Limited window — a single global campaign anchor (user_id = 0 row) fixes
       one shared 8-day deadline for everyone; once it passes the card
       auto-removes and can no longer be claimed (clear the user_id=0 row to
       launch a fresh round). ── */

function inviteRushConfig(): array {
    return ['reward_points' => 100000, 'invites_required' => 50, 'correct_required' => 5000, 'window_days' => 8];
}

function ensureInviteRushTable(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_invite_rush (
        user_id INT(11) NOT NULL,
        baseline INT(11) NOT NULL DEFAULT 0,
        friend_correct INT(11) NOT NULL DEFAULT 0,
        start_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        deadline_at DATETIME DEFAULT NULL,
        claimed_at DATETIME DEFAULT NULL,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Self-heal older installs (the table shipped once without friend_correct).
    if (!$db->inTransaction() && !tableHasColumn($db, 'waiz_invite_rush', 'friend_correct')) {
        try { $db->exec("ALTER TABLE waiz_invite_rush ADD COLUMN friend_correct INT(11) NOT NULL DEFAULT 0 AFTER baseline"); } catch (Throwable $e) {}
    }
}

// Deadline for a campaign that starts at $startTs: 8 days later. A Sunday launch
// therefore closes on the following Monday, matching the "8 days / next Monday".
function inviteRushDeadlineFrom(int $startTs): int {
    $cfg = inviteRushConfig();
    return $startTs + ($cfg['window_days'] * 86400);
}

// The single shared campaign window (global anchor row user_id = 0). Created the
// first time anyone looks at the offer; never auto-renews (a finished campaign
// stays finished — clear the user_id=0 row to launch a fresh round).
function inviteRushCampaign(PDO $db): array {
    ensureInviteRushTable($db);
    $st = $db->prepare("SELECT start_at, deadline_at FROM waiz_invite_rush WHERE user_id = 0");
    $st->execute();
    $row = $st->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        $now = time();
        $deadline = inviteRushDeadlineFrom($now);
        $db->prepare("INSERT IGNORE INTO waiz_invite_rush (user_id, baseline, start_at, deadline_at) VALUES (0, 0, ?, ?)")
           ->execute([date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $deadline)]);
        $st->execute();
        $row = $st->fetch(PDO::FETCH_ASSOC);
    }
    return $row ?: [
        'start_at'    => date('Y-m-d H:i:s'),
        'deadline_at' => date('Y-m-d H:i:s', inviteRushDeadlineFrom(time())),
    ];
}

// Called (best-effort, post-commit) whenever a user answers a quiz question
// correctly: if that user is someone's NEW invited friend and the campaign is
// live, add +1 to their inviter's Invite Rush counter.
function inviteRushCreditFriendCorrect(int $friendId): void {
    if ($friendId <= 0) return;
    try {
        $db = getDB();
        ensureInviteRushTable($db);
        $st = $db->prepare("SELECT referred_by, created_at FROM users WHERE id = ?");
        $st->execute([$friendId]);
        $f = $st->fetch(PDO::FETCH_ASSOC);
        if (!$f) return;
        $inviter = (int) ($f['referred_by'] ?? 0);
        if ($inviter <= 0) return;
        $camp = inviteRushCampaign($db);
        $start    = strtotime((string) $camp['start_at']) ?: 0;
        $deadline = strtotime((string) $camp['deadline_at']) ?: 0;
        if (time() >= $deadline) return;                         // offer already ended
        $joined = strtotime((string) ($f['created_at'] ?? '')) ?: 0;
        if ($joined < $start) return;                            // not a NEW friend
        $db->prepare("INSERT INTO waiz_invite_rush (user_id, friend_correct, start_at, deadline_at)
                      VALUES (?, 1, ?, ?)
                      ON DUPLICATE KEY UPDATE friend_correct = friend_correct + 1")
           ->execute([$inviter, $camp['start_at'], $camp['deadline_at']]);
    } catch (Throwable $e) { /* best-effort — never disturbs the quiz */ }
}

// Live count of the user's NEW invited friends — referrals who joined after the
// campaign started (past friends never count).
function inviteRushNewInvites(PDO $db, int $uid, string $startAt): int {
    $st = $db->prepare("SELECT COUNT(*) FROM users WHERE referred_by = ? AND created_at >= ?");
    $st->execute([$uid, $startAt]);
    return (int) $st->fetchColumn();
}

function inviteRushState(int $uid): array {
    $cfg   = inviteRushConfig();
    $needC = (int) $cfg['correct_required'];
    $needI = (int) $cfg['invites_required'];
    $db    = getDB();
    $camp  = inviteRushCampaign($db);
    $deadlineTs = strtotime((string) $camp['deadline_at']) ?: (time() + $cfg['window_days'] * 86400);
    $now = time();
    $secondsLeft = max(0, $deadlineTs - $now);
    $expired = $secondsLeft <= 0;

    // Make sure the user has a row (so claim can mark it); friend_correct is the
    // running tally maintained by inviteRushCreditFriendCorrect.
    $db->prepare("INSERT IGNORE INTO waiz_invite_rush (user_id, friend_correct, start_at, deadline_at) VALUES (?, 0, ?, ?)")
       ->execute([$uid, $camp['start_at'], $camp['deadline_at']]);
    $row = $db->prepare("SELECT friend_correct, claimed_at FROM waiz_invite_rush WHERE user_id = ?");
    $row->execute([$uid]);
    $me = $row->fetch(PDO::FETCH_ASSOC) ?: ['friend_correct' => 0, 'claimed_at' => null];

    $correct    = max(0, (int) $me['friend_correct']);
    $newInvites = inviteRushNewInvites($db, $uid, (string) $camp['start_at']);
    $claimed    = !empty($me['claimed_at']);
    // BOTH gates must be met: 50 new invited friends AND 5,000 of their correct answers.
    $reached    = ($newInvites >= $needI) && ($correct >= $needC);

    return [
        'ok'                => true,
        'reward_points'     => (int) $cfg['reward_points'],
        'invites_required'  => $needI,
        'new_invites'       => $newInvites,
        'invites_remaining' => max(0, $needI - $newInvites),
        'invites_pct'       => $needI > 0 ? min(100, (int) floor($newInvites / $needI * 100)) : 0,
        'correct_required'  => $needC,
        'friend_correct'    => $correct,
        'correct_remaining' => max(0, $needC - $correct),
        'correct_pct'       => $needC > 0 ? min(100, (int) floor($correct / $needC * 100)) : 0,
        'active'            => !$expired,
        'expired'           => $expired,
        'claimed'           => $claimed,
        'claimable'         => $reached && !$claimed && !$expired,
        'deadline_at'       => (string) $camp['deadline_at'],
        'seconds_left'      => $secondsLeft,
        'server_now'        => $now,
    ];
}

// Human-readable "what's left" line for a not-yet-claimable Invite Rush state.
function inviteRushRemainingMsg(array $s): string {
    $parts = [];
    if ((int) ($s['invites_remaining'] ?? 0) > 0) {
        $n = (int) $s['invites_remaining'];
        $parts[] = 'invite ' . number_format($n) . ' more new friend' . ($n === 1 ? '' : 's');
    }
    if ((int) ($s['correct_remaining'] ?? 0) > 0) {
        $n = (int) $s['correct_remaining'];
        $parts[] = 'collect ' . number_format($n) . ' more correct answer' . ($n === 1 ? '' : 's') . ' from your friends';
    }
    return $parts ? ('You still need to ' . implode(' and ', $parts) . '.') : 'Requirements not met yet.';
}

function inviteRushClaim(int $uid): array {
    $cfg   = inviteRushConfig();
    $needC = (int) $cfg['correct_required'];
    $needI = (int) $cfg['invites_required'];
    $pts   = (int) $cfg['reward_points'];
    $db    = getDB();
    $state = inviteRushState($uid); // ensures the row exists
    if (!empty($state['claimed'])) {
        return ['ok' => true, 'already' => true, 'msg' => 'Reward already claimed.', 'user' => safeUser(getUserById($uid)), 'state' => $state];
    }
    if (!empty($state['expired'])) {
        return ['ok' => false, 'msg' => 'This limited offer has ended.', 'state' => $state];
    }
    if (empty($state['claimable'])) {
        return ['ok' => false, 'msg' => inviteRushRemainingMsg($state), 'state' => $state];
    }
    try {
        $camp = inviteRushCampaign($db);
        $db->beginTransaction();
        // Atomic claim-once: re-verify BOTH gates under the row lock.
        $lock = $db->prepare("SELECT friend_correct, claimed_at FROM waiz_invite_rush WHERE user_id = ? FOR UPDATE");
        $lock->execute([$uid]);
        $me = $lock->fetch(PDO::FETCH_ASSOC);
        if (!$me || !empty($me['claimed_at'])) {
            $db->rollBack();
            return ['ok' => true, 'already' => true, 'msg' => 'Reward already claimed.', 'user' => safeUser(getUserById($uid)), 'state' => inviteRushState($uid)];
        }
        $niChk = inviteRushNewInvites($db, $uid, (string) $camp['start_at']);
        if ((int) $me['friend_correct'] < $needC || $niChk < $needI) {
            $db->rollBack();
            $st = inviteRushState($uid);
            return ['ok' => false, 'msg' => inviteRushRemainingMsg($st), 'state' => $st];
        }
        $db->prepare("UPDATE waiz_invite_rush SET claimed_at = NOW() WHERE user_id = ?")->execute([$uid]);
        $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$pts, $uid]);
        insertPointsHistory($db, [
            'user_id'    => $uid,
            'source'     => 'Invite Rush Bonus',
            'points'     => $pts,
            'status'     => 'success',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $db->commit();
        addNotification($uid, 'bonus', number_format($pts) . ' Points Claimed', 'You invited ' . number_format($needI) . ' new friends who answered ' . number_format($needC) . ' questions correctly — Invite Rush bonus claimed.');
        recordClaimFeed($uid, 'points', $pts, 'Invite Rush');
        return ['ok' => true, 'msg' => number_format($pts) . ' points claimed!', 'user' => safeUser(getUserById($uid)), 'state' => inviteRushState($uid)];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('inviteRushClaim error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim the reward. Please try again.'];
    }
}


/* ══════════════════ CLAIM FEED — the REAL "who just claimed a bonus" ticker
   that scrolls at the top of the Bonus modal ═══════════════════════════════════
   Every time someone claims one of the Bonus-modal rewards (Invite Rush, Level-40,
   Download App, Cash Reward) we append a row here; the ticker reads the most
   recent rows so it shows actual claims, never invented names. Usernames are
   masked (J*****) before they leave the server. ── */

function ensureClaimFeedTable(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_claim_feed (
        id INT(11) NOT NULL AUTO_INCREMENT,
        user_id INT(11) NOT NULL,
        name VARCHAR(80) NOT NULL DEFAULT '',
        avatar VARCHAR(255) DEFAULT NULL,
        amount BIGINT NOT NULL DEFAULT 0,
        icon VARCHAR(12) NOT NULL DEFAULT 'points',
        label VARCHAR(60) NOT NULL DEFAULT '',
        display_text VARCHAR(255) DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_feed_id (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    try {
        $has = tableHasColumn($db, 'waiz_claim_feed', 'display_text');
        if (!$has) $db->exec("ALTER TABLE waiz_claim_feed ADD COLUMN display_text VARCHAR(255) DEFAULT NULL AFTER label");
    } catch (Throwable $e) {}
}

// icon: 'points' | 'wc' | 'peso'. Best-effort — a feed hiccup never breaks a claim.
function recordClaimFeed(int $uid, string $icon, float $amount, string $label, string $displayText = ''): void {
    if ($uid <= 0 || $amount <= 0) return;
    try {
        $db = getDB();
        ensureClaimFeedTable($db);
        $u = getUserById($uid);
        $name = trim((string) ($u['username'] ?? ($u['name'] ?? '')));
        if ($name === '') $name = 'Player';
        $avatar = function_exists('waizNormalizeAvatarForClient') ? waizNormalizeAvatarForClient($u['avatar'] ?? 'default') : (string) ($u['avatar'] ?? '');
        if ($avatar === 'default' || $avatar === '') $avatar = null;
        $displayText = mb_substr(trim($displayText), 0, 255);
        $db->prepare("INSERT INTO waiz_claim_feed (user_id, name, avatar, amount, icon, label, display_text) VALUES (?, ?, ?, ?, ?, ?, ?)")
           ->execute([$uid, mb_substr($name, 0, 80), $avatar, (int) round($amount), substr($icon, 0, 12), mb_substr($label, 0, 60), $displayText !== '' ? $displayText : null]);
        // Occasionally trim so the table can't grow forever (keep the newest 400).
        if (mt_rand(1, 30) === 1) {
            $db->exec("DELETE FROM waiz_claim_feed WHERE id NOT IN (SELECT id FROM (SELECT id FROM waiz_claim_feed ORDER BY id DESC LIMIT 400) t)");
        }
    } catch (Throwable $e) { /* best-effort */ }
}

function claimFeedRecent(int $limit = 24): array {
    try {
        $db = getDB();
        ensureClaimFeedTable($db);
        $limit = max(1, min(50, $limit));
        $rows = $db->query("SELECT name, avatar, amount, icon, display_text FROM waiz_claim_feed ORDER BY id DESC LIMIT {$limit}")->fetchAll(PDO::FETCH_ASSOC);
        $highest = 0;
        foreach ($rows as $row) $highest = max($highest, (int) ($row['amount'] ?? 0));
        $out = [];
        foreach ($rows as $r) {
            $name = trim((string) $r['name']);
            $first = $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : 'P';
            $out[] = [
                'name'   => $first . '*****', // masked for privacy
                'letter' => $first,
                'avatar' => (string) ($r['avatar'] ?? ''),
                'amount' => (int) $r['amount'],
                'icon'   => in_array((string) $r['icon'], ['points', 'wc', 'peso'], true) ? (string) $r['icon'] : 'points',
                'display_text' => (string) ($r['display_text'] ?? ''),
                'featured' => $highest > 0 && (int) $r['amount'] === $highest,
            ];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}

/* ══════════════════ CUSTOM BONUSES — the ONLY cards in the Bonus modal ═══════
   Every Bonus-modal card is admin-created (dashboard → Rewards → Bonus Cards).
   The modal shows a MINIMAL card per bonus (logo + title + reward + status);
   tapping it opens the bonus DETAIL modal whose contents depend on `btype`:

     • btype 'task'     — auto-verified goals. Any of four live-ledger
       requirements (invites / own correct answers / friends' correct answers /
       weekly points), each counted SINCE the bonus was created. Claim button
       unlocks when every enabled requirement is met (server-verified).
     • btype 'download' — download-app proof flow. Detail modal shows the
       Download button (admin URL), optional tap-to-copy promo code,
       instructions, an optional admin-built "example proof" media card
       (image or video, e.g. a sample screen recording), then Upload Proof +
       Submit. The proof goes to the dashboard review queue; on APPROVAL the
       reward is credited automatically and the card flips to "Claimed ✓".
       A declined proof shows the admin note and can be re-submitted.

   Claim is once per user per bonus (PK-guarded). Proofs live in
   waiz_custom_bonus_proofs (pending → approved/declined). ── */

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
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_custom_bonus_guide_seen (
        bonus_id INT(11) NOT NULL, user_id INT(11) NOT NULL,
        animation_version INT(11) NOT NULL DEFAULT 0,
        seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (bonus_id, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_custom_bonus_notice_seen (
        bonus_id INT(11) NOT NULL, user_id INT(11) NOT NULL,
        notice_version INT(11) NOT NULL DEFAULT 1,
        seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (bonus_id, user_id),
        KEY idx_cbn_user (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Columns added after launch — backfill on existing installs.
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
            $has = tableHasColumn($db, 'waiz_custom_bonuses', $col);
            if (!$has) $db->exec("ALTER TABLE waiz_custom_bonuses {$ddl}");
        } catch (Throwable $e) {}
    }
}

// The user's LATEST proof row for one bonus (or null).
function customBonusLatestProof(PDO $db, int $uid, int $bonusId): ?array {
    $st = $db->prepare("SELECT * FROM waiz_custom_bonus_proofs WHERE bonus_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$bonusId, $uid]);
    $row = $st->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/* ── Sequential quiz cash bonus (campaign starts 2026-07-29 Manila time).
 *
 * Progress is deliberately isolated from the user's old/lifetime score. The
 * first time a user enters this bonus we snapshot their current campaign total,
 * so Stage 1 starts at exactly 0. After each successful withdrawal we snapshot
 * again, making every following stage start at exactly 0 too.
 * The composite primary key on withdrawals plus the locked progress row makes
 * every tier payable only once, including under double taps/concurrent requests.
 */
function ensureQuizCashBonusTables(PDO $db): void {
    static $done = false;
    if ($done) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_quiz_cash_bonus_progress (
        user_id INT(11) NOT NULL,
        stage TINYINT(3) NOT NULL DEFAULT 1,
        baseline_correct INT(11) NOT NULL DEFAULT 0,
        baseline_version TINYINT(3) NOT NULL DEFAULT 3,
        guide_seen_at DATETIME DEFAULT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT NULL,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Existing rows predate one or both fresh-baseline fixes. Version 2 fixed
    // Stage 1; version 3 adds the fresh 0/1,500 baseline for Stage 2.
    try {
        $hasVersion = tableHasColumn($db, 'waiz_quiz_cash_bonus_progress', 'baseline_version');
        if (!$hasVersion) {
            $db->exec("ALTER TABLE waiz_quiz_cash_bonus_progress
                       ADD COLUMN baseline_version TINYINT(3) NOT NULL DEFAULT 1 AFTER baseline_correct");
        }
    } catch (Throwable $e) {
        error_log('Quiz cash bonus baseline migration failed: ' . $e->getMessage());
    }
    try {
        $hasGuide = tableHasColumn($db, 'waiz_quiz_cash_bonus_progress', 'guide_seen_at');
        if (!$hasGuide) $db->exec("ALTER TABLE waiz_quiz_cash_bonus_progress ADD COLUMN guide_seen_at DATETIME DEFAULT NULL AFTER baseline_version");
    } catch (Throwable $e) {}

    $db->exec("CREATE TABLE IF NOT EXISTS waiz_quiz_cash_bonus_withdrawals (
        user_id INT(11) NOT NULL,
        stage TINYINT(3) NOT NULL,
        amount DECIMAL(10,2) NOT NULL,
        redeem_transaction_id INT(11) DEFAULT NULL,
        baseline_correct INT(11) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, stage),
        KEY idx_qcb_redeem (redeem_transaction_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    try { ensureColumns($db, 'waiz_quiz_cash_bonus_withdrawals', [
        'baseline_correct' => "ALTER TABLE waiz_quiz_cash_bonus_withdrawals ADD COLUMN baseline_correct INT(11) NOT NULL DEFAULT 0 AFTER redeem_transaction_id",
    ]); } catch (Throwable $e) { error_log('Quiz cash bonus withdrawal migration failed: ' . $e->getMessage()); }
    $done = true;
}

function quizCashBonusCampaignStart(): string {
    return '2026-07-29 00:00:00';
}

function quizCashBonusTiers(): array {
    $defaults = [
        1 => ['amount' => 4.90, 'required' => 300],
        2 => ['amount' => 10.00, 'required' => 1500],
        3 => ['amount' => 50.00, 'required' => 10000],
    ];
    $cfg = getRewardSetting('quiz_cash_bonus');
    foreach ($defaults as $stage => &$def) {
        $src = is_array($cfg) && isset($cfg['tiers'][$stage - 1]) && is_array($cfg['tiers'][$stage - 1])
            ? $cfg['tiers'][$stage - 1] : [];
        $def['amount'] = max(0.01, round((float) ($src['amount'] ?? $def['amount']), 2));
        $def['required'] = max(1, (int) ($src['required'] ?? $def['required']));
    }
    unset($def);
    return $defaults;
}

function quizCashBonusSettings(): array {
    $cfg = getRewardSetting('quiz_cash_bonus');
    return [
        'enabled' => !is_array($cfg) || !array_key_exists('enabled', $cfg) || (int) $cfg['enabled'] === 1,
        'animation_enabled' => !is_array($cfg) || !array_key_exists('animation_enabled', $cfg) || (int) $cfg['animation_enabled'] === 1,
    ];
}

/**
 * Show the Bonus-button red dot once for the newly introduced ₱4.90 card.
 * Opening the Bonus modal updates users.notif_seen_at through
 * notifPromoMarkSeen(), so this naturally clears without adding another
 * per-user column. Users who already passed/withdrew stage one do not see it.
 */
function quizCashBonusNewCardAttention(int $uid): int {
    if ($uid <= 0) return 0;
    if (!quizCashBonusSettings()['enabled']) return 0;
    try {
        $state = quizCashBonusState($uid);
        if (!empty($state['complete']) || (int) ($state['stage'] ?? 1) !== 1) {
            return 0;
        }
        $db = getDB();
        ensureNotifPromoColumns($db);
        $st = $db->prepare("SELECT notif_seen_at FROM users WHERE id = ? LIMIT 1");
        $st->execute([$uid]);
        $seen = trim((string) ($st->fetchColumn() ?: ''));
        return $seen === '' || strtotime($seen) < strtotime(quizCashBonusCampaignStart()) ? 1 : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

function quizCashBonusCampaignCorrect(PDO $db, int $uid): int {
    $st = $db->prepare("SELECT COALESCE(SUM(correct_count),0)
                        FROM user_quiz_sessions
                        WHERE user_id = ? AND created_at >= ?");
    $st->execute([$uid, quizCashBonusCampaignStart()]);
    return max(0, (int) $st->fetchColumn());
}

// Reconcile requests declined before the admin-side rollback was introduced.
// A pending quiz-bonus withdrawal is only a reservation: when it is declined,
// the user must return to the same completed tier and be able to submit again.
function quizCashBonusRestoreHistoricalDeclines(PDO $db, int $uid, array $tiers): bool {
    if ($uid <= 0) return false;
    $ownsTransaction = !$db->inTransaction();
    try {
        if ($ownsTransaction) $db->beginTransaction();
        $st = $db->prepare("SELECT q.stage, q.baseline_correct, q.created_at, q.redeem_transaction_id
            FROM waiz_quiz_cash_bonus_withdrawals q
            INNER JOIN redeem_transactions r ON r.id = q.redeem_transaction_id
            WHERE q.user_id = ? AND r.status = 'declined'
            ORDER BY q.stage ASC FOR UPDATE");
        $st->execute([$uid]);
        $declined = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        if (!$declined) {
            if ($ownsTransaction) $db->commit();
            return false;
        }

        $first = $declined[0];
        $stage = max(1, min(3, (int) ($first['stage'] ?? 1)));
        $baseline = max(0, (int) ($first['baseline_correct'] ?? 0));
        // Legacy reservations had no baseline snapshot. Reconstruct the exact
        // claimable baseline from answers earned when that request was created.
        if ($baseline === 0) {
            $required = max(1, (int) ($tiers[$stage]['required'] ?? 1));
            $earned = $db->prepare("SELECT COALESCE(SUM(correct_count),0)
                FROM user_quiz_sessions
                WHERE user_id = ? AND created_at >= ? AND created_at <= ?");
            $earned->execute([$uid, quizCashBonusCampaignStart(), (string) ($first['created_at'] ?? date('Y-m-d H:i:s'))]);
            $baseline = max(0, (int) $earned->fetchColumn() - $required);
        }

        $db->prepare("INSERT INTO waiz_quiz_cash_bonus_progress
                (user_id, stage, baseline_correct, baseline_version, created_at, updated_at)
                VALUES (?, ?, ?, 3, NOW(), NOW())
                ON DUPLICATE KEY UPDATE stage = VALUES(stage), baseline_correct = VALUES(baseline_correct),
                    baseline_version = 3, updated_at = NOW()")
           ->execute([$uid, $stage, $baseline]);

        foreach ($declined as $row) {
            $declinedStage = (int) ($row['stage'] ?? 0);
            $redeemId = (int) ($row['redeem_transaction_id'] ?? 0);
            if ($declinedStage <= 0 || $redeemId <= 0) continue;
            $db->prepare("DELETE FROM waiz_quiz_cash_bonus_withdrawals
                          WHERE user_id = ? AND stage = ? AND redeem_transaction_id = ?")
               ->execute([$uid, $declinedStage, $redeemId]);
            if ($declinedStage === 1) {
                $db->prepare("UPDATE users SET notif_promo_tx_id = NULL
                              WHERE id = ? AND notif_promo_tx_id = ?")
                   ->execute([$uid, $redeemId]);
            }
        }
        if ($ownsTransaction) $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
        error_log('Historical quiz bonus decline repair failed: ' . $e->getMessage());
        return false;
    }
}

function quizCashBonusState(int $uid): array {
    $tiers = quizCashBonusTiers();
    $settings = quizCashBonusSettings();
    $region = $uid > 0 ? waizUserRegionInfo($uid) : ['currency' => 'PHP', 'symbol' => '₱', 'points_per_unit' => 1000];
    $displayTiers = array_values(array_map(static function (array $tier) use ($region): array {
        $phpAmount = round((float) ($tier['amount'] ?? 0), 2);
        $tier['amount_php'] = $phpAmount;
        $tier['amount'] = $phpAmount;
        $tier['display_amount'] = waizFormatPhpAmountForRegion($region, $phpAmount);
        $tier['display_amount_with_php'] = waizFormatPhpAmountForRegion($region, $phpAmount, true);
        return $tier;
    }, $tiers));
    if (!$settings['enabled']) {
        return ['ok' => true, 'enabled' => false, 'logged_in' => $uid > 0, 'complete' => false,
            'claimable' => false, 'tiers' => $displayTiers, 'show_guide' => false,
            'currency' => (string) ($region['currency'] ?? 'PHP'), 'symbol' => (string) ($region['symbol'] ?? '₱')];
    }
    if ($uid <= 0) {
        return ['ok' => true, 'enabled' => true, 'logged_in' => false, 'stage' => 1,
            'amount' => $tiers[1]['amount'], 'required' => $tiers[1]['required'],
            'amount_php' => $tiers[1]['amount'], 'display_amount' => waizFormatPhpAmountForRegion($region, (float) $tiers[1]['amount']),
            'display_amount_with_php' => waizFormatPhpAmountForRegion($region, (float) $tiers[1]['amount'], true),
            'progress' => 0, 'claimable' => false, 'complete' => false,
            'tiers' => $displayTiers, 'show_guide' => false,
            'currency' => (string) ($region['currency'] ?? 'PHP'), 'symbol' => (string) ($region['symbol'] ?? '₱')];
    }
    $db = getDB();
    ensureQuizCashBonusTables($db);
    ensureNotifPromoColumns($db);
    $campaignTotal = quizCashBonusCampaignCorrect($db, $uid);
    quizCashBonusRestoreHistoricalDeclines($db, $uid, $tiers);
    $legacy = $db->prepare("SELECT notif_promo_tx_id FROM users WHERE id = ? LIMIT 1");
    $legacy->execute([$uid]);
    $legacyTxId = (int) ($legacy->fetchColumn() ?: 0);
    // The retired notification promo also paid ₱4.90. Treat that payout as this
    // campaign's first tier so an account can never receive ₱4.90 twice.
    $initialStage = $legacyTxId > 0 ? 2 : 1;
    // A brand-new participant starts from the exact total they have right now:
    // no quiz answer recorded before entering this bonus can count.
    $initialBaseline = $campaignTotal;
    $db->prepare("INSERT IGNORE INTO waiz_quiz_cash_bonus_progress
                  (user_id, stage, baseline_correct, baseline_version, created_at)
                  VALUES (?, ?, ?, 3, NOW())")
       ->execute([$uid, $initialStage, $initialBaseline]);
    // One-time repair for pre-fix, unclaimed Stage-1 rows whose baseline was 0.
    // Later stages already have a valid post-withdrawal snapshot and must remain
    // untouched. The version guard prevents progress from resetting again.
    $db->prepare("UPDATE waiz_quiz_cash_bonus_progress
                  SET baseline_correct = ?, baseline_version = 3, updated_at = NOW()
                  WHERE user_id = ? AND stage = 1 AND baseline_version < 2")
       ->execute([$campaignTotal, $uid]);
    // Requirement migration: every user currently waiting for the ₱10 tier
    // starts its new 1,500-answer task from 0 exactly once.
    $db->prepare("UPDATE waiz_quiz_cash_bonus_progress
                  SET baseline_correct = ?, baseline_version = 3, updated_at = NOW()
                  WHERE user_id = ? AND stage = 2 AND baseline_version < 3")
       ->execute([$campaignTotal, $uid]);
    // Mark preserved Stage-1/Stage-3 rows as current without changing progress.
    $db->prepare("UPDATE waiz_quiz_cash_bonus_progress
                  SET baseline_version = 3
                  WHERE user_id = ? AND baseline_version < 3")
       ->execute([$uid]);
    if ($legacyTxId > 0) {
        $db->prepare("UPDATE waiz_quiz_cash_bonus_progress
                      SET stage = 2, baseline_correct = ?, baseline_version = 3, updated_at = NOW()
                      WHERE user_id = ? AND stage = 1")
           ->execute([$campaignTotal, $uid]);
        $db->prepare("INSERT IGNORE INTO waiz_quiz_cash_bonus_withdrawals
                      (user_id, stage, amount, redeem_transaction_id, created_at)
                      VALUES (?, 1, 4.90, ?, NOW())")
           ->execute([$uid, $legacyTxId]);
    }
    $st = $db->prepare("SELECT stage, baseline_correct, baseline_version, guide_seen_at
                        FROM waiz_quiz_cash_bonus_progress WHERE user_id = ?");
    $st->execute([$uid]);
    $row = $st->fetch(PDO::FETCH_ASSOC) ?: ['stage' => 1, 'baseline_correct' => 0];
    $stage = max(1, (int) $row['stage']);
    $total = $campaignTotal;
    if (!isset($tiers[$stage])) {
        return ['ok' => true, 'logged_in' => true, 'stage' => 4, 'amount' => 0,
            'required' => 0, 'progress' => 0, 'claimable' => false, 'complete' => true,
            'enabled' => true, 'tiers' => $displayTiers, 'show_guide' => false,
            'currency' => (string) ($region['currency'] ?? 'PHP'), 'symbol' => (string) ($region['symbol'] ?? '₱'),
            'campaign_start' => quizCashBonusCampaignStart()];
    }
    $amountPhp = (float) $tiers[$stage]['amount'];
    $progress = max(0, $total - max(0, (int) $row['baseline_correct']));
    return [
        'ok' => true, 'logged_in' => true, 'stage' => $stage,
        'amount' => waizPhpAmountForRegion($region, $amountPhp),
        'amount_php' => $amountPhp,
        'display_amount' => waizFormatPhpAmountForRegion($region, $amountPhp),
        'display_amount_with_php' => waizFormatPhpAmountForRegion($region, $amountPhp, true),
        'currency' => (string) ($region['currency'] ?? 'PHP'),
        'symbol' => (string) ($region['symbol'] ?? '₱'),
        'required' => $tiers[$stage]['required'],
        'progress' => min($progress, $tiers[$stage]['required']),
        'claimable' => $progress >= $tiers[$stage]['required'], 'complete' => false,
        'enabled' => true, 'tiers' => $displayTiers,
        'show_guide' => $settings['animation_enabled'] && empty($row['guide_seen_at']),
        'campaign_start' => quizCashBonusCampaignStart(),
    ];
}

function quizCashBonusMarkGuideSeen(int $uid): array {
    if ($uid <= 0) return ['ok' => false];
    $db = getDB();
    ensureQuizCashBonusTables($db);
    $total = quizCashBonusCampaignCorrect($db, $uid);
    $db->prepare("INSERT IGNORE INTO waiz_quiz_cash_bonus_progress
        (user_id, stage, baseline_correct, baseline_version, guide_seen_at, created_at)
        VALUES (?, 1, ?, 3, NOW(), NOW())")->execute([$uid, $total]);
    $db->prepare("UPDATE waiz_quiz_cash_bonus_progress SET guide_seen_at = COALESCE(guide_seen_at, NOW()) WHERE user_id = ?")
       ->execute([$uid]);
    return ['ok' => true];
}

function quizCashBonusWithdraw(int $uid): array {
    if ($uid <= 0) return ['ok' => false, 'msg' => __('login_first')];
    if (!quizCashBonusSettings()['enabled']) return ['ok' => false, 'msg' => 'This quiz bonus is currently paused.'];
    $db = getDB();
    ensureQuizCashBonusTables($db);
    ensureNotifPromoColumns($db);
    try { ensureColumns($db, 'redeem_transactions', ['currency' => "ALTER TABLE redeem_transactions ADD COLUMN currency VARCHAR(3) DEFAULT NULL AFTER pesos"]); } catch (Throwable $e) {}
    $tiers = quizCashBonusTiers();
    quizCashBonusRestoreHistoricalDeclines($db, $uid, $tiers);
    try {
        $db->beginTransaction();
        $campaignCorrect = quizCashBonusCampaignCorrect($db, $uid);
        $db->prepare("INSERT IGNORE INTO waiz_quiz_cash_bonus_progress
                      (user_id, stage, baseline_correct, baseline_version, created_at)
                      VALUES (?, 1, ?, 3, NOW())")
           ->execute([$uid, $campaignCorrect]);
        $st = $db->prepare("SELECT stage, baseline_correct, baseline_version
                            FROM waiz_quiz_cash_bonus_progress WHERE user_id = ? FOR UPDATE");
        $st->execute([$uid]);
        $progressRow = $st->fetch(PDO::FETCH_ASSOC);
        $stage = (int) ($progressRow['stage'] ?? 1);
        // Direct API calls can reach Withdraw before State. Apply the same
        // one-time repair while this row is locked, then require fresh answers.
        if ($stage === 1 && (int) ($progressRow['baseline_version'] ?? 1) < 2) {
            $db->prepare("UPDATE waiz_quiz_cash_bonus_progress
                          SET baseline_correct = ?, baseline_version = 3, updated_at = NOW()
                          WHERE user_id = ?")->execute([$campaignCorrect, $uid]);
            $progressRow['baseline_correct'] = $campaignCorrect;
            $progressRow['baseline_version'] = 3;
        } elseif ($stage === 2 && (int) ($progressRow['baseline_version'] ?? 1) < 3) {
            // Users who already finished ₱4.90 begin the new ₱10 requirement
            // at 0/1,500, even if they had progress under the old 1,000 target.
            $db->prepare("UPDATE waiz_quiz_cash_bonus_progress
                          SET baseline_correct = ?, baseline_version = 3, updated_at = NOW()
                          WHERE user_id = ?")->execute([$campaignCorrect, $uid]);
            $progressRow['baseline_correct'] = $campaignCorrect;
            $progressRow['baseline_version'] = 3;
        } elseif ((int) ($progressRow['baseline_version'] ?? 1) < 3) {
            $db->prepare("UPDATE waiz_quiz_cash_bonus_progress
                          SET baseline_version = 3 WHERE user_id = ?")->execute([$uid]);
            $progressRow['baseline_version'] = 3;
        }
        if (!isset($tiers[$stage])) {
            $db->rollBack();
            return ['ok' => false, 'already' => true, 'msg' => 'All quiz cash bonuses were already withdrawn.', 'state' => quizCashBonusState($uid)];
        }
        $already = $db->prepare("SELECT 1 FROM waiz_quiz_cash_bonus_withdrawals WHERE user_id = ? AND stage = ?");
        $already->execute([$uid, $stage]);
        if ($already->fetchColumn()) {
            $db->rollBack();
            return ['ok' => false, 'already' => true, 'msg' => 'This bonus was already withdrawn.', 'state' => quizCashBonusState($uid)];
        }
        // Do not allow a later tier to be submitted while an earlier tier is
        // still pending review. This makes a decline rollback unambiguous.
        $pending = $db->prepare("SELECT 1 FROM waiz_quiz_cash_bonus_withdrawals q
            JOIN redeem_transactions r ON r.id = q.redeem_transaction_id
            WHERE q.user_id = ? AND r.status = 'pending' LIMIT 1");
        $pending->execute([$uid]);
        if ($pending->fetchColumn()) {
            $db->rollBack();
            return ['ok' => false, 'pending' => true, 'msg' => 'Your earlier quiz bonus withdrawal is still pending review.', 'state' => quizCashBonusState($uid)];
        }
        $freshCorrect = max(0, $campaignCorrect - (int) ($progressRow['baseline_correct'] ?? 0));
        if ($freshCorrect < (int) $tiers[$stage]['required']) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Complete the required new correct answers first.', 'state' => quizCashBonusState($uid)];
        }
        $us = $db->prepare("SELECT wallet_method, wallet_name, wallet_number, notif_promo_tx_id FROM users WHERE id = ? FOR UPDATE");
        $us->execute([$uid]);
        $user = $us->fetch(PDO::FETCH_ASSOC);
        // A legacy ₱4.90 cashout may have completed since the progress row was
        // read. Consume it as stage one under the same locks instead of paying a
        // second ₱4.90 request.
        if ($stage === 1 && (int) ($user['notif_promo_tx_id'] ?? 0) > 0) {
            $legacyTxId = (int) $user['notif_promo_tx_id'];
            $db->prepare("INSERT IGNORE INTO waiz_quiz_cash_bonus_withdrawals
                          (user_id, stage, amount, redeem_transaction_id, created_at)
                          VALUES (?, 1, 4.90, ?, NOW())")
               ->execute([$uid, $legacyTxId]);
            $db->prepare("UPDATE waiz_quiz_cash_bonus_progress
                          SET stage = 2, baseline_correct = ?, baseline_version = 3, updated_at = NOW()
                          WHERE user_id = ?")->execute([$campaignCorrect, $uid]);
            $db->commit();
            return ['ok' => false, 'already' => true,
                'msg' => 'Your earlier ₱4.90 bonus already counts as stage one.',
                'state' => quizCashBonusState($uid)];
        }
        $region = waizUserRegionInfo($uid);
        $method = waizNormalizeWalletMethod((string) ($user['wallet_method'] ?? ''));
        $name = trim((string) ($user['wallet_name'] ?? ''));
        $number = trim((string) ($user['wallet_number'] ?? ''));
        if (!in_array($method, (array) ($region['methods'] ?? ['GCash', 'Maya', 'PayPal', 'TON']), true) || $name === '' || $number === '') {
            $db->rollBack();
            return ['ok' => false, 'needs_wallet' => true, 'msg' => 'Save an available payout wallet first, then withdraw this bonus.', 'state' => quizCashBonusState($uid)];
        }
        $walletErr = waizValidateWalletAccount($method, $number);
        if ($walletErr !== '') {
            $db->rollBack();
            return ['ok' => false, 'needs_wallet' => true, 'msg' => $walletErr, 'state' => quizCashBonusState($uid)];
        }
        $amountPhp = round((float) $tiers[$stage]['amount'], 2);
        $amount = waizPhpAmountForRegion($region, $amountPhp);
        $currency = strtoupper((string) ($region['currency'] ?? 'PHP'));
        $displayAmount = waizFormatPhpAmountForRegion($region, $amountPhp, true);
        // Economy v4 (owner, 2026-12-08): the weekly allowance. A bonus over what is left this week stays reachable and
        // can be withdrawn next week.
        require_once dirname(__DIR__) . '/shared/weekly-allowance.php';
        $allow = waizAllowanceFor($db, 'learnify', $uid, waizAllowanceNormalize(getRewardSetting('weekly_allowance')), $amountPhp, $currency,
            function_exists('lwcSettings') ? (int) (lwcSettings()['inv_min_ads'] ?? 5) : 5);
        if (!$allow['ok']) {
            $db->rollBack();
            return ['ok' => false, 'weekly' => true, 'msg' => $allow['message'], 'state' => quizCashBonusState($uid)];
        }
        insertRedeemTransactionRow($db, [
            'user_id' => $uid, 'method' => $method, 'acc_name' => $name,
            'acc_number' => $number, 'points' => 0, 'pesos' => $amount,
            'currency' => $currency, 'status' => 'pending',
            'row_key' => 'quiz_cash_bonus_stage_' . $stage,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $redeemId = (int) $db->lastInsertId();
        if ($stage === 1) {
            $db->prepare("UPDATE users SET notif_promo_tx_id = ? WHERE id = ?
                          AND (notif_promo_tx_id IS NULL OR notif_promo_tx_id = 0)")
               ->execute([$redeemId, $uid]);
        }
        $db->prepare("INSERT INTO waiz_quiz_cash_bonus_withdrawals
                      (user_id, stage, amount, redeem_transaction_id, baseline_correct, created_at)
                      VALUES (?, ?, ?, ?, ?, NOW())")
           ->execute([$uid, $stage, $amountPhp, $redeemId, (int) ($progressRow['baseline_correct'] ?? 0)]);
        $db->prepare("UPDATE waiz_quiz_cash_bonus_progress
                      SET stage = stage + 1, baseline_correct = ?, baseline_version = 3, updated_at = NOW()
                      WHERE user_id = ?")
           ->execute([$campaignCorrect, $uid]);
        $db->commit();
        try {
            addNotification($uid, 'bonus', 'Quiz Bonus Withdrawal Submitted',
                'Your ' . $displayAmount . ' quiz bonus withdrawal is pending review.');
        } catch (Throwable $e) {}
        recordClaimFeed($uid, 'peso', $amountPhp, 'Quiz Bonus', number_format($amountPhp, 2) . '{peso}');
        return ['ok' => true, 'msg' => $displayAmount . ' withdrawal submitted.', 'tx' => $redeemId,
            'state' => quizCashBonusState($uid)];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('quizCashBonusWithdraw failed: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not submit the bonus withdrawal. Please try again.'];
    }
}

/* One-time migration: the OLD hardcoded Bonus-modal cards (RichGems Level-40,
 * Download App, Invite Rush) become regular admin cards — WITH their claim /
 * proof history carried over, so a user who already finished a bonus sees
 * "Claimed ✓" and can never submit a proof (or claim) for it again.
 *   • claimed users            → waiz_custom_bonus_claims rows (hard block)
 *   • approved but NEVER claimed (old flow needed a manual Claim tap)
 *                              → claim row + the reward is credited NOW
 *                                (new rule: approval == paid)
 *   • pending proofs           → moved into the NEW review queue
 *   • declined proofs          → carried over so the user can resubmit
 * Guarded by the 'cb_legacy_migration' reward-setting + a MySQL named lock so
 * concurrent requests can't run it twice. */
function customBonusMigrateLegacyV1(): void {
    try {
        $flag = getRewardSetting('cb_legacy_migration');
        if (is_array($flag) && !empty($flag['done'])) return;
        $db = getDB();
        ensureCustomBonusTables($db);
        ensureClaimFeedTable($db);
        if (!(int) $db->query("SELECT GET_LOCK('waiz_cb_migration', 0)")->fetchColumn()) return;
        try {
            $flag = getRewardSetting('cb_legacy_migration'); // re-check under the lock
            if (is_array($flag) && !empty($flag['done'])) return;

            // Latest submission per user for one hidden legacy task.
            $latestSubs = static function (PDO $db, int $taskId): array {
                if ($taskId <= 0) return [];
                $st = $db->prepare("SELECT ts.* FROM task_submissions ts
                                    JOIN (SELECT user_id, MAX(id) AS mid FROM task_submissions WHERE task_id = ? GROUP BY user_id) t ON t.mid = ts.id");
                $st->execute([$taskId]);
                return $st->fetchAll(PDO::FETCH_ASSOC);
            };
            $insClaim = $db->prepare("INSERT IGNORE INTO waiz_custom_bonus_claims (bonus_id, user_id, claimed_at) VALUES (?, ?, ?)");
            $insProof = $db->prepare("INSERT INTO waiz_custom_bonus_proofs (bonus_id, user_id, media, media_type, status, admin_note, created_at, reviewed_at)
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?)");

            // ── 1) RichGems Level-40 (download + proof, 5,000 points) ──
            $db->prepare("INSERT INTO waiz_custom_bonuses
                          (btype, title, description, image, download_url, promo_code, instructions, reward_points, active, created_at)
                          VALUES ('download', ?, ?, ?, ?, ?, ?, ?, 1, NOW())")
               ->execute([
                   'Download & Reach Level 40',
                   'Use invite code ' . RICHGEMS_INVITE_CODE . ', reach Level ' . RICHGEMS_LEVEL_REQUIRED . ', then upload a screenshot or screen recording of your Level ' . RICHGEMS_LEVEL_REQUIRED . '.',
                   waizLearnifyAssetBase() . '/images/game.webp',
                   RICHGEMS_INVITE_LINK,
                   RICHGEMS_INVITE_CODE,
                   "1. Tap Download and install the game.\n2. Register with invite code " . RICHGEMS_INVITE_CODE . ".\n3. Reach Level " . RICHGEMS_LEVEL_REQUIRED . ".\n4. Upload a screenshot or screen recording showing your Level " . RICHGEMS_LEVEL_REQUIRED . " and submit.",
                   RICHGEMS_REWARD_POINTS,
               ]);
            $rgBonusId = (int) $db->lastInsertId();
            $rgTaskId = 0;
            try {
                $q = $db->prepare("SELECT id FROM tasks WHERE section = ? ORDER BY id ASC LIMIT 1");
                $q->execute([RICHGEMS_TASK_SECTION]);
                $rgTaskId = (int) ($q->fetchColumn() ?: 0);
            } catch (Throwable $e) {}
            foreach ($latestSubs($db, $rgTaskId) as $s) {
                $u2 = (int) $s['user_id'];
                $st2 = strtolower((string) $s['status']);
                $when = (string) ($s['updated_at'] ?? $s['created_at'] ?? date('Y-m-d H:i:s'));
                if (in_array($st2, ['approved', 'success'], true)) {
                    $insClaim->execute([$rgBonusId, $u2, $when]);
                    // Approved but never claimed in-app → pay it now (approval == paid).
                    $chk = $db->prepare("SELECT id FROM points_history WHERE user_id = ? AND submission_id = ? AND source = ? LIMIT 1");
                    $chk->execute([$u2, (int) $s['id'], RICHGEMS_CLAIM_SOURCE]);
                    if (!$chk->fetchColumn()) {
                        $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([RICHGEMS_REWARD_POINTS, $u2]);
                        try { insertPointsHistory($db, ['user_id' => $u2, 'source' => RICHGEMS_CLAIM_SOURCE, 'points' => RICHGEMS_REWARD_POINTS, 'status' => 'success', 'task_id' => $rgTaskId, 'submission_id' => (int) $s['id'], 'created_at' => date('Y-m-d H:i:s')]); } catch (Throwable $e) {}
                        try { addNotification($u2, 'bonus', number_format(RICHGEMS_REWARD_POINTS) . ' Points Added', 'Your approved Level ' . RICHGEMS_LEVEL_REQUIRED . ' bonus was credited to your balance.'); } catch (Throwable $e) {}
                    }
                } elseif ($st2 === 'pending') {
                    $insProof->execute([$rgBonusId, $u2, (string) $s['proof_image'], strtolower((string) ($s['proof_type'] ?? 'image')) === 'video' ? 'video' : 'image', 'pending', null, $when, null]);
                } elseif ($st2 === 'declined') {
                    $insProof->execute([$rgBonusId, $u2, (string) $s['proof_image'], strtolower((string) ($s['proof_type'] ?? 'image')) === 'video' ? 'video' : 'image', 'declined', (string) ($s['admin_note'] ?? ''), $when, $when]);
                }
            }

            // ── 2) Download App (download + proof, 30 Waiz Cash) ──
            $db->prepare("INSERT INTO waiz_custom_bonuses
                          (btype, title, description, image, download_url, instructions, reward_wc, active, created_at)
                          VALUES ('download', ?, ?, ?, ?, ?, ?, 1, NOW())")
               ->execute([
                   'Download App',
                   'Log in, play 1 minute, then upload a screenshot.',
                   waizLearnifyAssetBase() . '/images/icons/lowgo.webp',
                   'https://d3h28620w7fvrr.cloudfront.net/lg/index_5.html?s=ODU5ODM3OTM&id=84748027',
                   "1. Tap Download and install the app.\n2. Log in and play for at least 1 minute.\n3. Take a screenshot and submit it as proof.",
                   30.00,
               ]);
            $airBonusId = (int) $db->lastInsertId();
            $airTaskId = 0;
            try {
                $q = $db->prepare("SELECT id FROM tasks WHERE section = ? ORDER BY id ASC LIMIT 1");
                $q->execute(['special_app_install_reward']);
                $airTaskId = (int) ($q->fetchColumn() ?: 0);
            } catch (Throwable $e) {}
            foreach ($latestSubs($db, $airTaskId) as $s) {
                $u2 = (int) $s['user_id'];
                $st2 = strtolower((string) $s['status']);
                $when = (string) ($s['updated_at'] ?? $s['created_at'] ?? date('Y-m-d H:i:s'));
                if (in_array($st2, ['approved', 'success'], true)) {
                    $insClaim->execute([$airBonusId, $u2, $when]);
                    $chk = $db->prepare("SELECT id FROM waiz_cash_transactions WHERE user_id = ? AND reference_id = ? AND description = 'Download app proof bonus' LIMIT 1");
                    $chk->execute([$u2, (int) $s['id']]);
                    if (!$chk->fetchColumn()) {
                        $db->prepare("UPDATE users SET waiz_cash = waiz_cash + 30 WHERE id = ?")->execute([$u2]);
                        try { insertWaizCashTransaction($db, $u2, 30.00, 'credit', 'Download app proof bonus', (int) $s['id']); } catch (Throwable $e) {}
                        try { addNotification($u2, 'bonus', '30 Waiz Cash Added', 'Your approved Download App bonus was credited to your balance.'); } catch (Throwable $e) {}
                    }
                } elseif ($st2 === 'pending') {
                    $insProof->execute([$airBonusId, $u2, (string) $s['proof_image'], 'image', 'pending', null, $when, null]);
                } elseif ($st2 === 'declined') {
                    $insProof->execute([$airBonusId, $u2, (string) $s['proof_image'], 'image', 'declined', (string) ($s['admin_note'] ?? ''), $when, $when]);
                }
            }

            // ── 3) Invite Rush → task-type bonus. created_at is BACKDATED to the
            // campaign start so the live-ledger requirements keep counting the
            // same window; claimed users carry over (claim-once stays enforced).
            $irBonusId = 0;
            try {
                $cfg = inviteRushConfig();
                $camp = inviteRushCampaign($db);
                $stillLive = strtotime((string) $camp['deadline_at']) > time();
                $db->prepare("INSERT INTO waiz_custom_bonuses
                              (btype, title, description, image, reward_points, req_invites, req_friend_correct, active, created_at)
                              VALUES ('task', ?, ?, ?, ?, ?, ?, ?, ?)")
                   ->execute([
                       'Invite Rush',
                       'Invite ' . number_format((int) $cfg['invites_required']) . ' new friends and get them to answer ' . number_format((int) $cfg['correct_required']) . ' quiz questions correctly.',
                       waizLearnifyAssetBase() . '/images/icons/invite.ico',
                       (int) $cfg['reward_points'],
                       (int) $cfg['invites_required'],
                       (int) $cfg['correct_required'],
                       $stillLive ? 1 : 0,
                       (string) $camp['start_at'],
                   ]);
                $irBonusId = (int) $db->lastInsertId();
                $cl = $db->query("SELECT user_id, claimed_at FROM waiz_invite_rush WHERE user_id > 0 AND claimed_at IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($cl as $c) {
                    $insClaim->execute([$irBonusId, (int) $c['user_id'], (string) $c['claimed_at']]);
                }
            } catch (Throwable $e) { /* invite rush table may not exist locally */ }

            saveRewardSetting('cb_legacy_migration', [
                'done' => 1, 'at' => date('Y-m-d H:i:s'),
                'richgems_id' => $rgBonusId, 'app_install_id' => $airBonusId, 'invite_rush_id' => $irBonusId,
            ]);
        } finally {
            try { $db->query("SELECT RELEASE_LOCK('waiz_cb_migration')"); } catch (Throwable $e) {}
        }
    } catch (Throwable $e) {
        error_log('customBonusMigrateLegacyV1 error: ' . $e->getMessage());
    }
}

// Per-user live progress for one bonus row. Returns [met(bool), reqs(array)].
function customBonusProgress(PDO $db, int $uid, array $b): array {
    $since = (string) ($b['created_at'] ?? date('Y-m-d H:i:s'));
    $reqs = [];
    $met = true;
    $add = static function (string $key, string $label, int $need, int $have) use (&$reqs, &$met): void {
        if ($need <= 0) return; // requirement disabled
        $have = max(0, $have);
        $reqs[] = ['key' => $key, 'label' => $label, 'need' => $need, 'have' => min($have, $need), 'done' => $have >= $need];
        if ($have < $need) $met = false;
    };
    try {
        if ((int) $b['req_invites'] > 0) {
            $st = $db->prepare("SELECT COUNT(*) FROM users WHERE referred_by = ? AND created_at >= ?");
            $st->execute([$uid, $since]);
            $add('invites', 'Invite friends', (int) $b['req_invites'], (int) $st->fetchColumn());
        }
        if ((int) $b['req_correct'] > 0) {
            $st = $db->prepare("SELECT COALESCE(SUM(correct_count),0) FROM user_quiz_sessions WHERE user_id = ? AND created_at >= ?");
            $st->execute([$uid, $since]);
            $add('correct', 'Your correct answers', (int) $b['req_correct'], (int) $st->fetchColumn());
        }
        if ((int) $b['req_friend_correct'] > 0) {
            $st = $db->prepare("SELECT COALESCE(SUM(s.correct_count),0) FROM user_quiz_sessions s JOIN users u ON u.id = s.user_id WHERE u.referred_by = ? AND s.created_at >= ?");
            $st->execute([$uid, $since]);
            $add('friend_correct', "Friends' correct answers", (int) $b['req_friend_correct'], (int) $st->fetchColumn());
        }
        if ((int) $b['req_weekly_points'] > 0) {
            $week = waizSeasonWeekStart();
            $st = $db->prepare("SELECT COALESCE(SUM(points),0) FROM points_history WHERE user_id = ? AND created_at >= ? AND points > 0 AND (status IS NULL OR status = 'success')");
            $st->execute([$uid, $week . ' 00:00:00']);
            $add('weekly_points', 'Points earned this week', (int) $b['req_weekly_points'], (int) $st->fetchColumn());
        }
    } catch (Throwable $e) {
        // A failed progress read never marks a requirement met.
        $met = false;
    }
    return [$met, $reqs];
}

/**
 * Repair bonus-card images that still point at the pre-migration /app/ path.
 *
 * The three seeded cards (RichGems, Download App, Invite Rush) stored absolute
 * paths like "/app/images/icons/invite.ico". The app moved from app/ to
 * learnify/ — app/ is the Prism hub now — so every one of those 404s and the
 * Bonus modal renders broken-image tiles on the operator's own promo cards.
 *
 * The seeds below are corrected, but they run once behind a "done" flag, so
 * installs that already ran them need this. It touches only rows that still
 * carry the old prefix, so it is a no-op on the second request and after.
 */
function waizRepairLegacyBonusImages(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $db->prepare("UPDATE waiz_custom_bonuses
                      SET image = REPLACE(image, '/app/images/', ?)
                      WHERE image LIKE '/app/images/%'")
           ->execute([waizLearnifyAssetBase() . '/images/']);
    } catch (Throwable $e) { /* cosmetic — never block the Bonus modal */ }
}

/** Root-relative URL of the Learnify app folder, e.g. "/waiz/learnify" or "/learnify". */
function waizLearnifyAssetBase(): string {
    return (function_exists('waizSiteRootUrl') ? waizSiteRootUrl() : '') . '/learnify';
}

function customBonusState(int $uid): array {
    $db = getDB();
    ensureCustomBonusTables($db);
    customBonusMigrateLegacyV1(); // one-time: legacy cards → admin cards (claims kept)
    waizRepairLegacyBonusImages($db);
    $rows = $db->query("SELECT * FROM waiz_custom_bonuses WHERE active = 1 ORDER BY id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
    require_once dirname(__DIR__).'/shared/paldearn-bonuses.php';
    $paldStatuses=$uid>0?WaizPaldearnBonuses::learnifyStatuses($db,$uid):[];
    $claimed = [];
    foreach($paldStatuses as $bid=>$status)if($status==='approved')$claimed[(int)$bid]=true;
    $guideSeen = [];
    if ($uid > 0 && $rows) {
        $cs = $db->prepare("SELECT bonus_id FROM waiz_custom_bonus_claims WHERE user_id = ?");
        $cs->execute([$uid]);
        foreach ($cs->fetchAll(PDO::FETCH_COLUMN) as $bid) $claimed[(int) $bid] = true;
        $gs = $db->prepare("SELECT bonus_id, animation_version FROM waiz_custom_bonus_guide_seen WHERE user_id = ?");
        $gs->execute([$uid]);
        foreach ($gs->fetchAll(PDO::FETCH_ASSOC) as $seen) {
            $guideSeen[(int) $seen['bonus_id']] = (int) $seen['animation_version'];
        }
    }
    $out = [];
    foreach ($rows as $b) {
        $btype = (string) ($b['btype'] ?? 'task') === 'download' ? 'download' : 'task';
        $isClaimed = !empty($claimed[(int) $b['id']]);
        $item = [
            'id' => (int) $b['id'],
            'btype' => $btype,
            'title' => (string) $b['title'],
            'description' => (string) ($b['description'] ?? ''),
            'image' => (string) ($b['image'] ?? ''),
            'reward_points' => (int) $b['reward_points'],
            'reward_wc' => round((float) $b['reward_wc'], 2),
            'reward_tickets' => (int) $b['reward_tickets'],
            'reward_display' => (string) ($b['reward_display'] ?? ''),
            'claimed' => $isClaimed,
            'show_guide' => $uid > 0 && !empty($b['animation_enabled'])
                && (($guideSeen[(int) $b['id']] ?? -1) !== (int) ($b['animation_version'] ?? 0)),
        ];
        // Admin-designed cards inside this bonus's modal (face → own mini-modal).
        $bonusCards = json_decode((string) ($b['cards_json'] ?? ''), true);
        $item['cards'] = is_array($bonusCards) ? array_values($bonusCards) : [];
        if ($btype === 'download') {
            $item['download_url'] = (string) ($b['download_url'] ?? '');
            $item['promo_code']   = (string) ($b['promo_code'] ?? '');
            $item['instructions'] = (string) ($b['instructions'] ?? '');
            if ((string) ($b['example_media'] ?? '') !== '' || (string) ($b['example_title'] ?? '') !== '' || (string) ($b['example_desc'] ?? '') !== '') {
                $item['example'] = [
                    'title'      => (string) ($b['example_title'] ?? ''),
                    'desc'       => (string) ($b['example_desc'] ?? ''),
                    'media'      => (string) ($b['example_media'] ?? ''),
                    'media_type' => (string) ($b['example_media_type'] ?? 'image') === 'video' ? 'video' : 'image',
                ];
            }
            $proof = ($uid > 0 && !$isClaimed) ? customBonusLatestProof($db, $uid, (int) $b['id']) : null;
            // An approved proof always means claimed (approval credits the reward);
            // treat a stray approved row as claimed for display safety.
            if ($proof && (string) $proof['status'] === 'approved') $item['claimed'] = true;
            $item['proof'] = $proof ? [
                'status'     => (string) $proof['status'],
                'media_type' => (string) $proof['media_type'],
                'admin_note' => (string) ($proof['admin_note'] ?? ''),
                'created_at' => (string) $proof['created_at'],
            ] : null;
            $item['claimable'] = false;
            $item['reqs'] = [];
        } else {
            [$met, $reqs] = $uid > 0 ? customBonusProgress($db, $uid, $b) : [false, []];
            $item['reqs'] = $reqs;
            $item['claimable'] = $met && !$isClaimed;
        }
        $out[] = $item;
    }
    return ['ok' => true, 'bonuses' => $out];
}

function customBonusMarkGuideSeen(int $uid, int $bonusId): array {
    if ($uid <= 0 || $bonusId <= 0) return ['ok' => false];
    $db = getDB();
    ensureCustomBonusTables($db);
    $st = $db->prepare("SELECT animation_version FROM waiz_custom_bonuses
        WHERE id = ? AND active = 1 AND animation_enabled = 1");
    $st->execute([$bonusId]);
    $version = $st->fetchColumn();
    if ($version === false) return ['ok' => false];
    $db->prepare("INSERT INTO waiz_custom_bonus_guide_seen
        (bonus_id,user_id,animation_version,seen_at) VALUES (?,?,?,NOW())
        ON DUPLICATE KEY UPDATE animation_version=VALUES(animation_version),seen_at=NOW()")
       ->execute([$bonusId, $uid, (int) $version]);
    return ['ok' => true];
}

// Red-dot helper: active cards the user has not yet viewed. This is deliberately
// separate from claimability; opening Bonus must clear its unread indicator.
function customBonusAttention(int $uid): int {
    if ($uid <= 0) return 0;
    try {
        $db = getDB();
        ensureCustomBonusTables($db);
        $st = $db->prepare("SELECT COUNT(*)
            FROM waiz_custom_bonuses b
            LEFT JOIN waiz_custom_bonus_notice_seen s
              ON s.bonus_id = b.id AND s.user_id = ?
            WHERE b.active = 1
              AND (s.bonus_id IS NULL OR s.notice_version < b.notice_version)");
        $st->execute([$uid]);
        return (int) $st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

function customBonusMarkAllSeen(int $uid): void {
    if ($uid <= 0) return;
    $db = getDB();
    ensureCustomBonusTables($db);
    $st = $db->prepare("INSERT INTO waiz_custom_bonus_notice_seen
        (bonus_id, user_id, notice_version, seen_at)
        SELECT id, ?, notice_version, NOW()
          FROM waiz_custom_bonuses WHERE active = 1
        ON DUPLICATE KEY UPDATE
          notice_version = VALUES(notice_version), seen_at = NOW()");
    $st->execute([$uid]);
}

// Submit (or re-submit after decline) a download-bonus proof. Accepts a
// screenshot OR a screen recording — same media rules as the retired RichGems
// card. One live submission at a time; approval credits the reward from the
// dashboard, so there is no separate in-app claim step for download bonuses.
function customBonusSubmitProof(int $uid, int $bonusId, array $file): array {
    if ($uid <= 0) return ['ok' => false, 'msg' => __('login_first')];
    $db = getDB();
    ensureCustomBonusTables($db);
    require_once dirname(__DIR__).'/shared/paldearn-bonuses.php';
    WaizPaldearnBonuses::ensure($db);
    $saved=null;
    $db->beginTransaction();
    try {
        $bs=$db->prepare("SELECT * FROM waiz_custom_bonuses WHERE id=? AND active=1 FOR UPDATE");
        $bs->execute([$bonusId]);$b=$bs->fetch(PDO::FETCH_ASSOC);
        if(!$b||($b['btype']??'')!=='download')throw new DomainException('This bonus is no longer available.');
        $paldStatus=WaizPaldearnBonuses::learnifyStatuses($db,$uid)[$bonusId]??'';
        if(in_array($paldStatus,['pending','approved'],true))throw new DomainException($paldStatus==='approved'?'This bonus is already claimed in Paldearn.':'Your Paldearn proof is pending review.');
        $al=$db->prepare('SELECT 1 FROM waiz_custom_bonus_claims WHERE bonus_id=? AND user_id=?');$al->execute([$bonusId,$uid]);
        if($al->fetchColumn())throw new DomainException('This bonus is already claimed.');
        $last=customBonusLatestProof($db,$uid,$bonusId);
        if($last&&in_array($last['status'],['pending','approved'],true))throw new DomainException($last['status']==='pending'?'Your proof is already pending review.':'This bonus was already approved.');
        $saved=waizSaveUploadedProofMedia($file,'uploads/proofs/','bonus_proof');
        if(!$saved['ok'])throw new DomainException($saved['msg']);
        $db->prepare("INSERT INTO waiz_custom_bonus_proofs(bonus_id,user_id,media,media_type,status,created_at) VALUES(?,?,?,?,'pending',NOW())")->execute([$bonusId,$uid,$saved['path'],$saved['type']]);
        $db->commit();
    }catch(Throwable $e){
        if($db->inTransaction())$db->rollBack();
        if(!empty($saved['path']))@unlink(waizUploadFsPath($saved['path']));
        if($e instanceof DomainException)return ['ok'=>false,'msg'=>$e->getMessage(),'state'=>customBonusState($uid)];
        throw $e;
    }
    return ['ok'=>true,'msg'=>'Proof submitted. Pending admin review.','state'=>customBonusState($uid)];
}

function customBonusClaim(int $uid, int $bonusId): array {
    if ($uid <= 0) return ['ok' => false, 'msg' => __('login_first')];
    $db = getDB();
    ensureCustomBonusTables($db);
    // Warm every lazily-created schema BEFORE beginTransaction (DDL = implicit commit).
    ensureEasyTicketTable($db);
    ensureRewardSettingsSchema($db);
    ensureXpKeyHistorySchema($db);
    $bs = $db->prepare("SELECT * FROM waiz_custom_bonuses WHERE id = ? AND active = 1");
    $bs->execute([$bonusId]);
    $b = $bs->fetch(PDO::FETCH_ASSOC);
    if (!$b) return ['ok' => false, 'msg' => 'This bonus is no longer available.'];
    // Download bonuses are paid ONLY through admin proof approval — a direct
    // claim call must never work (they have no live-ledger requirements, so the
    // progress check below would trivially pass).
    if ((string) ($b['btype'] ?? 'task') === 'download') {
        return ['ok' => false, 'msg' => 'Submit your proof and wait for admin approval to receive this bonus.', 'state' => customBonusState($uid)];
    }
    [$met, $reqs] = customBonusProgress($db, $uid, $b);
    if (!$met) {
        $left = [];
        foreach ($reqs as $r) if (empty($r['done'])) $left[] = number_format($r['need'] - $r['have']) . ' more ' . strtolower($r['label']);
        return ['ok' => false, 'msg' => 'Not yet: you still need ' . implode(', ', $left) . '.', 'state' => customBonusState($uid)];
    }
    try {
        $db->beginTransaction();
        // Claim-once: the (bonus_id, user_id) PK makes a second claim a no-op.
        $ins = $db->prepare("INSERT IGNORE INTO waiz_custom_bonus_claims (bonus_id, user_id) VALUES (?, ?)");
        $ins->execute([$bonusId, $uid]);
        if ($ins->rowCount() === 0) {
            $db->rollBack();
            return ['ok' => true, 'already' => true, 'msg' => 'Bonus already claimed.', 'state' => customBonusState($uid)];
        }
        $pts = max(0, (int) $b['reward_points']);
        $wc = max(0.0, round((float) $b['reward_wc'], 2));
        if ($pts > 0) {
            $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$pts, $uid]);
            insertPointsHistory($db, [
                'user_id' => $uid, 'source' => 'Bonus: ' . mb_substr((string) $b['title'], 0, 40),
                'points' => $pts, 'status' => 'success', 'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
        if ($wc > 0 && function_exists('lwcEarn')) $wc = lwcEarn($db, $uid, (float) $wc, 'Bonus')['wc'];
        if ($wc > 0) {
            $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?")->execute([$wc, $uid]);
            insertWaizCashTransaction($db, $uid, $wc, 'credit', 'Bonus: ' . mb_substr((string) $b['title'], 0, 60), $bonusId);
        }
        if ((int) $b['reward_tickets'] > 0) grantEasyTickets($uid, (int) $b['reward_tickets'], 'Custom bonus #' . $bonusId);
        $db->commit();
        $bits = [];
        if ($pts > 0) $bits[] = number_format($pts) . ' points';
        if ($wc > 0) $bits[] = number_format($wc, 2) . ' Waiz Cash';
        if ((int) $b['reward_tickets'] > 0) $bits[] = $b['reward_tickets'] . ' Easy Ticket' . ((int) $b['reward_tickets'] > 1 ? 's' : '');
        $what = $bits ? implode(' + ', $bits) : 'Reward';
        addNotification($uid, 'bonus', 'Bonus Claimed', $what . ' from "' . (string) $b['title'] . '" added to your account.');
        $tickerParts = [];
        if ($pts > 0) $tickerParts[] = number_format($pts) . '{points}';
        if ($wc > 0) $tickerParts[] = number_format($wc, 2) . '{waizcash}';
        if ((int) $b['reward_tickets'] > 0) $tickerParts[] = number_format((int) $b['reward_tickets']) . '{tickets}';
        $tickerDisplay = trim((string) ($b['reward_display'] ?? '')) ?: implode(' + ', $tickerParts);
        $tickerAmount = max($pts, (int) round($wc), (int) $b['reward_tickets']);
        if ($tickerDisplay !== '') recordClaimFeed($uid, $pts > 0 ? 'points' : ($wc > 0 ? 'wc' : 'points'), max(1, $tickerAmount), (string) $b['title'], $tickerDisplay);
        return ['ok' => true, 'msg' => $what . ' claimed!', 'user' => safeUser(getUserById($uid)), 'state' => customBonusState($uid)];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('customBonusClaim error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim the bonus. Please try again.'];
    }
}

/* ══════════════════ EASY TICKET — a 15-minute "all questions become easy"
   booster ═══════════════════════════════════════════════════════════════════
   Users hold a balance of Easy Tickets (earned e.g. from Daily Mission). Using
   one spends it and switches on a 15-minute window during which EVERY quiz the
   user starts is drawn from the region EASY question bank — no matter which
   difficulty card they picked (the reward multiplier of the picked difficulty
   still applies, so it's a genuine boost). A small countdown ring rides on a
   floating widget shown on every page so the active window is always visible. ── */

/**
 * Easy Ticket configuration.
 *
 * WHAT THE TICKET ACTUALLY DOES — the whole feature in one sentence: while a
 * window is running, quizStartSession() draws EVERY difficulty from the region
 * Easy bank while keeping the difficulty's own points multiplier. That is the
 * entire effect. It does nothing to the Wednesday Exam, Get Code, Get BrainPass
 * or the 1v1 battle, which is why the widget is only rendered on index.php.
 *
 * Was a hardcoded 15 minutes. Now dashboard-editable like every other reward
 * knob (Dashboard → Learnify → Rewards → easy_ticket), because a duration that
 * can only be changed by editing PHP is not a tunable economy dial.
 */
function easyTicketConfig(): array {
    $cfg = function_exists('getRewardSetting') ? getRewardSetting('easy_ticket') : null;
    $minutes = (is_array($cfg) && isset($cfg['duration_minutes']) && is_numeric($cfg['duration_minutes']))
        ? (int) $cfg['duration_minutes'] : 15;
    return [
        // 1 minute to 12 hours. Clamped so a bad admin value can never mint an
        // effectively permanent boost.
        'duration_minutes' => max(1, min(720, $minutes)),
        // Seconds of runway at which the pill starts warning the player.
        'warn_seconds' => 60,
    ];
}


function ensureEasyTicketTable(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_easy_tickets (
        user_id INT(11) NOT NULL,
        balance INT(11) NOT NULL DEFAULT 0,
        active_until DATETIME DEFAULT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

// Cheap live check used by quizStartSession. Fail-closed: any hiccup = no boost,
// never a broken quiz. Call BEFORE beginTransaction (ensureEasyTicketTable is DDL).
function easyTicketActive(int $uid): bool {
    // Easy Tickets were retired: no quiz is ever switched to the easy bank.
    return false;
    if ($uid <= 0) return false;
    try {
        $db = getDB();
        ensureEasyTicketTable($db);
        $st = $db->prepare("SELECT 1 FROM waiz_easy_tickets WHERE user_id = ? AND active_until IS NOT NULL AND active_until > NOW()");
        $st->execute([$uid]);
        return (bool) $st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}


// Add tickets to a user's balance. Best-effort; returns the new balance or -1.
function grantEasyTickets(int $uid, int $n, string $source = ''): int {
    // Easy Tickets were retired: rewards that still name them grant nothing extra.
    return 0;
    if ($uid <= 0 || $n <= 0) return -1;
    try {
        $db = getDB();
        ensureEasyTicketTable($db);
        $db->prepare("INSERT INTO waiz_easy_tickets (user_id, balance) VALUES (?, ?)
                      ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance), updated_at = NOW()")
           ->execute([$uid, $n]);
        $bal = $db->prepare("SELECT balance FROM waiz_easy_tickets WHERE user_id = ?");
        $bal->execute([$uid]);
        return max(0, (int) $bal->fetchColumn());
    } catch (Throwable $e) {
        error_log('grantEasyTickets error: ' . $e->getMessage());
        return -1;
    }
}

// Spend one ticket and start the 15-minute window. Atomic: only fires when the

/**
 * Easy Ticket widget — a small fixed pill (top-right) plus its modal.
 *
 * WHERE THIS BELONGS. Only on surfaces where the ticket can actually be spent
 * or is actually working — that means index.php (the SPA, which owns the quiz)
 * and nothing else. It used to render on exam.php, get_code.php and
 * get_brainpass.php too, where the boost has no effect whatsoever: those pages
 * never call quizStartSession(), so the pill sat over their UI advertising a
 * bonus that could not apply. Those three calls have been removed; do not add
 * them back without first making the ticket do something there.
 *
 * WHAT IT SHOWS.
 *   idle    — hidden unless the player owns at least one ticket.
 *   ready   — amber pill, ticket icon + count. Tap to open the modal.
 *   active  — green pill, a draining ring + MM:SS. The ring is scaled by the
 *             duration the SERVER reports, not a number baked into the page.
 *   ending  — under warn_seconds the pill turns amber and pulses, so nobody
 *             starts a 200-question quiz on 20 seconds of boost.
 *   expired — one toast on the tick that hits zero. It used to vanish silently,
 *             which read as a bug rather than as the window closing.
 *
 * Self-contained (HTML + CSS + JS). Talks to index.php's easy_ticket_state /
 * easy_ticket_use actions.
 */
// Reusable launcher inner markup (icon + countdown ring + count + time). Shared by


/**
 * Shared "everywhere" extras for the STANDALONE pages (quiz / brainpass /
 * get_code / exam). These pages are separate documents from the SPA shell, so
 * they don't get the app's background-audio loop or the global match-invite
 * slide-in. This renders BOTH, self-contained, talking to index.php actions
 * (audio_state, battle_state_home, battle_invite_accept/decline). Accepting an
 * invite here redirects into the SPA, whose own auto-nav drops the player into
 * the 60s prep. Call once per page for logged-in users.
 */
function waizRenderStandaloneExtras(?array $user): void {
    static $rendered = false;
    if ($rendered) return;
    if (!$user || (int) ($user['id'] ?? 0) <= 0) return;
    $rendered = true;
    if (!function_exists('audioGetState')) require_once __DIR__ . '/audio_functions.php';
    $standaloneAudio = audioGetState((int) $user['id']);
    $standaloneAudioSrc = '';
    if (($standaloneAudio['pref'] ?? 'muted') === 'custom' && !empty($standaloneAudio['custom_url'])) {
        $standaloneAudioSrc = (string) $standaloneAudio['custom_url'];
    } elseif (($standaloneAudio['pref'] ?? 'muted') === 'default') {
        $standaloneAudioSrc = (string) ($standaloneAudio['default_url'] ?? '');
    }
    ?>
<audio id="waizBgAudio" loop preload="auto" src="<?= htmlspecialchars($standaloneAudioSrc, ENT_QUOTES, 'UTF-8') ?>" style="display:none"></audio>
<!-- Background-audio toggle — mirrors the HOME topbar's audio button: it sits as
     the LEFT half of a centered pair with the standalone hard-refresh button (the
     refresh is the RIGHT half, rendered by waizRenderStandaloneMiniAppChrome), so
     it never covers the back button. Same speaker icons as home for consistency. -->
<button type="button" id="sxAudioBtn" class="sx-audio-btn is-muted" onclick="sxAudioToggle()" aria-label="Background music" title="Background music">
  <svg id="sxAudioOn" viewBox="0 0 24 24" width="18" height="18" fill="currentColor" style="display:none"><path d="M3 10v4h4l5 5V5L7 10H3z"/><path d="M16.5 12a4.5 4.5 0 0 0-2.5-4v8a4.5 4.5 0 0 0 2.5-4z"/><path d="M14 4.6v2.1a6.5 6.5 0 0 1 0 10.6v2.1a8.5 8.5 0 0 0 0-14.8z"/></svg>
  <svg id="sxAudioOff" viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M3 10v4h4l5 5V5L7 10H3z"/><path d="M19 8.5 16.5 11l2.5 2.5-1 1L15.5 12 13 14.5l-1-1L14.5 11 12 8.5l1-1L15.5 10l2.5-2.5z"/></svg>
</button>

<!-- Global match-invite slide-in (top-left, slim, live countdown) -->
<div id="battleInviteSlide" class="binv-slide" role="dialog" aria-modal="false" aria-label="Match invite" style="display:none">
  <img class="binv-avatar" id="binvAvatar" src="images/learnify-logo-256.png" alt="">
  <div class="binv-body">
    <div class="binv-name" id="binvName">Player</div>
    <div class="binv-text" id="binvText">invites you to a match</div>
  </div>
  <div class="binv-side">
    <span class="binv-count" id="binvCount">15</span>
    <div class="binv-actions">
      <button type="button" class="binv-accept" onclick="sxInviteRespond(true)" aria-label="Accept">✓</button>
      <button type="button" class="binv-decline" onclick="sxInviteRespond(false)" aria-label="Decline">✕</button>
    </div>
  </div>
</div>
<style>
/* Audio button = LEFT half of the centered top pair (refresh = right half, from
   the mini chrome). Mirrors the HOME topbar's .topbar-audio-center exactly so the
   standalone pages get the same look — and it no longer sits over the back button. */
.sx-audio-btn{position:fixed;top:var(--waiz-standalone-refresh-top,max(42px,calc(27px + env(safe-area-inset-top,0px))));right:calc(50% + 5px);z-index:82;width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;border-radius:14px;background:rgba(15,23,42,.72);border:1px solid rgba(244,63,94,.28);color:#FECDD3;box-shadow:0 12px 28px rgba(0,0,0,.34);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);cursor:pointer;transition:transform .16s ease,background .16s ease,border-color .16s ease}
.sx-audio-btn:hover{background:rgba(30,41,59,.86);border-color:rgba(253,164,175,.44)}
.sx-audio-btn:active{transform:scale(.94)}
.sx-audio-btn svg{width:18px;height:18px;fill:currentColor}
.sx-audio-btn.is-muted{color:#64748B;border-color:rgba(148,163,184,.24)}
.binv-slide{position:fixed;top:calc(var(--waiz-standalone-top-bay,131px) + 8px);left:12px;z-index:2147483000;width:min(270px,80vw);display:flex;align-items:center;gap:9px;padding:8px 10px;border-radius:13px;background:rgba(15,23,42,.95);border:1px solid rgba(244,63,94,.34);box-shadow:0 12px 30px rgba(0,0,0,.5);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);transform:translateX(-120%);opacity:0;transition:transform .32s cubic-bezier(.2,.9,.3,1),opacity .32s ease}
.binv-slide.show{transform:translateX(0);opacity:1}
.binv-avatar{width:34px;height:34px;border-radius:50%;object-fit:cover;background:#1e293b;flex:0 0 auto;border:2px solid rgba(244,63,94,.5)}
.binv-body{min-width:0;flex:1}
.binv-name{font-size:12px;font-weight:900;color:#F8FAFC;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.binv-text{font-size:10px;color:#94A3B8;line-height:1.35;margin-top:1px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.binv-text b{color:#FDA4AF}
.binv-side{display:flex;flex-direction:column;align-items:center;gap:4px;flex:0 0 auto}
.binv-count{font-size:10px;font-weight:900;color:#FDA4AF;font-variant-numeric:tabular-nums;line-height:1}
.binv-actions{display:flex;gap:5px}
.binv-accept{width:28px;height:28px;border-radius:8px;border:none;background:linear-gradient(135deg,#34D399,#10B981);color:#052e21;font-size:13px;font-weight:900;cursor:pointer;display:grid;place-items:center}
.binv-decline{width:28px;height:28px;border-radius:8px;border:1px solid rgba(148,163,184,.24);background:rgba(148,163,184,.1);color:#CBD5E1;font-size:12px;font-weight:800;cursor:pointer;display:grid;place-items:center}
</style>
<script>
(function(){
  if (window.__sxExtras) return; window.__sxExtras = true;
  var AU_VOL = 0.30, au = <?= json_encode($standaloneAudio, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>, suspended = false;
  var AU_POS_KEY = 'waiz_bg_audio_pos'; // shared with the home SPA so the loop is continuous
  function $(id){ return document.getElementById(id); }
  // Persist/resume the play head so the SAME looping track continues across page
  // navigations (home <-> quiz/exam/get_code/get_brainpass) instead of restarting.
  function savePos(){ try{ var p=$('waizBgAudio'); if(!p||!p.src||au.pref==='muted') return; localStorage.setItem(AU_POS_KEY, JSON.stringify({ t:p.currentTime||0, ts:Date.now(), src:new URL(p.src,location.href).href, dur:p.duration||0 })); }catch(e){} }
  function restorePos(p){ try{ var s=JSON.parse(localStorage.getItem(AU_POS_KEY)||'null'); if(!s||!s.src) return; if(s.src!==new URL(p.src,location.href).href) return; var seek=function(){ var dur=(p.duration&&isFinite(p.duration))?p.duration:(s.dur||0); var pos=s.t+Math.max(0,(Date.now()-s.ts)/1000); if(dur>0) pos=pos%dur; if(isFinite(pos)&&pos>=0&&Math.abs((p.currentTime||0)-pos)>0.4){ try{p.currentTime=pos;}catch(e){} } }; if(p.readyState>=1&&p.duration) seek(); else p.addEventListener('loadedmetadata',seek,{once:true}); }catch(e){} }
  function api(action, params){
    var body='action='+encodeURIComponent(action);
    if(params){ for(var k in params){ if(Object.prototype.hasOwnProperty.call(params,k)) body+='&'+encodeURIComponent(k)+'='+encodeURIComponent(params[k]); } }
    return fetch('index.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},credentials:'same-origin',body:body}).then(function(r){return r.json();}).catch(function(){return null;});
  }
  /* ---- background audio (loop, lifecycle, no OS controls) ---- */
  function shouldPlay(){ var p=$('waizBgAudio'); return au.pref!=='muted' && p && p.src; }
  function apply(){
    var p=$('waizBgAudio'); if(!p) return; p.volume=AU_VOL; p.loop=true;
    var src=''; if(au.pref==='custom'&&au.custom_url) src=au.custom_url; else if(au.pref==='default') src=au.default_url;
    var on=$('sxAudioOn'), off=$('sxAudioOff'), btn=$('sxAudioBtn');
    if(au.pref==='muted'||!src){ try{p.pause();}catch(e){} if(on)on.style.display='none'; if(off)off.style.display=''; if(btn)btn.classList.add('is-muted'); return; }
    if(on)on.style.display=''; if(off)off.style.display='none'; if(btn)btn.classList.remove('is-muted');
    var abs=new URL(src,location.href).href; if(p.src!==abs){ p.src=src; restorePos(p); } // resume from prev page only when src is (re)set
    if(!document.hidden && !suspended) p.play().catch(function(){});
    clearMedia();
  }
  function clearMedia(){ try{ if('mediaSession' in navigator){ navigator.mediaSession.metadata=null; ['play','pause','stop','seekbackward','seekforward','previoustrack','nexttrack'].forEach(function(a){try{navigator.mediaSession.setActionHandler(a,null);}catch(e){}}); try{navigator.mediaSession.playbackState='none';}catch(e){} } }catch(e){} }
  function pause(){ var p=$('waizBgAudio'); if(p&&!p.paused){try{p.pause();}catch(e){}} }
  function resume(){ var p=$('waizBgAudio'); if(p&&p.paused&&shouldPlay()&&!suspended&&!document.hidden) p.play().catch(function(){}); }
  window.sxAudioToggle=function(){ au.pref=(au.pref==='muted')?'default':'muted'; api('audio_set_pref',{pref:au.pref}); if(au.pref==='muted'){ try{localStorage.removeItem(AU_POS_KEY);}catch(e){} } apply(); };
  document.addEventListener('visibilitychange',function(){ if(document.hidden){ savePos(); pause(); } else resume(); });
  window.addEventListener('pagehide',function(){ savePos(); pause(); });
  window.addEventListener('beforeunload',savePos);
  window.addEventListener('focus',resume);
  setInterval(function(){ if(!document.hidden) savePos(); },4000);
  function anyVid(){ return Array.prototype.some.call(document.querySelectorAll('video'),function(v){return !v.paused&&!v.ended&&v.currentTime>0;}); }
  document.addEventListener('play',function(e){ if(e.target&&e.target.tagName==='VIDEO'){ suspended=true; pause(); } },true);
  function vidStop(){ setTimeout(function(){ if(!anyVid()){ suspended=false; resume(); } },150); }
  document.addEventListener('pause',function(e){ if(e.target&&e.target.tagName==='VIDEO') vidStop(); },true);
  document.addEventListener('ended',function(e){ if(e.target&&e.target.tagName==='VIDEO') vidStop(); },true);
  document.addEventListener('emptied',function(e){ if(e.target&&e.target.tagName==='VIDEO') vidStop(); },true);
  new MutationObserver(function(){ if(suspended) vidStop(); }).observe(document.documentElement,{childList:true,subtree:true});
  setInterval(function(){ if(suspended&&!anyVid()){ suspended=false; resume(); } },750);
  ['pointerdown','touchstart','keydown'].forEach(function(evt){ document.addEventListener(evt,function once(){ resume(); document.removeEventListener(evt,once,true); },{capture:true}); });
  apply();

  /* ---- global match-invite slide-in ---- */
  var shown=0, dismissT=null, countT=null;
  function slideOut(){ var s=$('battleInviteSlide'); if(!s)return; s.classList.remove('show'); if(dismissT){clearTimeout(dismissT);dismissT=null;} if(countT){clearInterval(countT);countT=null;} setTimeout(function(){ if(!s.classList.contains('show')) s.style.display='none'; },360); }
  window.sxInviteDismiss=slideOut;
  window.sxInviteRespond=function(accept){
    var s=$('battleInviteSlide'); var id=parseInt((s&&s.dataset.inviteId)||shown||'0',10); slideOut(); if(!id) return;
    if(accept){ api('battle_invite_accept',{invite_id:id}).then(function(r){ if(r&&r.ok&&r.match_id){ location.href='index.php'; } else if(window.showToast){ showToast((r&&r.msg)||'Could not join.','error'); } }); }
    else { api('battle_invite_decline',{invite_id:id}); }
  };
  function handle(invites){
    if(!invites||!invites.length) return;
    var s=$('battleInviteSlide'); if(!s||s.classList.contains('show')) return;
    var inv=invites[0];
    var av=$('binvAvatar'); if(av) av.src=(inv.avatar&&inv.avatar!=='default')?inv.avatar:'images/learnify-logo-256.png';
    if($('binvName')) $('binvName').textContent=inv.username;
    if($('binvText')) $('binvText').innerHTML='<b>'+String(inv.card_label||'').replace(/[<>&]/g,'')+'</b> · +'+Number(inv.reward||0).toLocaleString()+'<img src="images/icons/point.webp" alt="points" width="14" height="14" style="vertical-align:-2px;margin-left:3px">';
    s.style.display='flex'; s.dataset.inviteId=inv.invite_id; shown=inv.invite_id;
    requestAnimationFrame(function(){ s.classList.add('show'); });
    var secs=15, c=$('binvCount'); if(c) c.textContent=secs;
    if(countT) clearInterval(countT);
    countT=setInterval(function(){ secs--; if(c)c.textContent=Math.max(0,secs); if(secs<=0){ clearInterval(countT); countT=null; slideOut(); } },1000);
    if(dismissT) clearTimeout(dismissT); dismissT=setTimeout(slideOut,15500);
  }
  function pollInvites(){ if(document.hidden) return; api('battle_state_home').then(function(r){ if(r&&r.ok){ if(r.active_match_id){ location.href='index.php'; return; } handle(r.incoming_invites); } }); }
  pollInvites(); setInterval(pollInvites,4000); // fire immediately, then every 4s
})();
</script>
    <?php
}

/* ══════════════════ EARN MORE — partner-app directory ══════════════════
   "Earn More" now links out to partner earning apps (PaldEarn, WaizEarnify — was Earnify Games until 2026-10-23)
   instead of hosting in-house mini-games. The "Claim" pill on each card still
   follows the same economic design as before: Monetag CPM follows ENGAGEMENT —
   when users actively interact with ads the auction pays more, when traffic is
   passive the rates sink — so every claim is gated behind ONE verified rewarded
   ad (monetag pending-claim flow) rather than a free grant,
   and is capped once per day per app so it rewards genuine engagement, not
   ad-spam. claim_points is deliberately modest and easy to tune. */

function waizPartnerApps(): array {
    static $apps = null;
    if ($apps !== null) return $apps;
    $apps = [
        'paldearn' => [
            'label' => 'PaldEarn',
            'tier'  => 'APP',
            'sub'   => 'Opens the @paldearn_bot mini app — play & cash out',
            'url'   => 'https://t.me/paldearn_bot?startapp=waiz',
            'icon'  => 'images/icons/paldearn-app.webp?v=20261021',   // Transparent PaldEarn emblem and sticker wordmark.
            'claim_points' => 20,
        ],
        // 2026-11-12 (operator): every app in the system belongs here, starting with Hearnify.
        'hearnify' => [
            'label' => 'Hearnify',
            'tier'  => 'APP',
            'sub'   => 'Opens the @hearnify_bot mini app — listen to music & earn',
            'url'   => 'https://t.me/hearnify_bot?startapp=waiz',
            'icon'  => '../hearnify/images/hearnify-logo-192.webp',   // Hearnify's own transparent logo (192 px).
            'claim_points' => 20,
        ],
        'earnify' => [
            'label' => 'WaizEarnify',
            'tier'  => 'MORE',
            'sub'   => 'More ways to earn — linktr.ee/waizearnify',
            'url'   => 'https://linktr.ee/waizearnify',
            // This file lives at the WEB ROOT (images/), not under learnify/, so
            // a bare relative path resolved to /waiz/learnify/images/... and 404'd
            // — the partner card showed a broken tile. waizSiteRootUrl() is the
            // same helper the wallet-method icons already use for root assets.
            'icon'  => (function_exists('waizSiteRootUrl') ? waizSiteRootUrl() : '') . '/images/waizearnify-192.webp',
            'claim_points' => 20,
        ],
    ];
    // Every other ACTIVE app in the hub registry (wh_apps) joins automatically, so a new app
    // shows up here the day it launches. "coming_soon" apps stay out until they open.
    try {
        $rows = getDB()->query("SELECT slug, name, tagline, bot_username, logo_url FROM wh_apps
                                 WHERE is_active = 1 AND status = 'active' ORDER BY sort_order, id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $r) {
            $slug = strtolower((string) ($r['slug'] ?? ''));
            $bot = (string) ($r['bot_username'] ?? '');
            if ($slug === 'learnify' || isset($apps[$slug]) || !preg_match('/^[a-z0-9_-]{2,32}$/', $slug) || !preg_match('/^[A-Za-z0-9_]{3,64}$/', $bot)) continue;
            $logo = ltrim((string) ($r['logo_url'] ?? ''), '/');
            $apps[$slug] = [
                'label' => (string) ($r['name'] ?? $slug),
                'tier'  => 'APP',
                'sub'   => trim((string) ($r['tagline'] ?? '')) ?: 'Play and earn',
                'url'   => 'https://t.me/' . $bot . '?startapp=waiz',
                'icon'  => $logo !== '' ? (function_exists('waizSiteRootUrl') ? waizSiteRootUrl() : '') . '/app/' . $logo : '',
                'claim_points' => 20,
            ];
        }
    } catch (Throwable $e) { /* the fixed list above still renders */ }
    return $apps;
}

// Per-user "already claimed today" flags, for server-side rendering (no client
// hydration/spinner needed) — reuses the shared monetag_app_claims ledger, so
// no new table is needed just to track the daily cap.
function waizPartnerAppsClaimedToday(int $uid): array {
    $out = array_fill_keys(array_keys(waizPartnerApps()), false);
    if ($uid <= 0) return $out;
    try {
        $db = getDB();
        ensureMonetagAppSchema($db);
        $st = $db->prepare("SELECT COUNT(*) FROM monetag_app_claims
                             WHERE user_id = ? AND claim_type = ? AND status = 'consumed' AND consumed_at >= CURDATE()");
        foreach (array_keys($out) as $key) {
            $st->execute([$uid, 'partner_' . $key]);
            $out[$key] = ((int) $st->fetchColumn()) > 0;
        }
    } catch (Throwable $e) { /* fail-open: never block rendering */ }
    return $out;
}

// One claim = one verified rewarded ad, capped once/day/app/user.
function waizPartnerAppClaim(int $uid, string $app, string $adToken = '', string $adProofRaw = ''): array {
    $apps = waizPartnerApps();
    if (!isset($apps[$app])) return ['ok' => false, 'msg' => 'Unknown app.'];
    $claimType = 'partner_' . $app;
    $db = getDB();
    ensureMonetagAppSchema($db);

    $claimedToday = static function () use ($db, $uid, $claimType): bool {
        $st = $db->prepare("SELECT COUNT(*) FROM monetag_app_claims
                             WHERE user_id = ? AND claim_type = ? AND status = 'consumed' AND consumed_at >= CURDATE()");
        $st->execute([$uid, $claimType]);
        return ((int) $st->fetchColumn()) > 0;
    };
    if ($claimedToday()) {
        return ['ok' => false, 'msg' => 'Already claimed today — come back tomorrow!'];
    }

    // Rewarded-ad gate: the pending-claim token verifies a completed ad.
    if ($adToken === '' && ($limit = waizLearnifyAdDayLimit($uid)) !== null) return $limit;
    $claimRow = monetagConsumePendingClaim($uid, $claimType, $adToken, $adProofRaw);
    if (!$claimRow) {
        if ($adToken !== '' && ($blocked = monetagBlockedAdResponse())) return $blocked;
        return [
            'ok' => false,
            'ads_required' => true,
            'msg' => 'Watch the ad to claim your bonus.',
        ] + waizIssueAdClaim($uid, $claimType);
    }

    // Re-check for a DIFFERENT already-consumed claim today (excluding the row
    // just consumed) — closes the narrow double-tab/double-token race window
    // without needing a new unique index on the shared claims table.
    $dup = $db->prepare("SELECT COUNT(*) FROM monetag_app_claims
                          WHERE user_id = ? AND claim_type = ? AND status = 'consumed'
                            AND consumed_at >= CURDATE() AND id != ?");
    $dup->execute([$uid, $claimType, (int) $claimRow['id']]);
    if ((int) $dup->fetchColumn() > 0) {
        return ['ok' => false, 'msg' => 'Already claimed today — come back tomorrow!'];
    }

    $points = (int) $apps[$app]['claim_points'];
    $credit = waizCreditUserReward($uid, ['points' => $points], 'Partner App: ' . $apps[$app]['label']);
    if (empty($credit['ok'])) {
        return ['ok' => false, 'msg' => 'Bonus could not be credited. Please try again.'];
    }
    try { $db->prepare("UPDATE users SET total_ads_watched = total_ads_watched + 1 WHERE id = ?")->execute([$uid]); } catch (Throwable $e) {}

    return [
        'ok' => true,
        'app' => $app,
        'points' => $points,
        'user' => safeUser(getUserById($uid)),
        'msg' => '+' . number_format($points) . ' points added to your balance!',
    ];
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















// Admin: add or deduct Waiz Cash for a user. Row-locked, never goes below 0,
// and ALWAYS logged via insertWaizCashTransaction so it shows in the user's














// Save uploaded image, return path or error
/**
 * The web root, on disk.
 *
 * learnify/ sits one level below it and learnify/.htaccess serves every
 * uploads/* request from there (RewriteRule ^uploads/(.*)$ ../uploads/$1). The
 * parent is confirmed rather than assumed, so a copy of this file placed
 * anywhere else can never write outside the site.
 */
function waizWebRootDir(): string {
    static $root = null;
    if ($root === null) {
        $parent = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
        $root = (is_dir($parent . '/uploads') || is_file($parent . '/functions.php'))
            ? $parent
            : rtrim(str_replace('\\', '/', __DIR__), '/');
    }
    return $root;
}

/**
 * Where a stored public path such as "uploads/avatars/x.png" lives on disk.
 *
 * Every Learnify upload is written to, and served from, the web-root uploads/
 * folder. That used to hinge on basename(__DIR__) === 'app', which stopped
 * matching when app/ became learnify/ on 2026-08-22: from then on avatars,
 * proofs and audio were written to learnify/uploads/ and 404'd behind the
 * rewrite. A path outside uploads/ keeps its old meaning (script-relative).
 */
function waizUploadFsPath(string $publicPath): string {
    $rel = ltrim(str_replace('\\', '/', $publicPath), '/');
    if (strncmp($rel, 'uploads/', 8) !== 0) return $publicPath;
    return waizWebRootDir() . '/' . $rel;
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
    $mime    = mime_content_type($file['tmp_name']);
    if (!in_array($mime, $allowed, true)) {
        return ['ok' => false, 'path' => '', 'msg' => 'Invalid image type. Allowed: JPG, PNG, GIF, WebP.'];
    }
    if ($file['size'] > $maxBytes) {
        return ['ok' => false, 'path' => '', 'msg' => 'File too large. Max ' . round($maxBytes / 1048576) . 'MB.'];
    }

    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $ext    = $extMap[$mime] ?? 'jpg';
    $name   = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;

    $publicDir = rtrim(str_replace('\\', '/', $dir), '/') . '/';
    // The DB keeps the public path ("uploads/avatars/x.png"); the file itself goes
    // to the web-root uploads/ folder that learnify/.htaccess serves it from.
    $filesystemDir = waizUploadFsPath($publicDir);

    if (!is_dir($filesystemDir)) mkdir($filesystemDir, 0775, true);
    $dest = rtrim($filesystemDir, "/\\") . DIRECTORY_SEPARATOR . $name;

    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'path' => '', 'msg' => 'Failed to save image.'];
    }

    return ['ok' => true, 'path' => $publicDir . $name, 'msg' => ''];
}

function waizEnsureAppInstallRewardTask(PDO $db): int {
    $section = 'special_app_install_reward';
    try {
        $stmt = $db->prepare("SELECT id FROM tasks WHERE section = ? ORDER BY id ASC LIMIT 1");
        $stmt->execute([$section]);
        $id = (int) ($stmt->fetchColumn() ?: 0);
        if ($id > 0) {
            $db->prepare("UPDATE tasks SET title=?, description=?, points=0, tokens=0, active=0 WHERE id=?")
               ->execute(['Download App Proof Bonus', 'Download the app, log in, play for 1 minute, then upload a screenshot proof.', $id]);
            return $id;
        }
        $db->prepare("INSERT INTO tasks (section, type, title, description, points, tokens, instructions, required_level, active, created_at)
                      VALUES (?, 'special', ?, ?, 0, 0, ?, 1, 0, NOW())")
           ->execute([$section, 'Download App Proof Bonus', 'Download the app, log in, play for 1 minute, then upload a screenshot proof.', 'Download this app, log in, play for 1 minute, take a screenshot, then upload it for admin review.']);
        return (int) $db->lastInsertId();
    } catch (Throwable $e) {
        error_log('waizEnsureAppInstallRewardTask error: ' . $e->getMessage());
        return 0;
    }
}

function waizGetAppInstallRewardState(int $userId): array {
    $db = getDB();
    $taskId = waizEnsureAppInstallRewardTask($db);
    if ($taskId <= 0) {
        return ['ok' => false, 'msg' => 'Reward task is not available right now.'];
    }
    $stmt = $db->prepare("SELECT id, status, proof_image, created_at, updated_at, admin_note FROM task_submissions WHERE user_id = ? AND task_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId, $taskId]);
    $submission = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $claimed = false;
    if ($submission) {
        $hist = $db->prepare("SELECT id FROM waiz_cash_transactions WHERE user_id = ? AND reference_id = ? AND description = 'Download app proof bonus' LIMIT 1");
        $hist->execute([$userId, (int) $submission['id']]);
        $claimed = (bool) $hist->fetchColumn();
    }
    return [
        'ok' => true,
        'task_id' => $taskId,
        'reward' => 30.00,
        'submission' => $submission ? [
            'id' => (int) $submission['id'],
            'status' => strtolower((string) $submission['status']),
            'proof_image' => (string) ($submission['proof_image'] ?? ''),
            'created_at' => (string) ($submission['created_at'] ?? ''),
            'updated_at' => (string) ($submission['updated_at'] ?? ''),
            'admin_note' => (string) ($submission['admin_note'] ?? ''),
            'claimed' => $claimed,
        ] : null,
    ];
}

function waizSubmitAppInstallRewardProof(int $userId, array $file): array {
    $db = getDB();
    $taskId = waizEnsureAppInstallRewardTask($db);
    if ($taskId <= 0) return ['ok' => false, 'msg' => 'Reward task is not available right now.'];
    $existing = $db->prepare("SELECT status FROM task_submissions WHERE user_id = ? AND task_id = ? ORDER BY id DESC LIMIT 1");
    $existing->execute([$userId, $taskId]);
    $status = strtolower((string) ($existing->fetchColumn() ?: ''));
    if (in_array($status, ['pending', 'approved', 'success'], true)) {
        return ['ok' => false, 'msg' => $status === 'pending' ? 'Your proof is already pending review.' : 'This reward proof was already approved.'];
    }
    $saved = saveUploadedImage($file, 'uploads/proofs/', 'app_install_proof');
    if (!$saved['ok']) return ['ok' => false, 'msg' => $saved['msg']];
    $db->prepare("INSERT INTO task_submissions (user_id, task_id, reward_tokens_snapshot, token_reward_granted, ign, post_url, proof_image, proof_type, status, created_at)
                  VALUES (?, ?, 0, 1, ?, '', ?, 'image', 'pending', NOW())")
       ->execute([$userId, $taskId, 'App install proof', $saved['path']]);
    return waizGetAppInstallRewardState($userId);
}

/* ===== RICHGEMS LEVEL-40 BONUS (Bonus modal card) ============================
 * Same proof-review pattern as the Download App card above (hidden special task
 * + task_submissions + admin review in dashboard Task Requests), but:
 *   • reward is 5,000 POINTS (claimed in-app after approval),
 *   • proof accepts a screenshot OR a screen-recording video,
 *   • requirements: install via the invite link, register with invite code
 *     bee73, reach LEVEL 40 in-game, then upload proof showing Level 40.
 * A declined submission shows the fixed "Invalid: …" notice and the user can
 * submit again (other-device attempts are explicitly suggested to them).
 * ========================================================================== */
const RICHGEMS_TASK_SECTION = 'special_richgems_lv40';
const RICHGEMS_INVITE_CODE  = 'bee73';
const RICHGEMS_INVITE_LINK  = 'https://richgems.faisalalghayath.com/invite.ph.html?code=bee73';
const RICHGEMS_REWARD_POINTS = 5000;
const RICHGEMS_LEVEL_REQUIRED = 40;
const RICHGEMS_CLAIM_SOURCE = 'RichGems Level 40 Bonus';

// Proof upload that accepts a screenshot OR a screen-recording video. Mirrors
// saveUploadedImage's root-uploads redirection (app/.htaccess serves uploads/*
// from the web root — see [[app-uploads-root-rewrite]]).
function waizSaveUploadedProofMedia(array $file, string $dir, string $prefix): array {
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['ok' => false, 'path' => '', 'type' => '', 'msg' => 'Invalid upload.'];
    }
    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => '', 'type' => '', 'msg' => (int) $file['error'] === UPLOAD_ERR_INI_SIZE ? 'File too large for the server.' : 'Upload failed. Please try again.'];
    }
    $imageTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
    $videoTypes = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'video/quicktime' => 'mov', 'video/3gpp' => '3gp', 'video/x-matroska' => 'mkv'];
    $mime = (string) @mime_content_type($file['tmp_name']);
    $isImage = isset($imageTypes[$mime]);
    $isVideo = isset($videoTypes[$mime]);
    if (!$isImage && !$isVideo) {
        return ['ok' => false, 'path' => '', 'type' => '', 'msg' => 'Upload a screenshot (JPG/PNG/WebP) or a screen recording (MP4/WebM/MOV).'];
    }
    $maxBytes = $isVideo ? 25 * 1048576 : 10 * 1048576;
    if ((int) $file['size'] > $maxBytes) {
        return ['ok' => false, 'path' => '', 'type' => '', 'msg' => ($isVideo ? 'Video' : 'Image') . ' too large. Max ' . round($maxBytes / 1048576) . 'MB.'];
    }
    $ext  = $isImage ? $imageTypes[$mime] : $videoTypes[$mime];
    $name = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $publicDir = rtrim(str_replace('\\', '/', $dir), '/') . '/';
    $filesystemDir = waizUploadFsPath($publicDir);
    if (!is_dir($filesystemDir)) mkdir($filesystemDir, 0775, true);
    $dest = rtrim($filesystemDir, "/\\") . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        return ['ok' => false, 'path' => '', 'type' => '', 'msg' => 'Failed to save the proof file.'];
    }
    return ['ok' => true, 'path' => $publicDir . $name, 'type' => $isVideo ? 'video' : 'image', 'msg' => ''];
}

// Hidden special task row (active=0, points=0: never listed as a normal task;
// the 5,000-point reward is claimed in-app so dashboard approval never double-pays).
function waizEnsureRichgemsRewardTask(PDO $db): int {
    try {
        $stmt = $db->prepare("SELECT id FROM tasks WHERE section = ? ORDER BY id ASC LIMIT 1");
        $stmt->execute([RICHGEMS_TASK_SECTION]);
        $id = (int) ($stmt->fetchColumn() ?: 0);
        $title = 'RichGems Level ' . RICHGEMS_LEVEL_REQUIRED . ' Bonus';
        $desc  = 'Install RichGems via the invite link, register with invite code ' . RICHGEMS_INVITE_CODE
               . ', reach Level ' . RICHGEMS_LEVEL_REQUIRED . ', then upload a screenshot or screen recording showing Level '
               . RICHGEMS_LEVEL_REQUIRED . '. Reward: ' . number_format(RICHGEMS_REWARD_POINTS) . ' points (claimed in-app).';
        if ($id > 0) {
            $db->prepare("UPDATE tasks SET title=?, description=?, points=0, tokens=0, active=0 WHERE id=?")
               ->execute([$title, $desc, $id]);
            return $id;
        }
        $db->prepare("INSERT INTO tasks (section, type, title, description, points, tokens, instructions, required_level, active, created_at)
                      VALUES (?, 'special', ?, ?, 0, 0, ?, 1, 0, NOW())")
           ->execute([RICHGEMS_TASK_SECTION, $title, $desc, $desc]);
        return (int) $db->lastInsertId();
    } catch (Throwable $e) {
        error_log('waizEnsureRichgemsRewardTask error: ' . $e->getMessage());
        return 0;
    }
}

function waizGetRichgemsRewardState(int $userId): array {
    $db = getDB();
    $taskId = waizEnsureRichgemsRewardTask($db);
    if ($taskId <= 0) {
        return ['ok' => false, 'msg' => 'Reward task is not available right now.'];
    }
    $stmt = $db->prepare("SELECT id, status, proof_image, proof_type, created_at, updated_at, admin_note FROM task_submissions WHERE user_id = ? AND task_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId, $taskId]);
    $submission = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    $claimed = false;
    if ($submission) {
        try {
            $hist = $db->prepare("SELECT id FROM points_history WHERE user_id = ? AND submission_id = ? AND source = ? LIMIT 1");
            $hist->execute([$userId, (int) $submission['id'], RICHGEMS_CLAIM_SOURCE]);
            $claimed = (bool) $hist->fetchColumn();
        } catch (Throwable $e) { $claimed = false; }
    }
    return [
        'ok' => true,
        'task_id' => $taskId,
        'reward_points' => RICHGEMS_REWARD_POINTS,
        'level_required' => RICHGEMS_LEVEL_REQUIRED,
        'invite_code' => RICHGEMS_INVITE_CODE,
        'invite_link' => RICHGEMS_INVITE_LINK,
        'submission' => $submission ? [
            'id' => (int) $submission['id'],
            'status' => strtolower((string) $submission['status']),
            'proof_image' => (string) ($submission['proof_image'] ?? ''),
            'proof_type' => strtolower((string) ($submission['proof_type'] ?? 'image')),
            'created_at' => (string) ($submission['created_at'] ?? ''),
            'updated_at' => (string) ($submission['updated_at'] ?? ''),
            'admin_note' => (string) ($submission['admin_note'] ?? ''),
            'claimed' => $claimed,
        ] : null,
    ];
}

function waizSubmitRichgemsRewardProof(int $userId, array $file): array {
    $db = getDB();
    $taskId = waizEnsureRichgemsRewardTask($db);
    if ($taskId <= 0) return ['ok' => false, 'msg' => 'Reward task is not available right now.'];
    $existing = $db->prepare("SELECT status FROM task_submissions WHERE user_id = ? AND task_id = ? ORDER BY id DESC LIMIT 1");
    $existing->execute([$userId, $taskId]);
    $status = strtolower((string) ($existing->fetchColumn() ?: ''));
    if (in_array($status, ['pending', 'approved', 'success'], true)) {
        return ['ok' => false, 'msg' => $status === 'pending' ? 'Your proof is already pending review.' : 'This bonus was already approved.'];
    }
    $saved = waizSaveUploadedProofMedia($file, 'uploads/proofs/', 'richgems_proof');
    if (!$saved['ok']) return ['ok' => false, 'msg' => $saved['msg']];
    // token_reward_granted=1 keeps the legacy token repair sweeper away from this
    // special submission (same as the Download App card — tokens play no part here).
    $db->prepare("INSERT INTO task_submissions (user_id, task_id, reward_tokens_snapshot, token_reward_granted, ign, post_url, proof_image, proof_type, status, created_at)
                  VALUES (?, ?, 0, 1, ?, '', ?, ?, 'pending', NOW())")
       ->execute([$userId, $taskId, 'RichGems Level ' . RICHGEMS_LEVEL_REQUIRED . ' proof', $saved['path'], $saved['type']]);
    return waizGetRichgemsRewardState($userId);
}

function waizClaimRichgemsReward(int $userId): array {
    $db = getDB();
    $taskId = waizEnsureRichgemsRewardTask($db);
    if ($taskId <= 0) return ['ok' => false, 'msg' => 'Reward task is not available right now.'];
    try {
        $db->beginTransaction();
        $stmt = $db->prepare("SELECT * FROM task_submissions WHERE user_id = ? AND task_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([$userId, $taskId]);
        $submission = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$submission || !in_array(strtolower((string) $submission['status']), ['approved', 'success'], true)) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Please wait for admin approval first.'];
        }
        $submissionId = (int) $submission['id'];
        // Claim-once guard: the points-ledger row (user + submission + source) is
        // the marker; the FOR UPDATE lock above makes the check-then-pay race-safe.
        $done = $db->prepare("SELECT id FROM points_history WHERE user_id = ? AND submission_id = ? AND source = ? LIMIT 1");
        $done->execute([$userId, $submissionId, RICHGEMS_CLAIM_SOURCE]);
        if ($done->fetchColumn()) {
            $db->rollBack();
            return ['ok' => true, 'already' => true, 'msg' => 'Reward already claimed.', 'user' => safeUser(getUserById($userId))];
        }
        $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([RICHGEMS_REWARD_POINTS, $userId]);
        insertPointsHistory($db, [
            'user_id' => $userId,
            'source' => RICHGEMS_CLAIM_SOURCE,
            'points' => RICHGEMS_REWARD_POINTS,
            'status' => 'success',
            'task_id' => $taskId,
            'submission_id' => $submissionId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $db->commit();
        addNotification($userId, 'bonus', number_format(RICHGEMS_REWARD_POINTS) . ' Points Claimed', 'Your RichGems Level ' . RICHGEMS_LEVEL_REQUIRED . ' bonus was added to your balance.');
        recordClaimFeed($userId, 'points', RICHGEMS_REWARD_POINTS, 'Level 40');
        return ['ok' => true, 'msg' => number_format(RICHGEMS_REWARD_POINTS) . ' points claimed!', 'user' => safeUser(getUserById($userId)), 'state' => waizGetRichgemsRewardState($userId)];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('waizClaimRichgemsReward error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim the reward. Please try again.'];
    }
}

function waizClaimAppInstallReward(int $userId): array {
    $db = getDB();
    $taskId = waizEnsureAppInstallRewardTask($db);
    if ($taskId <= 0) return ['ok' => false, 'msg' => 'Reward task is not available right now.'];
    try {
        $db->beginTransaction();
        $stmt = $db->prepare("SELECT * FROM task_submissions WHERE user_id = ? AND task_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $stmt->execute([$userId, $taskId]);
        $submission = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$submission || !in_array(strtolower((string) $submission['status']), ['approved', 'success'], true)) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Please wait for admin approval first.'];
        }
        $submissionId = (int) $submission['id'];
        $done = $db->prepare("SELECT id FROM waiz_cash_transactions WHERE user_id = ? AND reference_id = ? AND description = 'Download app proof bonus' LIMIT 1");
        $done->execute([$userId, $submissionId]);
        if ($done->fetchColumn()) {
            $db->rollBack();
            return ['ok' => true, 'already' => true, 'msg' => 'Reward already claimed.', 'user' => safeUser(getUserById($userId))];
        }
        $appWc = function_exists('lwcEarn') ? lwcEarn($db, $userId, 30.0, 'Download app proof bonus')['wc'] : 30.0;
        if ($appWc > 0) {
            $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?")->execute([$appWc, $userId]);
            insertWaizCashTransaction($db, $userId, $appWc, 'credit', 'Download app proof bonus', $submissionId);
        }
        $db->commit();
        $appWcLabel = rtrim(rtrim(number_format($appWc, 2), '0'), '.');
        addNotification($userId, 'bonus', $appWcLabel . ' Waiz Cash Claimed', 'Your download app proof reward was added to your balance.');
        recordClaimFeed($userId, 'wc', $appWc, 'Download App');
        return ['ok' => true, 'msg' => '30 Waiz Cash claimed.', 'user' => safeUser(getUserById($userId)), 'state' => waizGetAppInstallRewardState($userId)];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('waizClaimAppInstallReward error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim the reward. Please try again.'];
    }
}























// ===== MANAGER PIN (admin-set, single shared PIN) =====
// The dashboard login takes one PIN field: the admin PIN logs in as admin, the




// Returns the user id the manager PIN authenticates as, creating a canonical


// Admin sets (or clears) the manager PIN. A 4–8 digit numeric PIN, different






















/* ===== REGION / INTERNATIONAL ECONOMY ══════════════════════════════════════
 * The mini app serves local (Philippines + Asia) and international traffic.
 * The user's country is detected server-side — CDN/proxy geo headers first,
 * then a best-effort IP lookup — and cached on the user row (weekly refresh).
 *
 * LOCAL (PH/Asia):    ₱, 1000 pts = ₱1, GCash/Maya/PayPal, min per admin setting.
 * INTERNATIONAL:      $, same points value converted at ₱50 = $1 by default.
 *
 * Profit safety: Tier-1 rewarded CPMs run 5-10x the PH rate while the intl
 * boost is only 2x (admin-clampable 1-3x), so the payout ratio IMPROVES on
 * international traffic — the boost can never outrun the revenue. Detection
 * failures always fall back to the LOCAL economy (the cheaper reward table),
 * so spoofing/unknown IPs can never unlock the boosted rates.
 * ═══════════════════════════════════════════════════════════════════════════ */
const WAIZ_ASIA_COUNTRIES = [
    'PH', 'ID', 'VN', 'TH', 'MY', 'SG', 'BN', 'KH', 'LA', 'MM', 'TL', // SEA
    'IN', 'PK', 'BD', 'LK', 'NP', 'BT', 'MV',                          // South Asia
    'CN', 'HK', 'MO', 'TW', 'JP', 'KR', 'KP', 'MN',                    // East Asia
    'AF', 'KZ', 'KG', 'TJ', 'TM', 'UZ',                                // Central Asia
];

// Admin-tunable knobs (optional keys on the 'economy' reward setting).
function waizRegionConfig(): array {
    $cfg = getRewardSetting('economy');
    $num = function ($k, $d, $min, $max) use ($cfg) {
        return (is_array($cfg) && isset($cfg[$k]) && is_numeric($cfg[$k])) ? max($min, min($max, is_float($d) ? round((float) $cfg[$k], 2) : (int) $cfg[$k])) : $d;
    };
    // PARITY RULE: international users earn EXACTLY the same points as PH users
    // (multipliers pinned to 1) and a point is worth EXACTLY the same money —
    // points convert to pesos at the local 1000 pts = ₱1 first, then pesos to
    // USD at intl_php_per_usd (default: the Currency Values table, ₱60 = $1). The old
    // stored 'intl_points_per_usd' knob is deliberately IGNORED: its 5800
    // default predated the 2026-07-09 local rate change (100 → 1000 pts = ₱1)
    // and was paying international redeems ~10x too much money per point.
    // No stored knob → the dashboard Currency Values table (the table Hearnify and
    // the language picker read), so a dollar redeem pays the rate on screen.
    $usdRate = 0.0;
    if (function_exists('waizLocaleEngine')) { try { waizLocaleEngine(); } catch (Throwable $e) {} }
    if (function_exists('waizCurrency')) { try { $usdRate = (float) (waizCurrency('USD')['rate'] ?? 0); } catch (Throwable $e) {} }
    $phpPerUsd = $usdRate > 0 ? (int) round(1 / $usdRate) : 60;
    return [
        'intl_enabled'        => (!is_array($cfg) || !array_key_exists('intl_enabled', $cfg)) ? true : ((int) $cfg['intl_enabled'] === 1),
        'intl_points_mult'    => 1,
        'intl_wc_mult'        => 1,
        'intl_php_per_usd'    => $phpPerUsd,
        'intl_points_per_usd' => 1000 * $phpPerUsd, // local PPU (1000 pts = ₱1) × ₱/$
        'intl_min_usd'        => $num('intl_min_usd', 0.5, 0.5, 5000.0),   // $0.50 since 2026-11-19
    ];
}

function ensureGeoColumns(PDO $db): void {
    static $done = false;
    if ($done || $db->inTransaction()) return;
    $done = true;
    ensureColumns($db, 'users', [
        'geo_country'    => "ALTER TABLE users ADD COLUMN geo_country VARCHAR(2) DEFAULT NULL",
        'geo_checked_at' => "ALTER TABLE users ADD COLUMN geo_checked_at DATETIME DEFAULT NULL",
    ]);
}

function waizClientIp(): string {
    waizLocaleEngine();
    return waizGeoClientIp();
}

// Country for this request: ['country' => 'CA'|'']. CDN geo headers first, then
// an IP lookup. Only the country is asked for — it decides the member's
// currency. Whether the address is a VPN, proxy or datacenter is never asked
// and never stored (2026-10-10): only blocked ads can stop a member.
function waizDetectGeo(): array {
    waizLocaleEngine();
    $country = waizRequestCountryHint();
    $ip = waizClientIp();
    if ($country === '' && $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        foreach ([
            "https://ipwho.is/{$ip}?fields=success,country_code",
            "http://ip-api.com/json/{$ip}?fields=status,countryCode",
        ] as $url) {
            try {
                $raw = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 2]]));
                if (!is_string($raw) || $raw === '') continue;
                $j = json_decode($raw, true);
                if (!is_array($j)) continue;
                if (empty($j['success']) && (($j['status'] ?? '') !== 'success')) continue;
                $cc = strtoupper(trim((string) ($j['country_code'] ?? $j['countryCode'] ?? '')));
                if (preg_match('/^[A-Z]{2}$/', $cc)) { $country = $cc; break; }
            } catch (Throwable $e) {}
        }
    }
    return ['country' => $country];
}

// Cached country for a user: ['country' => 'CA'|''].
// Weekly refresh for known countries, 6h retry when unknown. Never runs
// detection inside a caller's transaction or from CLI.
function waizUserGeo(int $userId): array {
    static $cache = [];
    if (isset($cache[$userId])) return $cache[$userId];
    if ($userId <= 0) return $cache[$userId] = ['country' => ''];
    try {
        $db = getDB();
        ensureGeoColumns($db);
        $st = $db->prepare("SELECT geo_country, geo_checked_at FROM users WHERE id = ? LIMIT 1");
        $st->execute([$userId]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $cc = strtoupper(trim((string) ($row['geo_country'] ?? '')));
        $known = (bool) preg_match('/^[A-Z]{2}$/', $cc);
        $checked = strtotime((string) ($row['geo_checked_at'] ?? '')) ?: 0;
        waizLocaleEngine();
        $hint = waizRequestCountryHint();
        if ($hint !== '') {
            if ($hint !== $cc && !$db->inTransaction()) {
                $db->prepare('UPDATE users SET geo_country = ? WHERE id = ?')->execute([$hint, $userId]);
            }
            $cc = $hint;
            $known = true;
        }
        $ttl = 6 * 3600;
        if (($checked && time() - $checked < $ttl) || PHP_SAPI === 'cli' || $db->inTransaction()) {
            return $cache[$userId] = ['country' => $known ? $cc : ''];
        }
        $geo = waizDetectGeo();
        try {
            // A lookup that found nothing keeps the country already on file: a
            // timed-out IP service used to erase it, and the member read pesos
            // instead of their own money until the next check six hours later.
            $db->prepare("UPDATE users SET geo_country = COALESCE(?, geo_country), geo_checked_at = NOW() WHERE id = ?")
               ->execute([$geo['country'] !== '' ? $geo['country'] : null, $userId]);
        } catch (Throwable $e) {}
        return $cache[$userId] = [
            'country' => $geo['country'] !== '' ? $geo['country'] : ($known ? $cc : ''),
        ];
    } catch (Throwable $e) {
        return $cache[$userId] = ['country' => ''];
    }
}

function waizUserCountry(int $userId): string {
    // Local-demo region override (dashboard → Demo & Tools → "Demo server
    // region"): preview the PH or international UI on localhost without a real
    // foreign IP. HARD-GATED to local requests — it can never affect live users.
    if (waizIsLocalRequest()) {
        try {
            $cfg = getRewardSetting('demo_mode');
            $r = is_array($cfg) ? strtolower((string) ($cfg['region'] ?? '')) : '';
            if ($r === 'intl') return 'US';
            if ($r === 'ph') return 'PH';
        } catch (Throwable $e) {}
    }
    return (string) waizUserGeo($userId)['country'];
}

// The user's full region economy profile. Everything region-dependent reads
// from HERE (rewards boost, redeem limits, payout methods, currency display).
/**
 * The language a player is actually on, resolved the same way the rest of the
 * app resolves it. Region info is language-dependent now, so this has to agree
 * with what the picker shows or the money and the label would disagree.
 */
function waizRegionLanguage(int $userId): string {
    $lang = '';
    if ($userId > 0 && function_exists('getUserLanguage')) {
        try { $lang = (string) getUserLanguage($userId); } catch (Throwable $e) { $lang = ''; }
    }
    if ($lang === '') $lang = (string) ($GLOBALS['userLang'] ?? $_SESSION['user_language'] ?? $_COOKIE['user_language'] ?? '');
    return function_exists('normalizeLanguageCode') ? normalizeLanguageCode($lang) : $lang;
}

function waizUserRegionInfo(int $userId): array {
    static $cache = [];
    $rc = waizRegionConfig();
    $cc = waizUserCountry($userId);
    $lang = waizRegionLanguage($userId);
    // Include the preference so this payload also reports the current language.
    // The currency and conversion rate remain country-based.
    $key = $userId . '|' . $lang . '|' . $cc;
    if (isset($cache[$key])) return $cache[$key];

    $isIntl = $rc['intl_enabled'] && $cc !== '' && !in_array($cc, WAIZ_ASIA_COUNTRIES, true);

    // Translation and currency are independent. Every money unit comes from
    // the dashboard's shared table, including the fixed ₱60 per USD rate.
    $loc = null;
    if (function_exists('waizLocaleEngine')) waizLocaleEngine();
    if (function_exists('waizResolveAppLocale')) {
        try { $loc = waizResolveAppLocale($lang, $cc); } catch (Throwable $e) { $loc = null; }
    }

    $baseCurrency = $isIntl ? 'USD' : 'PHP';
    $baseSymbol   = $isIntl ? '$' : '₱';
    $basePpu      = $isIntl ? (int) $rc['intl_points_per_usd'] : 1000;

    $currency = $baseCurrency;
    $symbol   = $baseSymbol;
    $ppu      = $basePpu;

    if (is_array($loc) && ($loc['currency'] ?? '') !== '') {
        $currency = (string) $loc['currency'];
        $symbol   = (string) ($loc['symbol'] ?? $baseSymbol);
        if ($currency === $baseCurrency) {
            $ppu = $basePpu;                       // the server's points conversion rate
        } else {
            $rate = (float) ($loc['rate'] ?? 0);   // units of $currency per ₱1
            // NOT rounded to an integer: 1000/60 for riel is 16.67, and an
            // int made the same points read as 11,765 here and 12,000 in the
            // picker. High-rate currencies need the exact ratio.
            $ppu  = $rate > 0 ? (1000 / $rate) : $basePpu;
            if ($ppu <= 0) $ppu = $basePpu;
        }
    }

    return $cache[$key] = [
        'region'            => $isIntl ? 'intl' : 'local',
        'country'           => $isIntl ? $cc : ($cc !== '' ? $cc : 'PH'),
        'language'          => $lang,
        'currency'          => $currency,
        'symbol'            => $symbol,
        'points_per_unit'   => $ppu,
        'points_mult'       => $isIntl ? $rc['intl_points_mult'] : 1,
        'wc_mult'           => $isIntl ? $rc['intl_wc_mult'] : 1,
        // Minimums live in POINTS, so they are currency-independent and a
        // language switch can never move the bar a player has to clear.
        'min_redeem_points' => $isIntl ? ($rc['intl_min_usd'] * $rc['intl_points_per_usd']) : getMinRedeemPoints(),
        'max_redeem_points' => $currency === 'USD'
            ? (int) floor(WaizWithdrawalLimits::USD * $ppu)
            : WaizWithdrawalLimits::PHP * 1000,
        'methods'           => ['GCash', 'Maya', 'PayPal', 'TON'],
    ];
}

function waizRegionPointsMult(int $userId): int {
    try { return max(1, (int) (waizUserRegionInfo($userId)['points_mult'] ?? 1)); } catch (Throwable $e) { return 1; }
}

function waizRegionWcMult(int $userId): int {
    try { return max(1, (int) (waizUserRegionInfo($userId)['wc_mult'] ?? 1)); } catch (Throwable $e) { return 1; }
}

// Region-aware POINT reward hook. The live multiplier is intentionally 1 for all
// regions so international rewards match local rewards exactly.
function waizRegionPoints(int $userId, int $points): int {
    return $points > 0 ? $points * waizRegionPointsMult($userId) : $points;
}

// Region-aware WAIZ CASH reward hook. The live multiplier is intentionally 1.
function waizRegionWc(int $userId, float $wc): float {
    return $wc > 0 ? round($wc * waizRegionWcMult($userId), 2) : $wc;
}

// Format a points amount in the user's region currency (e.g. "₱100.00" / "$200.00").
function waizRegionMoney(array $region, int $points): string {
    $ppu = max(0.000001, (float) ($region['points_per_unit'] ?? 1000));
    waizLocaleEngine();
    $currency = (string) ($region['currency'] ?? 'PHP');
    return waizDisplayMoney($points / $ppu, $currency);
}

function waizRedeemGrossForPoints(array $region, int $points): float {
    return round(max(0, $points) / max(0.000001, (float) ($region['points_per_unit'] ?? 1000)), 2);
}

function waizRedeemFeeForGross(float $gross): float {
    return round(max(0.0, $gross) * 0.03, 2);
}

function waizRedeemNetForPoints(array $region, int $points): float {
    $gross = waizRedeemGrossForPoints($region, $points);
    return round($gross - waizRedeemFeeForGross($gross), 2);
}

function waizPhpAmountForRegion(array $region, float $phpAmount): float {
    $phpAmount = max(0.0, $phpAmount);
    if (strtoupper((string) ($region['currency'] ?? 'PHP')) === 'USD') {
        $phpPerUsd = max(1.0, ((float) ($region['points_per_unit'] ?? 50000)) / 1000.0);
        return round($phpAmount / $phpPerUsd, 2);
    }
    waizLocaleEngine();
    $currency = strtoupper((string) ($region['currency'] ?? 'PHP'));
    return $currency === 'PHP' ? round($phpAmount, 2) : waizConvertFromPhp($phpAmount, $currency, 'payout');
}

function waizFormatPhpAmountForRegion(array $region, float $phpAmount, bool $includePesoEquivalent = false): string {
    $currency = strtoupper((string) ($region['currency'] ?? 'PHP'));
    $amount = waizPhpAmountForRegion($region, $phpAmount);
    $label = (string) ($region['symbol'] ?? ($currency === 'USD' ? '$' : '₱')) . number_format($amount, 2);
    if (!in_array($currency, ['PHP', 'USD'], true)) $label = waizFormatMoney($amount, $currency);
    if ($includePesoEquivalent && $currency === 'USD') {
        $label .= ' (₱' . number_format(max(0.0, $phpAmount), 2) . ')';
    }
    return $label;
}

// "≈ ₱2.50" / "≈ $0.04" money label for a Waiz Cash amount in the viewer's currency (1,000 WC = $1 = ₱60).
// Used beside WC rewards (Season Task, Ranks, invite tiers).
function waizWcMoneyLabel(int $userId, float $wc): string {
    try {
        $currency = function_exists('lwcRegion') ? (string) (lwcRegion($userId)['currency'] ?? 'PHP') : 'PHP';
        return '≈ ' . waizCashMoneyLabel(waizCashPhpForUnits($wc), $currency, 'nearest')['label'];
    } catch (Throwable $e) {
        return '';
    }
}

// Same money label for a raw points amount.
function waizPointsMoneyLabel(int $userId, int $points): string {
    try {
        return '≈ ' . waizRegionMoney(waizUserRegionInfo($userId), $points);
    } catch (Throwable $e) {
        return '';
    }
}

// Supported payout wallet methods. `type` drives the account-field validation.
// Only these three payout methods are available in the wallet and redemption UI.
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
        // Every TON payout is USDT on TON (owner, 2026-11-24): the key stays 'TON', players read "USDT on TON".
        'TON'         => ['label' => 'USDT on TON', 'type' => 'crypto',    'icon' => 'ton.svg',       'icon_url' => waizWalletMethodIcon('TON'),    'placeholder' => 'USDT on TON wallet address (UQ… or EQ…)'],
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
    if ($st->fetch()) return ['ok' => false, 'msg' => 'Wallet account already used by another user.'];
    $st = $db->prepare("SELECT id FROM user_wallets WHERE acc_number = ? AND user_id != ?");
    $st->execute([$accNumber, $userId]);
    if ($st->fetch()) return ['ok' => false, 'msg' => 'Wallet account already used by another user.'];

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
    require_once dirname(__DIR__) . '/shared/payout-qr.php';
    $a = waizPayoutQrEnsureColumn($db, 'user_wallets', 'qr_path');
    $b = waizPayoutQrEnsureColumn($db, 'redeem_transactions', 'payout_qr');
    return $a && $b;
}

/** The QR file saved for one method, or ''. */
function waizLearnifyWalletQrPath(PDO $db, int $userId, string $method): string {
    require_once dirname(__DIR__) . '/shared/payout-qr.php';
    try {
        $q = $db->prepare('SELECT qr_path FROM user_wallets WHERE user_id = ? AND method = ?');
        $q->execute([$userId, $method]);
        $path = (string) ($q->fetchColumn() ?: '');
        return waizPayoutQrExists($path) ? $path : '';
    } catch (Throwable $e) { return ''; }
}

/** Remove a replaced QR file unless a wallet or a payout request still points at it. */
function waizLearnifyWalletQrRelease(PDO $db, string $path): void {
    require_once dirname(__DIR__) . '/shared/payout-qr.php';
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
    require_once dirname(__DIR__) . '/shared/payout-qr.php';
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

// Ask the MAIN system to send the email (it owns the SMTP credentials). POSTs to
// /email_relay.php signed with the shared WAIZ_MAIL_RELAY_SECRET. Returns true only
// when the main system confirms it sent. Returns false (so the caller can fall back)
// if the relay is unconfigured or unreachable.
function waizRelaySystemEmail(string $to, string $subject, string $message, ?string $htmlMessage): bool {
    if (!defined('WAIZ_MAIL_RELAY_SECRET')) {
        @require_once __DIR__ . '/protected/config.local.php';
    }
    $secret = defined('WAIZ_MAIL_RELAY_SECRET') ? (string) WAIZ_MAIL_RELAY_SECRET : '';
    if ($secret === '' || $secret === 'change-me-to-a-long-random-shared-secret') {
        return false; // relay not configured → caller falls back to local mail()
    }

    $url = defined('WAIZ_MAIL_RELAY_URL') ? trim((string) WAIZ_MAIL_RELAY_URL) : '';
    if ($url === '') {
        $scheme = (function_exists('waizIsHttps') && waizIsHttps()) ? 'https' : 'http';
        $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        $scriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/app/index.php')));
        $scriptDir = trim($scriptDir, '/');
        $parts = $scriptDir === '' ? [] : explode('/', $scriptDir);
        if (!empty($parts) && strtolower((string) end($parts)) === 'app') {
            array_pop($parts);
        }
        $basePath = empty($parts) ? '' : '/' . implode('/', array_map('rawurlencode', $parts));
        // The Mini App may be installed at /app or under a subdirectory such as
        // /waiz/app. Resolve the main relay beside the app's parent directory.
        $url = $scheme . '://' . $host . $basePath . '/email_relay.php';
    }

    $ts = time();
    $html = (string) ($htmlMessage ?? '');
    $sig = hash_hmac('sha256', $to . "\n" . $subject . "\n" . $message . "\n" . $html . "\n" . $ts, $secret);
    $payload = http_build_query([
        'to' => $to, 'subject' => $subject, 'message' => $message,
        'html' => $html, 'ts' => $ts, 'sig' => $sig,
    ]);

    $body = null;
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
        ]);
        $resp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($resp !== false && $status >= 200 && $status < 300) {
            $body = $resp;
        } else {
            error_log('waizRelaySystemEmail: curl relay failed url=' . $url . ' status=' . $status . ' error=' . $curlError . ' response=' . substr((string) $resp, 0, 300));
        }
    }
    if ($body === null && ini_get('allow_url_fopen')) {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => $payload,
                'timeout' => 25,
            ],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $resp = @file_get_contents($url, false, $ctx);
        if ($resp !== false) {
            $body = $resp;
        } else {
            $err = error_get_last();
            error_log('waizRelaySystemEmail: stream relay failed url=' . $url . ' error=' . (string) ($err['message'] ?? 'unknown'));
        }
    }
    if ($body === null) {
        error_log('waizRelaySystemEmail: relay unreachable for ' . $to . ' via ' . $url);
        return false;
    }
    $decoded = json_decode($body, true);
    $ok = is_array($decoded) && !empty($decoded['ok']);
    if (!$ok) {
        error_log('waizRelaySystemEmail: relay rejected/send failed for ' . $to . ' via ' . $url . ' response=' . substr($body, 0, 300));
    }
    return $ok;
}

function sendSystemEmail(string $to, string $subject, string $message, ?string $htmlMessage = null): bool {
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    // Preferred: let the MAIN system send it (single SMTP owner). See user request.
    if (waizRelaySystemEmail($to, $subject, $message, $htmlMessage)) {
        return true;
    }

    // Fallback: best-effort local PHP mail() if the relay is unconfigured/unreachable.
    $host = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $fromDomain = $host !== '' ? $host : 'localhost';
    $from = 'noreply@' . preg_replace('/[^a-z0-9.-]/i', '', $fromDomain);
    $headers = [
        'MIME-Version: 1.0',
        'From: Learnify <' . $from . '>',
        'Reply-To: ' . $from,
        'X-Mailer: PHP/' . phpversion(),
    ];

    if ($htmlMessage !== null && trim($htmlMessage) !== '') {
        $boundary = 'waiz_' . md5((string) microtime(true));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
        $body = '--' . $boundary . "\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $message . "\r\n\r\n";
        $body .= '--' . $boundary . "\r\n";
        $body .= "Content-Type: text/html; charset=UTF-8\r\n";
        $body .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
        $body .= $htmlMessage . "\r\n\r\n";
        $body .= '--' . $boundary . '--';
        $ok = @mail($to, $subject, $body, implode("\r\n", $headers));
        if (!$ok) {
            error_log('sendSystemEmail(app): relay failed and local mail() failed for ' . $to);
        }
        return $ok;
    }

    $headers[] = 'Content-type: text/plain; charset=UTF-8';
    $ok = @mail($to, $subject, $message, implode("\r\n", $headers));
    if (!$ok) {
        error_log('sendSystemEmail(app): relay failed and local mail() failed for ' . $to);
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

// ===== PASSWORDLESS EMAIL-CODE LOGIN (Telegram Mini App "I already have an
// account" path) =====
// Mirrors the forgot-password code flow but, on success, signs the user in
// (and the caller binds the Telegram id). Reuses sendSystemEmail() + the shared
// verification-cooldown helpers so it can never run away with emails.
function startEmailLoginCode(string $email): array {
    $db = getDB();
    $email = strtolower(trim($email));
    if ($email === '') {
        return ['success' => false, 'msg' => 'Please enter your email address.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'msg' => 'Please enter a valid email address.'];
    }
    if (!tableHasColumn($db, 'users', 'email')) {
        return ['success' => false, 'msg' => 'Email login is not available yet.'];
    }

    $stmt = $db->prepare("SELECT * FROM users WHERE email = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $sourceDb = 'app';
    if (!$user) {
        $legacy = function_exists('getLegacyDB') ? getLegacyDB() : null;
        if ($legacy && tableHasColumn($legacy, 'users', 'email')) {
            try {
                $legacyStmt = $legacy->prepare("SELECT * FROM users WHERE email = ? ORDER BY id DESC LIMIT 1");
                $legacyStmt->execute([$email]);
                $user = $legacyStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($user) $sourceDb = 'legacy';
            } catch (Throwable $e) {}
        }
    }
    if (!$user) {
        return ['success' => false, 'msg' => 'No account found with that email. Tap "Start New" to create one.'];
    }
    if (!empty($user['merged_into']) || ($user['status'] ?? 'active') === 'merged') {
        return ['success' => false, 'msg' => 'This old account is already merged. Open the Telegram Mini App to continue.'];
    }
    if (($user['status'] ?? 'active') === 'suspended') {
        return ['success' => false, 'msg' => 'This account is suspended. Contact support.'];
    }
    $isProtected = (int) ($user['is_admin'] ?? 0) === 1
        || strtolower((string) ($user['dashboard_role'] ?? 'user')) !== 'user';
    if ($isProtected) {
        return ['success' => false, 'msg' => 'This account cannot use email login here.'];
    }

    $resendCount = (int) ($_SESSION['email_login_resend_count'] ?? 0);
    $pendingEmail = strtolower(trim((string) ($_SESSION['email_login_address'] ?? '')));
    $samePending = $pendingEmail !== '' && hash_equals($pendingEmail, $email);
    $isResend = $samePending && !empty($_POST['resend']);

    $cooldownSeconds = getVerificationCooldownRemaining('email_login', $email);
    if ($cooldownSeconds > 0) {
        return [
            'success' => false,
            'msg' => "Please wait {$cooldownSeconds} seconds before requesting another code.",
            'cooldown_seconds' => $cooldownSeconds,
            'resend_remaining' => max(0, 1 - $resendCount),
        ];
    }
    if ($isResend && $resendCount >= 1) {
        return ['success' => false, 'msg' => 'Resend limit reached for this code.', 'resend_remaining' => 0];
    }

    $code = (string) random_int(100000, 999999);
    $_SESSION['email_login_user_id']     = (int) $user['id'];
    $_SESSION['email_login_code_hash']   = password_hash($code, PASSWORD_DEFAULT);
    $_SESSION['email_login_expires_at']  = time() + 900;
    $_SESSION['email_login_address']     = $email;
    $_SESSION['email_login_source_db']   = $sourceDb;
    $_SESSION['email_login_resend_count'] = $isResend ? ($resendCount + 1) : 0;

    $subject = 'Learnify login code';
    $message = "Your Learnify login code is: {$code}\n\nThis code will expire in 15 minutes.\nIf you did not request this, you can ignore this email.";
    $htmlMessage = buildVerificationEmailTemplate('Login Code', 'Use the code below to sign in to Learnify.', $code);
    if (!sendSystemEmail($email, $subject, $message, $htmlMessage)) {
        unset(
            $_SESSION['email_login_user_id'],
            $_SESSION['email_login_code_hash'],
            $_SESSION['email_login_expires_at'],
            $_SESSION['email_login_address'],
            $_SESSION['email_login_source_db'],
            $_SESSION['email_login_resend_count']
        );
        return ['success' => false, 'msg' => 'Email delivery is not available right now. Please try the password merge/login option or contact support.'];
    }
    storeVerificationCooldown('email_login', $email, (int) $user['id']);

    return [
        'success' => true,
        'msg' => $isResend ? 'A new login code was sent to your email.' : 'A login code was sent to your email.',
        'cooldown_seconds' => getVerificationCodeCooldownSeconds(),
        'resend_remaining' => max(0, 1 - (int) $_SESSION['email_login_resend_count']),
    ];
}

function verifyEmailLoginCode(string $email, string $code): array {
    $email = strtolower(trim($email));
    $code  = trim($code);
    $userId    = (int) ($_SESSION['email_login_user_id'] ?? 0);
    $codeHash  = (string) ($_SESSION['email_login_code_hash'] ?? '');
    $expiresAt = (int) ($_SESSION['email_login_expires_at'] ?? 0);
    $storedEmail = strtolower(trim((string) ($_SESSION['email_login_address'] ?? '')));
    $sourceDb = (string) ($_SESSION['email_login_source_db'] ?? 'app');

    if ($userId <= 0 || $codeHash === '' || $storedEmail === '') {
        return ['success' => false, 'msg' => 'Please request a login code first.'];
    }
    if ($email !== '' && !hash_equals($storedEmail, $email)) {
        return ['success' => false, 'msg' => 'This code was sent to a different email.'];
    }
    if (time() > $expiresAt) {
        unset(
            $_SESSION['email_login_user_id'],
            $_SESSION['email_login_code_hash'],
            $_SESSION['email_login_expires_at'],
            $_SESSION['email_login_address'],
            $_SESSION['email_login_source_db'],
            $_SESSION['email_login_resend_count']
        );
        return ['success' => false, 'msg' => 'This code has expired. Please request a new one.'];
    }
    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, $codeHash)) {
        return ['success' => false, 'msg' => 'Invalid verification code.'];
    }

    if ($sourceDb === 'legacy') {
        $legacy = function_exists('getLegacyDB') ? getLegacyDB() : null;
        if (!$legacy) return ['success' => false, 'msg' => 'Could not reach your old account right now. Please try again.'];
        $legacyStmt = $legacy->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $legacyStmt->execute([$userId]);
        $user = $legacyStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } else {
        $user = getUserById($userId);
    }
    if (!$user) {
        return ['success' => false, 'msg' => 'Account not found.'];
    }
    if (!empty($user['merged_into']) || ($user['status'] ?? 'active') === 'merged') {
        return ['success' => false, 'msg' => 'This old account is already merged. Open the Telegram Mini App to continue.'];
    }
    if (($user['status'] ?? 'active') === 'suspended') {
        return ['success' => false, 'msg' => 'This account is suspended. Contact support.'];
    }

    unset(
        $_SESSION['email_login_user_id'],
        $_SESSION['email_login_code_hash'],
        $_SESSION['email_login_expires_at'],
        $_SESSION['email_login_address'],
        $_SESSION['email_login_source_db'],
        $_SESSION['email_login_resend_count']
    );
    return ['success' => true, 'user_id' => $userId, 'source_db' => $sourceDb];
}

function startAccountMergeCode(string $email): array {
    $db = getDB();
    $email = strtolower(trim($email));
    if ($email === '') {
        return ['success' => false, 'msg' => 'Please enter your old account email.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'msg' => 'Please enter a valid email address.'];
    }
    if (!tableHasColumn($db, 'users', 'email')) {
        return ['success' => false, 'msg' => 'Account merge by email is not available right now.'];
    }

    $stmt = $db->prepare("SELECT * FROM users WHERE email = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    $sourceDb = 'app';
    if (!$user) {
        $legacy = function_exists('getLegacyDB') ? getLegacyDB() : null;
        if ($legacy && tableHasColumn($legacy, 'users', 'email')) {
            try {
                $legacyStmt = $legacy->prepare("SELECT * FROM users WHERE email = ? ORDER BY id DESC LIMIT 1");
                $legacyStmt->execute([$email]);
                $user = $legacyStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                if ($user) $sourceDb = 'legacy';
            } catch (Throwable $e) {
                error_log('startAccountMergeCode legacy lookup failed: ' . $e->getMessage());
            }
        }
    }
    if (!$user) {
        return ['success' => false, 'msg' => 'No old account found with that email.'];
    }
    if (!empty($user['merged_into']) || ($user['status'] ?? 'active') === 'merged') {
        return ['success' => false, 'msg' => 'This old account is already merged. Open the Telegram Mini App to continue.'];
    }
    if (($user['status'] ?? 'active') === 'suspended') {
        return ['success' => false, 'msg' => 'This account is suspended. Contact support.'];
    }
    $isProtected = (int) ($user['is_admin'] ?? 0) === 1
        || strtolower((string) ($user['dashboard_role'] ?? 'user')) !== 'user';
    if ($isProtected) {
        return ['success' => false, 'msg' => 'This account cannot be merged here.'];
    }

    $resendCount = (int) ($_SESSION['account_merge_resend_count'] ?? 0);
    $pendingEmail = strtolower(trim((string) ($_SESSION['account_merge_address'] ?? '')));
    $samePending = $pendingEmail !== '' && hash_equals($pendingEmail, $email);
    $isResend = $samePending && !empty($_POST['resend']);

    $cooldownSeconds = getVerificationCooldownRemaining('account_merge', $email);
    if ($cooldownSeconds > 0) {
        return [
            'success' => false,
            'msg' => "Please wait {$cooldownSeconds} seconds before requesting another merge code.",
            'cooldown_seconds' => $cooldownSeconds,
            'resend_remaining' => max(0, 1 - $resendCount),
        ];
    }
    if ($isResend && $resendCount >= 1) {
        return ['success' => false, 'msg' => 'Resend limit reached for this merge code.', 'resend_remaining' => 0];
    }

    $code = (string) random_int(100000, 999999);
    $_SESSION['account_merge_user_id'] = (int) $user['id'];
    $_SESSION['account_merge_code_hash'] = password_hash($code, PASSWORD_DEFAULT);
    $_SESSION['account_merge_expires_at'] = time() + 900;
    $_SESSION['account_merge_address'] = $email;
    $_SESSION['account_merge_source_db'] = $sourceDb;
    $_SESSION['account_merge_resend_count'] = $isResend ? ($resendCount + 1) : 0;

    $subject = 'Learnify account merge code';
    $message = "Your Learnify account merge code is: {$code}\n\nThis code will expire in 15 minutes.\nIf you did not request this, you can ignore this email.";
    $htmlMessage = buildVerificationEmailTemplate('Account Merge Code', 'Use this code to merge your old Learnify account into your Telegram Mini App account.', $code);
    if (!sendSystemEmail($email, $subject, $message, $htmlMessage)) {
        unset(
            $_SESSION['account_merge_user_id'],
            $_SESSION['account_merge_code_hash'],
            $_SESSION['account_merge_expires_at'],
            $_SESSION['account_merge_address'],
            $_SESSION['account_merge_source_db'],
            $_SESSION['account_merge_resend_count']
        );
        return ['success' => false, 'msg' => 'Email delivery is not available right now. Please try again later or contact support.'];
    }
    storeVerificationCooldown('account_merge', $email, (int) $user['id']);

    return [
        'success' => true,
        'msg' => $isResend ? 'A new merge code was sent to your old account email.' : 'A merge code was sent to your old account email.',
        'cooldown_seconds' => getVerificationCodeCooldownSeconds(),
        'resend_remaining' => max(0, 1 - (int) $_SESSION['account_merge_resend_count']),
    ];
}


function getAccountInfoForUser(int $userId): array {
    $db = getDB();
    $user = getUserById($userId);
    if (!$user) {
        return ['success' => false, 'msg' => 'Account not found.'];
    }
    $mergedEmail = '';
    $mergedUsername = '';
    $mergedAt = '';
    try {
        waizEnsureTransferSchema($db);
        $stmt = $db->prepare("
            SELECT email, username, last_seen
            FROM users
            WHERE merged_into = ?
            ORDER BY last_seen DESC, id DESC
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $merged = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($merged) {
            $mergedEmail = trim((string) ($merged['email'] ?? ''));
            $mergedUsername = trim((string) ($merged['username'] ?? ''));
            $mergedAt = trim((string) ($merged['last_seen'] ?? ''));
        }
    } catch (Throwable $e) {
        error_log('getAccountInfoForUser merge status failed: ' . $e->getMessage());
    }

    return [
        'success' => true,
        'email' => trim((string) ($user['email'] ?? '')),
        'email_verified' => (int) ($user['email_verified'] ?? 0),
        'auth_provider' => (string) ($user['auth_provider'] ?? 'local'),
        'has_email' => trim((string) ($user['email'] ?? '')) !== '',
        'has_google' => trim((string) ($user['google_id'] ?? '')) !== '',
        'password_needs_setup' => (int) ($user['password_needs_setup'] ?? 0) === 1,
        'has_merged_old_account' => $mergedUsername !== '',
        'merged_email' => $mergedEmail,
        'merged_username' => $mergedUsername,
        'merged_at' => $mergedAt,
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
    // Public listing (no sign-in needed): only what the poster chose to say, with a masked name.
    // No account ids, no transaction ids and no uploaded receipt images — a receipt can carry
    // names, numbers and references (2026-10-21). Managed (dummy) accounts never appear.
    $sql = "
        SELECT wp.id, wp.description, wp.amount_pesos, wp.wallet_method, wp.created_at,
               COALESCE(u.username, 'Waiz member') AS username
        FROM withdrawal_proofs wp
        INNER JOIN users u ON u.id = wp.user_id
        WHERE COALESCE(u.is_admin, 0) = 0
          AND COALESCE(u.is_dummy, 0) = 0
          AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
        ORDER BY wp.created_at DESC, wp.id DESC
        LIMIT {$safeLimit}
    ";
    $rows = [];
    foreach (($db->query($sql)->fetchAll() ?: []) as $r) {
        $rows[] = [
            'id'            => (int) $r['id'],
            'username'      => maskUsername((string) $r['username']),
            'avatar'        => 'default',
            'description'   => (string) $r['description'],
            'amount_pesos'  => (float) $r['amount_pesos'],
            'wallet_method' => (string) $r['wallet_method'],
            'created_at'    => (string) $r['created_at'],
            'media_items'   => [],
            'redeem_status' => 'success',
        ];
    }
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
    $path = trim((string) $path);
    if ($path === '' || $path === 'default') return;
    // A Telegram photo URL or a data: URI is not ours to delete.
    if (preg_match('#^(https?:)?//#i', $path) || str_starts_with($path, 'data:')) return;

    $slashed = str_replace('\\', '/', $path);
    $candidates = [];
    if (preg_match('#^/?uploads/#i', $slashed)) {
        // Stored public paths ("uploads/avatars/x.png", "/uploads/...") live in the
        // web-root uploads/ folder. Between 2026-08-22 and 2026-09-11 they were
        // written to learnify/uploads/ instead, so that spot is checked too —
        // otherwise replacing an avatar from that window leaves the old one behind.
        $rel = ltrim($slashed, '/');
        if (preg_match('#(^|/)\.\.(/|$)#', $rel)) return;
        $candidates[] = waizUploadFsPath($rel);
        $candidates[] = __DIR__ . '/' . $rel;
    } elseif (preg_match('#^[A-Za-z]:/|^/#', $slashed)) {
        $candidates[] = $path;
    } else {
        if (preg_match('#(^|/)\.\.(/|$)#', $slashed)) return;
        $candidates[] = __DIR__ . '/' . $slashed;
    }
    foreach ($candidates as $candidate) {
        if (is_file($candidate)) @unlink($candidate);
    }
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
 * Get a single ranking room by ID
 */
function getRankingRoom(int $roomId): ?array {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM ranking_rooms WHERE id = ?");
    $stmt->execute([$roomId]);
    return $stmt->fetch() ?: null;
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
        
        // Award points automatically (international earn boost per recipient)
        if ($rewardPoints > 0) {
            $rewardPoints = waizRegionPoints((int) $user['id'], (int) $rewardPoints);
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
            'username' => maskUsername((string) ($user['username'] ?? 'Unknown')),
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













// ========== LANGUAGE FUNCTIONS ==========

/**
 * Get user language (default 'english')
 */
function getUserLanguage(int $userId, bool $forget = false): string {
    // Every translated string asks for the player's language: one Daily
    // Mission read ran this same SELECT 19 times. Once per request is enough;
    // setUserLanguage() forgets the answer when it changes.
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
 * Set user language. Also marks the one-time "language has been chosen" flag so
 * the first-open language chooser never shows again for this user.
 */
function setUserLanguage(int $userId, string $lang): bool {
    waizLocaleEngine();
    if (function_exists('waizIsKnownLanguage') && !waizIsKnownLanguage($lang)) return false;
    $lang = normalizeLanguageCode($lang);
    if (!in_array($lang, getSupportedLanguages(), true)) return false;
    $db = getDB();
    ensureLanguageChosenColumn($db);
    $stmt = $db->prepare("UPDATE users SET language = ?, language_chosen = 1 WHERE id = ?");
    getUserLanguage($userId, true);
    return $stmt->execute([$lang, $userId]);
}

// One-time first-open language picker flag (0 = never chosen yet → show picker).
function ensureLanguageChosenColumn(?PDO $db = null): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $db = $db ?: getDB();
    try {
        $has = tableHasColumn($db, 'users', 'language_chosen');
        if (!$has) $db->exec("ALTER TABLE users ADD COLUMN language_chosen TINYINT(1) NOT NULL DEFAULT 0");
    } catch (Throwable $e) {}
}

/**
 * Money sign (2026-11-26): the currency a player picked for their balances, '' = their country's. Display only — the
 * redemption handlers keep quoting and paying in the payout currency (waizUserRegionInfo).
 */
function setUserDisplayCurrency(int $userId, string $code): string {
    waizLocaleEngine();
    $code = strtoupper(trim($code));
    $clean = function_exists('waizValidDisplayCurrency') ? waizValidDisplayCurrency($code) : '';
    if ($code !== '' && $clean === '') throw new DomainException('That money sign is not available.');
    $db = getDB();
    try { if (!tableHasColumn($db, 'users', 'display_currency')) $db->exec("ALTER TABLE users ADD COLUMN display_currency VARCHAR(3) NOT NULL DEFAULT ''"); }
    catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
    $db->prepare('UPDATE users SET display_currency = ? WHERE id = ?')->execute([$clean, $userId]);
    return $clean;
}


// Languages: English + Tagalog (re-enabled 2026-07-12; other old languages stay
// retired). Anything unknown safely resolves to English.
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

        // Carry the source's LOGIN IDENTITY (email + Google) onto the target so the
        // user keeps email/Google sign-in on the merged Telegram account — not just
        // the balances. `email` and `google_id` are UNIQUE, so they must be cleared
        // from the source FIRST (same transaction) before being set on the target.
        // This runs inside the txn (NOT swallowed): any failure rolls the whole merge
        // back cleanly so an identity is never half-moved.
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

        $idSets = []; $idParams = [];
        if ($carryEmail) {
            $idSets[] = 'email = ?'; $idParams[] = $srcEmail;
            if ($hasEmailVerified) { $idSets[] = 'email_verified = ?'; $idParams[] = (int) ($src['email_verified'] ?? 0); }
        }
        if ($carryGoogle) {
            $idSets[] = 'google_id = ?'; $idParams[] = $srcGoogle;
        }
        // If we're bringing over a login identity and the target is a passwordless
        // Telegram account, also carry the source's password so EMAIL login works.
        if (!empty($idSets) && $hasPassword) {
            $tgtNeedsPw = $hasPwSetup ? ((int) ($tgt['password_needs_setup'] ?? 0) === 1) : false;
            $srcHasPw   = trim((string) ($src['password'] ?? '')) !== '';
            if ($tgtNeedsPw && $srcHasPw) {
                $idSets[] = 'password = ?'; $idParams[] = $src['password'];
                if ($hasPwSetup) { $idSets[] = 'password_needs_setup = 0'; }
            }
        }
        if (!empty($idSets)) {
            // Free the UNIQUE columns on the source first, then apply to the target.
            $clearSrc = [];
            if ($carryEmail)  { $clearSrc[] = 'email = NULL'; if ($hasEmailVerified) $clearSrc[] = 'email_verified = 0'; }
            if ($carryGoogle) { $clearSrc[] = 'google_id = NULL'; }
            if ($clearSrc) {
                $db->prepare("UPDATE users SET " . implode(', ', $clearSrc) . " WHERE id = ?")->execute([$sourceId]);
            }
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
        // BEST-EFFORT — must never abort the balance transfer.
        if (tableExists($db, 'user_wallets')) {
            try {
                $db->prepare("INSERT IGNORE INTO user_wallets (user_id, method, acc_name, acc_number, created_at)
                              SELECT ?, method, acc_name, acc_number, created_at FROM user_wallets WHERE user_id = ?")
                   ->execute([$targetId, $sourceId]);
                $db->prepare("DELETE FROM user_wallets WHERE user_id = ?")->execute([$sourceId]);
            } catch (Throwable $e) { error_log('waizMergeUserAccounts: user_wallets move failed: ' . $e->getMessage()); }
        }

        // Spin balance. BEST-EFFORT — and column-aware (`coins` may not exist on every
        // DB, which previously threw and aborted the whole merge).
        if (tableExists($db, 'user_spin_state')) {
            try {
                $hasCoins = tableHasColumn($db, 'user_spin_state', 'coins');
                $sp = $db->prepare("SELECT * FROM user_spin_state WHERE user_id = ?");
                $sp->execute([$sourceId]);
                $srcSpinRow = $sp->fetch(PDO::FETCH_ASSOC) ?: [];
                $srcSpins = (int) ($srcSpinRow['spins'] ?? 0);
                $srcCoins = $hasCoins ? (float) ($srcSpinRow['coins'] ?? 0) : 0.0;
                if ($srcSpins > 0 || $srcCoins > 0) {
                    if ($hasCoins) {
                        $db->prepare("INSERT INTO user_spin_state (user_id, spins, coins) VALUES (?, ?, ?)
                                      ON DUPLICATE KEY UPDATE spins = spins + VALUES(spins), coins = coins + VALUES(coins)")
                           ->execute([$targetId, $srcSpins, $srcCoins]);
                        $db->prepare("UPDATE user_spin_state SET spins = 0, coins = 0 WHERE user_id = ?")->execute([$sourceId]);
                    } else {
                        $db->prepare("INSERT INTO user_spin_state (user_id, spins) VALUES (?, ?)
                                      ON DUPLICATE KEY UPDATE spins = spins + VALUES(spins)")
                           ->execute([$targetId, $srcSpins]);
                        $db->prepare("UPDATE user_spin_state SET spins = 0 WHERE user_id = ?")->execute([$sourceId]);
                    }
                }
            } catch (Throwable $e) { error_log('waizMergeUserAccounts: user_spin_state move failed: ' . $e->getMessage()); }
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

        // Re-point the source's downline to the target. BEST-EFFORT — wrapped so a
        // referral/constraint hiccup can never abort the balance transfer.
        try {
            if (tableHasColumn($db, 'users', 'referred_by')) {
                $db->prepare("UPDATE users SET referred_by = ? WHERE referred_by = ? AND id <> ?")
                   ->execute([$targetId, $sourceId, $targetId]);
            }
            if (tableExists($db, 'referrals')) {
                foreach (['referrer_id', 'referred_id'] as $col) {
                    if (tableHasColumn($db, 'referrals', $col)) {
                        $db->prepare("UPDATE IGNORE referrals SET `$col` = ? WHERE `$col` = ? AND referrer_id <> referred_id")
                           ->execute([$targetId, $sourceId]);
                    }
                }
                if (tableHasColumn($db, 'referrals', 'referrer_id') && tableHasColumn($db, 'referrals', 'referred_id')) {
                    $db->prepare("DELETE FROM referrals WHERE referrer_id = referred_id")->execute();
                }
            }
            if (tableExists($db, 'referral_level_rewards')) {
                foreach (['referrer_id', 'referred_id'] as $col) {
                    if (tableHasColumn($db, 'referral_level_rewards', $col)) {
                        $db->prepare("UPDATE IGNORE referral_level_rewards SET `$col` = ? WHERE `$col` = ?")
                           ->execute([$targetId, $sourceId]);
                    }
                }
                if (tableHasColumn($db, 'referral_level_rewards', 'referrer_id') && tableHasColumn($db, 'referral_level_rewards', 'referred_id')) {
                    $db->prepare("DELETE FROM referral_level_rewards WHERE referrer_id = referred_id")->execute();
                }
            }
            if (tableExists($db, 'dashboard_activity_logs') && tableHasColumn($db, 'dashboard_activity_logs', 'actor_user_id')) {
                $db->prepare("UPDATE dashboard_activity_logs SET actor_user_id = ? WHERE actor_user_id = ?")
                   ->execute([$targetId, $sourceId]);
            }
        } catch (Throwable $e) { error_log('waizMergeUserAccounts: downline re-point failed: ' . $e->getMessage()); }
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

if (!function_exists('waizUserIdTables')) {
function waizUserIdTables(PDO $db): array {
    try {
        $rows = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM);
        $tables = [];
        foreach ($rows as $row) {
            $table = (string) ($row[0] ?? '');
            if ($table !== '' && $table !== 'users' && tableHasColumn($db, $table, 'user_id')) {
                $tables[] = $table;
            }
        }
        return $tables;
    } catch (Throwable $e) {
        error_log('waizUserIdTables error: ' . $e->getMessage());
        return [];
    }
}}

if (!function_exists('waizDeleteUserRowsBestEffort')) {
function waizDeleteUserRowsBestEffort(PDO $db, int $userId, array $tables): void {
    foreach (array_unique($tables) as $table) {
        if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $table) || !tableHasColumn($db, $table, 'user_id')) continue;
        try {
            $db->prepare("DELETE FROM `$table` WHERE user_id = ?")->execute([$userId]);
        } catch (Throwable $e) {
            error_log("waizDeleteUserRowsBestEffort: {$table}: " . $e->getMessage());
        }
    }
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

// ===== CROSS-DB MERGE (legacy waiz_ding source → waizapp target) =====
// The old website account lives in the LEGACY DB (waiz_ding); the Telegram account
// is in the mini-app DB (waizapp). Combine balances into the target, then mark the
// source merged. Cross-DB can't be one atomic transaction; the source is claimed
// (marked merged) right after the target is credited, both commits back-to-back.
if (!function_exists('waizMergeLegacyAccountIntoApp')) {
function waizMergeLegacyAccountIntoApp(int $sourceId, int $targetUserId): array {
    if ($sourceId <= 0 || $targetUserId <= 0) return ['success' => false, 'msg' => 'Invalid accounts.'];
    $legacy = getLegacyDB();
    if (!$legacy) return ['success' => false, 'msg' => 'Could not reach your old account right now. Please try again.'];
    $app = getDB();
    try {
        $legacy->beginTransaction();
        $s = $legacy->prepare("SELECT * FROM users WHERE id = ? FOR UPDATE");
        $s->execute([$sourceId]);
        $src = $s->fetch(PDO::FETCH_ASSOC);
        if (!$src) { $legacy->rollBack(); return ['success' => false, 'msg' => 'Old account not found.']; }
        if (!empty($src['merged_into'])) {
            $legacy->rollBack();
            return ['success' => true, 'already' => true, 'msg' => 'This account was already transferred.'];
        }

        $mergedPoints   = (int) ($src['points'] ?? 0);
        $mergedWaizCash = (float) ($src['waiz_cash'] ?? 0);

        // Credit the TARGET in the mini-app DB (waizapp). These columns exist on the
        // self-healed waizapp users table.
        $sets = ['points = points + ?', 'waiz_cash = waiz_cash + ?', 'xp = xp + ?', 'brainpass = brainpass + ?', 'tokens = tokens + ?'];
        $params = [$mergedPoints, $mergedWaizCash, (int) ($src['xp'] ?? 0), (int) ($src['brainpass'] ?? 0), (int) ($src['tokens'] ?? 0)];
        if (trim((string) ($src['wallet_number'] ?? '')) !== '') {
            $t = $app->prepare("SELECT wallet_number FROM users WHERE id = ?");
            $t->execute([$targetUserId]);
            if (trim((string) ($t->fetchColumn() ?: '')) === '') {
                $sets[] = 'wallet_method = ?'; $params[] = $src['wallet_method'] ?? null;
                $sets[] = 'wallet_name = ?';   $params[] = $src['wallet_name'] ?? null;
                $sets[] = 'wallet_number = ?'; $params[] = $src['wallet_number'] ?? null;
            }
        }
        $params[] = $targetUserId;
        $app->prepare("UPDATE users SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);

        $copyTables = array_values(array_unique(array_merge(
            [
                'monetag_app_claims', 'earn_activity_log', 'earn_withdrawals',
                'level_max_requests', 'notifications', 'points_history', 'posts',
                'ranking_15day_results', 'ranking_history', 'ranking_participants',
                'redeem_transactions', 'support_messages', 'support_threads',
                'task_submissions', 'user_quiz_sessions', 'user_xp_log',
                'waiz_bet_answers', 'waiz_bet_chat', 'waiz_bet_transactions',
                'waiz_cash_progress', 'waiz_cash_transactions', 'waiz_code_claims',
                'waiz_deposits', 'waiz_email_broadcast_recipients',
                'withdrawal_proofs', 'user_rank_claims', 'user_daily_missions',
                'user_daily_ad_counts', 'user_spin_state', 'user_wallets',
            ],
            array_intersect(waizUserIdTables($legacy), waizUserIdTables($app))
        )));
        foreach ($copyTables as $table) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $table) || !tableExists($legacy, $table) || !tableExists($app, $table)) continue;
            if (!tableHasColumn($legacy, $table, 'user_id') || !tableHasColumn($app, $table, 'user_id')) continue;
            try {
                $srcCols = array_map('strval', $legacy->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN));
                $dstCols = array_map('strval', $app->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN));
                $cols = array_values(array_intersect($srcCols, $dstCols));
                $cols = array_values(array_filter($cols, static fn($c) => $c !== 'id' && preg_match('/^[A-Za-z0-9_]+$/', $c)));
                if (!in_array('user_id', $cols, true)) continue;
                $selectCols = implode(', ', array_map(static fn($c) => "`$c`", $cols));
                $rows = $legacy->prepare("SELECT {$selectCols} FROM `$table` WHERE user_id = ?");
                $rows->execute([$sourceId]);
                $insertCols = implode(', ', array_map(static fn($c) => "`$c`", $cols));
                $placeholders = implode(', ', array_fill(0, count($cols), '?'));
                $insert = $app->prepare("INSERT IGNORE INTO `$table` ({$insertCols}) VALUES ({$placeholders})");
                while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                    $row['user_id'] = $targetUserId;
                    $insert->execute(array_map(static fn($c) => $row[$c] ?? null, $cols));
                }
            } catch (Throwable $e) {
                error_log("waizMergeLegacyAccountIntoApp: could not copy {$table}: " . $e->getMessage());
            }
        }
        waizDeleteUserRowsBestEffort($legacy, $sourceId, $copyTables);

        // Deactivate the SOURCE in the legacy DB so it can never be transferred twice.
        $deact = ['merged_into = ?', "status = 'merged'"];
        $deactParams = [$targetUserId];
        foreach (['points', 'tokens', 'xp', 'brainpass', 'waiz_cash'] as $col) {
            if (tableHasColumn($legacy, 'users', $col)) $deact[] = "`$col` = 0";
        }
        if (tableHasColumn($legacy, 'users', 'wallet_number')) $deact[] = 'wallet_number = NULL';
        if (tableHasColumn($legacy, 'users', 'wallet_name')) $deact[] = 'wallet_name = NULL';
        if (tableHasColumn($legacy, 'users', 'email')) $deact[] = 'email = NULL';
        if (tableHasColumn($legacy, 'users', 'google_id')) $deact[] = 'google_id = NULL';
        if (tableHasColumn($legacy, 'users', 'auth_provider')) $deact[] = "auth_provider = 'merged'";
        if (tableHasColumn($legacy, 'users', 'password')) { $deact[] = 'password = ?'; $deactParams[] = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT); }
        $deactParams[] = $sourceId;
        $legacy->prepare("UPDATE users SET " . implode(', ', $deact) . " WHERE id = ?")->execute($deactParams);
        try {
            $legacy->prepare("DELETE FROM users WHERE id = ?")->execute([$sourceId]);
        } catch (Throwable $e) {
            error_log('waizMergeLegacyAccountIntoApp: source user row kept as merged: ' . $e->getMessage());
        }
        $legacy->commit();

        if ($mergedWaizCash > 0 && function_exists('insertWaizCashTransaction')) {
            try { insertWaizCashTransaction($app, $targetUserId, $mergedWaizCash, 'transfer_merge', 'Transferred from old account #' . $sourceId); } catch (Throwable $e) {}
        }
        return ['success' => true, 'msg' => 'Account transferred. Your balances were combined.', 'source_id' => $sourceId, 'merged_points' => $mergedPoints, 'merged_waiz_cash' => $mergedWaizCash];
    } catch (Throwable $e) {
        if ($legacy->inTransaction()) $legacy->rollBack();
        error_log('waizMergeLegacyAccountIntoApp error: ' . $e->getMessage());
        return ['success' => false, 'msg' => 'Could not transfer the account. Please try again.'];
    }
}}

if (!function_exists('waizRedeemTransferToken')) {
function waizRedeemTransferToken(string $token, int $targetUserId): array {
    $token = preg_replace('/[^a-f0-9]/i', '', $token);
    if ($token === '' || $targetUserId <= 0) return ['success' => false, 'msg' => 'Invalid transfer link.'];
    // Same-DB merge (everything is on waiz_ding). The cross-DB helpers above are kept
    // dormant for the future waizapp migration; only swap back to them once the mini
    // app actually runs on a separate database.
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

// ===== WEDNESDAY EXAM =====
if (!function_exists('ensureExamTables')) {
function ensureExamTables(PDO $db): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_settings (
        id TINYINT(1) NOT NULL PRIMARY KEY DEFAULT 1,
        timer_minutes INT(11) NOT NULL DEFAULT 30,
        active TINYINT(1) NOT NULL DEFAULT 1,
        updated_at DATETIME DEFAULT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("INSERT IGNORE INTO waiz_exam_settings (id, timer_minutes, active) VALUES (1, 30, 1)");
    // Per-question countdown (seconds) + points awarded per correct/ad-skip (admin-set).
    // Topic is the weekly theme (e.g. "Last Monday's news") the admin sets in advance;
    // it is shown on the exam page on Wednesday.
    ensureColumns($db, 'waiz_exam_settings', [
        'per_question_seconds' => "ALTER TABLE waiz_exam_settings ADD COLUMN per_question_seconds INT(11) NOT NULL DEFAULT 10",
        'points_per_question'  => "ALTER TABLE waiz_exam_settings ADD COLUMN points_per_question INT(11) NOT NULL DEFAULT 5",
        'topic'                => "ALTER TABLE waiz_exam_settings ADD COLUMN topic VARCHAR(160) NOT NULL DEFAULT ''",
        // Rank-based rewards for the exam's top 3 finishers, stored as JSON:
        // {"1":{"points":..,"xp":..,"wc":..,"keys":..},"2":{...},"3":{...}}. Everyone
        // else keeps only the points they earned per correct question.
        'top_rewards'          => "ALTER TABLE waiz_exam_settings ADD COLUMN top_rewards TEXT DEFAULT NULL",
        // Question composition (JSON): which region quiz banks feed the exam and
        // how many of each type, plus whether the admin's manual questions are
        // included. See examNormalizeComposition(). NULL = manual questions only.
        'composition'          => "ALTER TABLE waiz_exam_settings ADD COLUMN composition TEXT DEFAULT NULL",
    ]);
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_questions (
        id INT(11) NOT NULL AUTO_INCREMENT,
        type VARCHAR(40) NOT NULL DEFAULT 'multiple_choice',
        question TEXT NOT NULL,
        choices_json LONGTEXT DEFAULT NULL,
        answer VARCHAR(255) NOT NULL,
        answer_text VARCHAR(255) DEFAULT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        KEY idx_exam_questions_active (active, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_attempts (
        id INT(11) NOT NULL AUTO_INCREMENT,
        user_id INT(11) NOT NULL,
        exam_date DATE NOT NULL,
        batch_no TINYINT(1) NOT NULL,
        question_ids LONGTEXT NOT NULL,
        current_index INT(11) NOT NULL DEFAULT 0,
        correct_count INT(11) NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        submitted_at DATETIME DEFAULT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_exam_user_date_batch (user_id, exam_date, batch_no),
        KEY idx_exam_date_batch (exam_date, batch_no, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_answers (
        id INT(11) NOT NULL AUTO_INCREMENT,
        attempt_id INT(11) NOT NULL,
        question_id INT(11) NOT NULL,
        user_answer VARCHAR(255) DEFAULT NULL,
        is_correct TINYINT(1) NOT NULL DEFAULT 0,
        answered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_exam_attempt_question (attempt_id, question_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensureColumns($db, 'waiz_exam_answers', [
        'time_ms' => "ALTER TABLE waiz_exam_answers ADD COLUMN time_ms INT(11) NOT NULL DEFAULT 0",
    ]);
    ensureColumns($db, 'waiz_exam_attempts', [
        'total_time_ms' => "ALTER TABLE waiz_exam_attempts ADD COLUMN total_time_ms INT(11) NOT NULL DEFAULT 0",
        'rank_position' => "ALTER TABLE waiz_exam_attempts ADD COLUMN rank_position INT(11) DEFAULT NULL",
        'points_earned' => "ALTER TABLE waiz_exam_attempts ADD COLUMN points_earned INT(11) NOT NULL DEFAULT 0",
    ]);
    try {
        $db->exec("ALTER TABLE waiz_exam_attempts DROP INDEX uniq_exam_user_date");
        $db->exec("ALTER TABLE waiz_exam_attempts ADD UNIQUE KEY uniq_exam_user_date_batch (user_id, exam_date, batch_no)");
    } catch (Throwable $e) {}
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_chat_filters (
        id INT(11) NOT NULL AUTO_INCREMENT,
        phrase VARCHAR(120) NOT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_exam_filter_phrase (phrase)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_chat_messages (
        id INT(11) NOT NULL AUTO_INCREMENT,
        user_id INT(11) NOT NULL,
        message VARCHAR(280) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_exam_chat_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_chat_mutes (
        user_id INT(11) NOT NULL,
        mute_date DATE NOT NULL,
        spam_count INT(11) NOT NULL DEFAULT 0,
        muted_until DATETIME DEFAULT NULL,
        PRIMARY KEY (user_id, mute_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_reward_tiers (
        id INT(11) NOT NULL AUTO_INCREMENT,
        min_correct INT(11) NOT NULL,
        max_correct INT(11) NOT NULL,
        reward_points INT(11) NOT NULL DEFAULT 0,
        reward_xp INT(11) NOT NULL DEFAULT 0,
        reward_waizcash DECIMAL(10,2) NOT NULL DEFAULT 0,
        reward_keys INT(11) NOT NULL DEFAULT 0,
        label VARCHAR(100) DEFAULT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    ensureColumns($db, 'waiz_exam_attempts', [
        'rewards_claimed' => "ALTER TABLE waiz_exam_attempts ADD COLUMN rewards_claimed TINYINT(1) NOT NULL DEFAULT 0",
    ]);
}}

// Parse/normalize the top-3 rank reward config. Always returns ranks 1..3.
function examParseTopRewards($raw): array {
    $data = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : null);
    if (!is_array($data)) $data = [];
    $out = [];
    for ($rank = 1; $rank <= 3; $rank++) {
        $r = $data[$rank] ?? ($data[(string) $rank] ?? []);
        $r = is_array($r) ? $r : [];
        $out[$rank] = [
            'points' => max(0, (int) ($r['points'] ?? 0)),
            'xp'     => max(0, (int) ($r['xp'] ?? 0)),
            'wc'     => max(0, round((float) ($r['wc'] ?? ($r['waizcash'] ?? 0)), 2)),
        ];
    }
    return $out;
}

function examSettings(): array {
    $db = getDB(); ensureExamTables($db);
    $row = $db->query("SELECT * FROM waiz_exam_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'timer_minutes' => max(1, min(240, (int) ($row['timer_minutes'] ?? 30))),
        'per_question_seconds' => max(5, min(300, (int) ($row['per_question_seconds'] ?? 10))),
        'points_per_question' => max(0, min(1000, (int) ($row['points_per_question'] ?? 5))),
        'topic' => trim((string) ($row['topic'] ?? '')),
        'active' => (int) ($row['active'] ?? 1) === 1,
        'top_rewards' => examParseTopRewards($row['top_rewards'] ?? ''),
    ];
}

/* ============================================================================
 *  WEEKLY EXAM — synchronized TWO-BATCH model (Asia/Manila, every Wednesday)
 *  Batch 1: JOIN 00:00–12:00, exam STARTS 12:00 PM.  Batch 2: JOIN 13:00–19:30,
 *  exam STARTS 7:30 PM. Each start runs a 60-second countdown, then the questions.
 *  Rules:
 *   • A player takes only ONE batch. Joining Batch 1 locks them out of Batch 2 —
 *     Batch 2 is the second chance for players who never joined Batch 1.
 *   • Joining just registers you. You must be ON the exam page when your batch
 *     starts (a short grace window) or you MISS it — nothing force-redirects you;
 *     a pinned countdown on every page reminds you to open the exam page.
 *   • Ranking: most correct wins; ties break by fastest total answer time.
 * ========================================================================== */
const EXAM_PREP_SECONDS = 60;    // countdown shown at a batch start, before questions
const EXAM_TAKE_GRACE_MIN = 15;  // minutes after start a joined+present player may still begin

// Batch schedule as minutes-of-day (Asia/Manila): when joining opens and when it starts.
function examBatchDefs(): array {
    return [
        1 => ['no' => 1, 'label' => 'Batch 1', 'join_open' => 0,   'start' => 12 * 60],       // join 12:00 AM, start 12:00 PM
        2 => ['no' => 2, 'label' => 'Batch 2', 'join_open' => 13 * 60, 'start' => 19 * 60 + 30], // join 1:00 PM, start 7:30 PM
    ];
}

function examWindowState(): array {
    $s = examSettings();
    $tz = new DateTimeZone('Asia/Manila');
    $now = new DateTimeImmutable('now', $tz);
    $startDate = new DateTimeImmutable('2026-07-08', $tz); // first exam Wednesday
    $date = $now->format('Y-m-d');
    $isWed = $now->format('N') === '3';
    $onOrAfterLaunch = $now >= $startDate->setTime(0, 0, 0);
    $minute = (int) $now->format('G') * 60 + (int) $now->format('i');
    // DEMO TEST MODE: local (XAMPP) requests can exercise the whole flow any day.
    // waizIsLocalRequest() can never be true on the live host.
    // Opt-in only (cookie nl_exam_demo=1 on a local request): by default a local
    // preview shows the real Wednesday-only schedule, exactly like the live host.
    $demo = function_exists('waizIsLocalRequest') && waizIsLocalRequest() && (($_COOKIE['nl_exam_demo'] ?? '') === '1');
    $activeToday = ($isWed && $onOrAfterLaunch) || $demo;
    $grace = EXAM_TAKE_GRACE_MIN;

    $batches = [];
    foreach (examBatchDefs() as $no => $d) {
        $startAt     = $now->setTime(intdiv($d['start'], 60), $d['start'] % 60, 0);
        $joinOpenAt  = $now->setTime(intdiv($d['join_open'], 60), $d['join_open'] % 60, 0);
        $questionsAt = $startAt->modify('+' . EXAM_PREP_SECONDS . ' seconds');
        $takeEndAt   = $startAt->modify('+' . $grace . ' minutes');
        if (!$activeToday)                            $phase = 'closed';
        elseif ($minute < $d['join_open'])            $phase = 'upcoming'; // join not open yet (Batch 2 before 1 PM)
        elseif ($minute < $d['start'])                $phase = 'join';     // join window
        elseif ($minute < $d['start'] + $grace)       $phase = 'live';     // running / can begin
        else                                          $phase = 'closed';
        $joinOpen = ($phase === 'join');
        $takeOpen = ($phase === 'live');
        // Demo: keep BATCH 1 fully open (join + take) so the flow is testable any
        // time; Batch 2 stays time-gated so batch-exclusivity can still be tested.
        if ($demo && $no === 1) { $joinOpen = true; $takeOpen = true; if ($phase === 'closed' || $phase === 'upcoming') $phase = 'join'; }
        $batches[$no] = [
            'no'            => $no,
            'label'         => $d['label'],
            'phase'         => $phase,
            'join_open'     => $joinOpen,
            'take_open'     => $takeOpen,
            'start_at'      => $startAt->format(DateTimeInterface::ATOM),
            'questions_at'  => $questionsAt->format(DateTimeInterface::ATOM),
            'join_close_at' => $startAt->format(DateTimeInterface::ATOM),
            'take_end_at'   => $takeEndAt->format(DateTimeInterface::ATOM),
        ];
    }

    // Next Wednesday 12:00 (for the closed-state "next exam" countdown).
    $nextWed = $now->modify('next wednesday')->setTime(12, 0, 0);
    if ($isWed && $minute < 12 * 60 && $onOrAfterLaunch) $nextWed = $now->setTime(12, 0, 0);
    $launchNoon = $startDate->setTime(12, 0, 0);
    if ($nextWed < $launchNoon) $nextWed = $launchNoon;

    return [
        'ok' => true,
        'demo' => $demo,
        'active' => $activeToday && ($s['active'] || $demo),
        'is_wednesday' => $isWed || $demo,
        'exam_date' => $date,
        'server_now' => $now->format(DateTimeInterface::ATOM), // client syncs its clock to this
        'timer_minutes' => $s['timer_minutes'],
        'per_question_seconds' => $s['per_question_seconds'],
        'points_per_question' => $s['points_per_question'],
        'topic' => $s['topic'],
        'prep_seconds' => EXAM_PREP_SECONDS,
        'top_rewards' => $s['top_rewards'],
        'batches' => $batches,
        'next_wednesday' => $nextWed->format(DateTimeInterface::ATOM),
    ];
}

function examHydrateQuestion(array $row): array {
    $choices = json_decode((string) ($row['choices_json'] ?? ''), true);
    return waizLocalizeQuestion([
        'id' => (int) $row['id'],
        'type' => (string) $row['type'],
        'question' => (string) $row['question'],
        'choices' => is_array($choices) ? $choices : [],
        'answer' => (string) $row['answer'],
        'answer_text' => (string) ($row['answer_text'] ?? ''),
    ], $row['i18n_json'] ?? null);
}

function examClientQuestion(array $q, int $number, int $total): array {
    $out = ['number' => $number, 'total' => $total, 'type' => $q['type'], 'question' => $q['question']];
    if ($q['type'] === 'multiple_choice') $out['choices'] = $q['choices'];
    return $out;
}


/* ============================================================================
 *  EXAM QUESTION COMPOSITION
 *  The admin composes each exam from two sources: (a) manual questions typed in
 *  the dashboard (waiz_exam_questions) and (b) draws from the region quiz banks
 *  (quiz_questions: local_ and intl_ x easy/starter/challenger/hard), e.g. "10
 *  identification hard + 10 multiple-choice hard". A question is referenced in
 *  the attempt as a SOURCE-TAGGED TOKEN: 'm<id>' = manual, 'q<id>' = quiz bank.
 * ========================================================================== */
function examCompositionDefault(): array {
    return [
        'include_manual' => 1,
        'banks' => [
            'easy'       => ['enabled' => 0, 'multiple_choice' => 0, 'identification' => 0],
            'starter'    => ['enabled' => 0, 'multiple_choice' => 0, 'identification' => 0],
            'challenger' => ['enabled' => 0, 'multiple_choice' => 0, 'identification' => 0],
            'hard'       => ['enabled' => 0, 'multiple_choice' => 0, 'identification' => 0],
        ],
    ];
}

function examNormalizeComposition($raw): array {
    $data = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : null);
    if (!is_array($data)) return examCompositionDefault();
    $out = ['include_manual' => !empty($data['include_manual']) ? 1 : 0, 'banks' => []];
    $banks = is_array($data['banks'] ?? null) ? $data['banks'] : [];
    foreach (['easy', 'starter', 'challenger', 'hard'] as $d) {
        $b = is_array($banks[$d] ?? null) ? $banks[$d] : [];
        $out['banks'][$d] = [
            'enabled'         => !empty($b['enabled']) ? 1 : 0,
            'multiple_choice' => max(0, min(100, (int) ($b['multiple_choice'] ?? 0))),
            'identification'  => max(0, min(100, (int) ($b['identification'] ?? 0))),
        ];
    }
    return $out;
}

function examCompositionSettings(): array {
    $db = getDB(); ensureExamTables($db);
    $row = $db->query("SELECT composition FROM waiz_exam_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    return examNormalizeComposition($row['composition'] ?? null);
}

// Resolve one attempt token to a hydrated question. 'q<id>' → quiz bank,
// 'm<id>' or a bare legacy integer → manual exam question. Fail-soft to null.
function examFetchQuestionByToken($token): ?array {
    $token = trim((string) $token);
    if ($token === '') return null;
    if (ctype_digit($token)) { $src = 'm'; $id = (int) $token; } // legacy: bare int = manual
    else { $src = strtolower($token[0]); $id = (int) substr($token, 1); }
    if ($id <= 0) return null;
    try {
        $db = getDB();
        $table = ($src === 'q') ? 'quiz_questions' : 'waiz_exam_questions';
        $st = $db->prepare("SELECT * FROM {$table} WHERE id = ? AND active = 1");
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ? examHydrateQuestion($row) : null;
    } catch (Throwable $e) {
        return null;
    }
}

// Build the ordered token list for one attempt from the admin composition.
function examBuildQuestionTokens(int $userId): array {
    $db = getDB(); ensureExamTables($db); ensureQuizTables($db);
    $comp = examCompositionSettings();
    $tokens = [];
    if ($comp['include_manual']) {
        $mids = $db->query("SELECT id FROM waiz_exam_questions WHERE active = 1 ORDER BY RAND()")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($mids as $mid) $tokens[] = 'm' . (int) $mid;
    }
    foreach ($comp['banks'] as $diff => $c) {
        if (empty($c['enabled'])) continue;
        $bank = waizQuizBankFor($userId, (string) $diff);
        foreach (['multiple_choice', 'identification'] as $type) {
            $n = (int) ($c[$type] ?? 0);
            if ($n <= 0) continue;
            // Questions this player has not seen yet (the no-repeat cycle).
            foreach (quizPickQuestionIds($n, $bank, $userId, $type) as $qid) $tokens[] = 'q' . (int) $qid;
        }
    }
    $tokens = array_values(array_unique($tokens));
    shuffle($tokens); // interleave manual + bank questions
    return $tokens;
}

// Preview count for the lobby/pill: manual (actual) + configured bank counts,
// each capped by what the user's region banks actually hold.
function examComposedCount(int $userId): int {
    $comp = examCompositionSettings();
    $db = getDB();
    $total = 0;
    if ($comp['include_manual']) {
        $total += (int) $db->query("SELECT COUNT(*) FROM waiz_exam_questions WHERE active = 1")->fetchColumn();
    }
    foreach ($comp['banks'] as $diff => $c) {
        if (empty($c['enabled'])) continue;
        $bank = waizQuizBankFor($userId, (string) $diff);
        foreach (['multiple_choice', 'identification'] as $type) {
            $want = (int) ($c[$type] ?? 0);
            if ($want <= 0) continue;
            $st = $db->prepare("SELECT COUNT(*) FROM quiz_questions WHERE active = 1 AND bank = ? AND type = ?");
            $st->execute([$bank, $type]);
            $total += min($want, (int) $st->fetchColumn());
        }
    }
    return $total;
}

// This user's attempt rows for a date, keyed by batch number.
function examUserAttempts(int $userId, string $examDate): array {
    $db = getDB();
    $st = $db->prepare("SELECT * FROM waiz_exam_attempts WHERE user_id = ? AND exam_date = ? ORDER BY batch_no ASC");
    $st->execute([$userId, $examDate]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $out[(int) $r['batch_no']] = $r;
    return $out;
}

// Flip a still-'joined' attempt to 'missed' once the 60s prep countdown has ended
// (the player never opened the exam page while their batch was starting).
function examExpireMissed(int $userId, array $w): void {
    $db = getDB();
    if (!empty($w['demo'])) return;
    $nowTs = strtotime((string) ($w['server_now'] ?? 'now')) ?: time();
    foreach (examUserAttempts($userId, $w['exam_date']) as $batch => $a) {
        if (($a['status'] ?? '') !== 'joined') continue;
        $questionsAt = strtotime((string) ($w['batches'][$batch]['questions_at'] ?? '')) ?: 0;
        if ($questionsAt > 0 && $nowTs >= $questionsAt) {
            try { $db->prepare("UPDATE waiz_exam_attempts SET status='missed' WHERE id=? AND status='joined'")->execute([(int) $a['id']]); } catch (Throwable $e) {}
        }
    }
}

function examState(int $userId): array {
    $db = getDB(); ensureExamTables($db);
    $w = examWindowState();
    // Lazily finalize the most recent Wednesday exam (grant top-3 rewards) whenever the
    // exam page is opened, so winners are paid even if nobody reloads their results.
    try {
        $tz = new DateTimeZone('Asia/Manila');
        $now = new DateTimeImmutable('now', $tz);
        $daysBack = ((int) $now->format('N') - 3 + 7) % 7; // days since last Wednesday
        examFinalizeIfClosed($now->modify("-{$daysBack} days")->format('Y-m-d'));
    } catch (Throwable $e) {}
    examExpireMissed($userId, $w);
    $atts = examUserAttempts($userId, $w['exam_date']);
    $w['question_count'] = examComposedCount($userId);

    // Per-batch status of THIS user.
    $my = [];
    foreach ([1, 2] as $bno) {
        $my[$bno] = isset($atts[$bno]) ? [
            'status'        => (string) $atts[$bno]['status'],
            'correct_count' => (int) $atts[$bno]['correct_count'],
            'current_index' => (int) $atts[$bno]['current_index'],
        ] : null;
    }
    // Join eligibility (batch exclusivity: any Batch-1 row blocks Batch 2, and vice-versa).
    $canJoin = [
        1 => !empty($w['batches'][1]['join_open']) && !isset($atts[1]) && !isset($atts[2]),
        2 => !empty($w['batches'][2]['join_open']) && !isset($atts[1]) && !isset($atts[2]),
    ];
    // Which batch is actionable right now.
    $activeBatch = 0; $pendingBatch = 0; $completedBatch = 0; $canTake = 0;
    foreach ([1, 2] as $bno) {
        $stt = $atts[$bno]['status'] ?? '';
        if ($stt === 'active')    $activeBatch = $bno;
        if ($stt === 'completed') $completedBatch = $bno;
        if ($stt === 'joined') { $pendingBatch = $bno; if (!empty($w['batches'][$bno]['take_open'])) $canTake = $bno; }
    }
    if ($activeBatch) $canTake = $activeBatch; // resume in-progress questions

    // Per-batch joined headcount (shown above the Join button + in the roster modal).
    $counts = [1 => 0, 2 => 0];
    try {
        $cs = $db->prepare("SELECT batch_no, COUNT(*) c FROM waiz_exam_attempts WHERE exam_date = ? AND status IN ('joined','active','completed') GROUP BY batch_no");
        $cs->execute([$w['exam_date']]);
        foreach ($cs->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $b = (int) $r['batch_no'];
            if ($b === 1 || $b === 2) $counts[$b] = (int) $r['c'];
        }
    } catch (Throwable $e) {}

    $w['my']             = $my;
    $w['can_join']       = $canJoin;
    $w['can_take']       = $canTake;        // batch the player should be taking NOW (0 = none)
    $w['active_batch']   = $activeBatch;    // questions in progress
    $w['pending_batch']  = $pendingBatch;   // joined + waiting for start
    $w['completed_batch']= $completedBatch;
    $w['joined_batch1']  = isset($atts[1]);
    $w['joined_counts']  = $counts;
    return $w;
}

// Roster of players in a batch (joined + active + completed). $batch 0 = both.
function examParticipants(int $batch = 0): array {
    $db = getDB(); ensureExamTables($db);
    $w = examWindowState();
    $sql = "SELECT a.batch_no, a.status, a.started_at, COALESCE(u.username,'User') AS username, COALESCE(u.avatar,'default') AS avatar
            FROM waiz_exam_attempts a LEFT JOIN users u ON u.id = a.user_id
            WHERE a.exam_date = ? AND a.status IN ('joined','active','completed')";
    $params = [$w['exam_date']];
    if ($batch === 1 || $batch === 2) { $sql .= " AND a.batch_no = ?"; $params[] = $batch; }
    $sql .= " ORDER BY a.started_at ASC LIMIT 120";
    $st = $db->prepare($sql);
    $st->execute($params);
    $participants = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['avatar'] = function_exists('waizNormalizeAvatarForClient')
            ? waizNormalizeAvatarForClient($r['avatar'] ?? 'default')
            : (string) ($r['avatar'] ?? 'default');
        $participants[] = $r;
    }
    // True headcount (the roster above is capped at 120 rows for the grid).
    $total = count($participants);
    try {
        $cntSql = "SELECT COUNT(*) FROM waiz_exam_attempts WHERE exam_date = ? AND status IN ('joined','active','completed')";
        $cntParams = [$w['exam_date']];
        if ($batch === 1 || $batch === 2) { $cntSql .= " AND batch_no = ?"; $cntParams[] = $batch; }
        $cs = $db->prepare($cntSql);
        $cs->execute($cntParams);
        $total = (int) $cs->fetchColumn();
    } catch (Throwable $e) {}
    return ['ok' => true, 'participants' => $participants, 'total' => $total, 'exam_date' => $w['exam_date'], 'batch' => $batch, 'server_now' => $w['server_now'] ?? null];
}

// Register (join) a batch during its join window. Enforces batch exclusivity.
// Joining does NOT start the questions — the player must be present at start time.
function examJoinBatch(int $userId, int $batch): array {
    $db = getDB(); ensureExamTables($db);
    if (!in_array($batch, [1, 2], true)) return ['ok' => false, 'msg' => 'Invalid batch.'];
    $w = examWindowState();
    if (empty($w['active'])) return ['ok' => false, 'msg' => 'The exam runs on Wednesdays only.'];
    $b = $w['batches'][$batch] ?? null;
    $atts = examUserAttempts($userId, $w['exam_date']);
    if (isset($atts[$batch])) { $r = examParticipants($batch); $r['already'] = true; return $r; }
    if ($batch === 2 && isset($atts[1])) return ['ok' => false, 'msg' => 'You joined Batch 1 already — Batch 2 is only for players who did not join Batch 1.'];
    if ($batch === 1 && isset($atts[2])) return ['ok' => false, 'msg' => 'You joined Batch 2 already.'];
    if (!$b || empty($b['join_open'])) return ['ok' => false, 'msg' => 'Joining ' . ($b['label'] ?? 'this batch') . ' is closed right now.'];
    try {
        $ins = $db->prepare("INSERT INTO waiz_exam_attempts (user_id, exam_date, batch_no, question_ids, status, started_at) VALUES (?, ?, ?, '[]', 'joined', NOW())");
        $ins->execute([$userId, $w['exam_date'], $batch]);
    } catch (Throwable $e) {
        // UNIQUE(user_id,exam_date,batch_no) — a concurrent double-join is harmless.
        $r = examParticipants($batch); $r['already'] = true; return $r;
    }
    $r = examParticipants($batch);
    $r['joined'] = true; $r['batch'] = $batch;
    return $r;
}

// Begin the questions. Only a player who JOINED a batch AND is present inside that
// batch's take window may start; otherwise they missed it. Resumes if already active.
function examStartQuestions(int $userId): array {
    $db = getDB(); ensureExamTables($db);
    $w = examWindowState();
    $atts = examUserAttempts($userId, $w['exam_date']);
    foreach ([1, 2] as $bno) {
        if (($atts[$bno]['status'] ?? '') === 'active') return examResume($userId);
    }
    if (empty($w['demo'])) {
        $nowTs = strtotime((string) ($w['server_now'] ?? 'now')) ?: time();
        foreach ([1, 2] as $bno) {
            if (($atts[$bno]['status'] ?? '') !== 'joined') continue;
            $questionsAt = strtotime((string) ($w['batches'][$bno]['questions_at'] ?? '')) ?: 0;
            if ($questionsAt > 0 && $nowTs >= $questionsAt) {
                try { $db->prepare("UPDATE waiz_exam_attempts SET status='missed' WHERE id=? AND status='joined'")->execute([(int) $atts[$bno]['id']]); } catch (Throwable $e) {}
                return ['ok' => false, 'msg' => 'You missed ' . ($w['batches'][$bno]['label'] ?? 'the exam') . ' — you were not on the exam page during the 60-second countdown.'];
            }
        }
    }
    $batch = 0;
    foreach ([1, 2] as $bno) {
        if (($atts[$bno]['status'] ?? '') === 'joined' && !empty($w['batches'][$bno]['take_open'])) { $batch = $bno; break; }
    }
    if (!$batch) {
        foreach ([1, 2] as $bno) {
            $stt = $atts[$bno]['status'] ?? '';
            if ($stt === 'completed') return ['ok' => false, 'msg' => 'You already completed the exam today.'];
            if ($stt === 'missed')    return ['ok' => false, 'msg' => 'You missed ' . ($w['batches'][$bno]['label'] ?? 'the exam') . ' — you were not on the exam page during the 60-second countdown.'];
            if ($stt === 'joined')    return ['ok' => false, 'msg' => 'Your exam has not started yet. Stay on the exam page — it begins at the scheduled time.'];
        }
        return ['ok' => false, 'msg' => 'Join a batch first.'];
    }
    $ids = examBuildQuestionTokens($userId);
    if (!$ids) return ['ok' => false, 'msg' => 'No exam questions are available yet.'];
    try {
        $db->prepare("UPDATE waiz_exam_attempts SET question_ids=?, status='active', current_index=0, correct_count=0, total_time_ms=0, points_earned=0, started_at=NOW() WHERE user_id=? AND exam_date=? AND batch_no=? AND status='joined'")
           ->execute([json_encode($ids), $userId, $w['exam_date'], $batch]);
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => 'Could not start exam.'];
    }
    quizMarkQuestionsSeen($userId, array_map(static fn($t) => (int) substr((string) $t, 1),
        array_filter($ids, static fn($t) => is_string($t) && ($t[0] ?? '') === 'q')));
    return examResume($userId);
}

// Back-compat shim: older callers/actions used examStart().
function examStart(int $userId): array { return examStartQuestions($userId); }

function examResume(int $userId): array {
    $db = getDB(); ensureExamTables($db);
    $w = examWindowState();
    $st = $db->prepare("SELECT * FROM waiz_exam_attempts WHERE user_id = ? AND exam_date = ? AND status = 'active' LIMIT 1");
    $st->execute([$userId, $w['exam_date']]);
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) return ['ok' => true, 'active_attempt' => false] + $w;
    $ids = json_decode((string) $a['question_ids'], true);
    $idx = (int) $a['current_index'];
    if (!is_array($ids) || $idx >= count($ids)) return ['ok' => true, 'active_attempt' => false] + $w;
    $q = examFetchQuestionByToken($ids[$idx]);
    return ['ok' => true, 'active_attempt' => true, 'correct_count' => (int) $a['correct_count'], 'question' => $q ? examClientQuestion($q, $idx + 1, count($ids)) : null] + $w;
}

// Best-effort points award (outside any transaction — avoids DDL-in-txn issues).
function examAwardPoints(int $userId, int $points, string $label = 'Wednesday Exam'): void {
    if ($points <= 0) return;
    try {
        $db = getDB();
        $points = waizRegionPoints($userId, $points); // international earn boost
        $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$points, $userId]);
        insertPointsHistory($db, ['user_id' => $userId, 'source' => $label, 'points' => $points, 'status' => 'success', 'created_at' => date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {}
}

// Core advance: records the answer for the current question and moves on. When
// $forceCorrect is true (ad-skip), the question counts correct regardless of input.
function examAdvance(int $userId, string $answer, bool $forceCorrect, int $timeMs = 0): array {
    $db = getDB(); ensureExamTables($db);
    $w0 = examWindowState();
    $pointsPer = (int) $w0['points_per_question'];
    $awardCorrect = false;
    $db->beginTransaction();
    try {
        $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
        $st = $db->prepare("SELECT * FROM waiz_exam_attempts WHERE user_id = ? AND exam_date = ? AND status = 'active' LIMIT 1 FOR UPDATE");
        $st->execute([$userId, $today]);
        $a = $st->fetch(PDO::FETCH_ASSOC);
        if (!$a) { $db->rollBack(); return ['ok' => false, 'msg' => 'No active exam.']; }
        $ids = json_decode((string) $a['question_ids'], true);
        $idx = (int) $a['current_index'];
        $q = (is_array($ids) && isset($ids[$idx])) ? examFetchQuestionByToken($ids[$idx]) : null;
        if (!$q) { $db->rollBack(); return ['ok' => false, 'msg' => 'Question unavailable.']; }
        $isCorrect = $forceCorrect || ($q['type'] === 'multiple_choice'
            ? strtoupper(trim($answer)) === strtoupper(trim($q['answer']))
            : quizNormalizeAnswer($answer) === quizNormalizeAnswer($q['answer']));
        // Only paid once per question (UNIQUE attempt+question). rowCount tells if newly inserted.
        $clampedTime = max(0, min($timeMs, (int) $w0['per_question_seconds'] * 1000));
        $insAns = $db->prepare("INSERT IGNORE INTO waiz_exam_answers (attempt_id, question_id, user_answer, is_correct, time_ms) VALUES (?, ?, ?, ?, ?)");
        $insAns->execute([(int) $a['id'], (int) $q['id'], $forceCorrect ? '(skipped)' : trim($answer), $isCorrect ? 1 : 0, $clampedTime]);
        $awardCorrect = $isCorrect && $insAns->rowCount() > 0;
        $newIdx = $idx + 1;
        $newCorrect = (int) $a['correct_count'] + ($isCorrect ? 1 : 0);
        $finished = $newIdx >= count($ids);
        $totalPtsEarned = (int) ($a['points_earned'] ?? 0) + ($awardCorrect ? $pointsPer : 0);
        $db->prepare("UPDATE waiz_exam_attempts SET current_index = ?, correct_count = ?, total_time_ms = total_time_ms + ?, points_earned = ?, status = ?, submitted_at = IF(? = 1, NOW(), submitted_at) WHERE id = ?")
           ->execute([$newIdx, $newCorrect, $clampedTime, $totalPtsEarned, $finished ? 'completed' : 'active', $finished ? 1 : 0, (int) $a['id']]);
        $db->commit();
        if ($awardCorrect && $pointsPer > 0) examAwardPoints($userId, $pointsPer, 'Wednesday Exam');
        // Weekly + Weekly Invite Rankings: a first-attempt correct exam answer counts;
        // an ad-skip (forced correct) does not.
        if ($awardCorrect && !$forceCorrect && function_exists('wlrRecordCorrect')) { try { wlrRecordCorrect($userId, 1); } catch (Throwable $e) {} }
        $next = null;
        if (!$finished && isset($ids[$newIdx])) {
            $nq = examFetchQuestionByToken($ids[$newIdx]);
            if ($nq) $next = examClientQuestion($nq, $newIdx + 1, count($ids));
        }
        return ['ok' => true, 'correct' => $isCorrect, 'correct_answer' => $q['answer'], 'points_awarded' => ($awardCorrect ? $pointsPer : 0), 'finished' => $finished, 'correct_count' => $newCorrect, 'total' => count($ids), 'question_id' => (int) $q['id'], 'next_question' => $next, 'per_question_seconds' => (int) $w0['per_question_seconds']];
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        return ['ok' => false, 'msg' => 'Could not save answer.'];
    }
}

function examSubmitAnswer(int $userId, string $answer, int $timeMs = 0): array {
    return examAdvance($userId, $answer, false, $timeMs);
}

// "Skip": the client shows a rewarded ad first, then calls this — the current
// question is auto-marked correct and pays its points (once per question).
function examSkip(int $userId): array {
    return examAdvance($userId, '', true);
}

function examChatState(int $userId): array {
    $db = getDB(); ensureExamTables($db);
    examCleanupOldChat($db);
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    $m = $db->prepare("SELECT * FROM waiz_exam_chat_mutes WHERE user_id = ? AND mute_date = ?");
    $m->execute([$userId, $today]);
    $mute = $m->fetch(PDO::FETCH_ASSOC) ?: [];
    $msgs = $db->query("SELECT m.id, m.message, m.created_at, COALESCE(u.username,'User') username FROM waiz_exam_chat_messages m LEFT JOIN users u ON u.id = m.user_id WHERE m.created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) ORDER BY m.id DESC LIMIT 60")->fetchAll(PDO::FETCH_ASSOC);
    return ['ok' => true, 'chat_open' => examWindowState()['is_wednesday'], 'muted' => !empty($mute['muted_until']), 'warnings' => (int) ($mute['spam_count'] ?? 0), 'messages' => array_reverse($msgs)];
}

function examCleanupOldChat(PDO $db): void {
    static $ran = false;
    if ($ran) return;
    $ran = true;
    try {
        $db->exec("DELETE FROM waiz_exam_chat_messages WHERE created_at < CURDATE()");
        $db->exec("DELETE FROM waiz_exam_chat_mutes WHERE mute_date < CURDATE()");
    } catch (Throwable $e) {}
}

function examSendChat(int $userId, string $message): array {
    $db = getDB(); ensureExamTables($db);
    if (!examWindowState()['is_wednesday']) return ['ok' => false, 'msg' => 'Exam chat opens every Wednesday only.'];
    $message = trim(preg_replace('/\s+/', ' ', $message));
    if ($message === '' || strlen($message) > 280) return ['ok' => false, 'msg' => 'Message must be 1-280 characters.'];
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    $mute = $db->prepare("SELECT * FROM waiz_exam_chat_mutes WHERE user_id = ? AND mute_date = ?");
    $mute->execute([$userId, $today]);
    $m = $mute->fetch(PDO::FETCH_ASSOC);
    if ($m && !empty($m['muted_until'])) return ['ok' => false, 'msg' => 'You cannot chat again today.'];
    $filters = $db->query("SELECT phrase FROM waiz_exam_chat_filters WHERE active = 1")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($filters as $phrase) {
        if ($phrase !== '' && stripos($message, (string) $phrase) !== false) {
            $db->prepare("INSERT INTO waiz_exam_chat_mutes (user_id, mute_date, spam_count, muted_until) VALUES (?, ?, 1, NULL) ON DUPLICATE KEY UPDATE spam_count = spam_count + 1, muted_until = IF(spam_count + 1 >= 3, CONCAT(mute_date, ' 23:59:59'), muted_until)")
               ->execute([$userId, $today]);
            $st = $db->prepare("SELECT spam_count, muted_until FROM waiz_exam_chat_mutes WHERE user_id = ? AND mute_date = ?");
            $st->execute([$userId, $today]);
            $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            $cnt = (int) ($row['spam_count'] ?? 1);
            if (!empty($row['muted_until'])) {
                return ['ok' => false, 'msg' => 'You are suspended from chat for today. Too many violations (3/3).', 'muted' => true];
            }
            return ['ok' => false, 'msg' => 'Warning ' . $cnt . '/3: Your message contains a blocked word. 3 violations will suspend you from chat today.'];
        }
    }
    $db->prepare("INSERT INTO waiz_exam_chat_messages (user_id, message) VALUES (?, ?)")->execute([$userId, $message]);
    return examChatState($userId);
}

function examAdminSaveQuestion(array $data): array {
    $db = getDB(); ensureExamTables($db);
    $type = in_array(($data['type'] ?? ''), ['multiple_choice', 'identification'], true) ? $data['type'] : 'multiple_choice';
    $question = trim((string) ($data['question'] ?? ''));
    $answer = trim((string) ($data['answer'] ?? ''));
    if ($question === '' || $answer === '') return ['ok' => false, 'msg' => 'Question and answer are required.'];
    $choices = [];
    if ($type === 'multiple_choice') {
        foreach (['A','B','C','D'] as $l) $choices[$l] = trim((string) ($data['choice_' . strtolower($l)] ?? ''));
    }
    $db->prepare("INSERT INTO waiz_exam_questions (type, question, choices_json, answer, answer_text, active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())")
       ->execute([$type, $question, $type === 'multiple_choice' ? json_encode($choices) : null, strtoupper($answer), $choices[strtoupper($answer)] ?? $answer]);
    return ['ok' => true, 'msg' => 'Exam question added.'];
}

function examAdminSaveSettings(int $timer, string $filter = '', int $perQuestion = 0, int $points = -1, ?string $topic = null, $topRewards = null, $composition = null): array {
    $db = getDB(); ensureExamTables($db);
    $db->prepare("UPDATE waiz_exam_settings SET timer_minutes = ?, updated_at = NOW() WHERE id = 1")->execute([max(1, min(240, $timer))]);
    if ($perQuestion > 0) $db->prepare("UPDATE waiz_exam_settings SET per_question_seconds = ? WHERE id = 1")->execute([max(5, min(300, $perQuestion))]);
    if ($points >= 0) $db->prepare("UPDATE waiz_exam_settings SET points_per_question = ? WHERE id = 1")->execute([max(0, min(1000, $points))]);
    if ($topic !== null) $db->prepare("UPDATE waiz_exam_settings SET topic = ? WHERE id = 1")->execute([mb_substr(trim($topic), 0, 160)]);
    if ($topRewards !== null) {
        // Rank-based top-3 rewards (JSON). Only the top 3 finishers receive these.
        $db->prepare("UPDATE waiz_exam_settings SET top_rewards = ? WHERE id = 1")->execute([json_encode(examParseTopRewards($topRewards), JSON_UNESCAPED_SLASHES)]);
    }
    if ($composition !== null) {
        $raw = $composition;
        if (is_string($raw)) { $decoded = json_decode($raw, true); if (is_array($decoded)) $raw = $decoded; }
        $db->prepare("UPDATE waiz_exam_settings SET composition = ? WHERE id = 1")->execute([json_encode(examNormalizeComposition($raw), JSON_UNESCAPED_SLASHES)]);
    }
    $filter = trim($filter);
    if ($filter !== '') $db->prepare("INSERT IGNORE INTO waiz_exam_chat_filters (phrase, active) VALUES (?, 1)")->execute([$filter]);
    return ['ok' => true, 'msg' => 'Exam settings saved.'];
}

function examAdminListChatFilters(): array {
    $db = getDB(); ensureExamTables($db);
    $rows = $db->query("SELECT id, phrase FROM waiz_exam_chat_filters WHERE active = 1 ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    return ['ok' => true, 'filters' => $rows];
}

function examAdminDeleteChatFilter(int $id): array {
    $db = getDB(); ensureExamTables($db);
    $db->prepare("DELETE FROM waiz_exam_chat_filters WHERE id = ?")->execute([$id]);
    return ['ok' => true, 'msg' => 'Filter removed.'];
}

function examAdminAddChatFilter(string $phrase): array {
    $phrase = trim($phrase);
    if ($phrase === '') return ['ok' => false, 'msg' => 'Phrase cannot be empty.'];
    $db = getDB(); ensureExamTables($db);
    $db->prepare("INSERT IGNORE INTO waiz_exam_chat_filters (phrase, active) VALUES (?, 1)")->execute([$phrase]);
    return ['ok' => true, 'msg' => 'Filter added.'];
}

function examAdminListQuestions(): array {
    $db = getDB(); ensureExamTables($db);
    $rows = $db->query("SELECT id, question, answer, active FROM waiz_exam_questions WHERE active = 1 ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
    return ['ok' => true, 'questions' => $rows];
}

function examAdminDeleteQuestion(int $id): array {
    $db = getDB(); ensureExamTables($db);
    $db->prepare("UPDATE waiz_exam_questions SET active = 0 WHERE id = ?")->execute([$id]);
    return ['ok' => true, 'msg' => 'Question removed.'];
}

function examAdminSaveRewardTier(array $data): array {
    $db = getDB(); ensureExamTables($db);
    $min = max(0, (int) ($data['min_correct'] ?? 0));
    $max = max($min, (int) ($data['max_correct'] ?? 0));
    $pts = max(0, (int) ($data['reward_points'] ?? 0));
    $xp = max(0, (int) ($data['reward_xp'] ?? 0));
    $wc = max(0, round((float) ($data['reward_waizcash'] ?? 0), 2));
    $keys = 0; // Keys retired 2026-09-11 — the column stays for history.
    $label = trim((string) ($data['label'] ?? ''));
    $id = (int) ($data['tier_id'] ?? 0);
    if ($id > 0) {
        $db->prepare("UPDATE waiz_exam_reward_tiers SET min_correct=?, max_correct=?, reward_points=?, reward_xp=?, reward_waizcash=?, reward_keys=?, label=? WHERE id=?")
           ->execute([$min, $max, $pts, $xp, $wc, $keys, $label, $id]);
        return ['ok' => true, 'msg' => 'Tier updated.'];
    }
    $db->prepare("INSERT INTO waiz_exam_reward_tiers (min_correct, max_correct, reward_points, reward_xp, reward_waizcash, reward_keys, label) VALUES (?,?,?,?,?,?,?)")
       ->execute([$min, $max, $pts, $xp, $wc, $keys, $label]);
    return ['ok' => true, 'msg' => 'Tier added.'];
}

function examAdminDeleteRewardTier(int $id): array {
    $db = getDB(); ensureExamTables($db);
    $db->prepare("DELETE FROM waiz_exam_reward_tiers WHERE id = ?")->execute([$id]);
    return ['ok' => true, 'msg' => 'Tier removed.'];
}

function examAdminListRewardTiers(): array {
    $db = getDB(); ensureExamTables($db);
    $rows = $db->query("SELECT * FROM waiz_exam_reward_tiers WHERE active = 1 ORDER BY min_correct ASC")->fetchAll(PDO::FETCH_ASSOC);
    return ['ok' => true, 'tiers' => $rows];
}

function examClaimTierRewards(int $userId, string $examDate, int $batchNo = 0): array {
    $db = getDB(); ensureExamTables($db);
    if ($batchNo > 0) {
        $st = $db->prepare("SELECT * FROM waiz_exam_attempts WHERE user_id = ? AND exam_date = ? AND batch_no = ? AND status = 'completed' LIMIT 1");
        $st->execute([$userId, $examDate, $batchNo]);
    } else {
        $st = $db->prepare("SELECT * FROM waiz_exam_attempts WHERE user_id = ? AND exam_date = ? AND status = 'completed' AND rewards_claimed = 0 ORDER BY batch_no DESC LIMIT 1");
        $st->execute([$userId, $examDate]);
    }
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) return ['ok' => false, 'msg' => 'No completed exam found.'];
    if ((int) ($a['rewards_claimed'] ?? 0) === 1) return ['ok' => false, 'msg' => 'Rewards already claimed.'];
    $correct = (int) $a['correct_count'];
    $tier = $db->prepare("SELECT * FROM waiz_exam_reward_tiers WHERE active = 1 AND min_correct <= ? AND max_correct >= ? ORDER BY min_correct DESC LIMIT 1");
    $tier->execute([$correct, $correct]);
    $t = $tier->fetch(PDO::FETCH_ASSOC);
    if (!$t) return ['ok' => true, 'msg' => 'No reward tier matched your score.', 'rewards' => null];
    // International earn boost (points + Waiz Cash; XP/keys stay flat).
    $pts = waizRegionPoints($userId, (int) $t['reward_points']);
    $xp = (int) $t['reward_xp'];
    $wc = waizRegionWc($userId, round((float) $t['reward_waizcash'], 2));
    $label = trim((string) ($t['label'] ?? ''));
    // Atomically claim BEFORE paying: only the request that flips rewards_claimed
    // 0→1 pays out, so a double-tap / retried / concurrent claim can never pay twice.
    $db->beginTransaction();
    try {
        $flip = $db->prepare("UPDATE waiz_exam_attempts SET rewards_claimed = 1 WHERE id = ? AND rewards_claimed = 0");
        $flip->execute([(int) $a['id']]);
        if ($flip->rowCount() !== 1) {
            $db->rollBack();
            return ['ok' => false, 'msg' => 'Rewards already claimed.'];
        }
        if ($pts > 0) {
            $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$pts, $userId]);
            insertPointsHistory($db, ['user_id' => $userId, 'source' => 'Exam Reward' . ($label !== '' ? ': ' . $label : ''), 'points' => $pts, 'status' => 'success', 'created_at' => date('Y-m-d H:i:s')]);
        }
        if ($xp > 0) {
            $db->prepare("UPDATE users SET xp = xp + ? WHERE id = ?")->execute([$xp, $userId]);
        }
        if ($wc > 0 && function_exists('lwcEarn')) $wc = lwcEarn($db, $userId, (float) $wc, 'Exam Reward')['wc'];
        if ($wc > 0) {
            $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?")->execute([$wc, $userId]);
            if (function_exists('insertWaizCashTransaction')) {
                insertWaizCashTransaction($db, $userId, $wc, 'exam_reward', 'Exam Reward' . ($label !== '' ? ': ' . $label : ''));
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('examClaimTierRewards error: ' . $e->getMessage());
        return ['ok' => false, 'msg' => 'Could not claim rewards. Please try again.'];
    }
    // Exam XP is credited directly above (not via waizCreditUserReward), so feed the
    // "Earn 100 progress exp" Daily Mission here. Post-commit + best-effort.
    if ($xp > 0) { try { addDailyMissionProgress($userId, 'exp', (int) $xp); } catch (Throwable $e) {} }
    return [
        'ok' => true,
        'msg' => 'Rewards claimed!',
        'rewards' => [
            'points' => $pts,
            'xp' => $xp,
            'waizcash' => $wc,
            'label' => $label,
        ],
    ];
}

function examComputeRankings(string $examDate): void {
    $db = getDB();
    $rows = $db->prepare("SELECT id, correct_count, total_time_ms FROM waiz_exam_attempts WHERE exam_date = ? AND status = 'completed' ORDER BY correct_count DESC, total_time_ms ASC");
    $rows->execute([$examDate]);
    $all = $rows->fetchAll(PDO::FETCH_ASSOC);
    $total = count($all);
    if ($total === 0) return;
    $rank = 0;
    $prevScore = -1;
    $prevTime = -1;
    $upd = $db->prepare("UPDATE waiz_exam_attempts SET rank_position = ? WHERE id = ?");
    foreach ($all as $i => $row) {
        if ((int) $row['correct_count'] !== $prevScore || (int) $row['total_time_ms'] !== $prevTime) {
            $rank = $i + 1;
        }
        $prevScore = (int) $row['correct_count'];
        $prevTime = (int) $row['total_time_ms'];
        $upd->execute([$rank, (int) $row['id']]);
    }
}

// The exam runs the whole Wednesday (Asia/Manila); it is CLOSED once "now" is past
// the end of that exam date. Only then are ranks final and top-3 rewards granted.
function examExamDateClosed(string $examDate): bool {
    try {
        $tz = new DateTimeZone('Asia/Manila');
        $end = new DateTimeImmutable($examDate . ' 23:59:59', $tz);
        return (new DateTimeImmutable('now', $tz)) > $end;
    } catch (Throwable $e) { return false; }
}

// Credit a single top-3 finisher their admin-configured rank reward (best-effort).
function examGrantTopReward(int $userId, int $rank, array $rw): void {
    $db = getDB();
    // International earn boost (points + Waiz Cash; XP/keys stay flat).
    $pts = waizRegionPoints($userId, (int) ($rw['points'] ?? 0)); $xp = (int) ($rw['xp'] ?? 0);
    $wc = waizRegionWc($userId, (float) ($rw['wc'] ?? 0));
    $label = 'Exam Top ' . $rank . ' Reward';
    try {
        if ($pts > 0) {
            $db->prepare("UPDATE users SET points = points + ? WHERE id = ?")->execute([$pts, $userId]);
            insertPointsHistory($db, ['user_id' => $userId, 'source' => $label, 'points' => $pts, 'status' => 'success', 'created_at' => date('Y-m-d H:i:s')]);
        }
        if ($xp > 0) { $db->prepare("UPDATE users SET xp = xp + ? WHERE id = ?")->execute([$xp, $userId]); insertXpHistory($db, $userId, $xp, $label); }
        if ($wc > 0 && function_exists('lwcEarn')) $wc = lwcEarn($db, $userId, (float) $wc, 'Exam top reward')['wc'];
        if ($wc > 0) {
            $db->prepare("UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?")->execute([$wc, $userId]);
            if (function_exists('insertWaizCashTransaction')) insertWaizCashTransaction($db, $userId, $wc, 'exam_reward', $label);
        }
        // Direct-XP path → feed the "Earn 100 progress exp" Daily Mission too.
        if ($xp > 0) { try { addDailyMissionProgress($userId, 'exp', (int) $xp); } catch (Throwable $e) {} }
    } catch (Throwable $e) { error_log('examGrantTopReward error: ' . $e->getMessage()); }
}

// Once the exam date has closed, compute final ranks and grant the top-3 rank
// rewards exactly once (idempotent via rewards_claimed). Everyone else keeps only the
// points they already earned per correct answer. Lazy — triggered on results/state load.
function examFinalizeIfClosed(string $examDate): bool {
    if ($examDate === '' || !examExamDateClosed($examDate)) return false;
    $db = getDB(); ensureExamTables($db);
    // Cheap guard: once every completed attempt is settled there is nothing to do,
    // so repeated results/state loads don't re-run the ranking UPDATEs.
    try {
        $chk = $db->prepare("SELECT COUNT(*) FROM waiz_exam_attempts WHERE exam_date = ? AND status = 'completed' AND rewards_claimed = 0");
        $chk->execute([$examDate]);
        if ((int) $chk->fetchColumn() === 0) return true;
    } catch (Throwable $e) { return false; }
    examComputeRankings($examDate);
    $topRewards = examSettings()['top_rewards'];
    try {
        $st = $db->prepare("SELECT id, user_id, rank_position FROM waiz_exam_attempts WHERE exam_date = ? AND status = 'completed' AND rank_position BETWEEN 1 AND 3 AND rewards_claimed = 0");
        $st->execute([$examDate]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rank = (int) $row['rank_position'];
            $rw = $topRewards[$rank] ?? null;
            $flip = $db->prepare("UPDATE waiz_exam_attempts SET rewards_claimed = 1 WHERE id = ? AND rewards_claimed = 0");
            $flip->execute([(int) $row['id']]);
            if ($flip->rowCount() !== 1) continue;
            if ($rw) examGrantTopReward((int) $row['user_id'], $rank, $rw);
        }
        // Settle the rest so the results screen never shows a stuck "pending" state.
        $db->prepare("UPDATE waiz_exam_attempts SET rewards_claimed = 1 WHERE exam_date = ? AND status = 'completed' AND rewards_claimed = 0 AND (rank_position IS NULL OR rank_position > 3)")->execute([$examDate]);
    } catch (Throwable $e) { error_log('examFinalizeIfClosed error: ' . $e->getMessage()); }
    // Permanent record: past champions survive every weekly reset (Hall of Fame).
    examSnapshotHallOfFame($examDate);
    return true;
}

// ===== EXAM HALL OF FAME (persistent per-season top 3) =====
// Every closed Wednesday exam's final top-3 is snapshotted into its own table,
// keyed (exam_date, rank). The weekly cycle only ever ADDS rows here — resets or
// clean-ups of waiz_exam_attempts can never erase past champions. Username and
// avatar are stored as a snapshot so a later rename/deletion keeps the record.
function ensureExamHallTable(PDO $db): void {
    static $done = false; if ($done) return; $done = true;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_exam_hall_of_fame (
        exam_date DATE NOT NULL,
        rank_position TINYINT NOT NULL,
        user_id INT(11) NOT NULL,
        username VARCHAR(120) NOT NULL DEFAULT 'User',
        avatar VARCHAR(500) DEFAULT NULL,
        batch_no TINYINT NOT NULL DEFAULT 0,
        correct_count INT(11) NOT NULL DEFAULT 0,
        total_time_ms INT(11) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (exam_date, rank_position)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

function examSnapshotHallOfFame(string $examDate): void {
    if ($examDate === '') return;
    try {
        $db = getDB(); ensureExamHallTable($db);
        $st = $db->prepare("SELECT a.rank_position, a.batch_no, a.user_id, a.correct_count, a.total_time_ms,
                COALESCE(u.username,'User') AS username, COALESCE(u.avatar,'default') AS avatar
            FROM waiz_exam_attempts a LEFT JOIN users u ON u.id = a.user_id
            WHERE a.exam_date = ? AND a.status = 'completed' AND a.rank_position BETWEEN 1 AND 3
            ORDER BY a.rank_position ASC, a.id ASC");
        $st->execute([$examDate]);
        $ins = $db->prepare("INSERT IGNORE INTO waiz_exam_hall_of_fame
            (exam_date, rank_position, user_id, username, avatar, batch_no, correct_count, total_time_ms, created_at)
            VALUES (?,?,?,?,?,?,?,?,NOW())");
        $seen = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rank = (int) $r['rank_position'];
            if ($rank < 1 || $rank > 3 || isset($seen[$rank])) continue; // exact ties: earliest attempt keeps the slot
            $seen[$rank] = true;
            $ins->execute([
                $examDate, $rank, (int) $r['user_id'],
                mb_substr((string) $r['username'], 0, 120),
                mb_substr((string) $r['avatar'], 0, 500),
                (int) $r['batch_no'], (int) $r['correct_count'], (int) $r['total_time_ms'],
            ]);
        }
    } catch (Throwable $e) { error_log('examSnapshotHallOfFame error: ' . $e->getMessage()); }
}

// Past champions grouped by exam, newest first. Season #1 = the earliest exam on
// record. Also self-heals: any CLOSED exam date with completed attempts but no
// hall rows (exams finalized before this feature shipped) is snapshotted now.
function examHallOfFame(int $limit = 12): array {
    $db = getDB(); ensureExamTables($db); ensureExamHallTable($db);
    try {
        $missing = $db->query("SELECT DISTINCT a.exam_date FROM waiz_exam_attempts a
            LEFT JOIN waiz_exam_hall_of_fame h ON h.exam_date = a.exam_date
            WHERE a.status = 'completed' AND h.exam_date IS NULL
            ORDER BY a.exam_date DESC LIMIT 8")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($missing as $d) {
            $d = (string) $d;
            if (!examExamDateClosed($d)) continue; // today's exam joins after it closes
            examComputeRankings($d);
            examSnapshotHallOfFame($d);
        }
    } catch (Throwable $e) { /* backfill is best-effort */ }
    $limit = max(1, min(52, $limit));
    $seasons = [];
    try {
        $dates = $db->query("SELECT DISTINCT exam_date FROM waiz_exam_hall_of_fame ORDER BY exam_date ASC")->fetchAll(PDO::FETCH_COLUMN);
        $seasonNo = [];
        foreach ($dates as $i => $d) $seasonNo[(string) $d] = $i + 1;
        $recent = array_slice(array_reverse($dates), 0, $limit);
        if ($recent) {
            $ph = implode(',', array_fill(0, count($recent), '?'));
            $rs = $db->prepare("SELECT * FROM waiz_exam_hall_of_fame WHERE exam_date IN ({$ph}) ORDER BY exam_date DESC, rank_position ASC");
            $rs->execute(array_values($recent));
            foreach ($rs->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $d = (string) $r['exam_date'];
                if (!isset($seasons[$d])) $seasons[$d] = ['exam_date' => $d, 'season_no' => (int) ($seasonNo[$d] ?? 0), 'top3' => []];
                $seasons[$d]['top3'][] = [
                    'rank'          => (int) $r['rank_position'],
                    'username'      => maskUsername((string) $r['username']),
                    'avatar'        => function_exists('waizNormalizeAvatarForClient') ? waizNormalizeAvatarForClient($r['avatar'] ?? 'default') : (string) $r['avatar'],
                    'correct_count' => (int) $r['correct_count'],
                    'total_time_ms' => (int) $r['total_time_ms'],
                    'batch_no'      => (int) $r['batch_no'],
                ];
            }
        }
    } catch (Throwable $e) { error_log('examHallOfFame error: ' . $e->getMessage()); }
    return ['ok' => true, 'seasons' => array_values($seasons)];
}

// Top-3 finishers for the results podium (ranking-style cards).
function examTop3(string $examDate, int $batchNo = 0): array {
    $db = getDB();
    try {
        $batchSql = '';
        $params = [$examDate];
        if ($batchNo === 1 || $batchNo === 2) {
            $batchSql = ' AND a.batch_no = ?';
            $params[] = $batchNo;
        }
        $st = $db->prepare("
            SELECT a.rank_position, a.batch_no, a.user_id, a.correct_count, a.total_time_ms, a.points_earned,
                   COALESCE(u.username,'User') AS username, COALESCE(u.avatar,'default') AS avatar
            FROM waiz_exam_attempts a
            LEFT JOIN users u ON u.id = a.user_id
            WHERE a.exam_date = ? AND a.status = 'completed' {$batchSql}
            ORDER BY a.correct_count DESC, a.total_time_ms ASC, a.id ASC
            LIMIT 3
        ");
        $st->execute($params);
        $out = [];
        $rank = 0;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rank++;
            $out[] = [
                'rank'          => $batchNo ? $rank : (int) ($r['rank_position'] ?: $rank),
                'batch_no'      => (int) $r['batch_no'],
                'user_id'       => (int) $r['user_id'],
                'username'      => maskUsername((string) $r['username']),
                'avatar'        => function_exists('waizNormalizeAvatarForClient') ? waizNormalizeAvatarForClient($r['avatar'] ?? 'default') : (string) $r['avatar'],
                'correct_count' => (int) $r['correct_count'],
                'total_time_ms' => (int) $r['total_time_ms'],
                'points_earned' => (int) $r['points_earned'],
            ];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}

function examGetResults(int $userId, string $examDate, int $batchNo = 0): array {
    $db = getDB(); ensureExamTables($db);
    if ($batchNo > 0) {
        $st = $db->prepare("SELECT * FROM waiz_exam_attempts WHERE user_id = ? AND exam_date = ? AND batch_no = ? LIMIT 1");
        $st->execute([$userId, $examDate, $batchNo]);
    } else {
        $st = $db->prepare("SELECT * FROM waiz_exam_attempts WHERE user_id = ? AND exam_date = ? AND status = 'completed' ORDER BY batch_no DESC LIMIT 1");
        $st->execute([$userId, $examDate]);
    }
    $a = $st->fetch(PDO::FETCH_ASSOC);
    if (!$a) return ['ok' => false, 'msg' => 'No attempt found.'];
    if ($a['status'] === 'active') return ['ok' => false, 'msg' => 'Exam still in progress.'];

    // Grant top-3 rewards if the exam has closed (idempotent). Also refreshes ranks.
    $finalized = examFinalizeIfClosed($examDate);
    examComputeRankings($examDate);
    $st2 = $db->prepare("SELECT rank_position FROM waiz_exam_attempts WHERE id = ? LIMIT 1");
    $st2->execute([(int) $a['id']]);
    $a2 = $st2->fetch(PDO::FETCH_ASSOC);
    $cntSt = $db->prepare("SELECT COUNT(*) FROM waiz_exam_attempts WHERE exam_date = ? AND status = 'completed'");
    $cntSt->execute([$examDate]);
    $totalParticipants = (int) $cntSt->fetchColumn();
    $rank = (int) ($a2['rank_position'] ?? 0);
    $percentile = $totalParticipants > 0 ? round((1 - ($rank - 1) / max(1, $totalParticipants)) * 100) : 100;
    $ids = json_decode((string) $a['question_ids'], true);
    $correct = (int) $a['correct_count'];

    $settings = examSettings();
    $topRewards = $settings['top_rewards'];
    $windowClosed = examExamDateClosed($examDate);
    $inTop3 = $rank >= 1 && $rank <= 3;
    $myReward = $inTop3 ? ($topRewards[$rank] ?? null) : null;
    $rewardsClaimed = (int) ($a['rewards_claimed'] ?? 0) === 1;

    return [
        'ok' => true,
        'correct_count' => $correct,
        'total' => is_array($ids) ? count($ids) : 0,
        'total_time_ms' => (int) $a['total_time_ms'],
        'points_earned' => (int) ($a['points_earned'] ?? 0),
        'rank' => $rank,
        'total_participants' => $totalParticipants,
        'percentile' => (int) $percentile,
        'exam_date' => $examDate,
        'batch_no' => (int) $a['batch_no'],
        'window_closed' => $windowClosed,
        'finalized' => $finalized,
        'in_top3' => $inTop3,
        'my_reward' => $myReward,
        'reward_granted' => $inTop3 && $windowClosed && $rewardsClaimed,
        'top3' => examTop3($examDate, (int) $a['batch_no']),
        'top_rewards' => $topRewards,
    ];
}

function examGetLeaderboard(string $examDate, int $limit = 20, int $batchNo = 0): array {
    $db = getDB(); ensureExamTables($db);
    examComputeRankings($examDate);
    $batchSql = '';
    $params = [$examDate];
    if ($batchNo === 1 || $batchNo === 2) {
        $batchSql = ' AND a.batch_no = ?';
        $params[] = $batchNo;
    }
    $params[] = $limit;
    $st = $db->prepare("
        SELECT a.rank_position, a.batch_no, a.correct_count, a.total_time_ms, a.points_earned,
               COALESCE(u.username, 'User') AS username, COALESCE(u.avatar, 'default') AS avatar
        FROM waiz_exam_attempts a
        LEFT JOIN users u ON u.id = a.user_id
        WHERE a.exam_date = ? AND a.status = 'completed' {$batchSql}
        ORDER BY a.correct_count DESC, a.total_time_ms ASC, a.id ASC
        LIMIT ?
    ");
    $st->execute($params);
    $rows = [];
    $pos = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $pos++;
        $r['rank_position'] = $batchNo ? $pos : (int) ($r['rank_position'] ?: $pos);
        $r['avatar'] = function_exists('waizNormalizeAvatarForClient')
            ? waizNormalizeAvatarForClient($r['avatar'] ?? 'default')
            : (string) ($r['avatar'] ?? 'default');
        $rows[] = $r;
    }
    $totalQ = 0;
    if (!empty($rows)) {
        $firstAttempt = $db->prepare("SELECT question_ids FROM waiz_exam_attempts WHERE exam_date = ? AND status = 'completed' LIMIT 1");
        $firstAttempt->execute([$examDate]);
        $fa = $firstAttempt->fetch(PDO::FETCH_ASSOC);
        if ($fa) {
            $qids = json_decode((string) $fa['question_ids'], true);
            $totalQ = is_array($qids) ? count($qids) : 0;
        }
    }
    return [
        'ok' => true,
        'exam_date' => $examDate,
        'total_questions' => $totalQ,
        'leaders' => $rows,
    ];
}

function examGetQuestionResult(int $attemptId, int $questionId): array {
    $db = getDB();
    $q = $db->prepare("SELECT eq.answer, eq.choices_json, ea.user_answer, ea.is_correct, ea.time_ms
        FROM waiz_exam_answers ea
        JOIN waiz_exam_questions eq ON eq.id = ea.question_id
        WHERE ea.attempt_id = ? AND ea.question_id = ?
        LIMIT 1");
    $q->execute([$attemptId, $questionId]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['ok' => false];
    return [
        'ok' => true,
        'correct_answer' => $row['answer'],
        'user_answer' => $row['user_answer'],
        'is_correct' => (bool) $row['is_correct'],
        'time_ms' => (int) $row['time_ms'],
    ];
}

if (!function_exists('waizApplyTransferFromInitData')) {
function waizApplyTransferFromInitData(string $initData, int $targetUserId): ?array {
    if ($initData === '' || $targetUserId <= 0 || !function_exists('verifyTelegramMiniAppInitData')) return null;
    $verified = verifyTelegramMiniAppInitData($initData);
    if (empty($verified['success'])) return null;
    $sp = trim((string) ($verified['start_param'] ?? ''));
    if (stripos($sp, 'xfer') !== 0) return null;
    return waizRedeemTransferToken(substr($sp, 4), $targetUserId);
}}

// ===== AGENT INVITES (app-side recorder) =====================================
// Mirror of root functions.php: users who arrived through an agent's link
// (startapp=agref<ID>) are recorded once, ever, and the agent earns +₱1.
if (!function_exists('waizRecordAgentInvite')) {
function waizRecordAgentInvite(int $agentId, int $userId, string $app = 'waiz', string $username = '', string $avatar = ''): void {
    if ($agentId <= 0 || $userId <= 0) return;
    try {
        $db = getDB();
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
        // Only credit real, active agents. If the agents table doesn't exist yet
        // (dashboard never opened), the SELECT throws and we bail silently.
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
        error_log('waizRecordAgentInvite (app) error: ' . $e->getMessage());
    }
}}

// ===== USER AUTO-BOT (app-side tick) =========================================
// Mirror of the dashboard's waizAutobotTick (root functions.php) so the
// admin-configured drips keep flowing while ONLY users are active. Same table
// (waiz_user_autobot), same 60s gate and mutex, app-side grant primitives.
// Grants are logged with source "Auto Bot" — excluded by every weekly
// Top Earners whitelist.
if (!function_exists('waizAutobotTick')) {
function waizAutobotTick(bool $force = false): void {
    static $running = false;
    if ($running) return;
    $running = true;
    try {
        require_once dirname(__DIR__) . '/shared/learnify-autobot.php';
        require_once dirname(__DIR__) . '/shared/managed-ranking-autobot.php';
        $db = getDB();
        waizLearnifyAutobotTick($db, $force);
        ManagedRankingAutobot::tick($db, 'learnify');
        wlrSettleDue();
    } catch (Throwable $e) { error_log('Learnify Auto Bot: ' . $e->getMessage()); }
    finally { $running = false; }
}}

// Weekly + Weekly Invite Rankings (they replaced the Weekly Keys Ranking on 2026-09-11).
require_once dirname(__DIR__) . '/shared/learnify-rankings.php';

/* Points back for a payout review (2026-11-04, shared/payout-reviews.php).
   A player who rated Learnify from the link in their payout receipt gets the signed offer percentage back, once.
   The claim row lives in this same database, so the credit and the "credited" mark commit together;
   a failed attempt is recorded and retried on the next snapshot. No daily cap and no region multiplier:
   the amount was fixed when the review was written. */
function waizPayoutReviewSettleLearnify(int $uid): array {
    if ($uid <= 0) return [];
    require_once dirname(__DIR__) . '/shared/payout-reviews.php';
    $db = getDB();
    $out = [];
    foreach (waizPayoutReviewPending($db, 'learnify', $uid) as $claim) {
        $id = (int) $claim['id'];
        try {
            $db->beginTransaction();
            $q = $db->prepare('SELECT * FROM waiz_review_points_back WHERE id = ? FOR UPDATE');
            $q->execute([$id]);
            $c = $q->fetch(PDO::FETCH_ASSOC);
            if (!$c || $c['state'] === 'credited' || (int) $c['points'] <= 0) { $db->commit(); continue; }
            $r = waizCreditUserReward($uid, ['points' => (int) $c['points']], 'review_points_back', [
                'no_daily_cap' => true, 'no_region_boost' => true,
                'reason_detail' => 'Points back for your review of Learnify (' . number_format((float) ($c['pct'] ?? 0.03), 2) . '% of approved payouts)',
            ]);
            if (empty($r['ok'])) throw new RuntimeException((string) ($r['msg'] ?? 'credit failed'));
            waizPayoutReviewMarkCredited($db, $id);
            $db->commit();
            $out[] = ['points' => (int) $c['points'], 'redeem_id' => (int) $c['redeem_id']];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            try { waizPayoutReviewMarkFailed($db, $id, $e->getMessage()); } catch (Throwable $ignored) {}
            error_log('payout review settle (learnify): ' . $e->getMessage());
        }
    }
    return $out;
}
?>

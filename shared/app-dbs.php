<?php
declare(strict_types=1);
/**
 * One place where every Waiz Earn app's database is opened.
 *
 * THE FOUR APPS DO NOT SHARE A DATABASE. They share a Telegram ID and nothing
 * else, and the production dump makes that plain — u450699559_waiz_ding holds
 * 116 tables and every one of them belongs to Learnify and the waiz_* platform.
 * There is no pe_*, no hf_*, no tr_* and no wh_* table in it:
 *
 *   Learnify / platform   u450699559_waiz_ding      getDB()   (users, points_history,
 *                                                              redeem_transactions, waiz_*)
 *   PaldEarn              u450699559_paldearn       pe_*      its OWN Hostinger user
 *   Hearnify              hearnify                  hf_*
 *   Tracearn              tracearn_db               tr_*
 *
 * Before this file, three different callers each opened those connections their
 * own way — one through the whole PaldEarn game bootstrap, one through a
 * dashboard service, one not at all — so a surface could read a database that
 * held none of the data it was showing, and quietly display a fallback instead.
 * Every one of these returns null rather than throwing: an app being unreachable
 * must cost that app's rows, never the page.
 */

if (!defined('WAIZ_ROOT')) define('WAIZ_ROOT', dirname(__DIR__));
if (!function_exists('waizPromotersPdo')) {
    function waizPromotersPdo(): ?PDO
    {
        static $db = false;
        if ($db !== false) return $db;
        $db = null;
        try {
            require_once WAIZ_ROOT . '/promoters/bootstrap.php';
            $db = \Waiz\Promoters\Lib\Db::pdo();
        } catch (Throwable $e) { error_log('waizPromotersPdo: ' . $e->getMessage()); }
        return $db;
    }
}
if (!function_exists('waizHearnifyPdo')) {
    /**
     * Hearnify lives in its own database and its bootstrap pulls in the whole
     * app, which the public site has no business loading. Read its credentials
     * and open one connection.
     */
    function waizHearnifyPdo(): ?PDO
    {
        static $pdo = false;
        if ($pdo !== false) return $pdo;
        $pdo = null;
        try {
            $cfgFile = WAIZ_ROOT . '/hearnify/config/app.php';
            if (!is_file($cfgFile)) return $pdo;
            $c = require $cfgFile;
            if (!is_array($c)) return $pdo;
            $pdo = new PDO(
                'mysql:host=' . ($c['db_host'] ?? '127.0.0.1') . ';port=' . ($c['db_port'] ?? 3306) . ';dbname=' . ($c['db_name'] ?? 'hearnify') . ';charset=utf8mb4',
                (string) ($c['db_user'] ?? 'root'), (string) ($c['db_pass'] ?? ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]
            );
        } catch (Throwable $e) {
            error_log('waizHearnifyPdo: ' . $e->getMessage());
            $pdo = null;
        }
        return $pdo;
    }
}

if (!function_exists('waizPaldearnPdo')) {
    /**
     * PaldEarn has its own database and its own Hostinger user — the main app's
     * grant does not reach it. Its functions.php would drag the whole game in,
     * so read the credentials the same way it does and open one connection.
     *
     * The constants come from learnify/protected/config.local.php, which is
     * where the live overrides already live; the defaults below match
     * paldearn/functions.php exactly so the two can never disagree.
     */
    function waizPaldearnPdo(): ?PDO
    {
        try {
            require_once WAIZ_ROOT . '/paldearn/bootstrap.php';
            return \PaldEarn\DB::get();
        } catch (Throwable $e) {
            error_log('waizPaldearnPdo: ' . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('waizTracearnPdo')) {
    /** Tracearn, same story — its DSN is already in protected/tracearn.local.php. */
    function waizTracearnPdo(): ?PDO
    {
        static $pdo = false;
        if ($pdo !== false) return $pdo;
        $pdo = null;
        try {
            $file = WAIZ_ROOT . '/protected/tracearn.local.php';
            if (!is_file($file)) return $pdo;
            $c = require $file;
            if (!is_array($c) || empty($c['dsn'])) return $pdo;
            $pdo = new PDO((string) $c['dsn'], (string) ($c['user'] ?? 'root'), (string) ($c['pass'] ?? ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
        } catch (Throwable $e) {
            error_log('waizTracearnPdo: ' . $e->getMessage());
            $pdo = null;
        }
        return $pdo;
    }
}

if (!function_exists('waizMainPdo')) {
    /**
     * The main database — Learnify plus the whole waiz_* platform.
     *
     * Prefers the platform's own pooled connection when the caller already has
     * functions.php loaded, so this never opens a second connection for nothing.
     * The standalone path exists for the apps that do NOT load functions.php
     * (Hearnify is the one that matters) and mirrors getDB()'s candidate order:
     * local first when the request is local, then the host, then Hostinger's
     * remote fallback.
     */
    function waizMainPdo(): ?PDO
    {
        static $pdo = false;
        if ($pdo !== false) return $pdo;
        $pdo = null;

        // Already connected elsewhere in this process — reuse it.
        if (function_exists('getDB')) {
            try { $existing = getDB(); if ($existing instanceof PDO) return $pdo = $existing; }
            catch (Throwable $e) { /* fall through and connect on our own */ }
        }

        // functions.php defines these. Load it only for the constants when the
        // caller has not already: it is the single source for the credentials,
        // and duplicating them here is how they drift apart.
        if (!defined('DB_NAME')) {
            $cfg = WAIZ_ROOT . '/learnify/protected/config.local.php';
            if (is_file($cfg)) { @include_once $cfg; }
        }

        $local = (PHP_SAPI === 'cli')
            || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? ''));

        $tries = [];
        if ($local) {
            // The local copy of production, then the old demo database.
            $localNames = array_unique([defined('DB_LOCAL_NAME') ? DB_LOCAL_NAME : 'u450699559_waiz_ding', 'demo_db']);
            foreach ($localNames as $localName) {
                $tries[] = [
                    defined('DB_LOCAL_HOST') ? DB_LOCAL_HOST : 'localhost',
                    $localName,
                    defined('DB_LOCAL_USER') ? DB_LOCAL_USER : 'root',
                    defined('DB_LOCAL_PASS') ? DB_LOCAL_PASS : '',
                ];
            }
        }
        if (defined('DB_NAME') && defined('DB_USER')) {
            $tries[] = [defined('DB_HOST') ? DB_HOST : 'localhost', DB_NAME, DB_USER, defined('DB_PASS') ? DB_PASS : ''];
            if (defined('DB_FALLBACK_HOST') && DB_FALLBACK_HOST !== '') {
                $tries[] = [DB_FALLBACK_HOST, DB_NAME, DB_USER, defined('DB_PASS') ? DB_PASS : ''];
            }
        }

        foreach ($tries as [$h, $n, $u, $p]) {
            try {
                return $pdo = new PDO("mysql:host={$h};dbname={$n};charset=utf8mb4", $u, $p,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                     PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                     PDO::ATTR_TIMEOUT => 3]);
            } catch (Throwable $e) { $pdo = null; }
        }
        // Learnify's own login, read from its files (shared/site-db.php) — what
        // live actually runs on when this app carries no copy of the login.
        require_once __DIR__ . '/site-db.php';
        if ($pdo = waizSiteDbPdo()) return $pdo;
        error_log('waizMainPdo: no candidate connected');
        return $pdo;
    }
}

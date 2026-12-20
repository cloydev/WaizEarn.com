<?php
declare(strict_types=1);

/* ── The MAIN database, opened with Learnify's own login (2026-10-04) ────────
   Apps that do not load functions.php (Hearnify, Tracearn) used to open the
   main database with their OWN copy of the login (protected/hearnify.local.php
   learnify_db_*). On live that copy was missing or stale, so Hearnify never
   read Ad Management (its Monetag zone came back empty, test mode and the
   auto-ad switch were ignored) and never saw Learnify's Tricks.

   This reads the login the way Promoters does (promoters/lib/SiteDb.php):
   Learnify's files are TOKENIZED, never executed — only the first
   define('DB_…', '…') of each name, from the head of the file. Then it tries
   DB_HOST and, on the live server only, DB_FALLBACK_HOST — Learnify's own
   getDB() order. A local request never reaches the live fallback host. */

if (!defined('WAIZ_ROOT')) define('WAIZ_ROOT', dirname(__DIR__));

if (!function_exists('waizSiteDbConstants')) {
    /** @return array<string,string> DB_HOST / DB_FALLBACK_HOST / DB_NAME / DB_USER / DB_PASS / DB_CHARSET */
    function waizSiteDbConstants(): array
    {
        static $found = null;
        if ($found !== null) return $found;
        $names = ['DB_HOST', 'DB_FALLBACK_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_CHARSET'];
        $literal = static function (string $tok): string {
            $body = substr($tok, 1, -1);
            return $tok[0] === "'" ? (string) preg_replace('/\\\\([\\\\\'])/', '$1', $body) : stripcslashes($body);
        };
        $parse = static function (string $php) use ($names, $literal): array {
            $out = [];
            if (!function_exists('token_get_all')) {
                $code = (string) preg_replace('~/\*.*?\*/~s', '', $php);
                if (preg_match_all('~\bdefine\(\s*([\'"])(DB_[A-Z_]+)\1\s*,\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*")\s*\)~', $code, $m, PREG_SET_ORDER)) {
                    foreach ($m as $hit) if (in_array($hit[2], $names, true) && !isset($out[$hit[2]])) $out[$hit[2]] = $literal($hit[3]);
                }
                return $out;
            }
            $t = @token_get_all($php);
            $n = count($t);
            for ($i = 0; $i < $n; $i++) {
                if (!is_array($t[$i]) || $t[$i][0] !== T_STRING || strcasecmp($t[$i][1], 'define') !== 0) continue;
                $args = [];
                for ($j = $i + 1; $j < $n && count($args) < 2; $j++) {
                    $u = $t[$j];
                    if (is_array($u) && in_array($u[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) continue;
                    if ($u === '(' || $u === ',') continue;
                    if (is_array($u) && $u[0] === T_CONSTANT_ENCAPSED_STRING) { $args[] = $literal($u[1]); continue; }
                    break;
                }
                if (count($args) === 2 && in_array($args[0], $names, true) && !isset($out[$args[0]])) $out[$args[0]] = $args[1];
            }
            return $out;
        };
        foreach ([WAIZ_ROOT . '/learnify/protected/config.local.php', WAIZ_ROOT . '/learnify/functions.php',
                  WAIZ_ROOT . '/protected/config.local.php', WAIZ_ROOT . '/functions.php'] as $file) {
            if (!is_readable($file)) continue;
            $fh = @fopen($file, 'rb');
            if (!$fh) continue;
            $head = (string) fread($fh, 65536);
            fclose($fh);
            $c = $parse($head);
            if ((($c['DB_NAME'] ?? '') === '' || ($c['DB_USER'] ?? '') === '') && (int) @filesize($file) > 65536) $c = $parse((string) file_get_contents($file));
            if (($c['DB_NAME'] ?? '') !== '' && ($c['DB_USER'] ?? '') !== '') return $found = $c;
        }
        return $found = [];
    }
}

if (!function_exists('waizSiteDbPdo')) {
    /** The main database with Learnify's login, or null. One connection per request. */
    function waizSiteDbPdo(): ?PDO
    {
        static $pdo = false;
        if ($pdo !== false) return $pdo;
        $pdo = null;
        $c = waizSiteDbConstants();
        if (!$c) { error_log('waizSiteDbPdo: no database login found in the site files'); return null; }
        $local = PHP_SAPI === 'cli' || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? ''));
        $hosts = [$c['DB_HOST'] ?? 'localhost'];
        if (!$local && ($c['DB_FALLBACK_HOST'] ?? '') !== '' && $c['DB_FALLBACK_HOST'] !== $hosts[0]) $hosts[] = $c['DB_FALLBACK_HOST'];
        foreach ($hosts as $host) {
            try {
                $pdo = new PDO('mysql:host=' . $host . ';dbname=' . $c['DB_NAME'] . ';charset=' . ($c['DB_CHARSET'] ?? 'utf8mb4'), $c['DB_USER'], $c['DB_PASS'] ?? '',
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 4]);
                require_once __DIR__ . '/db-session.php';
                waizDbSessionInit($pdo);
                return $pdo;
            } catch (Throwable $e) {
                error_log('waizSiteDbPdo ' . $host . ': ' . ((int) (($e instanceof PDOException) ? ($e->errorInfo[1] ?? $e->getCode()) : 0)));
                $pdo = null;
            }
        }
        return $pdo;
    }
}

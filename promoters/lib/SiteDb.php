<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/**
 * The site's own database login, read from Learnify's files (2026-10-03).
 *
 * Promoters lives in Learnify's database (wpr_* tables). A copied password
 * goes stale the day the host password changes, and the deployment guide once
 * asked for a hand-made config pointing at a separate database — both left
 * live Promoters on "login refused". Reading Learnify's own login at runtime
 * keeps both apps on exactly the same database and login.
 *
 * Files are TOKENIZED, never executed: functions.php defines hundreds of
 * functions and runs start-up code that does not belong in a Promoters
 * request. The first define('DB_…', '…') of each name is taken — the one PHP
 * itself uses, since every define there is guarded by !defined(). Only the
 * head of a big file is read first (the defines sit at the top); the whole
 * file only when the head has no login.
 *
 * Sources, in order (each a separate login, deduplicated):
 *   learnify/protected/config.local.php, learnify/functions.php,
 *   protected/config.local.php, functions.php
 */
final class SiteDb
{
    private const NAMES = ['DB_HOST', 'DB_FALLBACK_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_CHARSET'];
    private const HEAD_BYTES = 65536;

    private static ?string $testFile = null;
    private static ?array $cache = null;

    /** Tests point the reader at a scratch file (CLI only), never at the live login. */
    public static function useFile(?string $file): void
    {
        if (PHP_SAPI !== 'cli') return;
        self::$testFile = $file;
        self::$cache = null;
    }

    /** @return list<string> the files that may carry the site's database login */
    public static function files(): array
    {
        if (self::$testFile !== null) return [self::$testFile];
        $root = WAIZ_ROOT;
        return array_values(array_filter([
            $root . '/learnify/protected/config.local.php', $root . '/learnify/functions.php',
            $root . '/protected/config.local.php', $root . '/functions.php',
        ], 'is_readable'));
    }

    /** Back-compat: the first file that carries a login. */
    public static function file(): ?string
    {
        foreach (self::files() as $f) if (self::constants($f)) return $f;
        return null;
    }

    /** @return array<string,string> constant => value (only the names above) found in one file */
    public static function constants(?string $file = null): array
    {
        $file ??= self::files()[0] ?? null;
        if ($file === null || !is_readable($file)) return [];
        $size = (int) @filesize($file);
        $fh = @fopen($file, 'rb');
        if (!$fh) return [];
        $head = (string) fread($fh, self::HEAD_BYTES);
        fclose($fh);
        $out = self::parse($head);
        if ((($out['DB_NAME'] ?? '') === '' || ($out['DB_USER'] ?? '') === '') && $size > self::HEAD_BYTES) {
            $out = self::parse((string) file_get_contents($file));
        }
        return $out;
    }

    /**
     * Every distinct login the site's files define, each with its host and —
     * in production only — its fallback host. On a developer machine the
     * fallback host is the LIVE server, which a local request must never reach.
     *
     * @return list<array{label:string,dsn:string,user:string,pass:string}>
     */
    public static function candidates(bool $allowFallback): array
    {
        $out = [];
        $seen = [];
        foreach (self::logins() as $label => $c) {
            $charset = $c['DB_CHARSET'] ?? 'utf8mb4';
            $hosts = [[$label, $c['DB_HOST'] ?? 'localhost']];
            if ($allowFallback && ($c['DB_FALLBACK_HOST'] ?? '') !== '' && $c['DB_FALLBACK_HOST'] !== ($c['DB_HOST'] ?? 'localhost')) {
                $hosts[] = [$label . '-fallback', $c['DB_FALLBACK_HOST']];
            }
            foreach ($hosts as [$l, $host]) {
                $dsn = 'mysql:host=' . $host . ';dbname=' . $c['DB_NAME'] . ';charset=' . $charset;
                $key = $dsn . '|' . $c['DB_USER'] . '|' . sha1($c['DB_PASS'] ?? '');
                if (isset($seen[$key])) continue;
                $seen[$key] = true;
                $out[] = ['label' => $l, 'dsn' => $dsn, 'user' => $c['DB_USER'], 'pass' => $c['DB_PASS'] ?? ''];
            }
        }
        return $out;
    }

    /** One line for an error message: which files were read and what they gave (never a secret). */
    public static function describe(): string
    {
        $logins = self::logins();
        if (!$logins) return 'no database login found in ' . (self::files() ? implode(', ', array_map(static fn($f) => basename(dirname($f)) . '/' . basename($f), self::files())) : 'any site file');
        return count($logins) . ' site login(s) found';
    }

    /** @return array<string,array<string,string>> label => constants, for every file with a complete login */
    private static function logins(): array
    {
        if (self::$cache !== null) return self::$cache;
        $out = [];
        foreach (self::files() as $f) {
            $c = self::constants($f);
            if (($c['DB_NAME'] ?? '') === '' || ($c['DB_USER'] ?? '') === '') continue;
            $label = str_contains(str_replace('\\', '/', $f), '/learnify/') ? 'learnify' : 'site';
            if (isset($out[$label])) $label .= '2';
            $out[$label] = $c;
        }
        return self::$cache = $out;
    }

    /** First define('NAME', 'literal') of each wanted name, outside comments. */
    private static function parse(string $php): array
    {
        $out = [];
        if (function_exists('token_get_all')) {
            $tokens = @token_get_all($php);
            $n = count($tokens);
            for ($i = 0; $i < $n; $i++) {
                $t = $tokens[$i];
                if (!is_array($t) || $t[0] !== T_STRING || strcasecmp($t[1], 'define') !== 0) continue;
                $args = [];
                for ($j = $i + 1; $j < $n && count($args) < 2; $j++) {
                    $u = $tokens[$j];
                    if (is_array($u) && in_array($u[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) continue;
                    if ($u === '(' || $u === ',') continue;
                    if (is_array($u) && $u[0] === T_CONSTANT_ENCAPSED_STRING) { $args[] = self::literal($u[1]); continue; }
                    break;   // not define('NAME', 'literal') — skip
                }
                if (count($args) === 2 && in_array($args[0], self::NAMES, true) && !isset($out[$args[0]])) $out[$args[0]] = $args[1];
            }
            return $out;
        }
        // No tokenizer extension on this host: strip block comments (only those —
        // a # or // may sit inside a password), then match.
        $code = (string) preg_replace('~/\*.*?\*/~s', '', $php);
        if (preg_match_all('~\bdefine\(\s*([\'"])(DB_[A-Z_]+)\1\s*,\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*")\s*\)~', $code, $m, PREG_SET_ORDER)) {
            foreach ($m as $hit) if (in_array($hit[2], self::NAMES, true) && !isset($out[$hit[2]])) $out[$hit[2]] = self::literal($hit[3]);
        }
        return $out;
    }

    private static function literal(string $tok): string
    {
        $q = $tok[0];
        $body = substr($tok, 1, -1);
        // In a single-quoted PHP string only \\ and \' are escapes — one pass.
        if ($q === "'") return (string) preg_replace('/\\\\([\\\\\'])/', '$1', $body);
        return stripcslashes($body);   // a double-quoted literal without variables
    }
}

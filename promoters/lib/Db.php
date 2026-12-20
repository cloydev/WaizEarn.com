<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

/**
 * The one Promoters database connection.
 *
 * Every money movement, reservation and wallet change happens on THIS
 * connection, inside transactions. There is no cross-database transaction and
 * no fallback host: an unreachable database is an error, never a quiet switch
 * to another server.
 *
 * The session runs in UTC and in strict mode, so local MariaDB (non-strict by
 * default) behaves exactly like the live host.
 */
final class Db
{
    private static ?PDO $pdo = null;
    /** Which login connected ('config', 'learnify', 'learnify-fallback'), for the system check. */
    private static string $source = '';
    /** Why the last attempt failed (labels + MySQL codes, never a secret). */
    private static string $lastError = '';

    /**
     * Where to connect, in order (2026-10-03):
     *  - db_source = 'learnify' (or production with no db_dsn): Learnify's own
     *    login from learnify/functions.php — always the one that works live.
     *  - db_dsn: that login; in production, when it names the SAME database as
     *    Learnify, Learnify's login is tried next (a copied password that went
     *    stale). Never a different database: that would split the data.
     *
     * @return list<array{label:string,dsn:string,user:string,pass:string}>
     */
    public static function candidates(): array
    {
        /* 2026-10-04: in production Promoters ALWAYS runs in Learnify's
           database with Learnify's own login — the operator's decision. A
           config db_dsn (the old guide asked for a separate, hand-made
           database) is used only when db_source = 'config' says so, or when no
           site login can be found at all. */
        $prod = Config::env() === 'production';
        $source = (string) Config::get('db_source', '');
        $dsn = (string) Config::get('db_dsn', '');
        $config = $dsn !== '' && !str_contains($dsn, '<')
            ? [['label' => 'config', 'dsn' => $dsn, 'user' => (string) Config::get('db_user', ''), 'pass' => (string) Config::get('db_password', '')]]
            : [];
        if ($prod || $source === 'learnify') {
            $site = SiteDb::candidates($prod);
            return $site ?: $config;
        }
        if ($source === 'config') return $config;
        return $config ?: SiteDb::candidates(false);
    }

    public static function dbName(string $dsn): string
    {
        return preg_match('/(?:^|;)dbname=([^;]+)/', $dsn, $m) ? $m[1] : '';
    }

    public static function source(): string { return self::$source; }
    public static function lastError(): string { return self::$lastError; }

    /** A MySQL failure in words a person can act on (no host secrets, no password). */
    private static function reason(\PDOException $e): string
    {
        $code = (int) ($e->errorInfo[1] ?? $e->getCode());
        return match ($code) {
            1045 => 'login refused (1045)',
            1044 => 'no access to the database (1044)',
            1049 => 'database does not exist (1049)',
            2002, 2003, 2006 => 'database server unreachable (' . $code . ')',
            1040 => 'too many connections (1040)',
            default => 'error ' . $code,
        };
    }

    public static function pdo(): PDO
    {
        if (self::$pdo) return self::$pdo;
        $candidates = self::candidates();
        if (!$candidates) throw new ApiError('SERVICE_NOT_CONFIGURED', 'The Promoters database is not configured (' . SiteDb::describe() . ').', 503);
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 4,
        ];
        $fails = [];
        foreach ($candidates as $c) {
            try {
                self::$pdo = new PDO($c['dsn'], $c['user'], $c['pass'], $options);
                self::$source = $c['label'];
                break;
            } catch (PDOException $e) {
                $fails[] = $c['label'] . ': ' . self::reason($e);
            }
        }
        if (!self::$pdo) {
            self::$lastError = implode('; ', $fails);
            // No site login among them: say what the site files gave (never a secret).
            if (!array_filter($candidates, static fn($c) => $c['label'] !== 'config')) self::$lastError .= '; ' . SiteDb::describe();
            error_log('Promoters DB connect failed — ' . self::$lastError);
            throw new ApiError('SERVICE_UNAVAILABLE', 'The Promoters database could not be reached (' . self::$lastError . ').', 503, true);
        }
        self::$lastError = '';
        // One round trip. NAMES ... COLLATE keeps native parameters and
        // literals on the tables' collation (see shared/db-session.php).
        self::$pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+00:00', SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        self::$pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
        return self::$pdo;
    }

    /** Tests swap connections between databases. */
    public static function reset(): void { self::$pdo = null; self::$source = ''; self::$lastError = ''; }

    public static function run(string $sql, array $args = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($args);
        return $st;
    }

    public static function one(string $sql, array $args = []): ?array
    {
        $row = self::run($sql, $args)->fetch();
        return $row === false ? null : $row;
    }

    public static function all(string $sql, array $args = []): array
    {
        return self::run($sql, $args)->fetchAll();
    }

    public static function value(string $sql, array $args = []): mixed
    {
        $v = self::run($sql, $args)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function insert(string $table, array $row): int
    {
        self::assertIdent($table);
        $cols = array_keys($row);
        foreach ($cols as $c) self::assertIdent($c);
        $sql = 'INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')';
        self::run($sql, array_values($row));
        return (int) self::pdo()->lastInsertId();
    }

    /** UPDATE with an explicit WHERE; returns affected rows. */
    public static function update(string $table, array $set, string $where, array $whereArgs = []): int
    {
        self::assertIdent($table);
        $parts = [];
        foreach (array_keys($set) as $c) { self::assertIdent($c); $parts[] = $c . ' = ?'; }
        return self::run('UPDATE ' . $table . ' SET ' . implode(', ', $parts) . ' WHERE ' . $where, [...array_values($set), ...$whereArgs])->rowCount();
    }

    public static function inTransaction(): bool
    {
        return self::$pdo !== null && self::$pdo->inTransaction();
    }

    /**
     * Run $fn in a transaction. A deadlock or lock-wait timeout is retried:
     * callers never perform network I/O inside, so replaying is safe.
     */
    public static function transaction(callable $fn, int $retries = 2): mixed
    {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) return $fn();
        for ($attempt = 0; ; $attempt++) {
            $pdo->beginTransaction();
            try {
                $result = $fn();
                $pdo->commit();
                Events::flush();
                return $result;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                Events::discard();
                $driverCode = $e instanceof PDOException ? (int) ($e->errorInfo[1] ?? 0) : 0;
                if (in_array($driverCode, [1213, 1205], true) && $attempt < $retries) {
                    usleep(random_int(20000, 80000));
                    continue;
                }
                throw $e;
            }
        }
    }

    public static function isDuplicate(Throwable $e): bool
    {
        return $e instanceof PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    public static function assertIdent(string $name): void
    {
        if (!preg_match('/^[a-z_][a-z0-9_]{0,63}$/', $name)) throw new \InvalidArgumentException('Bad identifier');
    }

    /** "?, ?, ?" for an IN list. */
    public static function in(array $values): string
    {
        return implode(',', array_fill(0, max(1, count($values)), '?'));
    }
}

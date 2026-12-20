<?php
/**
 * Every connection speaks the tables' own collation.
 *
 * The live server (MariaDB 11.8) hands each new connection
 * collation_connection = utf8mb4_unicode_ci while the client handshake leaves
 * character_set_client on utf8mb4_general_ci. With native prepared statements
 * a bound string then arrives as general_ci and a literal in the same SQL as
 * unicode_ci — both COERCIBLE — so any `? <> ''`, `? = 'x'`, `COALESCE(?, '')`
 * fails with
 *
 *   1267 Illegal mix of collations (utf8mb4_general_ci,COERCIBLE)
 *        and (utf8mb4_unicode_ci,COERCIBLE) for operation '<>'
 *
 * That was the Get Code claim and Daily Mission error, and the weekly ranking
 * awards in error_log. SET NAMES ... COLLATE sets the client, connection and
 * result collations together, so parameters and literals always agree — and
 * agree with the tables, which are all utf8mb4_unicode_ci. Reproduce locally
 * with `SET collation_connection = utf8mb4_unicode_ci` on a fresh connection.
 *
 * One round trip: the time zone rides in the same SET statement.
 */
if (!class_exists('WaizPDO', false)) {
    /**
     * The main connection, minus the repeated no-op DDL (2026-11-06).
     *
     * The lazy schema self-heal runs `CREATE TABLE IF NOT EXISTS` for every
     * feature table on every request — one Daily Mission warm-up issued 22 of
     * them for tables that all existed. Each still takes a metadata lock and a
     * round trip. This connection reads the table list once (SHOW TABLES) the
     * first time such a statement arrives and skips the ones already there.
     *
     * Only outside a transaction: inside one, DDL implicitly commits, and code
     * written around that behaviour must keep getting it. Outside one, a
     * CREATE TABLE IF NOT EXISTS for an existing table changes nothing, so
     * skipping it is exactly equivalent. DROP/RENAME forget the list.
     */
    class WaizPDO extends PDO
    {
        /** @var array<string,bool>|null */
        private ?array $knownTables = null;

        #[\ReturnTypeWillChange]
        public function exec($statement)
        {
            $sql = (string) $statement;
            if (preg_match('/^\s*CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?([A-Za-z0-9_$]+)`?[\s(]/i', $sql, $m) && !$this->inTransaction()) {
                $name = strtolower($m[1]);
                if ($this->knownTables === null) $this->loadKnownTables();
                if ($this->knownTables !== null && isset($this->knownTables[$name])) return 0;
                $result = parent::exec($sql);
                if ($this->knownTables !== null) $this->knownTables[$name] = true;
                return $result;
            }
            if (preg_match('/^\s*(DROP|RENAME)\b|^\s*ALTER\s+TABLE\b.*\bRENAME\b/is', $sql)) $this->knownTables = null;
            return parent::exec($sql);
        }

        private function loadKnownTables(): void
        {
            try {
                $tables = [];
                foreach (parent::query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $tables[strtolower((string) $t)] = true;
                $this->knownTables = $tables;
            } catch (Throwable $e) {
                $this->knownTables = null;
            }
        }
    }
}

if (!function_exists('waizDbSessionInit')) {
    function waizDbSessionInit(PDO $pdo, ?string $timeZone = '+08:00'): void
    {
        $names = 'SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci';
        $zone = ($timeZone !== null && preg_match('/^[+-]\d{2}:\d{2}$/D', $timeZone)) ? $timeZone : null;
        try {
            $pdo->exec($names . ($zone !== null ? ", time_zone = '" . $zone . "'" : ''));
        } catch (Throwable $e) {
            try { $pdo->exec($names); } catch (Throwable $e) {}
            if ($zone !== null) {
                try { $pdo->exec("SET time_zone = '" . $zone . "'"); } catch (Throwable $e) {}
            }
        }
    }
}

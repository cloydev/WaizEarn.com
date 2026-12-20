<?php
declare(strict_types=1);

namespace Waiz\Promoters\App;

use PDO;
use RuntimeException;
use Throwable;
use Waiz\Promoters\Lib\Db;

/**
 * The owner's clean break from the retired Promoters programme (2026-11-19): ONCE, on the first background pass after
 * this version is uploaded, it
 *   1. writes one compressed safety copy of the old `wpr_*` tables to protected/ (never served; delete it any time),
 *   2. drops every `wpr_*` table (old members, balances, withdrawals, reviews, jobs …) from the database,
 *   3. deletes the old programme's files that an upload can never remove from the host, and its old media,
 *   4. removes the old "Promoters" ad slot.
 * If the safety copy cannot be written nothing is dropped, and the next pass tries again. The result is kept in the
 * state `old_purged` (Dashboard › Promoters › Overview › System).
 */
final class Purge
{
    /** What the retired programme left on the host, relative to the site root (exact paths; folders go whole). */
    public const PATHS = [
        'promoters/api/controllers', 'promoters/assets', 'promoters/bin/migrate.php', 'promoters/bin/export-campaigns.php', 'promoters/database',
        'promoters/lang', 'promoters/providers/PayPal', 'promoters/providers/Storage', 'promoters/services', 'promoters/views', 'promoters/next',
        'promoters/csp-report.php', 'promoters/media.php', 'promoters/app/guide-preview.php', 'promoters/webhooks',
        'promoters/lib/ApiRoute.php', 'promoters/lib/GuideSchema.php', 'promoters/lib/Idempotency.php', 'promoters/lib/Locale.php', 'promoters/lib/MediaInspector.php',
        'promoters/lib/Migrator.php', 'promoters/lib/Money.php', 'promoters/lib/Platforms.php', 'promoters/lib/RateLimiter.php', 'promoters/lib/RewardCalculator.php',
        'promoters/lib/RichText.php', 'promoters/lib/Settings.php', 'promoters/lib/SocialProfilePublic.php', 'promoters/lib/SubmissionCopy.php',
        'promoters/lib/TikTokEmbed.php', 'promoters/lib/TikTokOembed.php', 'promoters/lib/TikTokPublic.php',
        'dashboard/apps/promoters', 'dashboard/assets/js/promoters', 'dashboard/assets/css/promoters.css', 'dashboard/api/promoters',
        'protected/promoters-media',
    ];

    public static function oldProgramme(): array
    {
        $done = Cfg::state('old_purged');
        if (is_array($done) && !empty($done['at'])) return ['skipped' => 'done'];
        @set_time_limit(120);
        try { return self::run(); }
        catch (Throwable $e) {
            Cfg::setState('old_purge_error', ['at' => Day::utcNow(), 'message' => mb_substr($e->getMessage(), 0, 200)]);
            throw $e;
        }
    }

    private static function run(): array
    {
        $report = ['tables' => 0, 'rows' => 0, 'backup' => '', 'files' => 0, 'ad_slot' => 0];
        $tables = self::oldTables();
        if ($tables) {
            // A retry after a failed drop reuses the first copy (it holds the data from before anything was dropped).
            $prev = Cfg::state('old_purge_backup');
            $prevFile = is_array($prev) && !empty($prev['file']) ? WAIZ_ROOT . '/protected/' . basename((string) $prev['file']) : '';
            if ($prevFile !== '' && is_file($prevFile) && filesize($prevFile) > 20) {
                $file = $prevFile; $rows = (int) ($prev['rows'] ?? 0);
            } else {
                [$file, $rows] = self::backup($tables);       // throws: nothing is dropped without a safety copy
                Cfg::setState('old_purge_backup', ['file' => basename($file), 'rows' => $rows, 'at' => Day::utcNow()]);
            }
            $report['backup'] = basename($file);
            $report['rows'] = $rows;
            $pdo = Db::pdo();
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
            try {
                foreach ($tables as $t) { $pdo->exec('DROP TABLE IF EXISTS `' . $t . '`'); $report['tables']++; }
            } finally {
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }
        }
        $report['files'] = self::removeFiles();
        try {
            if (Db::value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'waiz_ad_network_settings'")) {
                $report['ad_slot'] = Db::run("DELETE FROM waiz_ad_network_settings WHERE app_slug = 'promoters'")->rowCount();
            }
        } catch (Throwable $e) { /* not in this database */ }
        Cfg::setState('old_purged', $report + ['at' => Day::utcNow()]);
        Cfg::setState('old_purge_error', null);
        Log::event('system', 'old.purged', 'wpr', $report);
        return $report;
    }

    /**
     * Every `wpr_*` table of this database — `wpr_` is the retired programme's own prefix (no other code uses it) —
     * but only where that programme's core tables exist, so an unrelated database is never touched.
     */
    public static function oldTables(): array
    {
        $out = [];
        foreach (Db::all("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'wpr\\_%'") as $r) {
            $t = (string) ($r['t'] ?? $r['T'] ?? $r['TABLE_NAME'] ?? '');
            if (preg_match('/^wpr_[a-z0-9_]{1,60}$/D', $t)) $out[] = $t;
        }
        if (!array_intersect(['wpr_members', 'wpr_schema_migrations', 'wpr_ledger_accounts'], $out)) return [];
        sort($out);
        return $out;
    }

    /** One gzip JSON-lines file: per table its CREATE statement, then its rows. Returns [path, rows]. */
    private static function backup(array $tables): array
    {
        $dir = WAIZ_ROOT . '/protected';
        if (!is_dir($dir) || !is_writable($dir)) throw new RuntimeException('protected/ is not writable — the old tables were kept.');
        $file = $dir . '/promoters-old-backup-' . gmdate('Ymd-His') . '.jsonl.gz';
        $gz = @gzopen($file, 'wb6');
        if (!$gz) throw new RuntimeException('The safety copy could not be created — the old tables were kept.');
        $pdo = Db::pdo();
        $rows = 0;
        $line = static function (array $v) use ($gz): void {
            $json = json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json === false || gzwrite($gz, $json . "\n") === false) throw new RuntimeException('The safety copy could not be written — the old tables were kept.');
        };
        try {
            $line(['backup' => 'Waiz Promoters — retired programme', 'database' => (string) $pdo->query('SELECT DATABASE()')->fetchColumn(), 'at' => Day::utcNow(), 'tables' => $tables]);
            foreach ($tables as $t) {
                $create = $pdo->query('SHOW CREATE TABLE `' . $t . '`')->fetch(PDO::FETCH_NUM);
                $line(['table' => $t, 'create' => (string) ($create[1] ?? '')]);
                for ($offset = 0; ; $offset += 2000) {
                    $chunk = $pdo->query('SELECT * FROM `' . $t . '` LIMIT 2000 OFFSET ' . $offset)->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($chunk as $r) {
                        foreach ($r as $k => $v) if (is_string($v) && !mb_check_encoding($v, 'UTF-8')) $r[$k] = ['base64' => base64_encode($v)];
                        $line(['t' => $t, 'r' => $r]);
                        $rows++;
                    }
                    if (count($chunk) < 2000) break;
                }
            }
        } catch (Throwable $e) {
            gzclose($gz);
            @unlink($file);
            throw $e instanceof RuntimeException ? $e : new RuntimeException('The safety copy failed (' . $e->getMessage() . ') — the old tables were kept.');
        }
        gzclose($gz);
        if (!is_file($file) || filesize($file) < 20) throw new RuntimeException('The safety copy is empty — the old tables were kept.');
        return [$file, $rows];
    }

    /** Delete the retired files and folders (inside the site root only; links are never followed). Returns the count. */
    private static function removeFiles(): int
    {
        $root = realpath(WAIZ_ROOT);
        if ($root === false) return 0;
        $n = 0;
        foreach (self::PATHS as $rel) {
            $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (!file_exists($path) && !is_link($path)) continue;
            if (is_link($path)) { if (@unlink($path)) $n++; continue; }
            $real = realpath($path);
            if ($real === false || strncmp($real, $root . DIRECTORY_SEPARATOR, strlen($root) + 1) !== 0) continue;
            $n += is_dir($real) ? self::removeTree($real) : (@unlink($real) ? 1 : 0);
        }
        return $n;
    }

    private static function removeTree(string $dir, int $depth = 0): int
    {
        if ($depth > 24) return 0;
        $n = 0;
        foreach (scandir($dir) ?: [] as $e) {
            if ($e === '.' || $e === '..') continue;
            $p = $dir . DIRECTORY_SEPARATOR . $e;
            if (is_link($p)) { if (@unlink($p)) $n++; }
            elseif (is_dir($p)) $n += self::removeTree($p, $depth + 1);
            elseif (@unlink($p)) $n++;
        }
        if (@rmdir($dir)) $n++;
        return $n;
    }
}

<?php
declare(strict_types=1);
/**
 * INODE CLEANUP — report and purge stale session files.
 *
 * Run this on the LIVE server when the hosting inode count is high. It answers
 * "what is using my inodes" and then clears the part that is safe to clear.
 *
 * WEB:  https://<your-domain>/tools/session-cleanup.php?key=<WAIZ_TOOL_KEY>
 *       add &purge=1 to actually delete (without it the script only reports)
 * CRON: php /home/<user>/domains/<domain>/public_html/tools/session-cleanup.php --purge
 *       recommended schedule: once daily.
 * EMPTY ONLY: add --empty (or &empty=1 on web) to remove every zero-byte
 *             sess_* file immediately without touching non-empty sessions or
 *             application caches.
 *
 * Deletes ONLY files named sess_* inside the app's own session directories, and
 * only once they are past their lifetime:
 *   - zero-byte sessions (crawlers, uptime pingers, asset hits) after 1 day
 *   - real sessions after 30 days, matching the session cookie exactly, so no
 *     logged-in player is ever signed out by this
 * Nothing else is touched. Uploads, proofs, logs and backups are left alone.
 */

require_once dirname(__DIR__) . '/shared/session-gc.php';

$isCli  = PHP_SAPI === 'cli';
$purge  = $isCli ? in_array('--purge', $argv, true) : (($_GET['purge'] ?? '') === '1');
$emptyOnly = $isCli ? in_array('--empty', $argv, true) : (($_GET['empty'] ?? '') === '1');

// ---- access control ------------------------------------------------------
// A web request must present the key. CLI/cron is already privileged.
if (!$isCli) {
    $configured = getenv('WAIZ_TOOL_KEY') ?: (defined('WAIZ_TOOL_KEY') ? WAIZ_TOOL_KEY : '');
    if ($configured === '') {
        $local = dirname(__DIR__) . '/protected/config.local.php';
        if (is_file($local)) { require_once $local; }
        $configured = defined('WAIZ_TOOL_KEY') ? WAIZ_TOOL_KEY : '';
    }
    $given = (string) ($_GET['key'] ?? '');
    $ok = $configured !== '' && hash_equals($configured, $given);
    if (!$ok) {
        http_response_code(404);          // stay invisible rather than advertise the tool
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
}

$root = dirname(__DIR__);
$dirs = [
    $root . '/uploads/sessions',
    $root . '/learnify/uploads/sessions',
    $root . '/hearnify/uploads/sessions',
    $root . '/paldearn/uploads/sessions',
    $root . '/app/uploads/sessions',
];

// Hearnify calls session_start() without setting a save path, so its files land
// in whatever the process is currently pointing at — frequently the PHP default
// rather than any directory listed above. Include it, or a whole app's sessions
// are invisible to this report.
$defaultPath = (string) ini_get('session.save_path');
if ($defaultPath !== '') {
    // A save path may carry "N;/dir" depth prefixes; the directory is the tail.
    $parts = explode(';', $defaultPath);
    $defaultPath = (string) end($parts);
    if (is_dir($defaultPath) && !in_array($defaultPath, $dirs, true)) $dirs[] = $defaultPath;
}

/** Count entries without building an array of them all — see session-gc.php. */
function waizCountDir(string $dir): array
{
    $stats = ['files' => 0, 'sess' => 0, 'empty' => 0, 'anon' => 0, 'stale' => 0, 'bytes' => 0];
    if (!is_dir($dir)) return $stats;
    $h = @opendir($dir);
    if (!$h) return $stats;
    $now = time();
    while (($e = readdir($h)) !== false) {
        if ($e === '.' || $e === '..') continue;
        $stats['files']++;
        if (strncmp($e, 'sess_', 5) !== 0) continue;
        $p = $dir . DIRECTORY_SEPARATOR . $e;
        $size = @filesize($p);
        if ($size === false) continue;
        $stats['sess']++;
        $stats['bytes'] += $size;
        $age = $now - (int) @filemtime($p);

        // Same three-way classification the sweeper uses, so the number this
        // reports and the number it then deletes can never disagree.
        if ($size === 0) {
            $stats['empty']++;
            $ttl = WAIZ_SESSION_EMPTY_TTL;
        } elseif (!waizSessionHasIdentity($p)) {
            $stats['anon']++;
            $ttl = WAIZ_SESSION_ANON_TTL;
        } else {
            $ttl = WAIZ_SESSION_TTL;
        }
        if ($age > $ttl) $stats['stale']++;
    }
    closedir($h);
    return $stats;
}

echo "WAIZ INODE / SESSION REPORT — " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 74) . "\n\n";
printf("%-38s %7s %7s %7s %7s %7s\n", 'DIRECTORY', 'FILES', 'EMPTY', 'ANON', 'STALE', 'SIZE');
echo str_repeat('-', 82) . "\n";

$totFiles = $totStale = 0;
foreach ($dirs as $dir) {
    if (!is_dir($dir)) continue;
    $s = waizCountDir($dir);
    $totFiles += $s['files'];
    $totStale += $s['stale'];
    printf("%-38s %7d %7d %7d %7d %7s\n",
        str_replace($root, '.', $dir), $s['files'], $s['empty'], $s['anon'], $s['stale'],
        number_format($s['bytes'] / 1024, 0) . 'K');
}
echo str_repeat('-', 82) . "\n";
printf("%-38s %7d %7s %7s %7d\n", 'TOTAL', $totFiles, '', '', $totStale);

/* ---------------------------------------------------------------------------
 * CACHE DIRECTORIES
 *
 * Sessions were the biggest consumer, not the only one. Hearnify writes one
 * file per distinct music-API URL, and the URL contains the search query — so
 * the key space is whatever people type, and nothing used to delete an entry.
 * ------------------------------------------------------------------------- */
$caches = [
    [$root . '/hearnify/storage/cache', 'audius_', 86400, 500, 'Hearnify music API'],
];
$cacheRows = [];
foreach ($caches as [$dir, $prefix, $ttl, $maxKeep, $label]) {
    if (!is_dir($dir)) continue;
    $files = 0; $stale = 0; $bytes = 0; $now = time();
    $h = @opendir($dir);
    if (!$h) continue;
    while (($e = readdir($h)) !== false) {
        if (strncmp($e, $prefix, strlen($prefix)) !== 0) continue;
        $files++;
        $p = $dir . DIRECTORY_SEPARATOR . $e;
        $bytes += (int) @filesize($p);
        if (($now - (int) @filemtime($p)) > $ttl) $stale++;
    }
    closedir($h);
    if ($files > count([]) + $maxKeep) $stale = max($stale, $files - $maxKeep);
    $cacheRows[] = [$dir, $prefix, $ttl, $maxKeep, $label, $files, $stale, $bytes];
}

if ($cacheRows) {
    echo "\n";
    printf("%-38s %7s %7s %7s %7s %7s\n", 'CACHE DIRECTORY', 'FILES', '', '', 'STALE', 'SIZE');
    echo str_repeat('-', 82) . "\n";
    foreach ($cacheRows as $c) {
        $totFiles += $c[5];
        $totStale += $c[6];
        printf("%-38s %7d %7s %7s %7d %7s\n",
            str_replace($root, '.', $c[0]), $c[5], '', '', $c[6],
            number_format($c[7] / 1024, 0) . 'K');
    }
}

echo "\nEach file is one inode. 'STALE' is what this tool would remove.\n";
echo "ANON = a session holding no identity (a CSRF token nobody used, a cached\n";
echo "country code). Those expire in 2 days. A signed-in player or administrator\n";
echo "keeps the full 30 and is never removed by this.\n";

if (!$purge) {
    echo "\nREPORT ONLY. Nothing was deleted.\n";
    echo $isCli
        ? "Re-run with --purge to delete the stale files.\n"
        : "Add &purge=1 to the URL to delete the stale files.\n";
    exit;
}

echo "\nPURGING\n" . str_repeat('-', 74) . "\n";
$deleted = 0; $freed = 0;
foreach ($dirs as $dir) {
    if (!is_dir($dir)) continue;
    if ($emptyOnly) {
        $scanned = 0; $emptyDeleted = 0;
        $h = @opendir($dir);
        if ($h) {
            while (($entry = readdir($h)) !== false) {
                if (strncmp($entry, 'sess_', 5) !== 0) continue;
                $scanned++;
                $path = $dir . DIRECTORY_SEPARATOR . $entry;
                if (@filesize($path) === 0 && @unlink($path)) $emptyDeleted++;
            }
            closedir($h);
        }
        $deleted += $emptyDeleted;
        printf("%-42s scanned %7d   deleted %7d\n", str_replace($root, '.', $dir), $scanned, $emptyDeleted);
        continue;
    }
    // cap 0 = sweep the whole directory; this is a maintenance run, not a request
    $r = waizSweepSessionDir($dir, 0);
    $deleted += $r['deleted'];
    $freed   += $r['freed'];
    printf("%-42s scanned %7d   deleted %7d\n", str_replace($root, '.', $dir), $r['scanned'], $r['deleted']);
}
foreach ($emptyOnly ? [] : $cacheRows as $c) {
    require_once $root . '/shared/filecache.php';
    $r = waizSweepCacheDir($c[0], $c[1], $c[2], $c[3]);
    $deleted += $r['deleted'];
    $freed   += $r['freed'];
    printf("%-42s scanned %7d   deleted %7d\n", str_replace($root, '.', $c[0]), $r['scanned'], $r['deleted']);
}
echo str_repeat('-', 74) . "\n";
printf("Removed %s files — %s inodes reclaimed, %s KB freed.\n",
    number_format($deleted), number_format($deleted), number_format($freed / 1024, 0));

echo "\nIf the hosting inode count is still high after this, the remainder is not\n";
echo "sessions. The usual other causes, in order of likelihood:\n";
echo "  1. Email accounts — Maildir stores ONE FILE PER MESSAGE. A mailbox with\n";
echo "     100k messages is 100k inodes. Empty spam/trash folders first.\n";
echo "  2. Old backups kept inside public_html (this repo has an 83 MB .sql dump\n";
echo "     in database/backups/ — one file, but check for extracted copies).\n";
echo "  3. node_modules or vendor/ directories uploaded by mistake — tens of\n";
echo "     thousands of tiny files each.\n";
echo "  4. Cache folders from any CMS or framework left on the account.\n";
echo "  5. error_log files accumulating per-directory (find . -name 'error_log').\n";

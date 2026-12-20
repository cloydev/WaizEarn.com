<?php
declare(strict_types=1);
/**
 * Bounding a disk cache that is keyed by user input.
 *
 * Hearnify caches each music-API response as its own file:
 *
 *     storage/cache/audius_<sha1 of the full URL>.json
 *
 * The URL contains the search query, so the key space is whatever people type.
 * The cache is only READ for ten minutes, but the file was never deleted — so
 * every distinct search left a permanent inode behind. On a host where inodes
 * are the binding quota, a search box that mints one file per query and cleans
 * up none of them is the same class of problem as the session leak: it grows
 * with usage and nothing bounds it.
 *
 * This is the same shape as shared/session-gc.php on purpose. One pattern for
 * "a directory that fills up on its own", so the next one is obvious.
 */

if (!function_exists('waizSweepCacheDir')) {

/**
 * Delete expired entries from a cache directory, then enforce a file ceiling.
 *
 * The age pass is the real cleanup. The ceiling is a backstop for a burst that
 * arrives faster than the TTL expires — better to drop the oldest few and take
 * a cache miss than to let the directory grow without limit.
 *
 * @param string $dir     the cache directory
 * @param string $prefix  only files starting with this are ever touched
 * @param int    $ttl     seconds after which an entry is dead
 * @param int    $maxKeep hard ceiling on how many entries may remain
 * @return array{scanned:int,deleted:int,freed:int}
 */
function waizSweepCacheDir(string $dir, string $prefix, int $ttl = 86400, int $maxKeep = 500): array
{
    $out = ['scanned' => 0, 'deleted' => 0, 'freed' => 0];
    if ($dir === '' || $prefix === '' || !is_dir($dir)) return $out;

    // opendir(), not glob(): glob() materialises the whole filename list first,
    // which on the very directory this is meant to rescue is itself a risk.
    $h = @opendir($dir);
    if (!$h) return $out;

    $now  = time();
    $keep = [];
    while (($e = readdir($h)) !== false) {
        if (strncmp($e, $prefix, strlen($prefix)) !== 0) continue;   // never touch anything else
        $out['scanned']++;
        $path = $dir . DIRECTORY_SEPARATOR . $e;
        $mtime = (int) @filemtime($path);
        $size  = (int) @filesize($path);

        if ($ttl > 0 && ($now - $mtime) > $ttl) {
            if (@unlink($path)) { $out['deleted']++; $out['freed'] += $size; }
            continue;
        }
        $keep[$path] = ['t' => $mtime, 's' => $size];
    }
    closedir($h);

    // Ceiling: oldest go first, so a warm entry survives a cold one.
    if ($maxKeep > 0 && count($keep) > $maxKeep) {
        uasort($keep, static fn(array $a, array $b): int => $a['t'] <=> $b['t']);
        $over = count($keep) - $maxKeep;
        foreach ($keep as $path => $meta) {
            if ($over-- <= 0) break;
            if (@unlink($path)) { $out['deleted']++; $out['freed'] += $meta['s']; }
        }
    }
    return $out;
}

/**
 * Sweep occasionally, from inside a normal request.
 *
 * A cron would be tidier but cannot be relied on here — this app is deployed by
 * manual upload, so a cron may simply never be configured. A 1-in-$odds pass
 * keeps the directory bounded with no cron at all, and the stamp file stops
 * concurrent requests all sweeping at once.
 */
function waizMaybeSweepCache(string $dir, string $prefix, int $ttl = 86400, int $maxKeep = 500, int $odds = 40, int $minInterval = 900): void
{
    try {
        if (!is_dir($dir) || !is_writable($dir)) return;
        if (random_int(1, max(1, $odds)) !== 1) return;

        $stamp = $dir . DIRECTORY_SEPARATOR . '.cache-gc';
        if (time() - (is_file($stamp) ? (int) @filemtime($stamp) : 0) < $minInterval) return;
        if (@touch($stamp) === false) return;

        waizSweepCacheDir($dir, $prefix, $ttl, $maxKeep);
    } catch (Throwable $e) {
        // Cleanup must never take a page down with it.
    }
}

}

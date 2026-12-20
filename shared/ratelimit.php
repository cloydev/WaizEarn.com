<?php
declare(strict_types=1);
/**
 * A rate limiter that costs no inodes and cannot be reset by dropping a cookie.
 *
 * The hub's launch endpoint used to keep its per-IP counter in $_SESSION, which
 * was wrong twice over:
 *
 *   1. The bucket key already contains the IP, but the STORE was per session —
 *      so anyone abusing the endpoint just had to discard their cookie to get a
 *      fresh allowance. It limited honest users and nobody else.
 *   2. It forced a session file into existence for every anonymous POST, on a
 *      thirty-day lifetime. One inode per app launch.
 *
 * This keeps every bucket in one place: APCu where the host has it, otherwise a
 * single JSON file guarded by flock(). One file, total, for the whole platform —
 * not one per visitor.
 */

if (!function_exists('waizRateLimitHit')) {

/** Where the file-backed store lives. Inside the session dir, which is denied
 *  to HTTP by its own .htaccess, so the counter map is never fetchable. */
function waizRateLimitFile(): string
{
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($dir) || !is_writable($dir)) $dir = sys_get_temp_dir();
    return $dir . DIRECTORY_SEPARATOR . '.ratelimit.json';
}

/**
 * Count one hit and say whether it is still within the allowance.
 *
 * @return bool true = allowed, false = over the limit.
 */
function waizRateLimitHit(string $bucket, int $perWindow, int $windowSeconds = 60): bool
{
    if ($perWindow <= 0) return true;
    $bucket = substr(preg_replace('/[^A-Za-z0-9_.:-]/', '', $bucket) ?: 'x', 0, 64);
    $now    = time();

    // Fast path: shared memory, no filesystem at all.
    if (function_exists('apcu_enabled') && @apcu_enabled()) {
        $key   = 'waizrl_' . $bucket . '_' . intdiv($now, max(1, $windowSeconds));
        $count = @apcu_inc($key, 1, $ok, $windowSeconds * 2);
        if ($count === false) { @apcu_store($key, 1, $windowSeconds * 2); $count = 1; }
        return (int) $count <= $perWindow;
    }

    $file = waizRateLimitFile();
    $fh   = @fopen($file, 'c+');
    // A limiter that cannot open its store must not lock people out of the app.
    if (!$fh) return true;

    $allowed = true;
    try {
        if (!flock($fh, LOCK_EX)) return true;
        $raw  = stream_get_contents($fh) ?: '';
        $data = json_decode($raw, true);
        if (!is_array($data)) $data = [];

        // Prune first: without this the map grows with every distinct IP and the
        // file becomes the problem it was meant to avoid.
        foreach ($data as $k => $v) {
            if (!is_array($v) || ($now - (int) ($v['t'] ?? 0)) >= $windowSeconds) unset($data[$k]);
        }
        // Hard ceiling for a burst of unique IPs, so the file stays small even
        // under a flood. Dropping the oldest is the right trade: worst case a
        // few requests get a fresh allowance, versus an unbounded file.
        if (count($data) > 5000) {
            uasort($data, static fn($a, $b) => ($a['t'] ?? 0) <=> ($b['t'] ?? 0));
            $data = array_slice($data, -2500, null, true);
        }

        $entry = $data[$bucket] ?? ['t' => $now, 'n' => 0];
        if (($now - (int) $entry['t']) >= $windowSeconds) $entry = ['t' => $now, 'n' => 0];
        $entry['n'] = (int) $entry['n'] + 1;
        $data[$bucket] = $entry;
        $allowed = $entry['n'] <= $perWindow;

        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($data, JSON_UNESCAPED_SLASHES));
        fflush($fh);
    } catch (Throwable $e) {
        // Never let the limiter itself take the endpoint down.
    } finally {
        @flock($fh, LOCK_UN);
        @fclose($fh);
    }
    return $allowed;
}

}

<?php
declare(strict_types=1);

/**
 * A circuit breaker for the SECONDARY app databases (PaldEarn, Hearnify,
 * Tracearn) as seen from the company dashboard.
 *
 * Why it exists: on localhost every database answers instantly. On the live
 * host one of them may not — wrong password, a remote host that refuses this
 * server, a database being worked on — and each failed connect costs its full
 * timeout (2–5 s, then a fallback host, then another timeout). The dashboard
 * touches those databases on the overview, the 45-second notification poll,
 * the user directory and more, so ONE dead database made every screen wait
 * and the shell answer "Dashboard took too long to respond".
 *
 * After a failure the database is marked down for a short window, shared by
 * every request (a file, not the session), and callers fail instantly during
 * it. The next request after the window tries again, so recovery needs nothing.
 */

if (!function_exists('waizDbBreakerFile')) {

function waizDbBreakerFile(string $key): string
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR
        . 'waiz_dbdown_' . md5(__DIR__ . '|' . $key);
}

/** True while $key is marked down: skip the connection attempt. */
function waizDbBreakerOpen(string $key, int $windowSeconds = 60): bool
{
    $at = @filemtime(waizDbBreakerFile($key));
    return $at !== false && (time() - $at) < $windowSeconds;
}

/** Mark $key down (a connection just failed). */
function waizDbBreakerTrip(string $key, string $why = ''): void
{
    @file_put_contents(waizDbBreakerFile($key), mb_substr($why, 0, 300));
}

/** Mark $key healthy again. */
function waizDbBreakerReset(string $key): void
{
    $f = waizDbBreakerFile($key);
    if (is_file($f)) @unlink($f);
}

/** What the last failure said, for the dashboard's speed check. */
function waizDbBreakerReason(string $key): string
{
    return (string) @file_get_contents(waizDbBreakerFile($key));
}

}

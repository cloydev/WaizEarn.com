<?php
declare(strict_types=1);
// Command line only: requested over HTTP it answers 404 and runs nothing.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
/**
 * Tracearn removed (2026-12-17): the top-level tracearn/ folder was deleted on the owner's request, so a plain
 * `require tracearn/…` is a fatal error that no try/catch stops. This test keeps every shared consumer safe:
 * each include of that folder must check the file first (a catchable error or a skip instead of a crash), or sit
 * behind TracearnAdminService::available() on a Tracearn-only dashboard page or endpoint.
 * Static and offline: it reads source files only, never a database or a bot.
 *
 *   php shared/tests/tracearn-removed-test.php
 */
$root = dirname(__DIR__, 2);
$skip = '#^(waiz-data|01-WaizEarn|02-Lorcove|subdomain/02-Lorcove|node_modules|vendor|tracearn)/#';
$fail = 0; $seen = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->getExtension() !== 'php') continue;
    $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
    if (preg_match($skip, $rel) || $rel === 'shared/tests/tracearn-removed-test.php') continue;
    $lines = @file($f->getPathname()) ?: [];
    $gated = str_starts_with($rel, 'dashboard/apps/tracearn/') || $rel === 'dashboard/api/tracearn.php';
    foreach ($lines as $i => $line) {
        // Each require/include on the line, read up to the end of its statement (";" or a ternary "?"): it loads the
        // removed folder when that text names a /tracearn/ path or the resolver's waizAppPath('tracearn').
        preg_match_all('~\b(?:require|include)(?:_once)?\b~', $line, $hits, PREG_OFFSET_CAPTURE);
        foreach ($hits[0] as [$kw, $at]) {
            $stmt = (string) preg_replace('~[;?].*$~s', '', substr($line, $at));
            if (!preg_match("~/tracearn/|waizAppPath\\('tracearn'\\)~", $stmt)) continue;
            $seen++;
            $before = substr($line, 0, $at);
            $prev = $i > 0 ? $lines[$i - 1] : '';
            $guarded = (str_contains($before, 'is_file(') && str_contains($before, 'tracearn'))
                || (str_contains($prev, 'is_file(') && str_contains($prev, 'tracearn'))
                || ($gated && str_contains(implode('', array_slice($lines, 0, $i)), 'TracearnAdminService::available()'));
            if (!$guarded) { $fail++; printf("  FAIL  %s:%d  %s\n", $rel, $i + 1, trim(mb_substr($line, 0, 140))); }
        }
    }
}
printf("%s · %d includes of tracearn/ checked · %d unguarded\n", $fail ? 'FAIL' : 'PASS', $seen, $fail);
exit($fail ? 1 : 0);

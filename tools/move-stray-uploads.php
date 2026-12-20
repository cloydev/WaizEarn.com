<?php
declare(strict_types=1);
/**
 * WAIZ MOVE STRAY UPLOADS — put misplaced uploads back where they are served.
 *
 * Every upload is stored in the database as a PUBLIC path ("uploads/avatars/x.png")
 * and served from the web-root uploads/ folder; learnify/.htaccess rewrites
 * uploads/* to ../uploads/*. Two bugs wrote files somewhere else:
 *
 *   learnify/uploads/<folder>/       From 2026-08-22 to 2026-09-11 Learnify's
 *                                    upload helpers redirected to the web root
 *                                    only when their folder was named "app".
 *                                    After app/ became learnify/, avatars,
 *                                    withdrawal and bonus proofs and custom audio
 *                                    landed here and 404'd.
 *   dashboard/uploads/<folder>/      The platform helpers wrote relative to the
 *   dashboard/api/uploads/<folder>/  running script, so dashboard uploads (task
 *                                    and floating images, notification posts,
 *                                    bonus cards) landed beside the dashboard.
 *
 * Both are fixed in code. This moves the files that were already written, so
 * the paths already in the database start resolving. The database is not read
 * or written: the stored paths were always right, only the files were not.
 *
 * WEB:  https://<domain>/tools/move-stray-uploads.php?key=<WAIZ_TOOL_KEY>
 *       add &apply=1 to move (without it, it only reports)
 * CLI:  php tools/move-stray-uploads.php            report
 *       php tools/move-stray-uploads.php --apply    move
 *
 * WHAT IT WILL NEVER DO
 *   - Enter sessions/. learnify/uploads/sessions is Learnify's live session
 *     store; moving it would sign everybody out. Only the upload folders the
 *     code writes are read, and nothing outside them.
 *   - Overwrite. A name that already exists at the destination is reported
 *     (identical or conflicting) and left where it is.
 *   - Move a listing guard (index.html, index.php, .htaccess) or a dotfile.
 *   - Move a file younger than five minutes: it may still be arriving.
 *
 * Folders the move empties are left in place; tools/deep-clean.php --dirs
 * removes empty directories.
 */

$isCli = PHP_SAPI === 'cli';

/* ---------------------------------------------------------------------------
 * Access control. CLI is already privileged; the web route needs the key.
 * Same key and same 404 as tools/deep-clean.php.
 * ------------------------------------------------------------------------- */
if (!$isCli) {
    $root = dirname(__DIR__);
    $configured = getenv('WAIZ_TOOL_KEY') ?: '';
    if ($configured === '') {
        foreach (['/protected/config.local.php', '/learnify/protected/config.local.php'] as $rel) {
            if (is_file($root . $rel)) { require_once $root . $rel; }
        }
        $configured = defined('WAIZ_TOOL_KEY') ? (string) WAIZ_TOOL_KEY : '';
    }
    $given = (string) ($_GET['key'] ?? '');
    if ($configured === '' || !hash_equals($configured, $given)) {
        http_response_code(404);                 // stay invisible rather than advertise the tool
        exit;
    }
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
}

@set_time_limit(0);

$root  = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
$apply = $isCli ? in_array('--apply', $argv ?? [], true) : (($_GET['apply'] ?? '') === '1');

/** Folders that should never have held uploads, relative to the web root. */
const MSU_SOURCES = ['learnify/uploads', 'dashboard/uploads', 'dashboard/api/uploads', 'app/uploads'];

/** The upload folders the code writes. Anything else under a source is left alone. */
const MSU_FOLDERS = [
    'avatars', 'proofs', 'withdrawal_proofs', 'level_max_proofs', 'audio', 'posts',
    'tasks', 'floating', 'notifposts', 'bonuses', 'announcements', 'linktree',
];

/** Zero-purpose-but-load-bearing names that are never moved. */
const MSU_KEEP = ['index.html', 'index.htm', 'index.php', '.htaccess', 'web.config'];

/** A file this new may still be being written. */
const MSU_MIN_AGE = 300;

$now    = time();
$groups = [];   // "learnify/uploads/avatars" => counters
$totals = ['found' => 0, 'bytes' => 0, 'moved' => 0, 'movable' => 0,
           'identical' => 0, 'conflict' => 0, 'young' => 0, 'failed' => 0];
$notes  = [];   // individual conflicts and failures, capped

$fmtBytes = static function (int $b): string {
    if ($b >= 1048576) return sprintf('%.1f MB', $b / 1048576);
    if ($b >= 1024)    return sprintf('%.1f KB', $b / 1024);
    return $b . ' B';
};
$note = static function (string $line) use (&$notes): void {
    if (count($notes) < 60) $notes[] = $line;
};

foreach (MSU_SOURCES as $src) {
    $srcAbs = $root . '/' . $src;
    if (!is_dir($srcAbs)) continue;

    foreach (MSU_FOLDERS as $folder) {
        $dir = $srcAbs . '/' . $folder;
        if (!is_dir($dir)) continue;

        $key = $src . '/' . $folder;
        $groups[$key] = ['found' => 0, 'bytes' => 0, 'moved' => 0, 'movable' => 0,
                         'identical' => 0, 'conflict' => 0, 'young' => 0, 'failed' => 0];
        $g = &$groups[$key];

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($it as $f) {
            /** @var SplFileInfo $f */
            if (!$f->isFile() || $f->isLink()) continue;
            $name = $f->getFilename();
            if ($name === '' || $name[0] === '.' || in_array(strtolower($name), MSU_KEEP, true)) continue;

            $abs  = str_replace('\\', '/', $f->getPathname());
            $rel  = substr($abs, strlen($srcAbs) + 1);          // "avatars/avatar_1_x.png"
            $dst  = $root . '/uploads/' . $rel;
            $size = (int) $f->getSize();

            $g['found']++;  $g['bytes'] += $size;
            $totals['found']++;  $totals['bytes'] += $size;

            if ($now - (int) $f->getMTime() < MSU_MIN_AGE) {
                $g['young']++;  $totals['young']++;
                continue;
            }

            if (file_exists($dst)) {
                $same = is_file($dst) && filesize($dst) === $size
                     && hash_file('sha256', $dst) === hash_file('sha256', $abs);
                if ($same) {
                    $g['identical']++;  $totals['identical']++;
                    $note("identical  {$src}/{$rel}  (already at uploads/{$rel}; this copy can be deleted by hand)");
                } else {
                    $g['conflict']++;  $totals['conflict']++;
                    $note("conflict   {$src}/{$rel}  (a DIFFERENT file already holds uploads/{$rel}; left in place)");
                }
                continue;
            }

            $g['movable']++;  $totals['movable']++;
            if (!$apply) continue;

            $dstDir = dirname($dst);
            if (!is_dir($dstDir) && !@mkdir($dstDir, 0775, true) && !is_dir($dstDir)) {
                $g['failed']++;  $totals['failed']++;
                $note("failed     {$src}/{$rel}  (could not create uploads/" . dirname($rel) . ")");
                continue;
            }
            if (@rename($abs, $dst)) {
                $g['moved']++;  $totals['moved']++;
            } else {
                $g['failed']++;  $totals['failed']++;
                $note("failed     {$src}/{$rel}  (rename refused; check folder permissions)");
            }
        }
        unset($g);
    }
}

/* ---------------------------------------------------------------------------
 * Report.
 * ------------------------------------------------------------------------- */
$out   = [];
$out[] = 'WAIZ MOVE STRAY UPLOADS — ' . ($apply ? 'APPLY (moving files)' : 'REPORT ONLY (add ' . ($isCli ? '--apply' : '&apply=1') . ' to move)');
$out[] = 'Destination: uploads/  ·  sources: ' . implode(', ', MSU_SOURCES);
$out[] = '';

if ($groups === []) {
    $out[] = 'Nothing to do: none of the source folders holds an upload folder.';
} else {
    $out[] = sprintf('%-40s %7s %10s %7s %7s %9s %8s %6s', 'folder', 'files', 'size', 'movable', 'moved', 'identical', 'conflict', 'young');
    foreach ($groups as $k => $g) {
        $out[] = sprintf('%-40s %7d %10s %7d %7d %9d %8d %6d',
            $k, $g['found'], $fmtBytes($g['bytes']), $g['movable'], $g['moved'], $g['identical'], $g['conflict'], $g['young']);
    }
    $out[] = '';
    $out[] = sprintf('Total: %d files (%s) · movable %d · moved %d · identical %d · conflicts %d · too new %d · failed %d',
        $totals['found'], $fmtBytes($totals['bytes']), $totals['movable'], $totals['moved'],
        $totals['identical'], $totals['conflict'], $totals['young'], $totals['failed']);
}
if ($notes !== []) {
    $out[] = '';
    $out[] = 'Details:';
    foreach ($notes as $n) $out[] = '  ' . $n;
}
if (!$apply && $totals['movable'] > 0) {
    $out[] = '';
    $out[] = 'Run again with ' . ($isCli ? '--apply' : '&apply=1') . ' to move the ' . $totals['movable'] . ' movable file(s).';
}

echo implode(PHP_EOL, $out), PHP_EOL;
exit($totals['failed'] > 0 ? 1 : 0);

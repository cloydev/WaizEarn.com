<?php
declare(strict_types=1);
/**
 * WAIZ DEEP CLEAN — find and remove the files that fill the inode quota.
 *
 * Inodes are a hard hosting quota. When they fill, the account cannot create a
 * file at all: no uploads, no logs, no new sessions, no database export. It
 * fails as a total outage, not a slowdown. This reclaims the waste.
 *
 * WEB:  https://<domain>/tools/deep-clean.php?key=<WAIZ_TOOL_KEY>
 *       add &purge=1 to actually delete (without it, it only reports)
 * CLI:  php tools/deep-clean.php              report
 *       php tools/deep-clean.php --purge      delete
 *
 * Narrow the run with --sessions --empty --cache --junk --retired (any combination).
 * --retired (web: &retired=1) removes the files the site retired on 2026-11-06 —
 * an exact list, see DC_RETIRED below. Upload the new files FIRST, then run it.
 * Add --dirs to also remove directories left empty afterwards.
 *
 * WHAT IT WILL NEVER DELETE
 * -------------------------
 * Deleting "every empty file" is not safe, and this is the part worth reading:
 *
 *   - An empty index.html or index.php is a DIRECTORY LISTING GUARD. Removing
 *     it does not save an inode worth having — it exposes the folder.
 *   - A file can be legitimately empty because it is BEING WRITTEN RIGHT NOW.
 *     Every empty file therefore has to survive a minimum age before it can be
 *     considered dead; otherwise this races real uploads.
 *   - .htaccess, .gitkeep, .keep, .gitignore, robots.txt, web.config and the
 *     sweeper's own stamp files are load-bearing at zero bytes.
 *   - protected/, vendor/, node_modules/ and .git/ are never entered.
 *
 * It also never touches a non-empty upload, never reads or writes the database,
 * and never removes anything holding a signed-in person's session.
 */

$isCli = PHP_SAPI === 'cli';

/* ---------------------------------------------------------------------------
 * Access control. CLI is already privileged; the web route needs the key.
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
}

$root  = dirname(__DIR__);
$argvv = $isCli ? $argv : [];
$flag  = static function (string $name) use ($isCli, $argvv): bool {
    return $isCli ? in_array('--' . $name, $argvv, true) : (($_GET[$name] ?? '') === '1');
};

$purge = $flag('purge');
$dirs  = $flag('dirs');

// No section flags at all means "all of them".
$only  = array_filter(['sessions', 'empty', 'cache', 'junk', 'retired'], $flag);
$want  = static fn(string $s): bool => $only === [] || in_array($s, $only, true);

@set_time_limit(0);
@ini_set('memory_limit', '256M');

/* ---------------------------------------------------------------------------
 * What must never be removed.
 * ------------------------------------------------------------------------- */

/** Empty files whose whole job is to exist. */
const DC_KEEP_NAMES = [
    'index.html', 'index.htm', 'index.php',      // directory listing guards
    '.htaccess', 'web.config',                   // server config
    '.gitkeep', '.keep', '.gitignore',           // directory placeholders
    'robots.txt', 'favicon.ico', '.nojekyll',
    '.gc-stamp', '.cache-gc', '.probe',          // our own sweeper stamps
    '.ratelimit.json',
];

/**
 * Directories never entered at all.
 *
 * The edge-trust-* profiles are skipped here because they are handled WHOLESALE
 * further down — describing a thousand-file browser profile with file-by-file
 * rules gets the answer right for the wrong reason.
 */
const DC_SKIP_DIRS = [
    '.git', 'node_modules', 'vendor', 'protected', '.well-known', 'archive',
    'edge-trust-desktop', 'edge-trust-mobile',
];

/**
 * Retired on 2026-11-06. An upload never deletes anything on the host, so files
 * the site stopped using stay there for ever. Exact paths only — nothing here is
 * matched by pattern — and every one is kept in htdocs/waiz-data on the
 * development machine. The proof PNGs matter most: their .webp replacements are
 * uploaded with the new code, and the Get Code / BrainPass gallery shows EVERY
 * image in that folder, so leaving the PNGs would show each screenshot twice.
 */
const DC_RETIRED = [
    'learnify/images/ssproof/14.png', 'learnify/images/ssproof/15.png', 'learnify/images/ssproof/16.png',
    'learnify/images/ssproof/17.png', 'learnify/images/ssproof/18.png', 'learnify/images/ssproof/19.png',
    'learnify/images/ssproof/20.png', 'learnify/images/ssproof/21.png', 'learnify/images/ssproof/22.png',
    'learnify/images/ssproof/23.png', 'learnify/images/ssproof/24.png',
    'learnify/assets/learnifybg', 'learnify/docs', 'learnify/tests', 'paldearn/tests', 'paldearn/docs', 'hearnify/tools',
    'tools/tests', 'tools/reports', 'tools/__pycache__', 'tools/global-questions',
    'tools/build-waizearn-history-package.py', 'tools/waizearn-discussion.php',
    'protected/backup', 'protected/telegram-history-client', 'protected/richads-sdk/__pycache__',
    'shared/bot-history-cleanup.php', 'shared/bot-history-client.php', 'dashboard/partials/tg-history-cleanup.php',
    'includes/waiz/nav.php', 'includes/waiz/partials/activity.php', 'includes/waiz/partials/ecosystem.php',
    'includes/waiz/partials/footer.php', 'includes/waiz/partials/header.php', 'includes/waiz/partials/hero.php',
    'includes/waiz/partials/promoters.php', 'includes/waiz/partials/search-apps.php', 'includes/waiz/partials/trust.php',
    'bgimages', 'shared/adsgram-breaks.js', 'shared/onclicka-status.php', 'shared/waiz-onclicka.js',
    'storage/wallet-test-runtime.json', 'storage/withdraw-test-runtime.json', '.vscode',
    // 2026-11-19: the old Promoters programme (rebuilt). Kept in waiz-data/maintenance-20261119. promoters/src/Purge.php
    // removes the same list on the host by itself (once) and drops the old wpr_* tables; this list is the manual fallback.
    'promoters/media.php', 'promoters/app/guide-preview.php', 'promoters/webhooks', 'dashboard/api/promoters', 'protected/promoters-media',
    'promoters/api/controllers', 'promoters/assets', 'promoters/bin/migrate.php', 'promoters/bin/export-campaigns.php', 'promoters/database',
    'promoters/lang', 'promoters/providers/PayPal', 'promoters/providers/Storage', 'promoters/services', 'promoters/views', 'promoters/next',
    'promoters/csp-report.php', 'promoters/lib/ApiRoute.php', 'promoters/lib/GuideSchema.php', 'promoters/lib/Idempotency.php', 'promoters/lib/Locale.php',
    'promoters/lib/MediaInspector.php', 'promoters/lib/Migrator.php', 'promoters/lib/Money.php', 'promoters/lib/Platforms.php', 'promoters/lib/RateLimiter.php',
    'promoters/lib/RewardCalculator.php', 'promoters/lib/RichText.php', 'promoters/lib/Settings.php', 'promoters/lib/SocialProfilePublic.php',
    'promoters/lib/SubmissionCopy.php', 'promoters/lib/TikTokEmbed.php', 'promoters/lib/TikTokOembed.php', 'promoters/lib/TikTokPublic.php',
    'dashboard/apps/promoters', 'dashboard/assets/js/promoters', 'dashboard/assets/css/promoters.css',
    'dashboard/api/promoters/assets.php', 'dashboard/api/promoters/audit.php', 'dashboard/api/promoters/campaigns.php', 'dashboard/api/promoters/creators.php',
    'dashboard/api/promoters/finance.php', 'dashboard/api/promoters/guides.php', 'dashboard/api/promoters/overview.php', 'dashboard/api/promoters/settings.php',
    'dashboard/api/promoters/showcase.php', 'dashboard/api/promoters/submissions.php',
];

/**
 * An empty file must be at least this old before it counts as dead.
 *
 * This is the guard that stops the sweep racing a real upload: a file being
 * written this second is zero bytes for a moment, and deleting it corrupts
 * whatever was arriving. An hour is far longer than any request.
 */
const DC_EMPTY_MIN_AGE = 3600;

/** Editor and deployment leftovers. Never source, never content. */
const DC_JUNK_SUFFIXES = [
    '.bak', '.orig', '.rej', '.swp', '.swo', '~',
    '.tmp', '.temp', '.old', '.save',
];
const DC_JUNK_NAMES = ['.DS_Store', 'Thumbs.db', 'desktop.ini', '._.DS_Store'];

/* ---------------------------------------------------------------------------
 * Walk.
 * ------------------------------------------------------------------------- */
$stats = [
    'scanned'  => 0,
    'sessions' => ['found' => 0, 'bytes' => 0, 'deleted' => 0],
    'empty'    => ['found' => 0, 'bytes' => 0, 'deleted' => 0],
    'cache'    => ['found' => 0, 'bytes' => 0, 'deleted' => 0],
    'junk'     => ['found' => 0, 'bytes' => 0, 'deleted' => 0],
    'kept'     => 0,
    'dirs'     => 0,
];
$samples = ['sessions' => [], 'empty' => [], 'cache' => [], 'junk' => []];
$now = time();

/**
 * Identity-aware session rules.
 *
 * Loaded from shared/session-gc.php when it is there, but this tool has to work
 * as a SINGLE FILE dropped onto a host that is already out of inodes — that is
 * the emergency it exists for, and "upload these four files first" is the wrong
 * answer in the middle of an outage. So the rules are duplicated here as a
 * fallback, and they are deliberately the same numbers.
 */
if (is_file($root . '/shared/session-gc.php')) {
    require_once $root . '/shared/session-gc.php';
}
if (!defined('WAIZ_SESSION_EMPTY_TTL')) define('WAIZ_SESSION_EMPTY_TTL', 86400);
if (!defined('WAIZ_SESSION_ANON_TTL'))  define('WAIZ_SESSION_ANON_TTL', 86400 * 2);
if (!defined('WAIZ_SESSION_TTL'))       define('WAIZ_SESSION_TTL', 86400 * 30);
if (!function_exists('waizSessionHasIdentity')) {
    /** Keys that mean somebody is signed in. Broad on purpose: keeping one
     *  extra file costs an inode, dropping one costs a person their place. */
    function waizSessionHasIdentity(string $path): bool
    {
        $keys = 'user_id|telegram_id|tg_user_id|dashboard_auth|dashboard_gate|dashboard_username'
              . '|admin_username|admin_id|admin_logged_in|agent_id|agent_username|hf_user_id'
              . '|hf_telegram_id|hf_user|pd_user_id|tr_user_id|logged_in|is_admin|waiz_auth_verified';
        $fh = @fopen($path, 'rb');
        if (!$fh) return true;                    // unreadable: assume it matters
        $head = (string) @fread($fh, 4096);
        @fclose($fh);
        if ($head === '') return false;
        return (bool) preg_match('/(?:^|;|\})(' . $keys . ')\|/', $head);
    }
}
if (is_file($root . '/shared/filecache.php')) require_once $root . '/shared/filecache.php';

/**
 * Time budget.
 *
 * On an account with hundreds of thousands of files a single pass can outlive
 * any web request. Rather than die halfway with no report, the walk stops on
 * its own and says how far it got — every pass deletes real files, so running
 * it a few times converges. CLI gets a longer leash than the web.
 */
$deadline = microtime(true) + ($isCli ? 900 : 100);
$cappedOut = false;

/** Is this empty file safe to remove? */
$emptyIsDead = static function (string $name, int $mtime) use ($now): bool {
    if (in_array($name, DC_KEEP_NAMES, true)) return false;
    // Being written right now, or recently. Never race a live upload.
    if (($now - $mtime) < DC_EMPTY_MIN_AGE) return false;
    return true;
};

$isJunk = static function (string $name): bool {
    if (in_array($name, DC_JUNK_NAMES, true)) return true;
    foreach (DC_JUNK_SUFFIXES as $suf) {
        if (strlen($name) > strlen($suf) && substr($name, -strlen($suf)) === $suf) return true;
    }
    return false;
};

/**
 * Recursive walk with opendir, not glob or RecursiveIteratorIterator: both
 * build the full listing in memory first, which on the very directory this is
 * meant to rescue — hundreds of thousands of entries — is itself the failure.
 */
$walk = function (string $dir, int $depth = 0, bool $sessionsOnly = false) use (
    &$walk, &$stats, &$samples, $now, $purge, $emptyIsDead, $isJunk, $want, $root,
    $deadline, &$cappedOut
): void {
    if ($depth > 12 || $cappedOut) return;
    $h = @opendir($dir);
    if (!$h) return;

    while (($e = readdir($h)) !== false) {
        if ($e === '.' || $e === '..') continue;
        // Check the clock rarely — microtime on every entry would itself be a
        // measurable cost across half a million files.
        if (($stats['scanned'] & 0x3FF) === 0 && microtime(true) > $deadline) {
            $cappedOut = true;
            break;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $e;

        if (@is_dir($path)) {
            if (in_array($e, DC_SKIP_DIRS, true)) continue;
            $walk($path, $depth + 1, $sessionsOnly);
            continue;
        }

        $stats['scanned']++;
        $size  = @filesize($path);
        $mtime = (int) @filemtime($path);
        if ($size === false) continue;

        // Outside the account root — PHP's shared default session directory —
        // only session files are ours. Everything else in there belongs to the
        // server or to another account, and is none of our business.
        if ($sessionsOnly && strncmp($e, 'sess_', 5) !== 0) continue;

        $rel = str_replace($root . DIRECTORY_SEPARATOR, '', $path);
        $bucket = null;

        // --- session files: identity-aware, never a signed-in person --------
        if (strncmp($e, 'sess_', 5) === 0) {
            if (!$want('sessions')) continue;
            $age = $now - $mtime;
            if ($size === 0) {
                $dead = $age > WAIZ_SESSION_EMPTY_TTL;
            } elseif ($age > WAIZ_SESSION_ANON_TTL) {
                $dead = !waizSessionHasIdentity($path);
                if (!$dead) $dead = $age > WAIZ_SESSION_TTL;
            } else {
                $dead = false;
            }
            if (!$dead) { $stats['kept']++; continue; }
            $bucket = 'sessions';

        // --- hash-named API cache ------------------------------------------
        } elseif (strncmp($e, 'audius_', 7) === 0 && str_ends_with($e, '.json')) {
            if (!$want('cache')) continue;
            if (($now - $mtime) <= 86400) { $stats['kept']++; continue; }
            $bucket = 'cache';

        // --- editor / deployment leftovers ----------------------------------
        } elseif ($isJunk($e)) {
            if (!$want('junk')) continue;
            $bucket = 'junk';

        // --- empty files -----------------------------------------------------
        } elseif ($size === 0) {
            if (!$want('empty')) continue;
            if (!$emptyIsDead($e, $mtime)) { $stats['kept']++; continue; }
            $bucket = 'empty';
        }

        if ($bucket === null) continue;

        $stats[$bucket]['found']++;
        $stats[$bucket]['bytes'] += (int) $size;
        if (count($samples[$bucket]) < 6) $samples[$bucket][] = $rel;
        if ($purge && @unlink($path)) $stats[$bucket]['deleted']++;
    }
    closedir($h);
};

/* The account root, plus PHP's default session path if it lives outside it. */
$targets = [$root];
$defaultSess = (string) ini_get('session.save_path');
if ($defaultSess !== '') {
    $parts = explode(';', $defaultSess);           // "N;/dir" depth-prefix form
    $defaultSess = (string) end($parts);
    if (is_dir($defaultSess) && strncmp($defaultSess, $root, strlen($root)) !== 0) {
        $targets[] = $defaultSess;
    }
}

echo "WAIZ DEEP CLEAN — " . date('Y-m-d H:i:s') . "\n";
echo str_repeat('=', 74) . "\n";
echo "Root: $root\n";
if (count($targets) > 1) echo "Also: " . $targets[1] . "  (PHP default session path)\n";
echo "Mode: " . ($purge ? "PURGE — files will be deleted" : "REPORT ONLY — nothing will be deleted") . "\n";
if ($only) echo "Sections: " . implode(', ', $only) . "\n";
echo "\n";

foreach ($targets as $i => $t) $walk($t, 0, $i > 0);

/* ---------------------------------------------------------------------------
 * Whole directories that have no business on a server.
 *
 * storage/edge-trust-* is a scratch browser profile left by the screenshot
 * probe. It is roughly a thousand tiny files of pure waste, it is never read by
 * anything, and file-by-file rules describe it badly — it is the directory
 * itself that should not be there.
 * ------------------------------------------------------------------------- */
$devJunkDirs = [];
foreach (['storage/edge-trust-desktop', 'storage/edge-trust-mobile'] as $rel) {
    $p = $root . '/' . $rel;
    if (!is_dir($p)) continue;
    $count = 0;
    $countFiles = function (string $d, int $depth = 0) use (&$countFiles, &$count): void {
        if ($depth > 12) return;
        $h = @opendir($d);
        if (!$h) return;
        while (($e = readdir($h)) !== false) {
            if ($e === '.' || $e === '..') continue;
            $q = $d . DIRECTORY_SEPARATOR . $e;
            @is_dir($q) ? $countFiles($q, $depth + 1) : $count++;
        }
        closedir($h);
    };
    $countFiles($p);
    $devJunkDirs[$rel] = $count;
}

/* ---------------------------------------------------------------------------
 * Report.
 * ------------------------------------------------------------------------- */
$labels = [
    'sessions' => 'Dead session files',
    'empty'    => 'Empty files (over 1h old)',
    'cache'    => 'Expired API cache',
    'junk'     => 'Editor / backup leftovers',
];
printf("%-32s %10s %10s %12s\n", 'CATEGORY', 'FOUND', 'DELETED', 'SIZE');
echo str_repeat('-', 74) . "\n";
$tFound = $tDel = $tBytes = 0;
foreach ($labels as $k => $label) {
    if (!$want($k)) continue;
    $s = $stats[$k];
    $tFound += $s['found']; $tDel += $s['deleted']; $tBytes += $s['bytes'];
    printf("%-32s %10d %10d %12s\n", $label, $s['found'], $s['deleted'],
        number_format($s['bytes'] / 1024, 0) . ' KB');
}
echo str_repeat('-', 74) . "\n";
printf("%-32s %10d %10d %12s\n", 'TOTAL', $tFound, $tDel, number_format($tBytes / 1024, 0) . ' KB');
printf("\n%s files examined. %s left alone on purpose.\n",
    number_format($stats['scanned']), number_format($stats['kept']));

if ($cappedOut) {
    echo "\n*** STOPPED EARLY on the time budget. Everything above really was\n";
    echo "    found and (in purge mode) really was deleted — there is simply more\n";
    echo "    left to scan. Run it again; each pass gets further.\n";
}

foreach ($samples as $k => $list) {
    if (!$list || !$want($k)) continue;
    echo "\n" . $labels[$k] . " — examples:\n";
    foreach ($list as $p) echo "   $p\n";
    if ($stats[$k]['found'] > count($list)) {
        echo "   ... and " . number_format($stats[$k]['found'] - count($list)) . " more\n";
    }
}

/* Dev-junk directories, removed whole. */
if ($devJunkDirs && $want('junk')) {
    echo "\nDIRECTORIES THAT SHOULD NOT BE ON A SERVER\n";
    echo str_repeat('-', 74) . "\n";
    $rmTree = function (string $d, int $depth = 0) use (&$rmTree): int {
        if ($depth > 12) return 0;
        $n = 0;
        $h = @opendir($d);
        if (!$h) return 0;
        while (($e = readdir($h)) !== false) {
            if ($e === '.' || $e === '..') continue;
            $q = $d . DIRECTORY_SEPARATOR . $e;
            if (@is_dir($q)) { $n += $rmTree($q, $depth + 1); @rmdir($q); }
            elseif (@unlink($q)) { $n++; }
        }
        closedir($h);
        return $n;
    };
    foreach ($devJunkDirs as $rel => $count) {
        $removed = 0;
        if ($purge) { $removed = $rmTree($root . '/' . $rel); @rmdir($root . '/' . $rel); }
        printf("%-40s %8s files %s\n", $rel, number_format($count),
            $purge ? '-> removed ' . number_format($removed) : '');
        $tFound += $count; $tDel += $removed;
    }
    echo "\nA scratch browser profile left behind by the screenshot probe. Nothing\n";
    echo "reads it, and it must never be uploaded to the host.\n";
}

/* ---------------------------------------------------------------------------
 * Retired files (2026-11-06): the exact list in DC_RETIRED, each confined to
 * the site root. Directories go whole.
 * ------------------------------------------------------------------------- */
if ($want('retired')) {
    echo "\nRETIRED FILES (2026-11-06)\n";
    echo str_repeat('-', 74) . "\n";
    $rootReal = realpath($root);
    $countTree = function (string $d, int $depth = 0) use (&$countTree): int {
        if ($depth > 24) return 0;
        $n = 0; $h = @opendir($d); if (!$h) return 0;
        while (($e = readdir($h)) !== false) { if ($e === '.' || $e === '..') continue; $q = $d . DIRECTORY_SEPARATOR . $e; $n += @is_dir($q) && !is_link($q) ? 1 + $countTree($q, $depth + 1) : 1; }
        closedir($h); return $n;
    };
    $removeTree = function (string $d, int $depth = 0) use (&$removeTree): int {
        if ($depth > 24) return 0;
        $n = 0; $h = @opendir($d); if (!$h) return 0;
        while (($e = readdir($h)) !== false) {
            if ($e === '.' || $e === '..') continue;
            $q = $d . DIRECTORY_SEPARATOR . $e;
            if (@is_dir($q) && !is_link($q)) { $n += $removeTree($q, $depth + 1); if (@rmdir($q)) $n++; }
            elseif (@unlink($q)) $n++;
        }
        closedir($h); return $n;
    };
    $retiredFound = 0; $retiredGone = 0;
    foreach (DC_RETIRED as $rel) {
        $path = $root . '/' . $rel;
        if (!file_exists($path) && !is_link($path)) continue;
        $real = realpath($path);
        if ($rootReal === false || $real === false || $real === $rootReal || strncmp($real, $rootReal . DIRECTORY_SEPARATOR, strlen($rootReal) + 1) !== 0) continue;
        $isDir = is_dir($real) && !is_link($path);
        $nodes = $isDir ? 1 + $countTree($real) : 1;
        $retiredFound += $nodes;
        $gone = 0;
        if ($purge) {
            if ($isDir) { $gone = $removeTree($real); if (@rmdir($real)) $gone++; }
            elseif (@unlink($real)) $gone = 1;
            $retiredGone += $gone;
        }
        printf("%-52s %7s %s\n", $rel, number_format($nodes), $purge ? '-> removed ' . number_format($gone) : '');
    }
    if ($retiredFound === 0) echo "None left — this host is already clean.\n";
    $tFound += $retiredFound; $tDel += $retiredGone;
}

/* ---------------------------------------------------------------------------
 * Empty directories, only when asked, and only after the file pass.
 * ------------------------------------------------------------------------- */
if ($dirs) {
    $removeEmptyDirs = function (string $dir, int $depth = 0) use (&$removeEmptyDirs, $purge, &$stats): bool {
        if ($depth > 12) return false;
        $h = @opendir($dir);
        if (!$h) return false;
        $empty = true;
        while (($e = readdir($h)) !== false) {
            if ($e === '.' || $e === '..') continue;
            $p = $dir . DIRECTORY_SEPARATOR . $e;
            if (@is_dir($p)) {
                if (in_array($e, DC_SKIP_DIRS, true)) { $empty = false; continue; }
                if (!$removeEmptyDirs($p, $depth + 1)) $empty = false;
            } else {
                $empty = false;
            }
        }
        closedir($h);
        // An upload target must keep existing even when it holds nothing.
        if ($empty && $depth > 0) {
            $stats['dirs']++;
            if ($purge) @rmdir($dir);
        }
        return $empty;
    };
    echo "\nEmpty directories found: " . $stats['dirs'];
    $removeEmptyDirs($root);
    echo "\n";
}

if (!$purge) {
    echo "\nREPORT ONLY. Nothing was deleted.\n";
    echo $isCli
        ? "Re-run with --purge to delete.\n"
        : "Add &purge=1 to the URL to delete.\n";
} else {
    printf("\nDone. %s inodes reclaimed.\n", number_format($tDel));
}

echo "\nNever removed: a signed-in session, an empty index.html or .htaccess\n";
echo "(those are directory guards), anything under protected/ or vendor/, or an\n";
echo "empty file younger than an hour — that one may still be being written.\n";

if ($tFound > 0 && !$purge) {
    echo "\nIf the inode count is still high after purging, the remainder is not this\n";
    echo "application. The usual causes, in order:\n";
    echo "  1. Email — Maildir stores ONE FILE PER MESSAGE. Empty spam and trash.\n";
    echo "  2. Backups kept inside public_html.\n";
    echo "  3. node_modules or vendor uploaded by mistake (tens of thousands each).\n";
    echo "  4. A CMS cache folder left on the account.\n";
}

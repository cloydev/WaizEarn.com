<?php
/**
 * Browser Play (2026-12-17): the dashboard side of learnify / hearnify / paldearn.waizearn.com/play (shared/web-play).
 *
 *   get   {app}            -> the site's saved settings (as stored, without the environment), its live mode, the Monetag
 *                             site file, the go-live checklist, accounts and the claims report of the last 14 days
 *   save  {app, settings}  -> stores the editable fields through waizWebSaveSettings(); a field that does not validate is
 *                             refused with its reason, never dropped quietly
 *
 * Admins only. The report reads each app's own claims ledger (waiz_web_claims, waiz_web_state) with plain SELECTs: it
 * never loads an app's earning engine (Learnify's would redeclare the dashboard's functions) and never creates a table,
 * so opening this page changes nothing in an app database. The Telegram Mini Apps never read anything set here.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/shared/web-play/config.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (getDashboardAuthRole() !== 'admin') dashJson(['success' => false, 'message' => 'Admin access required.'], 403);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);

const BP_SITES = ['learnify' => 'Learnify', 'hearnify' => 'Hearnify', 'paldearn' => 'Pald Earn'];
/** What a claim pays, per app, as the engines store it (shared/web-play/apps/*.php, paldearn/services/WebEarn.php). */
const BP_ASSETS = [
    'learnify' => ['wc' => ['Waiz Cash', 100, 2], 'points' => ['Points', 1, 0], 'xp' => ['XP', 1, 0]],
    'hearnify' => ['cash' => ['Hearn Cash', 600, 2], 'points' => ['Points', 1, 0]],
    'paldearn' => ['points' => ['Points', 1, 0]],
];
/** The fields this page may change. Missions and the activity tuning stay with the code defaults. */
const BP_EDITABLE = ['mode', 'testers', 'google_client_id', 'telegram_bot', 'multitag', 'direct_links', 'dwell_seconds',
                     'cooldown_seconds', 'daily_claims', 'reward_percent', 'funding_percent', 'guard_brave', 'guard_adblock', 'support_url'];
/** Number fields: [label, lowest, highest] (the same bounds waizWebNormalizeSettings() keeps). */
const BP_NUMBERS = ['dwell_seconds' => ['Wait before Claim', 5, 120], 'cooldown_seconds' => ['Pause between claims', 0, 600],
                    'daily_claims' => ['Claims per player per day', 1, 1000],
                    'reward_percent' => ['Browser rewards', 100, 200], 'funding_percent' => ['Funding per claim', 50, 200]];
/** The funding cycle players see: 1,000 ads, like the Mini Apps (WAIZ_WEB_CYCLE in shared/web-play/earn.php). */
const BP_CYCLE = 1000;

/**
 * Refuses what waizWebNormalizeSettings() would otherwise clamp or drop without a word, so what is saved is what was
 * typed. (waizWebSaveSettings() already names a refused MultiTag, Google client ID, bot or Direct Link.)
 */
function bpRefusals(array $in): array
{
    $errors = [];
    foreach (BP_NUMBERS as $k => [$label, $lo, $hi]) {
        if (!array_key_exists($k, $in)) continue;
        $v = trim((string) $in[$k]);
        if (!preg_match('/^\d{1,4}$/D', $v) || (int) $v < $lo || (int) $v > $hi) $errors[] = $label . ': a whole number from ' . $lo . ' to ' . $hi . '.';
    }
    if (array_key_exists('testers', $in)) {
        $list = is_array($in['testers']) ? $in['testers'] : preg_split('/[\s,;]+/', (string) $in['testers'], -1, PREG_SPLIT_NO_EMPTY);
        $bad = array_values(array_filter(array_map(static fn($e): string => trim((string) $e), $list), static fn(string $e): bool => $e !== '' && !filter_var($e, FILTER_VALIDATE_EMAIL)));
        if ($bad) $errors[] = 'Testers: not an email address: ' . implode(', ', array_slice($bad, 0, 3)) . (count($bad) > 3 ? ' …' : '') . '.';
        if (count($list) > 50) $errors[] = 'Testers: up to 50 emails.';
    }
    $support = trim((string) ($in['support_url'] ?? ''));
    if ($support !== '' && !preg_match('~^https://[^\s"\'<>]{4,300}$~', $support)) $errors[] = 'Help link: an https:// address, or leave it empty.';
    return $errors;
}

function bpApp(mixed $app): string
{
    $app = strtolower(trim((string) $app));
    if (!isset(BP_SITES[$app])) dashJson(['success' => false, 'message' => 'Choose Learnify, Hearnify or Pald Earn.'], 422);
    return $app;
}

/** Sites the server environment switches on (WAIZ_WEB_PLAY); the dashboard cannot switch those off. */
function bpEnvOn(string $app): bool
{
    return in_array($app, array_filter(array_map('trim', explode(',', strtolower((string) getenv('WAIZ_WEB_PLAY'))))), true);
}

/**
 * The settings as stored (no environment override), so saving never writes an environment-forced "on". A read: it never
 * creates the settings table (WAIZ_DASHBOARD_READ_ONLY); before the first save every site reads as the defaults (off).
 */
function bpSaved(string $app): array
{
    static $hasTable = null;
    $db = waizMainPdo();
    if (!$db instanceof PDO) throw new RuntimeException('The main database is not available.');
    $hasTable = $hasTable ?: bpHasTable($db, 'waiz_web_settings');   // "missing" is asked again: a save creates it
    $row = [];
    if ($hasTable) {
        $q = $db->prepare('SELECT settings_json, updated_at, updated_by FROM waiz_web_settings WHERE app = ?');
        $q->execute([$app]);
        $row = $q->fetch(PDO::FETCH_ASSOC) ?: [];
    }
    $saved = json_decode((string) ($row['settings_json'] ?? '{}'), true) ?: [];
    return ['settings' => waizWebNormalizeSettings($saved + waizWebDefaults()), 'updated_at' => (int) ($row['updated_at'] ?? 0), 'updated_by' => (string) ($row['updated_by'] ?? '')];
}

/** The app's own database, or null when this server has none for it. Never loads an earning engine. */
function bpAppDb(string $app): ?PDO
{
    try {
        if ($app === 'learnify') return getDB();
        if ($app === 'hearnify') return function_exists('hfHasDatabase') && hfHasDatabase() ? getHearnifyDB() : null;
        // bootstrap.php, not functions.php alone: functions.php skips the class loader when pald_config is already set.
        require_once dirname(__DIR__, 2) . '/shared/app-paths.php';
        require_once waizAppPath('paldearn') . '/bootstrap.php';
        return peDB();
    } catch (Throwable $e) {
        error_log('browser-play db ' . $app . ': ' . $e->getMessage());
        return null;
    }
}

function bpHasTable(PDO $db, string $table): bool
{
    return (bool) $db->query("SHOW TABLES LIKE '" . str_replace(['\\', "'"], '', $table) . "'")->fetchColumn();
}

/** Monetag's site file for this subdomain (subdomain/<app>/sw.js, served at /sw.js by subdomain/serve.php). */
function bpWorker(string $app): array
{
    $f = dirname(__DIR__, 2) . '/subdomain/' . $app . '/sw.js';
    $url = 'https://' . $app . '.waizearn.com/sw.js';
    if (!is_file($f)) return ['ok' => false, 'url' => $url, 'zone' => '', 'host' => '', 'sha' => ''];
    $js = (string) file_get_contents($f);
    $zone = preg_match('/"zoneId"\s*:\s*(\d{3,12})/', $js, $z) ? $z[1] : '';
    $host = preg_match('/"domain"\s*:\s*"([a-z0-9.-]+)"/i', $js, $d) ? strtolower($d[1]) : '';
    return ['ok' => $zone !== '' && $host !== '', 'url' => $url, 'zone' => $zone, 'host' => $host, 'sha' => substr(hash('sha256', $js), 0, 12)];
}

/** Google accounts on this site and how many linked their Telegram account (main database, identity tables). */
function bpAccounts(string $app): array
{
    try {
        $db = waizMainPdo();
        if (!$db instanceof PDO || !bpHasTable($db, 'waiz_web_players')) return ['accounts' => 0, 'linked' => 0, 'new_today' => 0];
        $q = $db->prepare('SELECT COUNT(*) a, COUNT(telegram_id) l, COALESCE(SUM(created_at >= ?), 0) n FROM waiz_web_players WHERE app = ?');
        $q->execute([(new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->getTimestamp(), $app]);
        $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['accounts' => (int) ($r['a'] ?? 0), 'linked' => (int) ($r['l'] ?? 0), 'new_today' => (int) ($r['n'] ?? 0)];
    } catch (Throwable $e) {
        error_log('browser-play accounts ' . $app . ': ' . $e->getMessage());
        return ['accounts' => 0, 'linked' => 0, 'new_today' => 0, 'error' => true];
    }
}

/** Claims, value and guard results from the app's claims ledger. Read-only. */
function bpReport(string $app): array
{
    $db = bpAppDb($app);
    if (!$db) return ['ready' => false, 'note' => 'This server has no ' . BP_SITES[$app] . ' database.'];
    try {
        if (!bpHasTable($db, 'waiz_web_claims')) return ['ready' => false, 'note' => 'No browser claims yet. The ledger appears with the first sign-in on the site.'];
        $tz = new DateTimeZone('Asia/Manila');
        $today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $from = (new DateTimeImmutable('today -13 days', $tz))->format('Y-m-d');
        $q = $db->prepare("SELECT day, COUNT(*) claims, COUNT(DISTINCT player_id) players, COALESCE(SUM(value_nano), 0) value, COALESCE(SUM(kind = 'sponsor'), 0) sponsor,
                                  COALESCE(SUM(kind = 'run'), 0) runs, COALESCE(SUM(kind = 'mission'), 0) missions FROM waiz_web_claims WHERE app = ? AND day >= ? GROUP BY day ORDER BY day");
        $q->execute([$app, $from]);
        $byDay = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) $byDay[(string) $r['day']] = ['day' => (string) $r['day'], 'claims' => (int) $r['claims'], 'players' => (int) $r['players'],
            'usd' => round((int) $r['value'] / 1e9, 6), 'sponsor' => (int) $r['sponsor'], 'runs' => (int) $r['runs'], 'missions' => (int) $r['missions']];
        $series = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = (new DateTimeImmutable('today -' . $i . ' days', $tz))->format('Y-m-d');
            $series[] = $byDay[$d] ?? ['day' => $d, 'claims' => 0, 'players' => 0, 'usd' => 0, 'sponsor' => 0, 'runs' => 0, 'missions' => 0];
        }
        $t = $db->prepare('SELECT COUNT(*) claims, COUNT(DISTINCT player_id) players, COALESCE(SUM(value_nano), 0) value FROM waiz_web_claims WHERE app = ?');
        $t->execute([$app]);
        $all = $t->fetch(PDO::FETCH_ASSOC) ?: [];
        $claims = (int) ($all['claims'] ?? 0);
        $paid = [];
        $p = $db->prepare('SELECT paid_json FROM waiz_web_claims WHERE app = ? AND day = ?');
        $p->execute([$app, $today]);
        foreach ($p->fetchAll(PDO::FETCH_COLUMN) as $j) foreach ((json_decode((string) $j, true) ?: []) as $asset => $n) $paid[$asset] = ($paid[$asset] ?? 0) + (int) $n;
        $paidOut = [];
        foreach ($paid as $asset => $n) {
            [$label, $div, $dec] = BP_ASSETS[$app][$asset] ?? [(string) $asset, 1, 0];
            if ($n > 0) $paidOut[] = ['label' => $label, 'amount' => round($n / $div, $dec)];
        }
        // Guard: players checked in the last 24 hours, by the result of their LATEST check (a player can pass after failing).
        $guard = ['passed' => 0, 'blocked' => []];
        if (bpHasTable($db, 'waiz_web_state')) {
            $g = $db->prepare("SELECT CASE WHEN COALESCE(guard_ok_at, 0) >= COALESCE(guard_fail_at, 0) THEN 'passed' ELSE COALESCE(guard_reason, 'blocked') END r, COUNT(*) n
                               FROM waiz_web_state WHERE app = ? AND GREATEST(COALESCE(guard_ok_at, 0), COALESCE(guard_fail_at, 0)) >= ? GROUP BY r");
            $g->execute([$app, time() - 86400]);
            foreach ($g->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if ($r['r'] === 'passed') $guard['passed'] = (int) $r['n'];
                else $guard['blocked'][(string) $r['r']] = (int) $r['n'];
            }
        }
        return ['ready' => true, 'today' => end($series), 'series' => $series, 'paid_today' => $paidOut,
                'all' => ['claims' => $claims, 'players' => (int) ($all['players'] ?? 0), 'usd' => round((int) ($all['value'] ?? 0) / 1e9, 6)],
                'cycle' => ['size' => BP_CYCLE, 'number' => intdiv($claims, BP_CYCLE) + 1, 'done' => $claims % BP_CYCLE],
                'guard' => $guard];
    } catch (Throwable $e) {
        error_log('browser-play report ' . $app . ': ' . $e->getMessage());
        return ['ready' => false, 'note' => 'The ' . BP_SITES[$app] . ' ledger could not be read right now.'];
    }
}

/** What still stands between this site and "on". Optional items never block. */
function bpChecklist(string $app, array $s, array $worker): array
{
    $tag = $s['multitag'] !== '' ? waizWebParseMultitag($s['multitag']) : null;
    $origin = 'https://' . $app . '.waizearn.com';
    $items = [
        ['key' => 'worker', 'ok' => $worker['ok'], 'need' => true, 'label' => 'Monetag site file',
         'detail' => $worker['ok'] ? 'Zone ' . $worker['zone'] . ' on ' . $worker['host'] . ', served at ' . $worker['url'] . '.' : 'subdomain/' . $app . '/sw.js is missing or not a Monetag file: Monetag cannot verify ' . $origin . '.'],
        ['key' => 'google', 'ok' => $s['google_client_id'] !== '', 'need' => true, 'label' => 'Google sign-in',
         'detail' => 'An OAuth web client whose Authorised JavaScript origins include ' . $origin . '. Without it nobody can sign in.'],
        ['key' => 'multitag', 'ok' => (bool) $tag, 'need' => true, 'label' => 'MultiTag',
         'detail' => $tag ? 'Zone ' . $tag['zone'] . ' from ' . $tag['host'] . '. Loaded only for signed-in players, never for guests or on sign-in and Telegram pages.' : 'Paste the MultiTag Monetag gave for ' . $app . '.waizearn.com (never Lorcove\'s zone 323783).'],
        ['key' => 'links', 'ok' => count($s['direct_links']) > 0, 'need' => true, 'label' => 'Direct Links',
         'detail' => count($s['direct_links']) > 0 ? count($s['direct_links']) . ' link' . (count($s['direct_links']) === 1 ? '' : 's') . ': each reward button opens one, then Claim reward pays.' : 'Without them Earn shows "Sponsored rewards are being set up" and nothing can be claimed.'],
        ['key' => 'testers', 'ok' => $s['mode'] !== 'preview' || count($s['testers']) > 0, 'need' => $s['mode'] === 'preview', 'label' => 'Testers',
         'detail' => count($s['testers']) . ' Google email' . (count($s['testers']) === 1 ? '' : 's') . '. In preview only these can sign in.'],
        ['key' => 'telegram', 'ok' => $s['telegram_bot'] !== '', 'need' => false, 'label' => 'Connect Telegram (optional)',
         'detail' => $s['telegram_bot'] !== '' ? '@' . $s['telegram_bot'] . ': in BotFather, /setdomain → ' . $app . '.waizearn.com.' : 'Without a bot, players play in the browser only and cannot link their Mini App account.'],
        ['key' => 'guard', 'ok' => $s['guard_brave'] && $s['guard_adblock'], 'need' => false, 'label' => 'Brave and ad-blocker guard',
         'detail' => $s['guard_brave'] && $s['guard_adblock'] ? 'Signed-in players on Brave, or whose browser or DNS blocks Monetag, cannot claim. Their wallet and history stay open.' : 'Off: claims are paid even when Monetag cannot load.'],
    ];
    $missing = array_values(array_map(static fn(array $i): string => $i['label'], array_filter($items, static fn(array $i): bool => $i['need'] && !$i['ok'])));
    return ['items' => $items, 'ready' => !$missing, 'missing' => $missing];
}

function bpView(string $app): array
{
    $saved = bpSaved($app);
    $s = $saved['settings'];
    $worker = bpWorker($app);
    $sites = [];
    foreach (BP_SITES as $k => $name) $sites[$k] = ['name' => $name, 'mode' => bpEnvOn($k) ? 'on' : ($k === $app ? $s['mode'] : bpSaved($k)['settings']['mode'])];
    return ['app' => $app, 'name' => BP_SITES[$app], 'url' => 'https://' . $app . '.waizearn.com/play', 'sites' => $sites,
            'settings' => array_intersect_key($s, array_flip(BP_EDITABLE)), 'live_mode' => bpEnvOn($app) ? 'on' : $s['mode'], 'env_on' => bpEnvOn($app),
            'updated_at' => $saved['updated_at'], 'updated_by' => $saved['updated_by'], 'worker' => $worker,
            'checklist' => bpChecklist($app, $s, $worker), 'accounts' => bpAccounts($app), 'report' => bpReport($app)];
}

$action = (string) ($input['action'] ?? 'get');
$actor = (string) ($_SESSION['dashboard_user'] ?? $_SESSION['admin_username'] ?? getDashboardAuthRole());

try {
    if ($action === 'get') dashJson(['success' => true, 'data' => bpView(bpApp($input['app'] ?? 'learnify'))]);
    if ($action === 'save') {
        $app = bpApp($input['app'] ?? '');
        $in = array_intersect_key(is_array($input['settings'] ?? null) ? $input['settings'] : [], array_flip(BP_EDITABLE));
        foreach (['guard_brave', 'guard_adblock'] as $k) if (array_key_exists($k, $in)) $in[$k] = filter_var($in[$k], FILTER_VALIDATE_BOOLEAN);
        // Without a mode in the request, keep the STORED one: never persist an "on" that only the environment forces.
        if (!array_key_exists('mode', $in)) $in['mode'] = bpSaved($app)['settings']['mode'];
        if ($errors = bpRefusals($in)) dashJson(['success' => false, 'message' => implode(' ', $errors)], 422);
        if (preg_match('/data-zone\s*=\s*["\']?\s*323783\b/i', (string) ($in['multitag'] ?? ''))) {
            dashJson(['success' => false, 'message' => 'That MultiTag is Lorcove\'s (zone 323783). Never use it on WaizEarn: in Monetag, add ' . $app . '.waizearn.com as its own site and paste the MultiTag it gives.'], 422);
        }
        waizWebSaveSettings($app, $in, 'dashboard:' . $actor);
        $view = bpView($app);
        $msg = $view['live_mode'] === 'on' && !$view['checklist']['ready'] ? 'Saved. The site is on, but still missing: ' . implode(', ', $view['checklist']['missing']) . '.' : 'Saved. ' . BP_SITES[$app] . ' browser play is ' . $view['live_mode'] . '.';
        dashJson(['success' => true, 'message' => $msg, 'data' => $view]);
    }
    dashJson(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('browser-play api: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'Browser Play could not be loaded right now. Try again in a moment.'], 500);
}

<?php
/**
 * Per-app maintenance mode — shared by Learnify, Hearnify and PaldEarn.
 *
 * ── WHY A FILE AND NOT A DATABASE ROW ─────────────────────────────────────
 * The single most common reason to put an app into maintenance is that its
 * database is down, migrating, or being restored. A maintenance flag that
 * lives in that same database cannot be read at exactly the moment it matters
 * most — the app would fail to load the flag, decide it is not in maintenance,
 * and then fail again trying to serve the page.
 *
 * A small JSON file has none of that coupling. It also means all three apps
 * read one source even though they live in three different databases, and the
 * dashboard can flip a switch without a working connection to any of them.
 *
 * The file lives in `protected/`, which the root .htaccess denies, so it is
 * never readable over HTTP.
 *
 * ── SHAPE ─────────────────────────────────────────────────────────────────
 *   {
 *     "learnify": { "on": true, "until": 1725500000, "message": "Back at 6pm" },
 *     "hearnify": { "on": false, "until": 0, "message": "" },
 *     "paldearn": { "on": false, "until": 0, "message": "" }
 *   }
 *
 * `until` is a unix timestamp. When it is in the past the app comes back on
 * its own — nobody has to remember to switch it off. `until = 0` means
 * "until an admin turns it off".
 */

declare(strict_types=1);

if (!defined('WAIZ_MAINTENANCE_APPS')) {
    define('WAIZ_MAINTENANCE_APPS', 'learnify,hearnify,paldearn,tracearn');
}

/*
 * Apps whose "Coming Soon" card status (wh_apps.status, set from the hub) also
 * closes the app itself.
 *
 * Deliberately a short list rather than every app. Tracearn is `coming_soon`
 * in wh_apps today while its own build is being worked on locally; turning that
 * row into a door that refuses the app would close a front door nobody asked to
 * close. An app opts in here when its coming-soon card is meant to be the real
 * state of the product.
 */
if (!defined('WAIZ_COMING_SOON_APPS')) {
    define('WAIZ_COMING_SOON_APPS', 'hearnify');
}

/** Absolute path to the flag file. */
function waizMaintenanceFile(): string
{
    return dirname(__DIR__) . '/protected/maintenance.json';
}

/** Every app's raw record. Never throws — an unreadable file means "all up". */
function waizMaintenanceAll(): array
{
    $blank = [];
    foreach (explode(',', WAIZ_MAINTENANCE_APPS) as $app) {
        $blank[$app] = ['on' => false, 'starts_at' => 0, 'until' => 0, 'message' => ''];
    }
    $path = waizMaintenanceFile();
    if (!is_file($path)) return $blank;
    try {
        $raw = @file_get_contents($path);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data)) return $blank;
        foreach ($blank as $app => $_) {
            $row = is_array($data[$app] ?? null) ? $data[$app] : [];
            $blank[$app] = [
                'on'      => !empty($row['on']),
                'starts_at'=> max(0, (int) ($row['starts_at'] ?? 0)),
                'until'   => max(0, (int) ($row['until'] ?? 0)),
                'message' => mb_substr((string) ($row['message'] ?? ''), 0, 200),
            ];
        }
    } catch (Throwable $e) {
        error_log('waizMaintenanceAll: ' . $e->getMessage());
    }
    return $blank;
}

/**
 * Is this app in maintenance right now?
 *
 * Returns the record when it is, or null when it is not. An expired `until`
 * counts as not — the window closes itself, so a scheduled maintenance that
 * runs short does not need anyone to remember to flip the switch back.
 */
function waizMaintenanceFor(string $app): ?array
{
    $all = waizMaintenanceAll();
    $row = $all[$app] ?? null;
    if (!$row || empty($row['on'])) return null;
    if (($row['starts_at'] ?? 0) > time()) return null;
    if ($row['until'] > 0 && $row['until'] <= time()) return null;   // window closed
    return $row;
}

/** Write one app's record. Returns true on success. */
function waizMaintenanceSet(string $app, bool $on, int $until = 0, string $message = '', int $startsAt = 0): bool
{
    $all = waizMaintenanceAll();
    if (!array_key_exists($app, $all)) return false;
    $all[$app] = [
        'on'      => $on,
        'starts_at'=> $on ? max(0, $startsAt) : 0,
        'until'   => max(0, $until),
        'message' => mb_substr(trim($message), 0, 200),
    ];
    $path = waizMaintenanceFile();
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return false;
    // Write to a temp file and rename: a half-written flag file read by an app
    // mid-write would parse as "not in maintenance" and let traffic through.
    $tmp = $path . '.tmp';
    $json = json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    return @rename($tmp, $path);
}

/** Public, presentation-safe state for cards and countdowns. */
function waizMaintenancePublic(string $app): array
{
    $row = waizMaintenanceAll()[$app] ?? ['on'=>false,'starts_at'=>0,'until'=>0,'message'=>''];
    $now = time();
    $scheduled = !empty($row['on']) && (int)$row['starts_at'] > $now;
    $active = !empty($row['on']) && !$scheduled && ((int)$row['until'] === 0 || (int)$row['until'] > $now);
    return [
        'active' => $active,
        'scheduled' => $scheduled,
        'starts_at' => (int)($row['starts_at'] ?? 0),
        'until' => (int)($row['until'] ?? 0),
        'message' => (string)($row['message'] ?? ''),
    ];
}

/**
 * Render the app's own Under Maintenance screen and stop the request.
 *
 * Each app passes its own palette so the screen belongs to that product rather
 * than looking like a generic server error page. Nothing here needs a database,
 * a font file, or an image — it has to render when everything else is broken.
 *
 * @param string $app     slug, for the body class
 * @param array  $theme   ['name','bg','panel','line','text','muted','accent','mark']
 * @param array  $row     the record from waizMaintenanceFor()
 */
function waizMaintenanceRender(string $app, array $theme, array $row): never
{
    $until   = (int) ($row['until'] ?? 0);
    $message = trim((string) ($row['message'] ?? ''));
    $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

    http_response_code(503);
    // 503 + Retry-After is the honest status. Telegram and any crawler will
    // come back rather than caching the outage as the app's real content.
    if ($until > time()) header('Retry-After: ' . ($until - time()));
    else header('Retry-After: 900');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Robots-Tag: noindex, nofollow');

    $name   = (string) ($theme['name']   ?? 'Waiz');
    $bg     = (string) ($theme['bg']     ?? '#06080e');
    $panel  = (string) ($theme['panel']  ?? '#141c2b');
    $line   = (string) ($theme['line']   ?? 'rgba(148,168,200,.16)');
    $text   = (string) ($theme['text']   ?? '#e8eefb');
    $muted  = (string) ($theme['muted']  ?? '#8fa0bd');
    $accent = (string) ($theme['accent'] ?? '#47cdd6');
    $mark   = (string) ($theme['mark']   ?? '');
    // Optional: an app's own Telegram sign-in endpoint. When given, the screen
    // signs the viewer in and — only if the app answers with an admin ticket —
    // reopens itself as the working app. Everyone else stays on this screen.
    $probe  = (string) ($theme['auth_probe'] ?? '');
    ?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="<?= $e($bg) ?>">
<title><?= $e($name) ?> — Under Maintenance</title>
<style>
*{box-sizing:border-box}
html,body{height:100%}
body{margin:0;display:grid;place-items:center;padding:26px;
  background:radial-gradient(ellipse 70% 45% at 50% 18%,<?= $e($accent) ?>1f,transparent 70%),<?= $e($bg) ?>;
  color:<?= $e($text) ?>;font-family:system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;
  text-align:center;-webkit-font-smoothing:antialiased}
.m{width:100%;max-width:340px}
.m-mark{width:64px;height:64px;margin:0 auto 20px;display:grid;place-items:center;
  border-radius:20px;border:1px solid <?= $e($line) ?>;background:<?= $e($panel) ?>;overflow:hidden}
.m-mark img{width:40px;height:40px;object-fit:contain}
/* A slow sweep, not a spinner: this is scheduled work, not a hang. */
.m-bar{position:relative;height:3px;margin:22px 0 18px;border-radius:99px;
  background:<?= $e($line) ?>;overflow:hidden}
.m-bar i{position:absolute;inset:0;width:38%;border-radius:99px;
  background:linear-gradient(90deg,transparent,<?= $e($accent) ?>,transparent);
  animation:sweep 1.9s ease-in-out infinite}
@keyframes sweep{0%{transform:translateX(-110%)}100%{transform:translateX(300%)}}
h1{margin:0;font-size:19px;font-weight:800;letter-spacing:-.01em}
p{margin:9px 0 0;color:<?= $e($muted) ?>;font-size:13px;line-height:1.6}
.m-eta{display:inline-block;margin-top:16px;padding:7px 14px;border-radius:999px;
  border:1px solid <?= $e($line) ?>;background:<?= $e($panel) ?>;
  font-size:12px;font-weight:700;font-variant-numeric:tabular-nums}
.m-eta b{color:<?= $e($accent) ?>}
.m-app{margin-top:22px;font-size:10px;font-weight:800;letter-spacing:.18em;
  text-transform:uppercase;color:<?= $e($muted) ?>;opacity:.7}
@media (prefers-reduced-motion:reduce){.m-bar i{animation:none;width:100%;opacity:.5}}
</style></head>
<body>
<div class="m">
  <?php if ($mark !== ''): ?><div class="m-mark"><img src="<?= $e($mark) ?>" alt=""></div><?php endif ?>
  <h1>Under Maintenance</h1>
  <p><?= $message !== '' ? $e($message) : 'We are making ' . $e($name) . ' better. Back later — your balance and progress are safe.' ?></p>
  <div class="m-bar"><i></i></div>
  <?php if ($until > time()): ?>
    <span class="m-eta">Back in <b id="eta">soon</b></span>
  <?php endif ?>
  <div class="m-app"><?= $e($name) ?></div>
</div>
<?php if ($until > time()): ?>
<script>
/* Counts down to the scheduled end and reloads itself once, so a player who
   leaves the screen open walks back into a working app instead of a stale one. */
(function(){
  var end=<?= (int) $until ?>*1000,el=document.getElementById('eta');
  function tick(){
    var s=Math.max(0,Math.round((end-Date.now())/1000));
    if(s<=0){location.reload();return;}
    var h=Math.floor(s/3600),m=Math.floor(s%3600/60),ss=s%60;
    el.textContent=h>0?(h+'h '+m+'m'):(m>0?(m+'m '+ss+'s'):(ss+'s'));
    setTimeout(tick,1000);
  }
  tick();
})();
</script>
<?php endif ?>
<?php if ($probe !== ''): ?>
<script src="https://telegram.org/js/telegram-web-app.js?63"></script>
<script>
(function () {
  if (/[?&]hf_admin=/.test(location.search)) return;
  var tg = window.Telegram && window.Telegram.WebApp, data = (tg && tg.initData) || '';
  if (!data) { try { data = new URLSearchParams(location.hash.slice(1)).get('tgWebAppData') || ''; } catch (e) {} }
  if (!data) return;
  fetch(<?= json_encode($probe) ?>, { method: 'POST', credentials: 'include', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ init_data: data, start_param: (tg && tg.initDataUnsafe && tg.initDataUnsafe.start_param) || '' }) })
    .then(function (r) { return r.json(); })
    .then(function (j) {
      var t = j && j.success && j.data && j.data.admin_ticket;
      if (t) location.replace(location.pathname + '?hf_admin=' + encodeURIComponent(t) + location.hash);
    }).catch(function () {});
})();
</script>
<?php endif ?>
</body></html><?php
    exit;
}

/* ---------------------------------------------------------------------------
 *  COMING SOON
 *
 *  A different state from maintenance and stored somewhere else: maintenance is
 *  the file above, while "coming soon" is the hub's own card status in
 *  wh_apps.status (main database). An app that opts into WAIZ_COMING_SOON_APPS
 *  refuses to open while its card says coming_soon, so the card and the door
 *  can never disagree.
 *
 *  Fail-open on purpose. This reads a database, and the one thing a door must
 *  never do is close because it could not ask.
 * ------------------------------------------------------------------------ */

/**
 * How to reach the database that holds wh_apps.
 *
 * Learnify and the hub already have getDB(); Hearnify, PaldEarn and Tracearn
 * each connect somewhere else entirely, so an app that wants the coming-soon
 * door registers its own reader here rather than this file guessing.
 */
function waizMaintenanceHubDb(?callable $resolver = null): ?PDO
{
    static $registered = null;
    if ($resolver !== null) { $registered = $resolver; return null; }
    try {
        if ($registered !== null) {
            $db = $registered();
            return $db instanceof PDO ? $db : null;
        }
        if (function_exists('getDB')) {
            $db = getDB();
            return $db instanceof PDO ? $db : null;
        }
    } catch (Throwable $e) {
        error_log('waizMaintenanceHubDb: ' . $e->getMessage());
    }
    return null;
}

function waizComingSoonFor(string $app): bool
{
    static $cache = [];
    if (array_key_exists($app, $cache)) return $cache[$app];
    if (!in_array($app, explode(',', WAIZ_COMING_SOON_APPS), true)) return $cache[$app] = false;
    try {
        $db = waizMaintenanceHubDb();
        if (!$db instanceof PDO) return $cache[$app] = false;
        $stmt = $db->prepare('SELECT status, status_until FROM wh_apps WHERE slug = ? LIMIT 1');
        $stmt->execute([$app]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        if ((string) ($row['status'] ?? '') !== 'coming_soon') return $cache[$app] = false;
        // A countdown that has already run out means the app is live; the hub
        // persists that transition opportunistically, and until it does the
        // door must not keep the app shut.
        $until = max(0, (int) ($row['status_until'] ?? 0));
        return $cache[$app] = !($until > 0 && $until <= time());
    } catch (Throwable $e) {
        error_log('waizComingSoonFor: ' . $e->getMessage());
        return $cache[$app] = false;
    }
}

/* ---------------------------------------------------------------------------
 *  THE ADMIN VIEW
 *
 *  An operator who is checking an app in demo mode has to get the WORKING app
 *  even while that app is closed — otherwise the only way to look at a broken
 *  product is to reopen it to everybody first. The app's own bootstrap decides
 *  who counts as an admin (it is the only code that knows its own identity
 *  model) and grants the view here; this file only remembers the grant, so
 *  waizMaintenanceGuard() can honour it without every index.php having to pass
 *  a flag it does not have yet.
 *
 *  The grant is per app, time-boxed, and lives in the session — so it never
 *  leaks to another browser and it expires on its own.
 * ------------------------------------------------------------------------ */

function waizMaintenanceGrantAdminView(string $app, int $ttlSeconds = 7200): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) return;
    $_SESSION['waiz_admin_view'][$app] = time() + max(60, $ttlSeconds);
}

function waizMaintenanceRevokeAdminView(string $app): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) return;
    unset($_SESSION['waiz_admin_view'][$app]);
}

function waizMaintenanceAdminView(string $app): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) return false;
    $until = (int) ($_SESSION['waiz_admin_view'][$app] ?? 0);
    if ($until <= time()) {
        if ($until > 0) unset($_SESSION['waiz_admin_view'][$app]);
        return false;
    }
    return true;
}

/**
 * What an admin viewing a closed app should be shown in the corner of the
 * screen. Returns `active => false` when there is nothing to say.
 *
 * This is the payload behind the edge indicator: the operator asked to be able
 * to SEE that an app is closed while still using it, which a bypass alone does
 * not give them — a silent bypass looks exactly like "maintenance never
 * switched on".
 */
function waizMaintenanceAdminBadge(string $app): array
{
    $maint = waizMaintenanceFor($app);
    $soon  = waizComingSoonFor($app);
    if ($maint === null && !$soon) {
        $public = waizMaintenancePublic($app);
        if (!empty($public['scheduled'])) {
            return ['active' => true, 'kind' => 'scheduled', 'label' => 'MAINTENANCE SOON',
                    'message' => (string) $public['message'], 'starts_at' => (int) $public['starts_at'],
                    'until' => (int) $public['until']];
        }
        return ['active' => false, 'kind' => '', 'label' => '', 'message' => '', 'starts_at' => 0, 'until' => 0];
    }
    if ($soon) {
        return ['active' => true, 'kind' => 'coming_soon', 'label' => 'COMING SOON',
                'message' => '', 'starts_at' => 0, 'until' => 0];
    }
    return ['active' => true, 'kind' => 'maintenance', 'label' => 'MAINTENANCE',
            'message' => (string) ($maint['message'] ?? ''), 'starts_at' => (int) ($maint['starts_at'] ?? 0),
            'until' => (int) ($maint['until'] ?? 0)];
}

/**
 * The one call an app makes. Put it as early as possible in the shell — after
 * config is loaded (so the palette is available) and before any database work.
 *
 * Admins are never gated: whoever is fixing the app has to be able to open it.
 * The $isAdmin argument stays for callers that already know, and the session
 * grant covers the ones whose bootstrap worked it out after this file loaded.
 */
function waizMaintenanceGuard(string $app, array $theme, bool $isAdmin = false): void
{
    if ($isAdmin || waizMaintenanceAdminView($app)) return;
    $row = waizMaintenanceFor($app);
    if ($row === null && waizComingSoonFor($app)) {
        $row = ['on' => true, 'starts_at' => 0, 'until' => 0,
                'message' => 'This app is not open yet. It will appear in the hub the moment it launches.'];
    }
    if ($row === null) return;
    waizMaintenanceRender($app, $theme, $row);
}

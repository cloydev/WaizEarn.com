<?php
declare(strict_types=1);
// A library: requested directly over HTTP it answers 404 and runs nothing.
if (PHP_SAPI !== 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }
/**
 * Browser play (2026-12-16) — the only dynamic paths on learnify., hearnify. and paldearn.waizearn.com.
 *
 * subdomain/serve.php hands a request here only when its path is exactly one of WAIZ_WEB_ROUTES and browser play is
 * switched on for that site (dashboard › Browser Play, or WAIZ_WEB_PLAY). Everything else stays the static website, byte
 * for byte. Unknown hosts, methods and paths are refused; nothing maps to a file path from the request; a login POST
 * answers JSON, never a redirect to HTML. The Telegram Mini Apps never load this file.
 */
require_once __DIR__ . '/identity.php';
require_once __DIR__ . '/config.php';

const WAIZ_WEB_ROUTES = ['/play', '/play/core.js', '/play/core.css', '/auth/google', '/auth/logout', '/auth/telegram/webhook', '/web-api/session',
                         '/web-api/start', '/web-api/link/start', '/web-api/link/prove', '/web-api/link/widget', '/web-api/link/confirm', '/web-api/unlink', '/web-api/call',
                         '/web-api/status'];
/** Each site's own Mini App link — the same "Open in Telegram" address its website uses (waiz-data/subdomain-src). */
const WAIZ_WEB_TELEGRAM = ['learnify' => 'https://t.me/learnifyapp_bot/waizapp', 'hearnify' => 'https://t.me/hearnify_bot?startapp',
                           'paldearn' => 'https://t.me/paldearn_bot?startapp=home'];
const WAIZ_WEB_COOKIE = '__Host-wz_play';
const WAIZ_WEB_STATE_COOKIE = '__Host-wz_state';

function waizWebOwns(string $path): bool { return in_array($path, WAIZ_WEB_ROUTES, true); }

/** The site's own origin, plus the exact local origin when the request comes from this machine (development). */
function waizWebOrigins(string $app): array
{
    $o = ['https://' . $app . '.waizearn.com'];
    if (in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true)) {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (preg_match('/^(localhost|127\.0\.0\.1)(:\d{2,5})?$/D', $host)) $o[] = 'http://' . $host;
    }
    return $o;
}

/** Whether a browser version exists for this app. Switched on without one, its paths stay plain missing paths. */
function waizWebBuilt(string $app): bool
{
    return $app === 'paldearn' || is_file(__DIR__ . '/apps/' . $app . '.php');
}

/**
 * The app's browser pieces: identity adapter, controller, earning engine and its own bot token (for "Connect Telegram").
 * ['adapter' => WaizWebAdapter, 'start' => bool, 'dispatch' => fn(player, action, in), 'player' => fn(player), 'name' => string,
 *  'earn' => WaizWebEarn, 'bot_token' => fn(): string]
 */
function waizWebApp(string $app): ?array
{
    static $cache = [];
    if (array_key_exists($app, $cache)) return $cache[$app];
    $root = dirname(__DIR__, 2);
    if ($app === 'paldearn') {
        require_once $root . '/paldearn/bootstrap.php';
        return $cache[$app] = ['adapter' => new \PaldEarn\WebPlayer(), 'start' => \PaldEarn\WebPlayer::ready(),
            'dispatch' => static fn(int $player, string $route, array $in): array => \PaldEarn\WebController::dispatch($player, $route, $in),
            'player' => static fn(int $player): array => \PaldEarn\WebController::player($player), 'name' => 'Pald Earn',
            'earn' => \PaldEarn\WebController::earn(), 'bot_token' => static fn(): string => (string) ($GLOBALS['pald_config']['bot_token'] ?? '')];
    }
    $file = __DIR__ . '/apps/' . $app . '.php';
    return $cache[$app] = (is_file($file) ? (require $file) : null);
}

function waizWebHeaders(string $csp): void
{
    header_remove('X-Powered-By');
    header('Cache-Control: no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header('Cross-Origin-Opener-Policy: same-origin-allow-popups');   // Google's and Telegram's sign-in popups report back
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header('Content-Security-Policy: ' . $csp);
    header('X-Robots-Tag: noindex, nofollow');   // sign-in and account pages are not search results
}

function waizWebJson(int $status, array $body): never
{
    waizWebHeaders("default-src 'none'; frame-ancestors 'none'");
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function waizWebSetCookie(string $name, string $value, int $expires): void
{
    [$n, $v, $o] = waizWebCookie($name, $value, $expires);
    setcookie($n, $v, $o);
}

/** A small per-key limiter in the shared database (sign-in attempts per address, actions per person). */
function waizWebRate(string $key, int $perMinute): void
{
    $db = waizWebDb();
    static $table = false;
    if (!$table && !$db->inTransaction()) {
        $db->exec('CREATE TABLE IF NOT EXISTS waiz_web_rate (bucket CHAR(64) NOT NULL, win INT NOT NULL, n INT NOT NULL, PRIMARY KEY (bucket, win)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $table = true;
    }
    $win = intdiv(waizWebNow(), 60);
    $b = hash('sha256', $key);
    $db->prepare('INSERT INTO waiz_web_rate (bucket, win, n) VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE n = n + 1')->execute([$b, $win]);
    $q = $db->prepare('SELECT n FROM waiz_web_rate WHERE bucket = ? AND win = ?');
    $q->execute([$b, $win]);
    if ((int) $q->fetchColumn() > $perMinute) throw new WaizWebError('RATE_LIMITED', 'Too many attempts. Wait a minute and try again.', 429);
    if (random_int(1, 200) === 1) $db->prepare('DELETE FROM waiz_web_rate WHERE win < ?')->execute([$win - 5]);
}

function waizWebBody(int $limit = 65536): array
{
    $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($len > $limit) throw new WaizWebError('TOO_LARGE', 'Request too large.', 413);
    $raw = (string) file_get_contents('php://input', false, null, 0, $limit + 1);
    if (strlen($raw) > $limit) throw new WaizWebError('TOO_LARGE', 'Request too large.', 413);
    if (!str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) throw new WaizWebError('BAD_REQUEST', 'Send JSON.', 415);
    try { $in = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); } catch (JsonException $e) { throw new WaizWebError('BAD_REQUEST', 'Invalid request.', 400); }
    if (!is_array($in)) throw new WaizWebError('BAD_REQUEST', 'Invalid request.', 400);
    return $in;
}

function waizWebClientIp(): string { return (string) ($_SERVER['REMOTE_ADDR'] ?? ''); }

/** The shared browser client (core.js / core.css): versioned by the page, so cached for a year. */
function waizWebAsset(string $path): never
{
    $file = __DIR__ . '/client/' . basename($path);
    if (!is_file($file)) throw new WaizWebError('NOT_FOUND', 'Not found.', 404);
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . (str_ends_with($file, '.css') ? 'text/css' : 'text/javascript') . '; charset=utf-8');
    header('Cache-Control: public, max-age=31536000, immutable');
    $etag = '"' . dechex((int) filemtime($file)) . '-' . dechex((int) filesize($file)) . '"';
    header('ETag: ' . $etag);
    if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }
    header('Content-Length: ' . filesize($file));
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') readfile($file);
    exit;
}

/** Preview mode: only the dashboard's testers may stay signed in. */
function waizWebCheckAllowed(string $app, array $session): void
{
    if (waizWebMode($app) === 'on') return;
    if (!waizWebAllowedEmail($app, waizWebPrincipalEmail((int) $session['principal_id']))) {
        waizWebLogout($session);
        waizWebSetCookie(WAIZ_WEB_COOKIE, '', 1);
        throw new WaizWebError('PREVIEW_ONLY', 'Browser play is not open to everyone yet. Keep playing in Telegram for now.', 403);
    }
}

/** Handles one browser-play request and exits. */
function waizWebDispatch(string $app, string $path): never
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $reads = ['/play', '/play/core.js', '/play/core.css', '/web-api/session', '/web-api/status'];
    $want = in_array($path, $reads, true) ? ['GET', 'HEAD'] : ['POST'];
    if (!in_array($method, $want, true)) { waizWebHeaders("default-src 'none'"); header('Allow: ' . implode(', ', $want)); http_response_code(405); exit; }
    $route = '';
    try {
        if (!in_array($app, WAIZ_WEB_APPS, true) || !waizWebEnabled($app) || !waizWebBuilt($app)) throw new WaizWebError('NOT_FOUND', 'Not found.', 404);
        if ($path === '/play/core.js' || $path === '/play/core.css') waizWebAsset($path);
        // The website's "Play in your browser" door (2026-12-19): shown only while everyone may sign in (mode on, a Google
        // client saved). Preview stays a testers' address: the door stays hidden for the public. No cookie is read here.
        if ($path === '/web-api/status') {
            $st = waizWebSettings($app);
            waizWebJson(200, ['ok' => true, 'data' => ['open' => $st['mode'] === 'on' && waizWebGoogleClientIds($app) !== [],
                'reward_pct' => (int) $st['reward_percent'], 'telegram' => WAIZ_WEB_TELEGRAM[$app] ?? '']]);
        }
        if ($path === '/auth/telegram/webhook') waizWebLoginBotWebhook($app);
        if ($method === 'POST') {
            // Writes come only from this site's own pages: exact Origin, then the session's CSRF secret (below).
            $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
            if (!in_array($origin, waizWebOrigins($app), true)) throw new WaizWebError('ORIGIN', 'This request did not come from this site.', 403);
        }
        $token = (string) ($_COOKIE[WAIZ_WEB_COOKIE] ?? '');
        $session = $token !== '' ? waizWebSession($app, $token) : null;
        if ($session && $session['rotated']) waizWebSetCookie(WAIZ_WEB_COOKIE, $session['rotated'], (int) $session['expires_at']);
        if ($token !== '' && !$session) waizWebSetCookie(WAIZ_WEB_COOKIE, '', 1);
        if ($session && waizWebMode($app) !== 'on') {
            try { waizWebCheckAllowed($app, $session); } catch (WaizWebError $e) { if ($path !== '/play') throw $e; $session = null; }
        }

        if ($path === '/play') waizWebPage($app, $session);

        if ($path === '/auth/google') {
            waizWebRate('google:ip:' . waizWebClientIp(), 30);
            $in = waizWebBody(16384);
            $state = (string) ($_COOKIE[WAIZ_WEB_STATE_COOKIE] ?? '');
            if ($state === '') throw new WaizWebError('NONCE_INVALID', 'This sign-in was not started on this page. Reload and try again.', 400);
            $r = waizWebSignInGoogle($app, (string) ($in['credential'] ?? ''), (string) ($in['nonce'] ?? ''), $state);
            if ($session) waizWebLogout($session);   // a different person signing in on this browser replaces the old session
            waizWebSetCookie(WAIZ_WEB_STATE_COOKIE, '', 1);
            $new = $r['session'] + ['principal_id' => $r['principal_id']];
            waizWebCheckAllowed($app, $new);
            waizWebSetCookie(WAIZ_WEB_COOKIE, $new['token'], (int) $new['expires_at']);
            waizWebJson(200, ['ok' => true, 'data' => ['next' => '/play', 'has_player' => $r['player'] !== null]]);
        }

        if ($path === '/auth/logout') {
            if ($session) { waizWebCheckCsrf($session, (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')); waizWebLogout($session); }
            waizWebSetCookie(WAIZ_WEB_COOKIE, '', 1);
            header('Clear-Site-Data: "cache", "storage"');
            waizWebJson(200, ['ok' => true, 'data' => ['next' => '/']]);
        }

        if (!$session) throw new WaizWebError('SIGNED_OUT', 'Sign in to continue.', 401);
        if ($method === 'POST') waizWebCheckCsrf($session, (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        $a = waizWebApp($app);
        if ($a === null) throw new WaizWebError('NOT_AVAILABLE', 'Browser play for this app is not open yet.', 503);
        $player = waizWebPlayer($session['principal_id'], $app);

        if ($path === '/web-api/session') {
            $s = waizWebSettings($app);
            waizWebJson(200, ['ok' => true, 'data' => ['signed_in' => true, 'csrf' => $session['csrf'], 'app' => $app,
                'player' => $player ? ['origin' => $player['origin'], 'telegram' => $player['telegram_id'] !== null] : null,
                'start_available' => (bool) $a['start'], 'recent_auth' => $session['auth_at'] >= waizWebNow() - WAIZ_WEB_RECENT_AUTH,
                'link' => ['bot' => waizWebLoginBot($app)['name'] ?? null, 'widget' => waizWebWidgetBot($app, $a)],
                'google' => waizWebMaskEmail(waizWebPrincipalEmail($session['principal_id'])), 'support_url' => $s['support_url']]]);
        }
        waizWebRate('web:' . $app . ':' . $session['principal_id'], 150);
        $in = waizWebBody($path === '/web-api/call' ? 4 * 1024 * 1024 : 16384);

        if ($path === '/web-api/start') {
            if (!$a['start']) throw new WaizWebError('BROWSER_START_UNAVAILABLE', 'Starting in the browser is not open yet. Connect your Telegram account instead.', 409);
            waizWebJson(200, ['ok' => true, 'data' => waizWebStartInBrowser($session, $a['adapter'])]);
        }
        if ($path === '/web-api/link/start') {
            $bot = waizWebLoginBot($app);
            if (!$bot) throw new WaizWebError('NOT_CONFIGURED', 'Telegram linking is not set up for this site yet.', 503);
            waizWebJson(200, ['ok' => true, 'data' => waizWebLinkStart($session, $app, $bot['name'])]);
        }
        if ($path === '/web-api/link/prove') {
            waizWebJson(200, ['ok' => true, 'data' => waizWebLinkProve($session, $a['adapter'], (string) ($in['challenge'] ?? ''))]);
        }
        if ($path === '/web-api/link/widget') {
            waizWebRate('tg-widget:' . $session['principal_id'], 10);
            if (!waizWebWidgetBot($app, $a)) throw new WaizWebError('NOT_CONFIGURED', 'Telegram linking is not set up for this site yet.', 503);
            waizWebJson(200, ['ok' => true, 'data' => waizWebTelegramWidgetProve($session, $a['adapter'], is_array($in['auth'] ?? null) ? $in['auth'] : [], ($a['bot_token'])())]);
        }
        if ($path === '/web-api/link/confirm') waizWebJson(200, ['ok' => true, 'data' => waizWebLinkConfirm($session, $a['adapter'], (string) ($in['confirm'] ?? ''))]);
        if ($path === '/web-api/unlink') waizWebJson(200, ['ok' => true, 'data' => waizWebUnlink($session, $app)]);

        // /web-api/call: the app's own browser controller, as the mapped player only.
        if (!$player) throw new WaizWebError('NO_PLAYER', 'Choose "Connect existing Telegram account" or "Start in browser" first.', 409);
        $route = (string) ($in['action'] ?? '');
        unset($in['action']);
        ($a['player'])($player['player_id']);   // restricted, merged or closed players stop here
        $out = ($a['dispatch'])($player['player_id'], $route, $in);
        waizWebJson(200, ['ok' => true, 'data' => $out]);
    } catch (Throwable $e) {
        waizWebFail($e, $app, $route);
    }
}

/** The app bot for the Telegram Login Widget, when the dashboard names it and the app has its token. */
function waizWebWidgetBot(string $app, ?array $a = null): ?string
{
    $bot = waizWebSettings($app)['telegram_bot'];
    if ($bot === '') return null;
    $a ??= waizWebApp($app);
    $token = $a && isset($a['bot_token']) ? (string) ($a['bot_token'])() : '';
    return preg_match('/^\d+:[A-Za-z0-9_-]{30,100}$/D', $token) ? $bot : null;
}

/** What the page needs to open Telegram's login window: the bot's username and its public numeric id (the part of the token before ":", never the token). */
function waizWebWidgetBoot(string $app): ?array
{
    $bot = waizWebWidgetBot($app);
    if ($bot === null) return null;
    $a = waizWebApp($app);
    $id = (int) strstr((string) ($a['bot_token'])(), ':', true);
    return $id > 0 ? ['bot' => $bot, 'id' => $id] : null;
}

function waizWebFail(Throwable $e, string $app, string $route): never
{
    if ($e instanceof WaizWebError) waizWebJson((int) $e->getCode() ?: 400, ['ok' => false, 'error' => ['code' => $e->reason, 'message' => $e->getMessage()] + ($e->detail ? ['detail' => $e->detail] : [])]);
    if (class_exists('WzrError', false) && $e instanceof \WzrError && function_exists('wzrErrorPayload')) waizWebJson(409, ['ok' => false, 'error' => wzrErrorPayload($e)]);
    if (class_exists('PaldEarn\\PayoutRefusal', false) && $e instanceof \PaldEarn\PayoutRefusal) {
        waizWebJson(409, ['ok' => false, 'error' => ['code' => 'REQUEST_REJECTED', 'message' => $e->getMessage(), 'reason' => $e->reason, 'detail' => $e->detail]]);
    }
    if ($e instanceof DomainException) waizWebJson(409, ['ok' => false, 'error' => ['code' => 'REQUEST_REJECTED', 'message' => $e->getMessage()]]);
    $code = (int) $e->getCode();
    if (in_array($code, [401, 403, 429, 503], true) && !$e instanceof PDOException) waizWebJson($code, ['ok' => false, 'error' => ['code' => 'REQUEST_REJECTED', 'message' => $e->getMessage()]]);
    $id = bin2hex(random_bytes(6));
    if ($app === 'paldearn' && class_exists('PaldEarn\\ErrorLog', false)) { try { \PaldEarn\ErrorLog::record($e, 'web:' . $route, $id, null); } catch (Throwable $_) {} }
    error_log('[web-play ' . $app . ' ' . $id . '] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    waizWebJson(500, ['ok' => false, 'error' => ['code' => 'SERVER_ERROR', 'message' => 'This action could not finish. Retry safely in a moment.', 'request_id' => $id]]);
}

/**
 * The login bot's webhook (server to server: no cookie, Origin or CSRF). Telegram sends the secret chosen in setWebhook
 * in X-Telegram-Bot-Api-Secret-Token; anything else is refused. Always 200 once authenticated, so Telegram never retries
 * an update this site has already handled.
 */
function waizWebLoginBotWebhook(string $app): never
{
    $bot = waizWebLoginBot($app);
    $secret = (string) getenv('WAIZ_TG_LOGIN_SECRET_' . strtoupper($app));
    $given = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
    if (!$bot || strlen($secret) < 32 || !preg_match('/^[A-Za-z0-9_-]{32,256}$/D', $secret)) throw new WaizWebError('NOT_FOUND', 'Not found.', 404);
    if ($given === '' || !hash_equals($secret, $given)) throw new WaizWebError('FORBIDDEN', 'Forbidden.', 403);
    waizWebRate('tg-webhook:' . $app, 600);
    $raw = (string) file_get_contents('php://input', false, null, 0, 65537);
    $update = strlen($raw) <= 65536 ? json_decode($raw, true) : null;
    $send = static function (string $method, array $params) use ($bot): array {
        if (isset($GLOBALS['waiz_web_bot_transport']) && is_callable($GLOBALS['waiz_web_bot_transport'])) return ($GLOBALS['waiz_web_bot_transport'])($method, $params);
        $ch = curl_init('https://api.telegram.org/bot' . $bot['token'] . '/' . $method);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($params), CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
        $body = curl_exec($ch);
        curl_close($ch);
        return is_string($body) ? (json_decode($body, true) ?: []) : [];
    };
    $result = is_array($update) ? waizWebLoginBotUpdate($app, $update, $send) : 'ignored';
    waizWebJson(200, ['ok' => true, 'result' => $result]);
}

/** The dedicated Telegram login bot of a site (never an earning bot): WAIZ_TG_LOGIN_BOT_<APP> = "name:token". */
function waizWebLoginBot(string $app): ?array
{
    $v = (string) getenv('WAIZ_TG_LOGIN_BOT_' . strtoupper($app));
    if (!preg_match('/^([A-Za-z0-9_]{5,32}):(\d+:[A-Za-z0-9_-]{30,100})$/D', $v, $m)) return null;
    return ['name' => $m[1], 'token' => $m[2]];
}

/** Monetag hosts a signed-in page probes for the ad-blocker check: the MultiTag script and the site worker's host. */
function waizWebProbes(string $app, ?array $tag): array
{
    $urls = [];
    if ($tag) $urls[] = $tag['src'];
    $sw = dirname(__DIR__, 2) . '/subdomain/' . $app . '/sw.js';
    if (is_file($sw) && preg_match('~importScripts\(\s*[\'"](https://[a-z0-9.-]+/[A-Za-z0-9._/?=&-]{1,200})[\'"]~', (string) file_get_contents($sw, false, null, 0, 2000), $m)) $urls[] = $m[1];
    return array_values(array_unique($urls));
}

/** The /play document: the signed-in app shell, or the sign-in page for guests (no third-party script but Google's). */
function waizWebPage(string $app, ?array $session): never
{
    $nonce = waizWebB64u(random_bytes(16));
    $dir = dirname(__DIR__, 2) . '/subdomain/' . $app . '/play/';
    $v = static fn(string $p): string => is_file($p) ? (string) filemtime($p) : '0';
    $name = ['learnify' => 'Learnify', 'hearnify' => 'Hearnify', 'paldearn' => 'Pald Earn'][$app];
    $s = waizWebSettings($app);
    $assets = ['core' => '/play/core.js?v=' . $v(__DIR__ . '/client/core.js'), 'app' => '/play/play.js?v=' . $v($dir . 'play.js')];
    $tagHtml = '';
    if ($session) {
        $tag = waizWebParseMultitag($s['multitag']);
        $widget = waizWebWidgetBot($app);
        // Ads only for signed-in people. MultiTag loads further scripts, frames and images from Monetag's rotating hosts,
        // so with a tag the policy trusts what the nonce'd scripts load ('strict-dynamic') instead of a host list.
        if ($tag) {
            waizWebHeaders("default-src 'self'; script-src 'self' 'nonce-$nonce' 'strict-dynamic' https: 'unsafe-inline'; style-src 'self' 'unsafe-inline' https:; img-src 'self' data: blob: https:; media-src 'self' data: blob: https:; font-src 'self' data: https:; connect-src 'self' https: wss:; frame-src https:; worker-src 'self' blob:; manifest-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'");
            $tagHtml = '<script nonce="' . $nonce . '" src="' . htmlspecialchars($tag['src'], ENT_QUOTES) . '" data-zone="' . $tag['zone'] . '" async data-cfasync="false"></script>';
        } else {
            waizWebHeaders("default-src 'self'; script-src 'self' 'nonce-$nonce'" . ($widget ? ' https://telegram.org' : '') . "; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self' https:; frame-src https://oauth.telegram.org; frame-ancestors 'none'; base-uri 'none'; form-action 'none'; object-src 'none'");
        }
        $boot = ['app' => $app, 'name' => $name, 'csrf' => $session['csrf'], 'assets' => $assets, 'boost' => (int) $s['reward_percent'] - 100, 'reward_pct' => (int) $s['reward_percent'],
                 'guard' => ['brave' => $s['guard_brave'], 'adblock' => $s['guard_adblock'], 'probes' => waizWebProbes($app, $tag)],
                 'ads' => (bool) $tag, 'telegram_widget' => $widget ? waizWebWidgetBoot($app) : null, 'support_url' => $s['support_url']];
    } else {
        $clients = waizWebGoogleClientIds($app);
        $begin = null;
        if ($clients) {
            waizWebRate('begin:ip:' . waizWebClientIp(), 60);
            $begin = waizWebBeginGoogle($app);
            waizWebSetCookie(WAIZ_WEB_STATE_COOKIE, $begin['state'], waizWebNow() + WAIZ_WEB_NONCE_TTL);
        }
        // Google Identity Services: its script, frame and styles only on this sign-in document. No ads for guests.
        waizWebHeaders("default-src 'self'; script-src 'self' 'nonce-$nonce' https://accounts.google.com/gsi/client; style-src 'self' 'unsafe-inline' https://accounts.google.com/gsi/style; frame-src https://accounts.google.com/gsi/; connect-src 'self' https://accounts.google.com/gsi/; img-src 'self' data:; font-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'; object-src 'none'");
        $boot = ['app' => $app, 'name' => $name, 'guest' => true, 'assets' => $assets, 'preview' => $s['mode'] === 'preview', 'boost' => (int) $s['reward_percent'] - 100, 'reward_pct' => (int) $s['reward_percent'],
                 'google' => $begin ? ['client_id' => $clients[0], 'nonce' => $begin['nonce']] : null,
                 // The other door (2026-12-19): the same player in the Telegram Mini App.
                 'telegram' => WAIZ_WEB_TELEGRAM[$app] ?? ''];
    }
    header('Content-Type: text/html; charset=utf-8');
    $json = json_encode($boot, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $h = static fn(string $x): string => htmlspecialchars($x, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="en" data-app="' . $app . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
       . '<meta name="robots" content="noindex"><meta name="referrer" content="same-origin"><meta name="color-scheme" content="dark light"><title>' . $h($name) . ' — Play in your browser</title>'
       . '<link rel="icon" href="/favicon.ico"><link rel="stylesheet" href="/play/core.css?v=' . $v(__DIR__ . '/client/core.css') . '">'
       . '<link rel="stylesheet" href="/play/play.css?v=' . $v($dir . 'play.css') . '">' . $tagHtml . '</head><body>'
       . '<div id="app" aria-live="polite"><noscript>Turn on JavaScript to play in your browser.</noscript></div>'
       . '<script nonce="' . $nonce . '">window.WZ_PLAY=' . $json . ';</script>'
       . (!$session && !empty($boot['google']) ? '<script nonce="' . $nonce . '" src="https://accounts.google.com/gsi/client" async></script>' : '')
       . '<script nonce="' . $nonce . '" type="module" src="' . $h($assets['core']) . '"></script></body></html>';
    exit;
}

<?php
declare(strict_types=1);
/**
 * Browser play (Phase 2, 2026-12-16) — HTTP suite through the real subdomain server (subdomain/serve.php via
 * paldearn/public-site.php) on PHP's built-in server: routing allowlist, switched-off behaviour, cookies, Origin and
 * CSRF, Google sign-in with a synthetic key, the Pald Earn browser controller, the login bot webhook and headers.
 *
 * The built-in server gets a router that answers every request as the Pald Earn website, so the main site
 * (index.php, functions.php, getDB()) never runs. Throwaway databases; Google and Telegram are never contacted.
 *   set PE_TEST_DB_PORT=3399 & set PE_TEST_DB_USER=root & set PE_TEST_DB_PASS=…
 *   php paldearn/tests/web-play-http-test.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$env = static fn(string $k, string $d = ''): string => (string) (getenv($k) !== false ? getenv($k) : $d);
$host = $env('PE_TEST_DB_HOST', '127.0.0.1'); $port = (int) $env('PE_TEST_DB_PORT', '3399');
$user = $env('PE_TEST_DB_USER', 'root'); $pass = $env('PE_TEST_DB_PASS');
if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "Refusing a non-loopback test server.\n"); exit(2); }
if ($port === 3306 && $env('PE_TEST_DB_ALLOW_3306') !== '1') { fwrite(STDERR, "Refusing port 3306 without PE_TEST_DB_ALLOW_3306=1.\n"); exit(2); }

$appDir = dirname(__DIR__); $docroot = dirname($appDir);
$run = bin2hex(random_bytes(4));
$mainDb = 'wz_web_main_' . $run; $peDb = 'pe_web_test_' . $run;
$work = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wz_web_http_' . $run;
@mkdir($work . DIRECTORY_SEPARATOR . 'empty', 0700, true);
$root = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach ([$mainDb, $peDb] as $d) $root->exec("CREATE DATABASE `$d` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$sslCfg = array_values(array_filter([getenv('OPENSSL_CONF') ?: '', dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf'], 'is_file'))[0] ?? null;
$sslOpt = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + ($sslCfg ? ['config' => $sslCfg] : []);
$k = openssl_pkey_new($sslOpt); openssl_pkey_export($k, $pem, null, $sslOpt); $kd = openssl_pkey_get_details($k);
$b64u = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
file_put_contents("$work/jwks.json", json_encode([['kty' => 'RSA', 'kid' => 'http-k1', 'alg' => 'RS256', 'n' => $b64u($kd['rsa']['n']), 'e' => $b64u($kd['rsa']['e'])]]));
$secret = $b64u(random_bytes(32));

// The server's configuration: environment names and test files only (no secret of the real site is ever loaded).
$prepend = "$work/prepend.php";
file_put_contents($prepend, '<?php
$e = static fn(string $k): string => (string) getenv($k);
$GLOBALS["pald_config"] = ["dsn" => "mysql:host=" . $e("PE_TEST_DB_HOST") . ";port=" . $e("PE_TEST_DB_PORT") . ";dbname=" . $e("WZ_HTTP_PE_DB") . ";charset=utf8mb4",
  "user" => $e("PE_TEST_DB_USER"), "pass" => $e("PE_TEST_DB_PASS"), "auto_migrate" => false, "bot_token" => "", "bot_username" => "synthetic_test_bot",
  "postback_secret" => "", "encryption_key" => $e("WZ_HTTP_KEY"), "sdk_url" => "", "ads_enabled" => false, "zone" => "", "timezone" => "Asia/Manila", "version" => 1,
  "languages" => ["en" => "English"], "currencies" => ["USD", "PHP"], "packs" => [[100, 5000, "day"]], "games" => [], "game_rules" => require ' . var_export($appDir . '/config/games.php', true) . '];
$GLOBALS["pald_bot_transport"] = static function (string $m, array $p, string $photo = ""): array { file_put_contents(' . var_export("$work/bot.log", true) . ', "pald:" . $m . PHP_EOL, FILE_APPEND); return ["ok" => false, "permanent" => true]; };
$GLOBALS["waiz_web_bot_transport"] = static function (string $m, array $p): array { file_put_contents(' . var_export("$work/bot.log", true) . ', "login:" . $m . " " . json_encode($p) . PHP_EOL, FILE_APPEND); return ["ok" => true]; };
$GLOBALS["waiz_web_jwks"] = json_decode((string) file_get_contents(' . var_export("$work/jwks.json", true) . '), true);
if (!defined("WAIZ_TELEGRAM_API_BASE")) define("WAIZ_TELEGRAM_API_BASE", "http://127.0.0.1:9");
function waizMainPdo(): ?PDO { static $p = null; $e = static fn(string $k): string => (string) getenv($k);
  return $p ??= new PDO("mysql:host=" . $e("PE_TEST_DB_HOST") . ";port=" . $e("PE_TEST_DB_PORT") . ";dbname=" . $e("WZ_HTTP_MAIN_DB") . ";charset=utf8mb4", $e("PE_TEST_DB_USER"), $e("PE_TEST_DB_PASS"), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
if (!function_exists("getDB")) { function getDB(): PDO { return waizMainPdo(); } }
');
// Every request is the Pald Earn website, exactly as on its subdomain: never the main site. PHP's built-in server
// does not run auto_prepend_file before a router script, so the router loads the test configuration itself, first.
// The site comes from the Host header's first label, as on the real subdomains (learnify., hearnify., paldearn.); the
// three public-site.php files only load subdomain/serve.php.
file_put_contents("$work/router.php", '<?php require ' . var_export($prepend, true) . '; $_SERVER["SCRIPT_NAME"] = "/public-site.php";
$site = explode(".", strtolower((string) ($_SERVER["HTTP_HOST"] ?? "")))[0];
require ' . var_export($docroot, true) . ' . "/" . (in_array($site, ["learnify", "hearnify"], true) ? $site : "paldearn") . "/public-site.php";');

putenv("WZ_HTTP_PE_DB=$peDb"); putenv("WZ_HTTP_MAIN_DB=$mainDb"); putenv('WZ_HTTP_KEY=' . base64_encode(random_bytes(32)));
putenv("PE_TEST_DB_HOST=$host"); putenv("PE_TEST_DB_PORT=$port"); putenv("PE_TEST_DB_USER=$user");
require $prepend;
$GLOBALS['pald_config']['auto_migrate'] = true;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'localhost';
require $appDir . '/bootstrap.php';
require_once $docroot . '/shared/web-play/identity.php';
require_once $docroot . '/shared/web-play/earn.php';   // waizWebIsSentinel(): browser-only players' reserved Telegram ID
use PaldEarn\{DB, LedgerService as L};

$passN = 0; $failN = 0; $server = null; $web = 0;
function ok(bool $c, string $what): void { global $passN, $failN; if ($c) { $passN++; echo "  ok   $what\n"; } else { $failN++; echo "  FAIL $what\n"; } }
/** One request: [status, headers (lower-case name => [values]), body, json]. */
function req(string $method, string $path, array $o = []): array
{
    global $web;
    $h = ['Host: localhost:' . $web];
    if (isset($o['origin'])) $h[] = 'Origin: ' . $o['origin'];
    if (isset($o['csrf'])) $h[] = 'X-CSRF-Token: ' . $o['csrf'];
    if (isset($o['cookies'])) $h[] = 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($o['cookies']), $o['cookies']));
    foreach ($o['headers'] ?? [] as $x) $h[] = $x;
    $body = $o['raw'] ?? (isset($o['json']) ? json_encode($o['json']) : null);
    if ($body !== null && !isset($o['raw'])) $h[] = 'Content-Type: application/json';
    $ch = curl_init("http://127.0.0.1:$web$path");
    $hdrs = [];
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $h, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$hdrs) { if (str_contains($line, ':')) { [$n, $v] = explode(':', $line, 2); $hdrs[strtolower(trim($n))][] = trim($v); } return strlen($line); }]
        + ($body !== null ? [CURLOPT_POSTFIELDS => $body] : []) + ($method === 'HEAD' ? [CURLOPT_NOBODY => true] : []));
    $b = (string) curl_exec($ch);
    $s = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$s, $hdrs, $b, json_decode($b, true)];
}
function cookie(array $hdrs, string $name): ?array
{
    foreach ($hdrs['set-cookie'] ?? [] as $c) if (str_starts_with($c, $name . '=')) { $parts = array_map('trim', explode(';', $c)); return ['value' => substr($parts[0], strlen($name) + 1), 'attrs' => strtolower(implode(';', array_slice($parts, 1)))]; }
    return null;
}
function startServer(array $extraEnv): void
{
    global $server, $web, $work, $prepend;
    if ($server) { proc_terminate($server); proc_close($server); $server = null; usleep(200000); }
    for ($try = 0; $try < 20; $try++) { $p = random_int(18100, 18999); $s = @fsockopen('127.0.0.1', $p, $en, $es, 0.2); if (!$s) { $web = $p; break; } fclose($s); }
    $cmd = [PHP_BINARY];
    if (php_ini_loaded_file() === false) { array_push($cmd, '-n', '-d', 'extension_dir=' . ini_get('extension_dir')); foreach (['pdo_mysql', 'mbstring', 'openssl', 'curl'] as $x) if (extension_loaded($x)) array_push($cmd, '-d', 'extension=' . $x); }
    array_push($cmd, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . "$work/server-errors.log", '-S', "127.0.0.1:$web", '-t', "$work/empty", "$work/router.php");
    $envAll = getenv(); foreach (['WAIZ_WEB_PLAY', 'WAIZ_GOOGLE_CLIENT_IDS', 'WAIZ_TG_LOGIN_BOT_PALDEARN', 'WAIZ_TG_LOGIN_SECRET_PALDEARN'] as $x) unset($envAll[$x]);
    $server = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', "$work/server.log", 'a'], 2 => ['file', "$work/server.log", 'a']], $pipes, null, $extraEnv + $envAll);
    for ($i = 0; $i < 50; $i++) { $s = @fsockopen('127.0.0.1', $web, $en, $es, 0.2); if ($s) { fclose($s); break; } usleep(100000); }
}

try {
    \PaldEarn\Schema::ensure();   // Pald Earn's own schema only: browser players need no extra migration (reserved Telegram IDs)
    DB::run("INSERT INTO pe_settings(k,v) VALUES('maintenance_tick',?) ON DUPLICATE KEY UPDATE v=VALUES(v)", [(string) (time() + 10 * 365 * 86400)]);

    echo "\nSwitched off (WAIZ_WEB_PLAY unset): the website is unchanged\n";
    startServer([]);
    [$s, $h, $b] = req('GET', '/');
    ok($s === 200 && str_contains($b, '<html') && !isset($h['set-cookie']), 'the home page is the static website, no cookie');
    ok(req('GET', '/play')[0] === 404 && req('POST', '/web-api/call', ['json' => []])[0] === 405 && req('POST', '/auth/google', ['json' => []])[0] === 405,
       'the browser-play paths behave like any missing static path (404 / 405)');

    $client = 'synthetic-http.apps.googleusercontent.com';
    startServer(['WAIZ_WEB_PLAY' => 'learnify,hearnify', 'WAIZ_GOOGLE_CLIENT_IDS' => 'synthetic-http.apps.googleusercontent.com']);
    $ok = true;
    foreach (['learnify', 'hearnify'] as $other) {
        // Both now have a browser version (shared/web-play/apps/*.php): listed, they serve their own sign-in page.
        $ch = curl_init("http://127.0.0.1:$web/play"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: ' . $other . '.waizearn.com']]);
        $body = (string) curl_exec($ch); $ok = $ok && (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE) === 200 && str_contains($body, 'WZ_PLAY') && str_contains($body, 'data-app="' . $other . '"'); curl_close($ch);
    }
    ok($ok, 'Learnify and Hearnify, listed in WAIZ_WEB_PLAY, serve their own browser sign-in page');
    [$s404, , $b404] = req('GET', '/play');
    ok($s404 === 404 && !str_contains($b404, 'WZ_PLAY') && !str_starts_with(ltrim($b404), '{'), 'a site not listed (Pald Earn here) keeps its static 404 page');
    $client = 'synthetic-http.apps.googleusercontent.com';
    startServer(['WAIZ_WEB_PLAY' => 'paldearn', 'WAIZ_GOOGLE_CLIENT_IDS' => $client, 'WAIZ_TG_LOGIN_BOT_PALDEARN' => 'synthetic_login_bot:123456:' . str_repeat('A', 35),
                 'WAIZ_TG_LOGIN_SECRET_PALDEARN' => $secret]);
    $origin = 'http://localhost:' . $web;
    echo "\nSwitched on: routing, headers and the sign-in page\n";
    [$s, $h, $b] = req('GET', '/');
    ok($s === 200 && str_contains($b, '<html'), 'the website itself still answers as before');
    ok(req('GET', '/web-api/other')[0] === 404 && req('GET', '/play/../paldearn/config/app.php')[0] === 404 && req('GET', '/auth/google')[0] === 405, 'unknown paths, path tricks and wrong methods are refused');
    [$s, $h, $b] = req('GET', '/play');
    $csp = $h['content-security-policy'][0] ?? '';
    $st = cookie($h, '__Host-wz_state');
    preg_match('/window\.WZ_PLAY=(\{.*?\});<\/script>/', $b, $m);
    $boot = json_decode($m[1] ?? '{}', true);
    ok($s === 200 && ($boot['guest'] ?? false) && ($boot['google']['client_id'] ?? '') === $client && strlen($boot['google']['nonce'] ?? '') === 43, 'a guest gets the sign-in page with a one-time nonce');
    ok($st && str_contains($st['attrs'], 'httponly') && str_contains($st['attrs'], 'secure') && str_contains($st['attrs'], 'samesite=lax') && str_contains($st['attrs'], 'path=/') && !str_contains($st['attrs'], 'domain='),
       'the sign-in state cookie is __Host- (Secure, HttpOnly, SameSite=Lax, host-only)');
    ok(str_contains($csp, "frame-ancestors 'none'") && str_contains($csp, 'https://accounts.google.com/gsi/client') && !str_contains($csp, 'unsafe-eval') && ($h['x-frame-options'][0] ?? '') === 'DENY'
       && str_contains($h['cache-control'][0] ?? '', 'no-store') && str_contains($h['x-robots-tag'][0] ?? '', 'noindex'), 'the sign-in page allows only Google\'s sign-in script; it cannot be framed, cached or indexed');
    ok(!preg_match('/telegram-web-app|richads|adsgram|monetag|sw\.js|onclicka|libtl/i', $b), 'no Telegram Mini App SDK, ad script or service worker on the page');

    echo "\nGoogle sign-in over HTTP\n";
    $nonce = $boot['google']['nonce'];
    $mk = static function (array $c) use ($pem, $b64u): string { $hh = $b64u(json_encode(['alg' => 'RS256', 'kid' => 'http-k1'])); $pp = $b64u(json_encode($c)); openssl_sign("$hh.$pp", $sig, $pem, OPENSSL_ALGO_SHA256); return "$hh.$pp." . $b64u($sig); };
    $claims = ['iss' => 'https://accounts.google.com', 'aud' => $client, 'azp' => $client, 'sub' => 'http-9001', 'email' => 'http9001@example.test', 'email_verified' => true,
               'name' => 'Http Player', 'iat' => time(), 'exp' => time() + 3600, 'nonce' => $nonce];
    $jwt = $mk($claims);
    ok(req('POST', '/auth/google', ['json' => ['credential' => $jwt, 'nonce' => $nonce], 'cookies' => ['__Host-wz_state' => $st['value']]])[0] === 403, 'a sign-in POST without this site\'s Origin is refused');
    ok(req('POST', '/auth/google', ['json' => ['credential' => $jwt, 'nonce' => $nonce], 'origin' => 'https://evil.example', 'cookies' => ['__Host-wz_state' => $st['value']]])[0] === 403, 'a sign-in POST from another site is refused');
    $r = req('POST', '/auth/google', ['json' => ['credential' => $jwt, 'nonce' => $nonce], 'origin' => $origin]);
    ok($r[0] === 400 && ($r[3]['error']['code'] ?? '') === 'NONCE_INVALID', 'without the browser\'s state cookie the sign-in is refused');
    [$s0, $h0, $b0] = req('GET', '/play'); preg_match('/window\.WZ_PLAY=(\{.*?\});<\/script>/', $b0, $m0); $boot0 = json_decode($m0[1], true); $st0 = cookie($h0, '__Host-wz_state');
    $claims['nonce'] = $boot0['google']['nonce'];
    $r = req('POST', '/auth/google', ['json' => ['credential' => $mk($claims), 'nonce' => $boot0['google']['nonce']], 'origin' => $origin, 'cookies' => ['__Host-wz_state' => $st0['value']]]);
    $sc = cookie($r[1], '__Host-wz_play');
    ok($r[0] === 200 && ($r[3]['data']['next'] ?? '') === '/play' && empty($r[1]['location']), 'a valid sign-in answers JSON (no redirect to an HTML page)');
    ok($sc && strlen($sc['value']) === 43 && str_contains($sc['attrs'], 'httponly') && str_contains($sc['attrs'], 'secure') && str_contains($sc['attrs'], 'samesite=lax') && !str_contains($sc['attrs'], 'domain='),
       'the session cookie is __Host-, Secure, HttpOnly, SameSite=Lax and host-only');
    ok(req('POST', '/auth/google', ['json' => ['credential' => $mk($claims), 'nonce' => $boot0['google']['nonce']], 'origin' => $origin, 'cookies' => ['__Host-wz_state' => $st0['value']]])[0] === 400, 'the same sign-in cannot be replayed');
    $ck = ['__Host-wz_play' => $sc['value']];
    [$s, $h, $b, $j] = req('GET', '/web-api/session', ['cookies' => $ck]);
    $csrf = $j['data']['csrf'] ?? '';
    ok($s === 200 && $j['data']['player'] === null && $j['data']['start_available'] === true && $j['data']['link']['bot'] === 'synthetic_login_bot' && strlen($csrf) === 43, 'the session shows the first choice (no player yet)');
    ok(($j['data']['google'] ?? '') === 'h•••@example.test' && !str_contains($b, 'http9001') && !str_contains($b, 'http-9001'), 'the session shows the Google address masked; never the full address or Google ID');
    [$s, $h, $b] = req('GET', '/play', ['cookies' => $ck]);
    $csp = $h['content-security-policy'][0] ?? '';
    ok($s === 200 && !str_contains($b, 'accounts.google.com/gsi/client') && !str_contains($csp, 'accounts.google.com') && str_contains($csp, "connect-src 'self'"), 'signed in, the page loads no third-party script at all');

    echo "\nCSRF, the first choice and the browser controller\n";
    ok(req('POST', '/web-api/start', ['json' => [], 'origin' => $origin, 'cookies' => $ck])[0] === 403, '"Start in browser" without the CSRF header is refused');
    ok(req('POST', '/web-api/start', ['json' => [], 'origin' => $origin, 'cookies' => $ck, 'csrf' => 'forged'])[0] === 403, 'a forged CSRF header is refused');
    ok(req('POST', '/web-api/call', ['json' => ['action' => 'home'], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf])[3]['error']['code'] === 'NO_PLAYER', 'nothing to act on until a choice is made');
    $r = req('POST', '/web-api/start', ['json' => [], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf]);
    $pid = (int) ($r[3]['data']['player_id'] ?? 0);
    ok($r[0] === 200 && $pid > 0 && waizWebIsSentinel((int) DB::one('SELECT tg_id FROM pe_users WHERE id=?', [$pid])['tg_id']), '"Start in browser" creates the player (a reserved Telegram ID, never a real one)');
    $r = req('POST', '/web-api/call', ['json' => ['action' => 'home'], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf]);
    ok($r[0] === 200 && ($r[3]['data']['name'] ?? '') === 'Http', 'the browser controller answers as that player (first name only)');
    $r = req('POST', '/web-api/call', ['json' => ['action' => 'ad.attempt'], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf]);
    ok($r[0] === 404 && ($r[3]['error']['code'] ?? '') === 'NOT_FOUND', 'ad routes do not exist on the web');
    ok(req('POST', '/web-api/call', ['raw' => 'action=home', 'headers' => ['Content-Type: application/x-www-form-urlencoded'], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf])[0] === 415, 'only JSON bodies are accepted');
    ok(req('POST', '/web-api/start', ['raw' => str_repeat('x', 20000), 'headers' => ['Content-Type: application/json'], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf])[0] === 413, 'oversized bodies are refused');
    DB::tx(fn() => L::post('test-credit:' . $pid, $pid, 'test_credit', [['system:issuance', 'blue', -100000000], ['user:' . $pid, 'blue', 100000000]]));
    $w = req('POST', '/web-api/call', ['json' => ['action' => 'wallet.save', 'method' => 'GCash', 'account' => '09179876543', 'name' => 'Http Player'], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf])[3]['data'] ?? [];
    $q = req('POST', '/web-api/call', ['json' => ['action' => 'quote', 'kind' => 'withdraw', 'amount' => '100000000', 'wallet_id' => $w['id'] ?? '', 'receipt_email' => 'http.synthetic@gmial.com', 'receipt_email_ok' => true], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf]);
    $c = req('POST', '/web-api/call', ['json' => ['action' => 'quote.confirm', 'id' => $q[3]['data']['id'] ?? ''], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf]);
    $c2 = req('POST', '/web-api/call', ['json' => ['action' => 'quote.confirm', 'id' => $q[3]['data']['id'] ?? ''], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf]);
    ok($q[0] === 200 && $c[0] === 200 && $c2[3] == $c[3] && (int) DB::one('SELECT COUNT(*) n FROM pe_withdrawals_v2 WHERE user_id=?', [$pid])['n'] === 1, 'a $1 cash-out over HTTP: one request; repeating the confirmation returns the same answer');
    $r = req('POST', '/web-api/call', ['json' => ['action' => 'quote', 'kind' => 'withdraw', 'amount' => '200000000', 'wallet_id' => $w['id'] ?? ''], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf]);
    ok($r[0] === 409 && in_array($r[3]['error']['reason'] ?? '', ['INSUFFICIENT_BALANCE', 'WEEKLY_LIMIT'], true), 'a refusal keeps its reason code over HTTP');

    echo "\nThe login bot webhook\n";
    $upd = ['update_id' => 1, 'message' => ['message_id' => 1, 'text' => '/start L' . str_repeat('B', 43), 'from' => ['id' => 424242, 'is_bot' => false], 'chat' => ['id' => 424242, 'type' => 'private']]];
    ok(req('POST', '/auth/telegram/webhook', ['json' => $upd])[0] === 403 && req('POST', '/auth/telegram/webhook', ['json' => $upd, 'headers' => ['X-Telegram-Bot-Api-Secret-Token: wrong-' . $secret]])[0] === 403, 'updates without the webhook secret are refused');
    $r = req('POST', '/auth/telegram/webhook', ['json' => $upd, 'headers' => ['X-Telegram-Bot-Api-Secret-Token: ' . $secret]]);
    ok($r[0] === 200 && ($r[3]['result'] ?? '') === 'expired' && str_contains((string) @file_get_contents("$work/bot.log"), 'login:sendMessage'), 'an authenticated update is answered through the (recorded) bot transport');

    echo "\nLogout\n";
    [$s, $h, $b, $j] = req('POST', '/auth/logout', ['json' => [], 'origin' => $origin, 'cookies' => $ck, 'csrf' => $csrf]);
    $gone = cookie($h, '__Host-wz_play');
    ok($s === 200 && $gone !== null && in_array($gone['value'], ['', 'deleted'], true) && (str_contains($gone['attrs'], '1970') || str_contains($gone['attrs'], 'max-age=0'))
       && str_contains($h['clear-site-data'][0] ?? '', 'storage'), 'logout expires the cookie and clears the site\'s storage');
    $r = req('GET', '/web-api/session', ['cookies' => $ck]);
    ok($r[0] === 401 && ($r[3]['error']['code'] ?? '') === 'SIGNED_OUT', 'the old cookie no longer works');
    $log = (string) @file_get_contents("$work/server-errors.log");
    ok(!preg_match('/PHP (Warning|Notice|Deprecated|Fatal)/', $log) && !preg_match('/waizMainPdo|waizSiteDbPdo|getDB|hstgr/i', $log . (string) @file_get_contents("$work/server.log")),
       'no PHP warnings, and the real database helpers (with their production fallback) never ran');
} catch (Throwable $e) {
    ok(false, 'unexpected ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if ($server) { proc_terminate($server); proc_close($server); }
    foreach ([$mainDb, $peDb] as $d) $root->exec("DROP DATABASE IF EXISTS `$d`");
    foreach (glob("$work/*") ?: [] as $f) if (is_file($f)) @unlink($f);
    @rmdir("$work/empty"); @rmdir($work);
}
echo "\n" . ($failN === 0 ? 'PASS' : 'FAIL') . " · $passN passed · $failN failed\n";
exit($failN === 0 ? 0 : 1);

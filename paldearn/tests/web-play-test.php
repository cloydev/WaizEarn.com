<?php
declare(strict_types=1);
/**
 * Browser play (Phase 2, 2026-12-16) — integration suite for shared/web-play/identity.php with Pald Earn's adapter and
 * browser controller, on a real MariaDB / MySQL server.
 *
 * Two throwaway databases (the shared identity store and Pald Earn), synthetic Google keys generated for this run
 * (Google is never contacted), a recorded Telegram login bot (Telegram is never contacted), synthetic players only.
 * Both databases are dropped at the end (--keep keeps them). CLI only; tests/ is denied over HTTP.
 *
 *   set PE_TEST_DB_PORT=3399 & set PE_TEST_DB_USER=root & set PE_TEST_DB_PASS=…
 *   php paldearn/tests/web-play-test.php [--keep]
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$env = static fn(string $k, string $d = ''): string => (string) (getenv($k) !== false ? getenv($k) : $d);
$host = $env('PE_TEST_DB_HOST', '127.0.0.1'); $port = (int) $env('PE_TEST_DB_PORT', '3399');
$user = $env('PE_TEST_DB_USER', 'root'); $pass = $env('PE_TEST_DB_PASS');
if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "Refusing a non-loopback test server.\n"); exit(2); }
if ($port === 3306 && $env('PE_TEST_DB_ALLOW_3306') !== '1') { fwrite(STDERR, "Refusing port 3306 without PE_TEST_DB_ALLOW_3306=1.\n"); exit(2); }

$child = ($argv[1] ?? '') === '--child';
$run = $child ? (string) $argv[2] : bin2hex(random_bytes(4));
if (!preg_match('/^[a-f0-9]{8}$/D', $run)) { fwrite(STDERR, "Unexpected run id.\n"); exit(2); }
$mainDb = 'wz_web_main_' . $run; $peDb = 'pe_web_test_' . $run;
$keyFile = sys_get_temp_dir() . '/pe_web_test_' . $run . '.key';
// Windows PHP builds need OpenSSL's configuration file to generate keys (only the synthetic test key).
$sslCfg = array_values(array_filter([getenv('OPENSSL_CONF') ?: '', dirname(PHP_BINARY) . '/extras/openssl/openssl.cnf'], 'is_file'))[0] ?? null;
$sslOpt = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + ($sslCfg ? ['config' => $sslCfg] : []);
$jwkFile = sys_get_temp_dir() . '/pe_web_test_' . $run . '.jwk';
if (!$child) {
    $root = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach ([$mainDb, $peDb] as $d) $root->exec("CREATE DATABASE `$d` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    file_put_contents($keyFile, base64_encode(random_bytes(32)));
    // A synthetic "Google" signing key for this run only.
    $k = openssl_pkey_new($sslOpt);
    if ($k === false || !openssl_pkey_export($k, $pem, null, $sslOpt)) { fwrite(STDERR, "Could not create the synthetic signing key.\n"); foreach ([$mainDb, $peDb] as $d) $root->exec("DROP DATABASE `$d`"); exit(2); }
    $d = openssl_pkey_get_details($k);
    file_put_contents($jwkFile, json_encode(['pem' => $pem, 'jwk' => ['kty' => 'RSA', 'kid' => 'test-k1', 'alg' => 'RS256', 'use' => 'sig',
        'n' => rtrim(strtr(base64_encode($d['rsa']['n']), '+/', '-_'), '='), 'e' => rtrim(strtr(base64_encode($d['rsa']['e']), '+/', '-_'), '=')]]));
}
$K = json_decode((string) file_get_contents($jwkFile), true);

$GLOBALS['pald_config'] = [
    'dsn' => "mysql:host=$host;port=$port;dbname=$peDb;charset=utf8mb4", 'user' => $user, 'pass' => $pass,
    'auto_migrate' => !$child, 'bot_token' => '', 'bot_username' => 'synthetic_test_bot', 'postback_secret' => '',
    'encryption_key' => (string) file_get_contents($keyFile), 'sdk_url' => '', 'ads_enabled' => false, 'zone' => '', 'timezone' => 'Asia/Manila', 'version' => 1,
    'languages' => ['en' => 'English', 'fil' => 'Filipino', 'id' => 'Bahasa Indonesia', 'th' => 'ไทย', 'ms' => 'Bahasa Melayu'],
    'currencies' => ['USD', 'PHP'], 'packs' => [[100, 5000, 'day']], 'games' => [],
    'game_rules' => require dirname(__DIR__) . '/config/games.php',
];
/** The shared identity store (and the receipt-email tables): the throwaway "main" database. */
function waizMainPdo(): ?PDO
{
    static $p = null;
    global $host, $port, $user, $pass, $mainDb;
    return $p ??= new PDO("mysql:host=$host;port=$port;dbname=$mainDb;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'localhost';
$GLOBALS['pald_bot_transport'] = static fn(string $m, array $p, string $photo = ''): array => ['ok' => false, 'error' => 'test transport: nothing sent', 'permanent' => true];
$GLOBALS['waiz_web_jwks'] = [$K['jwk']];
const CLIENT = '1234567890-synthetic.apps.googleusercontent.com';
$GLOBALS['waiz_web_google_client_ids'] = [CLIENT];
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/shared/web-play/identity.php';
require_once dirname(__DIR__, 2) . '/shared/web-play/earn.php';   // waizWebSentinel(): browser-only players' reserved Telegram ID
use PaldEarn\{DB, WalletService as W, LedgerService as L, WebPlayer, WebController};

function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function jwt(array $claims, array $hdr = [], ?string $pem = null): string
{
    global $K;
    $h = b64u(json_encode($hdr + ['alg' => 'RS256', 'kid' => 'test-k1', 'typ' => 'JWT'])); $p = b64u(json_encode($claims));
    openssl_sign("$h.$p", $sig, $pem ?? $K['pem'], OPENSSL_ALGO_SHA256);
    return "$h.$p." . b64u($sig);
}
function claims(string $sub, string $nonce, array $over = []): array
{
    $now = waizWebNow();
    return $over + ['iss' => 'https://accounts.google.com', 'aud' => CLIENT, 'azp' => CLIENT, 'sub' => $sub, 'email' => "user$sub@example.test",
                    'email_verified' => true, 'name' => "Synthetic $sub", 'iat' => $now, 'exp' => $now + 3600, 'nonce' => $nonce];
}
/** A complete Google sign-in: [result, state]. */
function signIn(string $sub, array $over = []): array
{
    $state = waizWebRandom();
    $n = waizWebBeginGoogle('paldearn', $state)['nonce'];
    return [waizWebSignInGoogle('paldearn', jwt(claims($sub, $n, $over)), $n, $state), $state];
}
function sess(array $r): array { return waizWebSession('paldearn', $r['session']['token']); }
function code(callable $f): string { try { $f(); return ''; } catch (WaizWebError $e) { return $e->reason; } catch (Throwable $e) { return get_class($e) . ': ' . $e->getMessage(); } }
/** A Telegram player as the Mini App creates it, optionally with Blue. */
function tgPlayer(int $tg, int $blue = 0): int
{
    DB::run('INSERT INTO pe_users(tg_id,username) VALUES(?,?)', [$tg, 'tg-' . $tg]);
    $uid = (int) DB::get()->lastInsertId();
    DB::run("INSERT INTO pe_profiles(user_id,ref_code,currency,country,created_at) VALUES(?,?,'PHP','PH',UTC_TIMESTAMP())", [$uid, bin2hex(random_bytes(16))]);
    if ($blue > 0) DB::tx(fn() => L::post('test-credit:' . $uid, $uid, 'test_credit', [['system:issuance', 'blue', -$blue], ['user:' . $uid, 'blue', $blue]]));
    return $uid;
}
/** The login bot: records what it would send to Telegram. */
$GLOBALS['sent'] = [];
function bot(): callable { return static function (string $m, array $p): array { $GLOBALS['sent'][] = [$m, $p]; return ['ok' => true]; }; }
function tgStart(string $challenge, int $tg, string $username = 'synthuser'): string
{
    return waizWebLoginBotUpdate('paldearn', ['update_id' => random_int(1, 1 << 30), 'message' => ['message_id' => 5, 'text' => '/start L' . $challenge,
        'from' => ['id' => $tg, 'is_bot' => false, 'first_name' => 'Syn', 'username' => $username], 'chat' => ['id' => $tg, 'type' => 'private']]], bot());
}
function tgPress(string $answer, int $tg): string
{
    $last = null;
    foreach (array_reverse($GLOBALS['sent']) as [$m, $p]) if ($m === 'sendMessage' && isset($p['reply_markup'])) { $last = $p; break; }
    $data = $last['reply_markup']['inline_keyboard'][0][$answer === 'y' ? 0 : 1]['callback_data'];
    return waizWebLoginBotUpdate('paldearn', ['update_id' => random_int(1, 1 << 30), 'callback_query' => ['id' => 'cb' . random_int(1, 999999), 'data' => $data,
        'from' => ['id' => $tg, 'is_bot' => false], 'message' => ['message_id' => 6, 'chat' => ['id' => $tg]]]], bot());
}
/** Runs the whole two-step link for $s with Telegram account $tg: the final confirmation's result (or error code). */
function doLink(array $s, int $tg): array|string
{
    $c = waizWebLinkStart($s, 'paldearn', 'synthetic_login_bot')['challenge'];
    tgStart($c, $tg);
    tgPress('y', $tg);
    $p = waizWebLinkProve($s, new WebPlayer(), $c);
    try { return waizWebLinkConfirm($s, new WebPlayer(), $p['confirm']); } catch (WaizWebError $e) { return $e->reason; }
}

// ---------------------------------------------------------------------------------------------- concurrency child
if ($child) {
    [, , , $mode, $arg, $startAt, $out] = $argv;
    while (microtime(true) < (float) $startAt) usleep(200);
    try {
        $r = match ($mode) {
            'signin' => (function () use ($arg) { [, $state, $nonce, $jwt] = explode('|', $arg); return waizWebSignInGoogle('paldearn', $jwt, $nonce, $state)['principal_id']; })(),
            'start' => waizWebStartInBrowser(waizWebSession('paldearn', $arg), new WebPlayer())['player_id'],
            'confirm' => (function () use ($arg) { [$token, $confirm] = explode('|', $arg); return waizWebLinkConfirm(waizWebSession('paldearn', $token), new WebPlayer(), $confirm)['state']; })(),
        };
        $res = ['ok' => true, 'result' => $r];
    } catch (Throwable $e) { $res = ['ok' => false, 'reason' => $e instanceof WaizWebError ? $e->reason : get_class($e) . ': ' . $e->getMessage()]; }
    file_put_contents($out, json_encode($res));
    exit(0);
}
function race(array $jobs): array
{
    global $run;
    $start = microtime(true) + 1.5; $procs = []; $files = []; $pipes = [];
    foreach ($jobs as $i => [$mode, $arg]) {
        $files[$i] = tempnam(sys_get_temp_dir(), 'wz-race');
        $cmd = [PHP_BINARY];
        if (php_ini_loaded_file() === false) {
            array_push($cmd, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'));
            foreach (['pdo_mysql', 'mbstring', 'openssl'] as $ext) if (extension_loaded($ext)) array_push($cmd, '-d', 'extension=' . $ext);
        }
        array_push($cmd, __FILE__, '--child', $run, $mode, $arg, sprintf('%.6F', $start), $files[$i]);
        $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
    }
    $out = [];
    foreach ($procs as $i => $p) { $err = stream_get_contents($pipes[$i][2]); stream_get_contents($pipes[$i][1]); proc_close($p);
        $out[$i] = json_decode((string) file_get_contents($files[$i]), true) ?: ['ok' => false, 'reason' => 'child failed: ' . trim($err)]; @unlink($files[$i]); }
    return $out;
}

$passN = 0; $failN = 0;
function ok(bool $c, string $what): void { global $passN, $failN; if ($c) { $passN++; echo "  ok   $what\n"; } else { $failN++; echo "  FAIL $what\n"; } }
function head(string $s): void { echo "\n$s\n"; }
$main = waizMainPdo();
$one = static function (string $sql, array $a = []) use ($main) { $q = $main->prepare($sql); $q->execute($a); return $q->fetchColumn(); };

try {
    head('Google ID tokens (signature, issuer, audience, expiry, nonce)');
    [$r1] = signIn('1001');
    $s1 = sess($r1);
    ok($r1['principal_id'] > 0 && $one('SELECT issuer FROM waiz_web_principals WHERE id=?', [$r1['principal_id']]) === 'https://accounts.google.com', 'a valid token signs in; the identity is the canonical issuer + subject');
    $state = waizWebRandom(); $n = waizWebBeginGoogle('paldearn', $state)['nonce']; $tok = jwt(claims('1002', $n));
    waizWebSignInGoogle('paldearn', $tok, $n, $state);
    ok(code(fn() => waizWebSignInGoogle('paldearn', $tok, $n, $state)) === 'NONCE_INVALID', 'replaying the same credential and nonce is refused');
    $state = waizWebRandom(); $n = waizWebBeginGoogle('paldearn', $state)['nonce'];
    ok(code(fn() => waizWebSignInGoogle('paldearn', jwt(claims('1003', $n)), $n, waizWebRandom())) === 'NONCE_INVALID', 'a nonce issued to another browser (state cookie) is refused');
    $state = waizWebRandom(); $n = waizWebBeginGoogle('paldearn', $state)['nonce'];
    ok(code(fn() => waizWebSignInGoogle('paldearn', jwt(claims('1003', 'someone-elses-nonce')), $n, $state)) === 'NONCE_INVALID', 'a token minted for a different nonce is refused');
    $cases = [
        'AUDIENCE' => ['a token for another site (audience) is refused', ['aud' => 'other.apps.googleusercontent.com', 'azp' => 'other.apps.googleusercontent.com'], []],
        'AUDIENCE ' => ['several audiences with a foreign authorized party are refused', ['aud' => [CLIENT, 'x.apps.googleusercontent.com'], 'azp' => 'x.apps.googleusercontent.com'], []],
        'TOKEN_INVALID' => ['a token from another issuer is refused', ['iss' => 'https://evil.example'], []],
        'TOKEN_EXPIRED' => ['an expired token is refused', ['exp' => time() - 3600, 'iat' => time() - 7200], []],
        'TOKEN_INVALID ' => ['a token issued in the future is refused', ['iat' => time() + 3600, 'exp' => time() + 7200], []],
        'TOKEN_INVALID  ' => ['an unknown signing key id is refused', [], ['kid' => 'nope']],
        'TOKEN_INVALID   ' => ['"alg: none" / HS256 tokens are refused', [], ['alg' => 'HS256']],
    ];
    foreach ($cases as $want => [$what, $over, $hdr]) {
        $state = waizWebRandom(); $n = waizWebBeginGoogle('paldearn', $state)['nonce'];
        ok(code(fn() => waizWebSignInGoogle('paldearn', jwt(claims('1004', $n, $over), $hdr), $n, $state)) === trim($want), $what);
    }
    $other = openssl_pkey_new($sslOpt); openssl_pkey_export($other, $otherPem, null, $sslOpt);
    $state = waizWebRandom(); $n = waizWebBeginGoogle('paldearn', $state)['nonce'];
    ok(code(fn() => waizWebSignInGoogle('paldearn', jwt(claims('1004', $n), [], $otherPem), $n, $state)) === 'TOKEN_INVALID', 'a token signed by another key under the right key id is refused');
    $state = waizWebRandom(); $n = waizWebBeginGoogle('paldearn', $state)['nonce'];
    ok(code(fn() => waizWebSignInGoogle('paldearn', 'not.a.jwt', $n, $state)) === 'MALFORMED', 'a malformed credential is refused');
    $state = waizWebRandom(); $n = waizWebBeginGoogle('paldearn', $state)['nonce'];
    $GLOBALS['waiz_web_now'] = time() + WAIZ_WEB_NONCE_TTL + 5;
    ok(code(fn() => waizWebSignInGoogle('paldearn', jwt(claims('1004', $n)), $n, $state)) === 'NONCE_INVALID', 'an expired sign-in nonce is refused');
    unset($GLOBALS['waiz_web_now']);
    $saved = $GLOBALS['waiz_web_google_client_ids']; $GLOBALS['waiz_web_google_client_ids'] = [];
    ok(code(fn() => waizWebVerifyGoogleIdToken('x.y.z', 'n')) === 'NOT_CONFIGURED', 'with no client ID configured, sign-in says it is not set up (no default ID)');
    $GLOBALS['waiz_web_google_client_ids'] = $saved;

    head('Identity is issuer + subject, never email');
    [$again] = signIn('1001');
    ok($again['principal_id'] === $r1['principal_id'], 'the same Google subject returns to the same person');
    [$twin] = signIn('1005', ['email' => 'user1001@example.test']);
    ok($twin['principal_id'] !== $r1['principal_id'], 'another subject with the same verified email is a different person (no email matching)');
    $main->prepare("UPDATE waiz_web_principals SET status='suspended' WHERE id=?")->execute([$twin['principal_id']]);
    ok(code(fn() => signIn('1005')) === 'ACCOUNT_RESTRICTED', 'a suspended person cannot sign in');

    head('Sessions (hash-only storage, CSRF, idle and absolute expiry, rotation, logout)');
    ok($one('SELECT COUNT(*) FROM waiz_web_sessions WHERE token_hash=?', [$r1['session']['token']]) == 0 && $s1 !== null, 'the raw session token is never stored; its hash finds the session');
    ok(code(fn() => waizWebCheckCsrf($s1, $s1['csrf'])) === '' && code(fn() => waizWebCheckCsrf($s1, 'wrong')) === 'CSRF' && code(fn() => waizWebCheckCsrf($s1, '')) === 'CSRF', 'writes need the session\'s CSRF secret');
    [$r] = signIn('1006'); $t = $r['session']['token'];
    $GLOBALS['waiz_web_now'] = time() + WAIZ_WEB_SESSION_IDLE + 5;
    ok(waizWebSession('paldearn', $t) === null, 'a session unused for 12 hours ends');
    [$r] = signIn('1006'); $t = $r['session']['token'];
    $base = time();
    for ($h = 1; $h <= 8 * 24; $h += 11) { $GLOBALS['waiz_web_now'] = $base + $h * 3600; $x = waizWebSession('paldearn', $t); if ($x && $x['rotated']) $t = $x['rotated']; if (!$x) break; }
    ok($x === null && $h <= 8 * 24 && $base + $h * 3600 > $base + WAIZ_WEB_SESSION_TTL - 12 * 3600, 'rotation never extends the 7-day absolute lifetime');
    unset($GLOBALS['waiz_web_now']);
    [$r] = signIn('1007'); $t0 = $r['session']['token'];
    $GLOBALS['waiz_web_now'] = time() + WAIZ_WEB_ROTATE_AFTER + 10;
    $a = waizWebSession('paldearn', $t0); $b = waizWebSession('paldearn', $t0);
    ok($a['rotated'] !== null && $b !== null && $b['rotated'] === null && $b['token_hash'] === $a['token_hash'] && $a['csrf'] === $r['session']['csrf'],
       'after an hour the token rotates once; a second tab sending the old token at the same moment continues as the new one (same CSRF secret)');
    $GLOBALS['waiz_web_now'] += WAIZ_WEB_ROTATE_GRACE + 5;
    ok(waizWebSession('paldearn', $t0) === null && waizWebSession('paldearn', $a['rotated']) !== null, 'the old token stops working after the short grace window; the new one works');
    waizWebLogout(waizWebSession('paldearn', $a['rotated']));
    ok(waizWebSession('paldearn', $a['rotated']) === null && waizWebSession('paldearn', $t0) === null, 'logout ends the whole session family; no grace window revives it');
    unset($GLOBALS['waiz_web_now']);

    head('Start in browser (Pald Earn): no schema change, a reserved never-valid Telegram ID, no signup reward');
    [$rb] = signIn('2001', ['name' => 'Browser Bea']); $sb = sess($rb);
    $tgBefore = DB::all('SELECT id, tg_id FROM pe_users ORDER BY id');
    ok(WebPlayer::ready() && !DB::all("SHOW COLUMNS FROM pe_users LIKE 'web_principal_id'"), 'browser start needs no schema change (no new column, tg_id stays NOT NULL UNIQUE)');
    $p1 = waizWebStartInBrowser($sb, new WebPlayer());
    $row = DB::one('SELECT tg_id, username FROM pe_users WHERE id=?', [$p1['player_id']]);
    ok($p1['created'] && (int) $row['tg_id'] === waizWebSentinel($rb['principal_id']) && waizWebIsSentinel((int) $row['tg_id']) && $row['username'] === 'Browser',
       'a browser-only player carries the reserved negative Telegram ID (never a real account) and only the first name');
    ok((new WebPlayer())->findTelegramPlayer((int) $row['tg_id']) === null && (new WebPlayer())->findTelegramPlayer(-(int) $row['tg_id']) === null
       && DB::all('SELECT id, tg_id FROM pe_users WHERE id <> ? ORDER BY id', [$p1['player_id']]) == $tgBefore, 'the reserved ID matches no Telegram lookup and no other player changed');
    $p1b = waizWebStartInBrowser($sb, new WebPlayer());
    ok(!$p1b['created'] && $p1b['player_id'] === $p1['player_id'] && (int) DB::one('SELECT COUNT(*) n FROM pe_users WHERE tg_id=?', [waizWebSentinel($rb['principal_id'])])['n'] === 1, 'pressing it again returns the same player');
    ok(array_sum(L::balances($p1['player_id'])) === 0 && (int) DB::one('SELECT COUNT(*) n FROM pe_ledger WHERE user_id=?', [$p1['player_id']])['n'] === 0, 'no signup reward is issued by choosing');
    ok(!\PaldEarn\BotService::queueDm('withdrawal_paid_dm', $p1['player_id'], [], 'test:dm:' . $p1['player_id']), 'Telegram messages skip a player without Telegram');
    $aud = (int) DB::one("SELECT COUNT(*) n FROM pe_users u JOIN pe_profiles p ON p.user_id=u.id WHERE p.status='active' AND u.tg_id>0 AND u.id=?", [$p1['player_id']])['n'];
    ok($aud === 0, 'broadcast and raffle audiences (tg_id>0) leave browser-only players out');

    head('Browser controller: same services and rules as the Mini App, no ad routes');
    $uid = $p1['player_id'];
    $home = WebController::dispatch($uid, 'home', []);
    ok($home['name'] === 'Browser' && $home['telegram_linked'] === false && isset($home['money_rules']['min_withdraw_micro']), 'home shows the player, balances and the money rules');
    foreach (['ad.attempt', 'wheel.ad', 'raffle.ad', 'task.ad', 'obs.ad', 'reward.prepare', 'social', 'recovery', 'auth'] as $route) {
        if (code(fn() => WebController::dispatch($uid, $route, [])) !== 'NOT_FOUND') { ok(false, "route $route must not exist on the web"); continue 1; }
    }
    ok(true, 'ad, Telegram-membership, recovery and sign-in routes do not exist on the web');
    ok(code(fn() => WebController::dispatch($uid, 'quote', ['kind' => 'shop'])) === 'NOT_FOUND' && code(fn() => WebController::dispatch($uid, 'quote', ['kind' => 'convert'])) !== 'NOT_FOUND',
       'withdrawal and conversion quotes are offered (the same WalletService rules), no shop');
    DB::tx(fn() => L::post('test-credit:' . $uid, $uid, 'test_credit', [['system:issuance', 'blue', -200000000], ['user:' . $uid, 'blue', 200000000]]));
    $w = WebController::dispatch($uid, 'wallet.save', ['method' => 'GCash', 'account' => '09171234567', 'name' => 'Browser Bea']);
    $refused = code(fn() => WebController::dispatch($uid, 'quote', ['kind' => 'withdraw', 'amount' => '100000000', 'wallet_id' => $w['id']]));
    ok(str_contains($refused, 'RECEIPT_EMAIL_REQUIRED'), 'a cash-out needs the receipt email first, exactly as in the Mini App');
    $q = WebController::dispatch($uid, 'quote', ['kind' => 'withdraw', 'amount' => '100000000', 'wallet_id' => $w['id'], 'receipt_email' => 'synthetic.bea@gmial.com', 'receipt_email_ok' => true]);
    $c1 = WebController::dispatch($uid, 'quote.confirm', ['id' => $q['id']]);
    $c2 = WebController::dispatch($uid, 'quote.confirm', ['id' => $q['id']]);
    ok(($c1['withdrawal'] ?? '') !== '' && $c1 == $c2 && L::balances($uid)['blue'] === 100000000 && (int) DB::one('SELECT COUNT(*) n FROM pe_withdrawals_v2 WHERE user_id=?', [$uid])['n'] === 1,
       'a $1 cash-out from the browser: one request, one 100 Blue hold, replay returns the same result');
    ok((int) $one('SELECT COUNT(*) FROM waiz_email_tx WHERE ref=?', ['receipt:paldearn:' . $c1['withdrawal']]) === 1, 'exactly one receipt is queued (nothing is sent)');
    $wallet = WebController::dispatch($uid, 'wallet', []);
    ok(abs((float) $wallet['allowance']['left_php'] - 66) < 0.001 && $wallet['held_blue'] === 100000000, 'the weekly allowance and held Blue match the Mini App rules (₱120 − ₱54 = ₱66 left)');

    head('Telegram linking: challenge confirmed inside Telegram, then in the browser');
    [$rL] = signIn('3001', ['email' => 'linker@example.test']); $sL = sess($rL);
    $stale = $sL; $stale['auth_at'] = time() - WAIZ_WEB_RECENT_AUTH - 5;
    ok(code(fn() => waizWebLinkStart($stale, 'paldearn', 'synthetic_login_bot')) === 'REAUTH_REQUIRED', 'linking needs a recent Google sign-in');
    $ch = waizWebLinkStart($sL, 'paldearn', 'synthetic_login_bot');
    ok(str_starts_with($ch['url'], 'https://t.me/synthetic_login_bot?start=L') && strlen($ch['challenge']) === 43, 'the challenge is a single t.me link (start parameter within Telegram\'s 64 characters)');
    $GLOBALS['sent'] = [];
    ok(tgStart(str_repeat('A', 43), 555001) === 'expired', 'an unknown challenge gets "expired" in Telegram');
    ok(waizWebLinkProve($sL, new WebPlayer(), $ch['challenge'])['stage'] === 'waiting', 'the browser sees "waiting" before Telegram answers');
    ok(tgStart($ch['challenge'], 555001) === 'asked', 'opening the link in Telegram asks for a confirmation there');
    $ask = end($GLOBALS['sent'])[1]['text'] ?? '';
    ok(str_contains($ask, 'l•••@example.test') && !str_contains($ask, 'linker@') && str_contains($ask, 'Pald Earn'), 'the Telegram message names the masked Google account and the site');
    ok(tgStart($ch['challenge'], 555002) === 'taken' && tgPress('y', 555002) === 'taken', 'another Telegram account cannot take over the same challenge');
    ok(waizWebLinkProve($sL, new WebPlayer(), $ch['challenge'])['stage'] === 'asked', 'the browser sees "asked" until the button is pressed');
    [$rX] = signIn('3999'); $sX = sess($rX);
    ok(code(fn() => waizWebLinkProve($sX, new WebPlayer(), $ch['challenge'])) === 'NONCE_INVALID', 'another browser session cannot use this challenge');
    ok(tgPress('y', 555001) === 'confirmed', 'pressing "Yes, connect" in Telegram confirms');
    $pv = waizWebLinkProve($sL, new WebPlayer(), $ch['challenge']);
    ok($pv['stage'] === 'confirmed' && $pv['preview']['telegram'] === '@sy•••er' && $pv['preview']['has_player'] === false, 'the browser gets the masked Telegram account and a single-use confirmation');
    ok(code(fn() => waizWebLinkProve($sL, new WebPlayer(), $ch['challenge'])) === 'NONCE_INVALID', 'the challenge works once');
    ok(code(fn() => waizWebLinkConfirm($sL, new WebPlayer(), $pv['confirm'])) === 'NO_TELEGRAM_PLAYER', 'no player anywhere: "Start in browser" is the way in (nothing created)');
    ok(code(fn() => waizWebLinkConfirm($sL, new WebPlayer(), $pv['confirm'])) === 'NONCE_INVALID', 'the final confirmation cannot be replayed');
    $ch2 = waizWebLinkStart($sL, 'paldearn', 'synthetic_login_bot'); tgStart($ch2['challenge'], 555003); tgPress('n', 555003);
    ok(waizWebLinkProve($sL, new WebPlayer(), $ch2['challenge'])['stage'] === 'declined', '"No" in Telegram cancels; the browser shows it');

    head('Link outcomes (continuity, conflicts, reconciliation, unlink)');
    $tgUid = tgPlayer(777100, 250000000);
    [$rA] = signIn('4001'); $sA = sess($rA);
    [$rA2] = signIn('4001'); $sA2 = sess($rA2);   // a second browser of the same person
    $res = doLink($sA, 777100);
    ok(is_array($res) && $res['state'] === 'linked' && $res['player_id'] === $tgUid && waizWebPlayer($rA['principal_id'], 'paldearn')['origin'] === 'telegram', 'an existing Telegram player is connected to the Google account');
    ok(WebController::dispatch($tgUid, 'home', [])['balances']['blue'] === 250000000, 'the browser opens the same player, balance and history (nothing copied)');
    ok(waizWebSession('paldearn', $rA2['session']['token']) === null && waizWebSession('paldearn', $rA['session']['token']) !== null, 'the person\'s other sessions end after the change; this one continues');
    ok(doLink($sA, 777100)['changed'] === false, 'confirming the same Telegram account again changes nothing');
    ok(doLink($sA, 777101) === 'ALREADY_LINKED', 'a different Telegram account cannot replace the connected one');
    [$rB] = signIn('4002'); $sB = sess($rB);
    ok(doLink($sB, 777100) === 'TELEGRAM_TAKEN', 'a Telegram account connected to another Google account is refused');
    [$rC] = signIn('4003'); $sC = sess($rC); $pc = waizWebStartInBrowser($sC, new WebPlayer());
    $res = doLink($sC, 777200);
    ok(is_array($res) && $res['player_id'] === $pc['player_id'] && (int) DB::one('SELECT tg_id FROM pe_users WHERE id=?', [$pc['player_id']])['tg_id'] === 777200,
       'a browser player can take a Telegram account that has no player yet');
    ok((int) DB::one('SELECT id FROM pe_users WHERE tg_id=?', [777200])['id'] === $pc['player_id'], 'opening the Mini App with that Telegram account now finds the same player');
    [$rD] = signIn('4004'); $sD = sess($rD); $pd = waizWebStartInBrowser($sD, new WebPlayer()); $tgD = tgPlayer(777300, 10000000);
    $res = doLink($sD, 777300);
    ok(is_array($res) && $res['player_id'] === $tgD && (int) (DB::one('SELECT tg_id FROM pe_users WHERE id=?', [$pd['player_id']])['tg_id'] ?? 0) === waizWebSentinel($rD['principal_id']),
       'an empty browser player gives way to the Telegram player (the empty row is left untouched)');
    [$rE] = signIn('4005'); $sE = sess($rE); $pe = waizWebStartInBrowser($sE, new WebPlayer());
    DB::tx(fn() => L::post('test-credit:' . $pe['player_id'], $pe['player_id'], 'test_credit', [['system:issuance', 'blue', -5000000], ['user:' . $pe['player_id'], 'blue', 5000000]]));
    $tgE = tgPlayer(777400, 7000000);
    $res = doLink($sE, 777400); doLink($sE, 777400);
    $cases = (int) $one("SELECT COUNT(*) FROM waiz_web_reconcile WHERE principal_id=? AND status='open'", [$rE['principal_id']]);
    ok(is_array($res) && $res['state'] === 'review' && $cases === 1 && waizWebPlayer($rE['principal_id'], 'paldearn')['player_id'] === $pe['player_id']
       && L::balances($pe['player_id'])['blue'] === 5000000 && L::balances($tgE)['blue'] === 7000000, 'both profiles with progress: one review case, nothing merged or summed, both balances intact');
    [$rF] = signIn('4006'); $sF = sess($rF); $pf = waizWebStartInBrowser($sF, new WebPlayer());
    DB::tx(fn() => L::post('test-credit:' . $pf['player_id'], $pf['player_id'], 'test_credit', [['system:issuance', 'blue', -1000000], ['user:' . $pf['player_id'], 'blue', 1000000]]));
    tgPlayer(777500);
    $res = doLink($sF, 777500);
    ok(is_array($res) && $res['state'] === 'review' && (int) DB::one('SELECT tg_id FROM pe_users WHERE id=?', [$pf['player_id']])['tg_id'] === waizWebSentinel($rF['principal_id']), 'a Telegram ID that already has a player is never moved automatically (review)');
    ok(code(fn() => waizWebUnlink(sess($rC), 'paldearn')) === 'LAST_METHOD', 'a player that began in the browser keeps its Telegram connection (unlink refused)');
    $u = waizWebUnlink($sA, 'paldearn');
    ok($u['state'] === 'unlinked' && waizWebPlayer($rA['principal_id'], 'paldearn') === null && (int) DB::one('SELECT tg_id FROM pe_users WHERE id=?', [$tgUid])['tg_id'] === 777100,
       'a Telegram-first player can disconnect Google; the player keeps Telegram (nothing deleted)');

    head('Simultaneous requests');
    $state = waizWebRandom(); $n = waizWebBeginGoogle('paldearn', $state)['nonce'];
    $state2 = waizWebRandom(); $n2 = waizWebBeginGoogle('paldearn', $state2)['nonce'];
    $out = race([['signin', "x|$state|$n|" . jwt(claims('5001', $n))], ['signin', "x|$state2|$n2|" . jwt(claims('5001', $n2))]]);
    ok($out[0]['ok'] && $out[1]['ok'] && $out[0]['result'] === $out[1]['result'] && (int) $one("SELECT COUNT(*) FROM waiz_web_principals WHERE subject='5001'") === 1, 'two first sign-ins at once create one person');
    [$rG] = signIn('5002'); $tg = $rG['session']['token'];
    $out = race([['start', $tg], ['start', $tg], ['start', $tg]]);
    ok(count(array_unique(array_column($out, 'result'))) === 1 && (int) DB::one('SELECT COUNT(*) n FROM pe_users WHERE tg_id=?', [waizWebSentinel($rG['principal_id'])])['n'] === 1, 'three "Start in browser" clicks at once create one player');
    tgPlayer(777600);
    [$rH] = signIn('5003'); $sH = sess($rH); [$rI] = signIn('5004'); $sI = sess($rI);
    $prep = function (array $s): string { $c = waizWebLinkStart($s, 'paldearn', 'synthetic_login_bot')['challenge']; tgStart($c, 777600); tgPress('y', 777600); return waizWebLinkProve($s, new WebPlayer(), $c)['confirm']; };
    $cH = $prep($sH); $cI = $prep($sI);
    $out = race([['confirm', $rH['session']['token'] . '|' . $cH], ['confirm', $rI['session']['token'] . '|' . $cI]]);
    $states = array_map(fn($o) => $o['ok'] ? $o['result'] : $o['reason'], $out); sort($states);
    ok($states === ['TELEGRAM_TAKEN', 'linked'] && (int) $one("SELECT COUNT(*) FROM waiz_web_players WHERE app='paldearn' AND telegram_id=777600") === 1, 'two people confirming the same Telegram account at once: one link, one refusal');
} catch (Throwable $e) {
    ok(false, 'unexpected ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    if (!in_array('--keep', $argv, true)) {
        $root = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        foreach ([$mainDb, $peDb] as $d) $root->exec("DROP DATABASE IF EXISTS `$d`");
        @unlink($keyFile); @unlink($jwkFile);
    } else echo "\nKept databases $mainDb and $peDb.\n";
}
echo "\n" . ($failN === 0 ? 'PASS' : 'FAIL') . " · $passN passed · $failN failed\n";
exit($failN === 0 ? 0 : 1);

<?php
declare(strict_types=1);
/**
 * PaldEarn payout repair (2026-12-16) — through the real router (api/index.php) on PHP's built-in server.
 *
 * Same isolation as tests/payout-test.php: its own pe_payout_test_<random> database on a loopback test server,
 * synthetic players, a generated wallet key, dropped at the end. The server process gets a prepend file that sets the
 * test configuration and replaces the bot transport with a local recorder, so nothing reaches Telegram, mail, ad
 * networks or a real database. CLI only.
 *
 *   PE_TEST_DB_PORT=3399 PE_TEST_DB_USER=root PE_TEST_DB_PASS=… php paldearn/tests/payout-http-test.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$env = static fn(string $k, string $d = ''): string => (string) (getenv($k) !== false ? getenv($k) : $d);
$host = $env('PE_TEST_DB_HOST', '127.0.0.1'); $port = (int) $env('PE_TEST_DB_PORT', '3399');
$user = $env('PE_TEST_DB_USER', 'root'); $pass = $env('PE_TEST_DB_PASS');
if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "Refusing a non-loopback test server.\n"); exit(2); }
if ($port === 3306 && $env('PE_TEST_DB_ALLOW_3306') !== '1') { fwrite(STDERR, "Refusing port 3306 without PE_TEST_DB_ALLOW_3306=1.\n"); exit(2); }

$app = dirname(__DIR__); $docroot = dirname($app);
$dbName = 'pe_payout_test_' . bin2hex(random_bytes(4));
$key = base64_encode(random_bytes(32));
$work = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $dbName;
@mkdir($work, 0700, true);
$root = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

// The server's configuration comes from its environment; the prepend holds no secret.
$prepend = $work . DIRECTORY_SEPARATOR . 'prepend.php';
file_put_contents($prepend, '<?php
$e = static fn(string $k): string => (string) getenv($k);
$GLOBALS["pald_config"] = ["dsn" => "mysql:host=" . $e("PE_TEST_DB_HOST") . ";port=" . $e("PE_TEST_DB_PORT") . ";dbname=" . $e("PE_HTTP_DB") . ";charset=utf8mb4",
  "user" => $e("PE_TEST_DB_USER"), "pass" => $e("PE_TEST_DB_PASS"), "auto_migrate" => false, "bot_token" => "", "bot_username" => "synthetic_test_bot",
  "postback_secret" => "", "encryption_key" => $e("PE_HTTP_KEY"), "sdk_url" => "", "ads_enabled" => false, "zone" => "", "timezone" => "Asia/Manila", "version" => 1,
  "languages" => ["en" => "English"], "currencies" => ["USD", "PHP"], "packs" => [[100, 5000, "day"]], "games" => [], "game_rules" => require ' . var_export($app . '/config/games.php', true) . '];
$GLOBALS["pald_bot_transport"] = static function (string $method, array $params, string $photo = ""): array {
  file_put_contents(' . var_export($work . DIRECTORY_SEPARATOR . 'bot.log', true) . ', $method . PHP_EOL, FILE_APPEND);
  return ["ok" => false, "error" => "test transport: nothing sent", "permanent" => true];
};
if (!defined("WAIZ_TELEGRAM_API_BASE")) define("WAIZ_TELEGRAM_API_BASE", "http://127.0.0.1:9");
function waizMainPdo(): ?PDO { static $p = null; $c = $GLOBALS["pald_config"]; return $p ??= new PDO($c["dsn"], $c["user"], $c["pass"], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]); }
');

// This process prepares the data through the same services.
putenv("PE_HTTP_DB=$dbName"); putenv("PE_HTTP_KEY=$key"); putenv("PE_TEST_DB_HOST=$host"); putenv("PE_TEST_DB_PORT=$port"); putenv("PE_TEST_DB_USER=$user");
require $prepend;
$GLOBALS['pald_config']['auto_migrate'] = true;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'localhost';
require $app . '/bootstrap.php';
use PaldEarn\{DB, WalletService as W, LedgerService as L, ProductService as P};

$passN = 0; $failN = 0; $server = null;
function ok(bool $c, string $what): void { global $passN, $failN; if ($c) { $passN++; echo "  ok   $what\n"; } else { $failN++; echo "  FAIL $what\n"; } }
try {
    \PaldEarn\Schema::ensure();
    P::set('fx:PHP', ['rate_million' => 60000000, 'as_of' => gmdate('c'), 'source' => 'test fixture ₱60'], 'test', 'fixed test rate');
    // Keep periodic maintenance (bot sends, sweeps) out of the requests: it is not what this test checks.
    DB::run("INSERT INTO pe_settings(k,v) VALUES('maintenance_tick',?) ON DUPLICATE KEY UPDATE v=VALUES(v)", [(string) (time() + 10 * 365 * 86400)]);
    DB::run("INSERT INTO pe_users(tg_id,username) VALUES(?,?)", [7100000000000 + random_int(1, 999999), 'synthetic-http']);
    $uid = (int) DB::get()->lastInsertId();
    DB::run("INSERT INTO pe_profiles(user_id,ref_code,currency,country,created_at) VALUES(?,?,'PHP','PH',UTC_TIMESTAMP())", [$uid, bin2hex(random_bytes(16))]);
    DB::tx(fn() => L::post('test-credit:' . $uid, $uid, 'test_credit', [['system:issuance', 'blue', -300000000], ['user:' . $uid, 'blue', 300000000]]));
    $wallet = W::save($uid, ['method' => 'GCash', 'account' => '09171234567', 'name' => 'Synthetic Player'])['id'];
    $token = bin2hex(random_bytes(32));
    DB::run('INSERT INTO pe_sessions(token_hash,user_id,expires_at,created_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 HOUR),UTC_TIMESTAMP())', [hash('sha256', $token), $uid]);

    // The router on PHP's built-in server, configured through the prepend.
    for ($try = 0, $web = 0; $try < 20; $try++) { $p = random_int(18100, 18999); $s = @fsockopen('127.0.0.1', $p, $en, $es, 0.2); if (!$s) { $web = $p; break; } fclose($s); }
    $cmd = [PHP_BINARY];
    if (php_ini_loaded_file() === false) { array_push($cmd, '-n', '-d', 'extension_dir=' . ini_get('extension_dir')); foreach (['pdo_mysql', 'mbstring', 'openssl'] as $x) if (extension_loaded($x)) array_push($cmd, '-d', 'extension=' . $x); }
    array_push($cmd, '-d', 'auto_prepend_file=' . $prepend, '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . $work . DIRECTORY_SEPARATOR . 'server-errors.log', '-S', "127.0.0.1:$web", '-t', $docroot);
    $server = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $work . DIRECTORY_SEPARATOR . 'server.log', 'a'], 2 => ['file', $work . DIRECTORY_SEPARATOR . 'server.log', 'a']], $pipes, null, getenv() + ['PE_HTTP_DB' => $dbName, 'PE_HTTP_KEY' => $key]);
    for ($i = 0; $i < 50; $i++) { $s = @fsockopen('127.0.0.1', $web, $en, $es, 0.2); if ($s) { fclose($s); break; } usleep(100000); }
    $call = static function (string $action, array $in = [], ?string $tok = null) use ($web): array {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'ignore_errors' => true, 'timeout' => 20,
            'header' => "Content-Type: application/json\r\nHost: localhost:$web\r\n" . ($tok ? "Authorization: Bearer $tok\r\n" : ''),
            'content' => json_encode(['action' => $action] + $in)]]);
        $body = (string) @file_get_contents("http://127.0.0.1:$web/paldearn/api/index.php", false, $ctx);
        $status = 0; foreach ($http_response_header ?? [] as $h) if (preg_match('#^HTTP/\S+ (\d{3})#', $h, $m)) $status = (int) $m[1];
        return [$status, json_decode($body, true) ?? ['raw' => substr($body, 0, 300)], $body];
    };
    echo "Router on 127.0.0.1:$web · database $dbName\n\n";

    [$st] = $call('wallet');
    ok($st === 401, 'no session: 401');
    [$st, $j, $raw] = $call('wallet', [], $token);
    ok($st === 200 && ($j['data']['money_rules']['min_withdraw_micro'] ?? 0) === 100000000 && ($j['data']['money_rules']['weekly_allowance']['base_php'] ?? 0) == 120, 'wallet publishes the $1 minimum and the ₱120 weekly base');
    ok(($j['data']['allowance']['left_php'] ?? null) == 120 && ($j['data']['allowance']['limit_php'] ?? null) == 120 && !empty($j['data']['allowance']['resets_at']), 'wallet shows ₱120 left this week and the reset time');
    ok(!str_contains($raw, 'ciphertext') && !str_contains($raw, '09171234567'), 'wallet never returns the encrypted or full destination');
    [$st, $j] = $call('redeem', [], $token);
    $one = array_values(array_filter($j['data']['catalog']['options'] ?? [], fn($o) => $o['id'] === 'cash-1'))[0] ?? null;
    ok($st === 200 && $one && $one['active'] && (int) $one['blue'] === 100 && isset($j['data']['allowance']['left_php']), 'Redeem Center lists the $1 cash option and the allowance');

    [$st, $j] = $call('quote', ['kind' => 'withdraw', 'wallet_id' => $wallet, 'amount' => '100000000'], $token);
    ok($st === 409 && ($j['error']['code'] ?? '') === 'RECEIPT_EMAIL_REQUIRED' && !empty($j['receipt_email_required']) && (int) DB::one('SELECT COUNT(*) n FROM pe_quotes WHERE user_id=?', [$uid])['n'] === 0, 'first cash-out asks for the receipt email before any quote');
    [$st, $j, $raw] = $call('quote', ['kind' => 'withdraw', 'wallet_id' => $wallet, 'amount' => '100000000', 'receipt_email' => 'synthetic.player@gmail.com'], $token);
    $d = $j['data']['details'] ?? [];
    ok($st === 200 && ($d['gross_minor'] ?? 0) === 6000 && ($d['fee_minor'] ?? 0) === 600 && ($d['payout_minor'] ?? 0) === 5400, '$1 quote over HTTP: ₱60 gross, ₱6 fee, ₱54 net');
    ok(($d['allowance']['after_php'] ?? null) == 66 && !str_contains($raw, '"cipher"'), 'quote shows ₱66 left after it and no ciphertext');
    $qid = $j['data']['id'] ?? '';
    [$st, $j, $raw] = $call('quote.confirm', ['id' => $qid], $token);
    $first = $j['data'] ?? [];
    ok($st === 200 && ($first['status'] ?? '') === 'requested' && !empty($first['withdrawal']), '$1 confirmed: requested');
    ok(isset($first['receipt']) && !str_contains($raw, 'synthetic.player@gmail.com'), 'receipt queued, the answer shows only a masked address');
    [$st, $j] = $call('quote.confirm', ['id' => $qid], $token);
    ok($st === 200 && ($j['data']['withdrawal'] ?? '') === $first['withdrawal'] && (int) DB::one('SELECT COUNT(*) n FROM pe_withdrawals_v2 WHERE user_id=?', [$uid])['n'] === 1, 'confirming the same quote again (lost answer): same request, one withdrawal');
    ok((int) DB::one("SELECT COUNT(*) n FROM waiz_email_tx WHERE ref=?", ['receipt:paldearn:' . $first['withdrawal']])['n'] === 1, 'one receipt in the mail queue (queued only, nothing sent)');
    ok(L::balances($uid)['blue'] === 200000000, '200 Blue left after the 100 Blue hold');

    [$st, $j] = $call('quote', ['kind' => 'withdraw', 'wallet_id' => $wallet, 'amount' => '99999999'], $token);
    ok($st === 409 && ($j['error']['reason'] ?? '') === 'BELOW_MINIMUM' && ($j['error']['code'] ?? '') === 'REQUEST_REJECTED', 'below the minimum: 409 with reason BELOW_MINIMUM');
    [$st, $j] = $call('quote', ['kind' => 'withdraw', 'wallet_id' => $wallet, 'amount' => '200000000'], $token);
    ok($st === 409 && ($j['error']['reason'] ?? '') === 'WEEKLY_LIMIT' && ($j['error']['detail']['left_php'] ?? null) == 66 && ($j['error']['detail']['request_php'] ?? null) == 108 && !empty($j['error']['detail']['resets_at']), '$2 after $1 this week: WEEKLY_LIMIT with ₱66 left, ₱108 asked and the reset time');
    [$st, $j] = $call('quote', ['kind' => 'withdraw', 'wallet_id' => $wallet, 'amount' => '100000000'], $token);
    $q2 = $j['data']['id'] ?? '';
    DB::run('UPDATE pe_quotes SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE id=?', [$q2]);
    [$st, $j] = $call('quote.confirm', ['id' => $q2], $token);
    ok($st === 409 && ($j['error']['reason'] ?? '') === 'QUOTE_EXPIRED' && L::balances($uid)['blue'] === 200000000, 'expired quote: QUOTE_EXPIRED, nothing held');
    [$st, $j] = $call('quote', ['kind' => 'withdraw', 'wallet_id' => 'f' . str_repeat('0', 31), 'amount' => '100000000'], $token);
    ok($st === 409 && ($j['error']['reason'] ?? '') === 'NO_DESTINATION', 'unknown destination: NO_DESTINATION');
    $errors = is_file($work . '/server-errors.log') ? trim((string) file_get_contents($work . '/server-errors.log')) : '';
    ok(!preg_match('/PHP (Fatal|Parse|Warning)/', $errors), 'no PHP warnings or fatals in the server log' . ($errors !== '' ? ' (log: ' . substr(preg_replace('/\s+/', ' ', $errors), 0, 300) . ')' : ''));
} catch (Throwable $e) {
    $failN++;
    echo "\n  FAIL unexpected " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    if ($server) { proc_terminate($server); proc_close($server); }
    $root->exec("DROP DATABASE `$dbName`");
    foreach (glob($work . DIRECTORY_SEPARATOR . '*') ?: [] as $f) @unlink($f);
    @rmdir($work);
    echo "\nDropped $dbName.\n";
}
echo "\n" . ($failN ? 'FAIL' : 'PASS') . " · $passN passed · $failN failed\n";
exit($failN ? 1 : 0);

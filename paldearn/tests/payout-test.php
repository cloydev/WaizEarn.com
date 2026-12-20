<?php
declare(strict_types=1);
/**
 * PaldEarn payout repair (2026-12-16) — integration suite on a real MariaDB / MySQL server.
 *
 * It creates its own database (pe_payout_test_<random>), installs the schema with the app's own migrations, uses only
 * synthetic players, a generated wallet key and a fixed ₱60 test rate, and drops the database at the end (--keep keeps
 * it for inspection). It never loads config/app.php, hosting.private.php or any other private configuration, never
 * sends money, mail, Telegram messages or ad traffic. CLI only; tests/ is denied over HTTP.
 *
 *   set PE_TEST_DB_HOST=127.0.0.1 & set PE_TEST_DB_PORT=3399 & set PE_TEST_DB_USER=root & set PE_TEST_DB_PASS=…
 *   php paldearn/tests/payout-test.php [--keep]
 *
 * Port 3306 (a usual development or production server) is refused unless PE_TEST_DB_ALLOW_3306=1.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$env = static fn(string $k, string $d = ''): string => (string) (getenv($k) !== false ? getenv($k) : $d);
$host = $env('PE_TEST_DB_HOST', '127.0.0.1'); $port = (int) $env('PE_TEST_DB_PORT', '3399');
$user = $env('PE_TEST_DB_USER', 'root'); $pass = $env('PE_TEST_DB_PASS');
if (!in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "Refusing a non-loopback test server.\n"); exit(2); }
if ($port === 3306 && $env('PE_TEST_DB_ALLOW_3306') !== '1') { fwrite(STDERR, "Refusing port 3306 without PE_TEST_DB_ALLOW_3306=1.\n"); exit(2); }

$child = ($argv[1] ?? '') === '--child';
$dbName = $child ? (string) $argv[2] : 'pe_payout_test_' . bin2hex(random_bytes(4));
if (!preg_match('/^pe_payout_test_[a-f0-9]{8}$/D', $dbName)) { fwrite(STDERR, "Unexpected test database name.\n"); exit(2); }
$keyFile = sys_get_temp_dir() . '/' . $dbName . '.key';
if (!$child) {
    $root = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $root->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    file_put_contents($keyFile, base64_encode(random_bytes(32)));
}

// The app's structural configuration (no credentials) plus the isolated database and a generated wallet key.
$GLOBALS['pald_config'] = [
    'dsn' => "mysql:host=$host;port=$port;dbname=$dbName;charset=utf8mb4", 'user' => $user, 'pass' => $pass,
    'auto_migrate' => !$child, 'bot_token' => '', 'bot_username' => 'synthetic_test_bot', 'postback_secret' => '',
    'encryption_key' => (string) file_get_contents($keyFile), 'sdk_url' => '', 'ads_enabled' => false, 'zone' => '', 'timezone' => 'Asia/Manila', 'version' => 1,
    'languages' => ['en' => 'English', 'fil' => 'Filipino', 'id' => 'Bahasa Indonesia', 'th' => 'ไทย', 'ms' => 'Bahasa Melayu'],
    'currencies' => ['USD', 'PHP'], 'packs' => [[100, 5000, 'day']], 'games' => [],
    'game_rules' => require dirname(__DIR__) . '/config/games.php',
];
// Receipt-email helpers use the main site's database: point them at the same isolated database.
function waizMainPdo(): ?PDO
{
    static $p = null;
    $c = $GLOBALS['pald_config'];
    return $p ??= new PDO($c['dsn'], $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'localhost';
// Bot messages (approved / paid) go to a local list, never to Telegram.
$GLOBALS['pe_test_bot'] = [];
$GLOBALS['pald_bot_transport'] = static function (string $method, array $params, string $photo = ''): array { $GLOBALS['pe_test_bot'][] = $method; return ['ok' => false, 'error' => 'test transport: nothing sent', 'permanent' => true]; };
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/shared/weekly-allowance.php';
use PaldEarn\{DB, WalletService as W, RedeemService as R, LedgerService as L, ProductService as P, PayoutPolicy, PayoutRefusal, RecoveryService};

// ---------------------------------------------------------------------------------------------- concurrency child
if ($child) {
    [, , , $uid, $quote, $startAt, $out] = $argv;
    while (microtime(true) < (float) $startAt) usleep(200);
    try { $r = ['ok' => true, 'result' => W::confirm((int) $uid, $quote)]; }
    catch (Throwable $e) { $r = ['ok' => false, 'reason' => $e instanceof PayoutRefusal ? $e->reason : get_class($e), 'message' => $e->getMessage()]; }
    file_put_contents($out, json_encode($r));
    exit(0);
}

$pass = 0; $fail = 0; $section = '';
function ok(bool $c, string $what): void { global $pass, $fail; if ($c) { $pass++; echo "  ok   $what\n"; } else { $fail++; echo "  FAIL $what\n"; } }
function head(string $s): void { echo "\n$s\n"; }
/** The refusal of $f: [reason code or class, message]. */
function refusal(callable $f): array { try { $f(); return ['', '']; } catch (Throwable $e) { return [$e instanceof PayoutRefusal ? $e->reason : get_class($e), $e->getMessage()]; } }
function count_rows(string $table, int $uid): int { return (int) DB::one("SELECT COUNT(*) n FROM $table WHERE user_id=?", [$uid])['n']; }
function snapshot(int $uid): array {
    return ['blue' => L::balances($uid)['blue'], 'ledger' => count_rows('pe_ledger', $uid), 'redeem' => count_rows('pe_redeem', $uid),
            'withdrawals' => count_rows('pe_withdrawals_v2', $uid), 'holds' => (int) DB::one("SELECT COALESCE(SUM(balance),0) n FROM pe_accounts WHERE owner LIKE 'hold:%' AND owner IN (SELECT CONCAT('hold:',public_id) FROM pe_withdrawals_v2 WHERE user_id=?)", [$uid])['n']];
}
/** A synthetic player: an account, $blue micro-Blue issued through the ledger, one saved GCash destination. */
function player(int $blue): array {
    static $n = 0; $n++;
    DB::run('INSERT INTO pe_users(tg_id,username) VALUES(?,?)', [7000000000000 + $n * 7 + random_int(0, 6), 'synthetic-' . $n]);
    $uid = (int) DB::get()->lastInsertId();
    DB::run("INSERT INTO pe_profiles(user_id,ref_code,currency,country,created_at) VALUES(?,?,'PHP','PH',UTC_TIMESTAMP())", [$uid, bin2hex(random_bytes(16))]);
    if ($blue > 0) DB::tx(fn() => L::post('test-credit:' . $uid, $uid, 'test_credit', [['system:issuance', 'blue', -$blue], ['user:' . $uid, 'blue', $blue]]));
    $w = W::save($uid, ['method' => 'GCash', 'account' => '0917' . str_pad((string) $n, 7, '0', STR_PAD_LEFT), 'name' => 'Synthetic Player']);
    return [$uid, $w['id']];
}
function q(int $uid, string $wallet, int $micro): array { return W::quote($uid, 'withdraw', ['amount' => (string) $micro, 'wallet_id' => $wallet]); }
/** Payouts already made this Manila week, as legacy rows (counted in pesos as they are). */
function used(int $uid, string $php, string $status = 'pending', ?string $at = null): void {
    DB::run("INSERT INTO pe_redeem(user_id,points,pesos,method,acc_name,acc_number,status,created_at) VALUES(?,0,?,'GCash','Synthetic','09••••0000',?," . ($at === null ? 'UTC_TIMESTAMP()' : '?') . ')',
        $at === null ? [$uid, $php, $status] : [$uid, $php, $status, $at]);
}
function v2row(int $uid, int $usdNano, string $status, string $createdUtc, ?int $redeemId = null): void {
    DB::run("INSERT INTO pe_withdrawals_v2(public_id,user_id,redeem_id,blue_micro,usd_nano,currency,payout_minor,fx_json,wallet_id,destination_cipher,destination_masked,method,status,created_at,updated_at)
             VALUES(?,?,?,?,?,'PHP',?,'{}','','method:GCash','••','GCash',?,?,?)", [DB::id(), $uid, $redeemId, $usdNano / 10, $usdNano, intdiv($usdNano * 60, 10000000), $status, $createdUtc, $createdUtc]);
}
function race(array $jobs): array {
    global $dbName;
    $start = microtime(true) + 1.5; $procs = []; $files = [];
    foreach ($jobs as $i => [$uid, $quote]) {
        $files[$i] = tempnam(sys_get_temp_dir(), 'pe-race');
        $cmd = [PHP_BINARY];
        if (php_ini_loaded_file() === false) {   // run with -n: give the child the same extensions
            array_push($cmd, '-n', '-d', 'extension_dir=' . ini_get('extension_dir'));
            foreach (['pdo_mysql', 'mbstring', 'openssl'] as $ext) if (extension_loaded($ext)) array_push($cmd, '-d', 'extension=' . $ext);
        }
        array_push($cmd, __FILE__, '--child', $dbName, (string) $uid, $quote, sprintf('%.6F', $start), $files[$i]);
        $procs[$i] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
    }
    $out = [];
    foreach ($procs as $i => $p) { $o = stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]); proc_close($p); $out[$i] = json_decode((string) file_get_contents($files[$i]), true) ?? ['ok' => false, 'reason' => 'child crashed', 'message' => trim($o)]; @unlink($files[$i]); }
    return $out;
}

try {
    \PaldEarn\Schema::ensure();
    P::set('fx:PHP', ['rate_million' => 60000000, 'as_of' => gmdate('c'), 'source' => 'test fixture ₱60'], 'test', 'fixed test rate');
    echo "Database $dbName on $host:$port · server " . DB::one('SELECT VERSION() v')['v'] . "\n";

    head('Published rules');
    $rules = W::rules();
    ok($rules['min_withdraw_micro'] === 100000000, 'minimum is 100,000,000 micro-Blue = 100 Blue = US$1 gross');
    ok($rules['weekly_allowance']['base_php'] == 120 && $rules['weekly_allowance']['per_friend_php'] == 20 && $rules['weekly_allowance']['max_php'] == 600 && $rules['weekly_allowance']['friend_days'] === 30, 'PaldEarn weekly base ₱120, +₱20 per qualified friend over 30 days, ₱600 ceiling');
    ok(W::BLUE_MICRO_USD_NANO === 10 && 100000000 * W::BLUE_MICRO_USD_NANO === 1000000000, '$1 = 100 Blue = 100,000,000 micro-Blue = 1,000,000,000 USD nano');
    ok(R::cashAmounts()[0] === 100000000 && in_array(200000000, R::cashAmounts(), true), 'fresh catalog lists $1 first and keeps $2');
    ok(in_array($rules['min_withdraw_micro'], R::cashAmounts(), true), 'rules() minimum and cashAmounts() agree');
    ok(waizAllowanceDefaults()['base_php'] == 60 && waizAllowanceNormalize(null)['base_php'] == 60, 'shared default for Learnify and Hearnify stays ₱60');
    ok(W::feeConfig()['percent'] == 10.0, 'existing 10% withdrawal fee unchanged');

    head('Published payout rules (shared/payout-rules.php)');
    require_once dirname(__DIR__, 2) . '/shared/payout-rules.php';
    $pr = waizPayoutRules('paldearn');
    ok(($pr['minimum'] ?? '') === '$1.00 in Blue' && (float) ($pr['_numbers']['min_usd'] ?? 0) === 1.0, 'public rules: minimum $1.00 in Blue');
    ok(str_starts_with((string) ($pr['fees'] ?? ''), '10% of the local payout') && ($pr['_numbers']['fee_percent'] ?? null) == 10.0, 'public rules: the real 10% fee, not "None"');
    ok(str_contains((string) ($pr['limits'] ?? ''), '₱120') && str_contains((string) ($pr['limits'] ?? ''), '₱20') && str_contains((string) ($pr['limits'] ?? ''), '₱600') && !str_contains((string) ($pr['limits'] ?? ''), 'One open request'), 'public rules: the weekly allowance instead of the false one-open-request claim');

    head('Required cases');
    [$u, $w] = player(200000000);
    $before = snapshot($u);
    [$why, $msg] = refusal(fn() => q($u, $w, 99999999));
    ok($why === 'BELOW_MINIMUM' && snapshot($u) === $before && count_rows('pe_quotes', $u) === 0, "99,999,999 micro-Blue refused below the minimum, nothing written ($msg)");

    [$u, $w] = player(100000000);
    $qt = q($u, $w, 100000000); $d = $qt['details'];
    ok($d['gross_minor'] === 6000 && $d['fee_minor'] === 600 && $d['payout_minor'] === 5400, '$1 quote: ₱60 gross, ₱6 fee, ₱54 net');
    ok($d['allowance']['left_php'] == 120 && $d['allowance']['after_php'] == 66 && $d['allowance']['limit_php'] == 120, '$1 quote shows ₱120 allowance and ₱66 left after it');
    ok(isset($d['allowance']['resets_at']) && str_ends_with($d['allowance']['resets_at'], '+08:00') && (new DateTimeImmutable($d['allowance']['resets_at']))->format('N H:i') === '1 00:00', 'quote shows the reset: next Monday 00:00 Manila');
    ok(!isset($d['cipher']), 'quote never returns the encrypted destination');
    $r = W::confirm($u, $qt['id']);
    $wd = DB::one('SELECT * FROM pe_withdrawals_v2 WHERE public_id=?', [$r['withdrawal']]);
    ok($r['status'] === 'requested' && (int) $wd['payout_minor'] === 5400 && (int) $wd['blue_micro'] === 100000000 && (int) $wd['usd_nano'] === 900000000, '$1 confirmed: one pending hold of 100 Blue, ₱54 to send');
    ok(L::balances($u)['blue'] === 0 && (int) DB::one("SELECT balance FROM pe_accounts WHERE owner=?", ['hold:' . $r['withdrawal']])['balance'] === 100000000, 'spendable 0, the 100 Blue sit in the hold account');
    ok(abs(waizAllowanceUsedPhp(DB::get(), 'paldearn', $u, waizAllowanceWeekStart()) - 54) < 0.001 && W::allowanceState($u)['left_php'] == 66, 'weekly history counts ₱54, ₱66 room left');
    ok((string) DB::one('SELECT pesos FROM pe_redeem WHERE id=?', [(int) $wd['redeem_id']])['pesos'] === '54.00', 'Redeem Center row carries ₱54.00');

    [$u, $w] = player(200000000);
    $qt = q($u, $w, 200000000);
    ok($qt['details']['payout_minor'] === 10800 && $qt['details']['allowance']['after_php'] == 12, '$2 quote: ₱108 net, ₱12 room left');
    W::confirm($u, $qt['id']);
    ok(snapshot($u)['withdrawals'] === 1 && L::balances($u)['blue'] === 0, '$2 with exactly 200 Blue and no invitations: one pending hold');

    [$u, $w] = player(200000000); used($u, '12.00');
    ok(W::confirm($u, q($u, $w, 200000000)['id'])['status'] === 'requested', '$2 with ₱12.00 already used this week: exact boundary succeeds');
    [$u, $w] = player(200000000); used($u, '12.01'); $before = snapshot($u);
    [$why, $msg] = refusal(fn() => q($u, $w, 200000000));
    ok($why === 'WEEKLY_LIMIT' && str_contains($msg, '₱107.99') && snapshot($u) === $before, "one centavo over refused, nothing held ($msg)");
    [$u, $w] = player(100000000); used($u, '66.00');
    ok(W::confirm($u, q($u, $w, 100000000)['id'])['status'] === 'requested', '$1 with ₱66.00 used succeeds');
    [$u, $w] = player(100000000); used($u, '66.01');
    ok(refusal(fn() => q($u, $w, 100000000))[0] === 'WEEKLY_LIMIT', '$1 with ₱66.01 used refused');

    [$u, $w] = player(199999999); $before = snapshot($u);
    [$why] = refusal(fn() => q($u, $w, 200000000));
    ok($why === 'INSUFFICIENT_BALANCE' && snapshot($u) === $before, '$2 with 199.999999 Blue: insufficient balance, no hold');

    head('Distinct reasons, safe corrections, no debit');
    [$u, $w] = player(500000000);
    $qt = q($u, $w, 100000000);
    DB::run('UPDATE pe_quotes SET expires_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 SECOND) WHERE id=?', [$qt['id']]); $before = snapshot($u);
    ok(refusal(fn() => W::confirm($u, $qt['id']))[0] === 'QUOTE_EXPIRED' && snapshot($u) === $before, 'expired quote: QUOTE_EXPIRED, nothing held');
    ok(refusal(fn() => W::confirm($u, 'f' . str_repeat('0', 31)))[1] === 'Quote not found.', 'unknown quote id refused');
    [$u2, $w2] = player(500000000);
    ok(refusal(fn() => q($u, $w2, 100000000))[0] === 'NO_DESTINATION', "another player's saved destination is refused (NO_DESTINATION)");
    $qt = q($u2, $w2, 100000000);
    ok(refusal(fn() => W::confirm($u, $qt['id']))[1] === 'Quote not found.' && snapshot($u2)['withdrawals'] === 0, "another player's quote cannot be confirmed");
    ok(refusal(fn() => q($u, $w, 150000000))[0] === 'AMOUNT_UNAVAILABLE', 'an amount outside the catalog is refused');
    $qt = q($u, $w, 100000000);
    P::set('payout_methods', ['GCash' => false, 'Maya' => true, 'PayPal' => true, 'TON' => true], 'test', 'rail paused for test'); $before = snapshot($u);
    ok(refusal(fn() => W::confirm($u, $qt['id']))[0] === 'METHOD_UNAVAILABLE' && snapshot($u) === $before, 'rail paused between quote and confirm: METHOD_UNAVAILABLE, nothing held');
    ok(refusal(fn() => q($u, $w, 100000000))[0] === 'METHOD_UNAVAILABLE', 'quote on a paused rail refused');
    P::set('payout_methods', ['GCash' => true, 'Maya' => true, 'PayPal' => true, 'TON' => true], 'test', 'rail back');
    $qt = q($u, $w, 100000000);
    W::save($u, ['id' => $w, 'method' => 'GCash', 'account' => '09179999999', 'name' => 'Synthetic Player']); $before = snapshot($u);
    ok(refusal(fn() => W::confirm($u, $qt['id']))[0] === 'QUOTE_STALE' && snapshot($u) === $before, 'destination edited after the quote: QUOTE_STALE, nothing held');
    $qt = q($u, $w, 100000000); W::remove($u, $w);
    ok(refusal(fn() => W::confirm($u, $qt['id']))[0] === 'QUOTE_STALE', 'destination removed after the quote: QUOTE_STALE');
    $w = W::save($u, ['method' => 'GCash', 'account' => '09178888888', 'name' => 'Synthetic Player'])['id'];
    $qt = q($u, $w, 100000000);
    P::set('withdraw_fee', ['percent' => 12, 'min_php' => 0], 'test', 'fee change for test'); $before = snapshot($u);
    ok(refusal(fn() => W::confirm($u, $qt['id']))[0] === 'QUOTE_STALE' && snapshot($u) === $before, 'fee changed after the quote: QUOTE_STALE, nothing held');
    ok(q($u, $w, 100000000)['details']['fee_minor'] === 720, 'a new quote shows the new 12% fee (₱7.20)');
    P::set('withdraw_fee', ['percent' => 10, 'min_php' => 0], 'test', 'fee restored');
    $qt = q($u, $w, 100000000);
    $cat = R::defaults(); foreach ($cat['categories'] as &$c) if ($c['id'] === 'cash') $c['active'] = false; unset($c);
    R::saveCatalog($cat, 'test', 'cash paused for test'); $before = snapshot($u);
    ok(refusal(fn() => W::confirm($u, $qt['id']))[0] === 'CASH_PAUSED' && snapshot($u) === $before, 'cash paused between quote and confirm: CASH_PAUSED, nothing held');
    $cat = R::defaults(); foreach ($cat['options'] as &$o) if ($o['id'] === 'cash-1') $o['active'] = false; unset($o);
    R::saveCatalog($cat, 'test', '$1 disabled for test');
    ok(refusal(fn() => W::confirm($u, $qt['id']))[0] === 'QUOTE_STALE' && refusal(fn() => q($u, $w, 100000000))[0] === 'AMOUNT_UNAVAILABLE', 'disabled $1 amount: stale quote refused and no new quote');
    R::saveCatalog(R::defaults(), 'test', 'catalog restored');
    ok(W::confirm($u, $qt['id'])['status'] === 'requested', 'the same quote confirms once the offer is back (still valid, nothing changed for the player)');

    head('Receipt email before the first quote');
    require_once dirname(__DIR__, 2) . '/shared/account-recovery.php';
    ok(RecoveryService::startsCashout('quote', ['kind' => 'withdraw']) && !RecoveryService::startsCashout('quote', ['kind' => 'convert']) && !RecoveryService::startsCashout('quote.confirm', []), 'withdrawal quotes start a cash-out; conversions and confirmations do not');
    [$u, $w] = player(200000000);
    $code = static function (callable $f): string { try { $f(); return 'accepted'; } catch (\WzrError $e) { return $e->getMessage(); } };
    ok($code(fn() => RecoveryService::needEmail($u, [])) === 'RECEIPT_EMAIL_REQUIRED', 'missing email: RECEIPT_EMAIL_REQUIRED before any quote');
    ok($code(fn() => RecoveryService::needEmail($u, ['receipt_email' => 'not-an-email'])) === 'EMAIL_INVALID', 'malformed email refused');
    ok($code(fn() => RecoveryService::needEmail($u, ['receipt_email' => 'player@gmial.com'])) === 'EMAIL_TYPO', 'a likely typo asks for confirmation (declined until confirmed)');
    ok(count_rows('pe_quotes', $u) === 0 && \wzrSavedEmail('paldearn', $u) === '', 'nothing saved or quoted while the email is refused');
    ok($code(fn() => RecoveryService::needEmail($u, ['receipt_email' => 'player@gmial.com', 'receipt_email_ok' => true])) === 'accepted', 'confirmed address accepted');
    $qt = q($u, $w, 200000000); $r = W::confirm($u, $qt['id']);
    $first = RecoveryService::afterCashout($u, 'quote.confirm', $r);
    $again = RecoveryService::afterCashout($u, 'quote.confirm', W::confirm($u, $qt['id']));
    $mails = (int) DB::one("SELECT COUNT(*) n FROM waiz_email_tx WHERE ref=?", ['receipt:paldearn:' . $r['withdrawal']])['n'];
    ok(isset($first['receipt']['to']) && $mails === 1, 'retry after a committed confirmation queues exactly one receipt');
    ok(!str_contains(json_encode($first), 'gmial.com') || str_contains($first['receipt']['to'], '•'), 'the answer shows only the masked address');

    head('Replays, concurrency and interrupted sessions (two independent connections)');
    [$u, $w] = player(200000000);
    $qt = q($u, $w, 200000000);
    $a = W::confirm($u, $qt['id']); $b = W::confirm($u, $qt['id']);
    ok($a === $b && snapshot($u)['withdrawals'] === 1 && snapshot($u)['redeem'] === 1 && abs(waizAllowanceUsedPhp(DB::get(), 'paldearn', $u, waizAllowanceWeekStart()) - 108) < 0.001, 'replay after a lost response returns the original, one hold, usage counted once');

    [$u, $w] = player(400000000);
    $qa = q($u, $w, 200000000); $qb = q($u, $w, 200000000);
    $res = race([[$u, $qa['id']], [$u, $qb['id']]]);
    $okCount = count(array_filter($res, fn($x) => $x['ok']));
    $other = array_values(array_filter($res, fn($x) => !$x['ok']))[0] ?? [];
    ok($okCount === 1 && ($other['reason'] ?? '') === 'WEEKLY_LIMIT', 'two tabs confirm two $2 quotes at once: one hold, the other WEEKLY_LIMIT (' . json_encode(array_column($res, 'reason')) . ')');
    ok(snapshot($u)['withdrawals'] === 1 && L::balances($u)['blue'] === 200000000, 'balance 200 Blue left, one withdrawal');

    [$u, $w] = player(200000000);
    $qa = q($u, $w, 200000000);
    $res = race([[$u, $qa['id']], [$u, $qa['id']]]);
    ok($res[0]['ok'] && $res[1]['ok'] && $res[0]['result'] === $res[1]['result'] && snapshot($u)['withdrawals'] === 1, 'web and Telegram confirm the same quote at once: same result, one effect');

    [$u, $w] = player(100000000);
    $qa = q($u, $w, 100000000); $qb = q($u, $w, 100000000);
    $res = race([[$u, $qa['id']], [$u, $qb['id']]]);
    $other = array_values(array_filter($res, fn($x) => !$x['ok']))[0] ?? [];
    ok(count(array_filter($res, fn($x) => $x['ok'])) === 1 && ($other['reason'] ?? '') === 'INSUFFICIENT_BALANCE' && L::balances($u)['blue'] === 0 && snapshot($u)['withdrawals'] === 1, 'two $1 quotes on exactly 100 Blue at once: one hold, the other INSUFFICIENT_BALANCE, never negative');

    [$u, $w] = player(200000000);
    $qt = q($u, $w, 200000000); $before = snapshot($u);
    DB::get()->exec("CREATE TRIGGER pe_test_fail BEFORE INSERT ON pe_withdrawals_v2 FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'synthetic failure after the ledger hold'");
    [$why] = refusal(fn() => W::confirm($u, $qt['id']));
    DB::get()->exec('DROP TRIGGER pe_test_fail');
    ok($why === 'PDOException' && snapshot($u) === $before && DB::one('SELECT used_at FROM pe_quotes WHERE id=?', [$qt['id']])['used_at'] === null, 'failure after the hold rolls everything back: no hold, no redeem row, quote still unused');
    ok(W::confirm($u, $qt['id'])['status'] === 'requested' && snapshot($u)['withdrawals'] === 1, 'retrying the same quote then succeeds once');

    [$u, $w] = player(200000000);
    $r = W::confirm($u, q($u, $w, 200000000)['id']);
    $id = (int) DB::one('SELECT id FROM pe_withdrawals_v2 WHERE public_id=?', [$r['withdrawal']])['id'];
    W::transition($id, 'rejected', '', 'Synthetic review: rejected', 'test');
    ok(L::balances($u)['blue'] === 200000000 && (int) DB::one("SELECT balance FROM pe_accounts WHERE owner=?", ['hold:' . $r['withdrawal']])['balance'] === 0 && W::allowanceState($u)['left_php'] == 120, 'rejection releases the hold once and gives the week back');
    ok(refusal(fn() => W::transition($id, 'rejected', '', 'Synthetic review: again', 'test'))[1] === 'This withdrawal cannot move to that status.' && L::balances($u)['blue'] === 200000000, 'a second rejection cannot refund twice');

    [$u, $w] = player(100000000);
    $r = W::confirm($u, q($u, $w, 100000000)['id']);
    $id = (int) DB::one('SELECT id FROM pe_withdrawals_v2 WHERE public_id=?', [$r['withdrawal']])['id'];
    $paidBefore = (int) (DB::one("SELECT balance FROM pe_accounts WHERE owner='system:paid' AND asset='blue'")['balance'] ?? 0);
    foreach (['under_review', 'approved', 'processing'] as $st) W::transition($id, $st, '', 'Synthetic review step', 'test');
    ok(L::balances($u)['blue'] === 0 && (int) DB::one("SELECT balance FROM pe_accounts WHERE owner=?", ['hold:' . $r['withdrawal']])['balance'] === 100000000, 'review, approval and processing move no Blue: still one 100 Blue hold');
    ok(refusal(fn() => W::transition($id, 'paid', 'pending', 'Synthetic payout', 'test'))[1] === 'An actual payment reference is required.', 'paid needs a real payment reference');
    W::transition($id, 'paid', 'SYNTH-REF-0001', 'Synthetic payout recorded', 'test');
    ok(L::balances($u)['blue'] === 0 && (int) DB::one("SELECT balance FROM pe_accounts WHERE owner=?", ['hold:' . $r['withdrawal']])['balance'] === 0
       && (int) DB::one("SELECT balance FROM pe_accounts WHERE owner='system:paid' AND asset='blue'")['balance'] === $paidBefore + 100000000, 'paid: the hold moves once to paid, no second debit of the player');
    ok(refusal(fn() => W::transition($id, 'paid', 'SYNTH-REF-0002', 'Synthetic payout again', 'test'))[1] === 'This withdrawal cannot move to that status.', 'a paid withdrawal cannot be paid twice');
    ok(abs(waizAllowanceUsedPhp(DB::get(), 'paldearn', $u, waizAllowanceWeekStart()) - 54) < 0.001 && (string) DB::one('SELECT status FROM pe_redeem WHERE id=(SELECT redeem_id FROM pe_withdrawals_v2 WHERE id=?)', [$id])['status'] === 'success', 'a paid ₱54 still counts this week; the Redeem Center row says success');

    head('Weekly history (Asia/Manila)');
    ok(waizAllowanceWeekStart(strtotime('2026-12-13 23:59:59 +08:00')) === strtotime('2026-12-07 00:00:00 +08:00') && waizAllowanceWeekStart(strtotime('2026-12-14 00:00:00 +08:00')) === strtotime('2026-12-14 00:00:00 +08:00'), 'Sunday 23:59:59 belongs to the old week, Monday 00:00 starts a new one');
    [$u, $w] = player(0);
    $ws = waizAllowanceWeekStart(); $stamp = fn(int $t) => waizAllowanceStamp($t, 'utc');
    v2row($u, 1800000000, 'requested', $stamp($ws - 1));          // last week: not counted
    v2row($u, 900000000, 'requested', $stamp($ws));              // ₱54 this week
    v2row($u, 900000000, 'paid', $stamp($ws + 60));               // ₱54 paid this week
    v2row($u, 900000000, 'cancelled', $stamp($ws + 120));         // not counted
    v2row($u, 900000000, 'rejected', $stamp($ws + 180));          // not counted
    v2row($u, 900000000, 'refunded', $stamp($ws + 240));          // not counted
    used($u, '10.00', 'pending'); used($u, '7.00', 'declined');  // legacy: ₱10 counted, declined not
    DB::run("INSERT INTO pe_redeem(user_id,points,pesos,method,acc_name,acc_number,status,created_at) VALUES(?,0,54.00,'GCash','S','••','pending',UTC_TIMESTAMP())", [$u]);
    v2row($u, 900000000, 'requested', $stamp(time()), (int) DB::get()->lastInsertId());   // v2 + its linked pe_redeem: counted once (₱54)
    ok(abs(waizAllowanceUsedPhp(DB::get(), 'paldearn', $u, $ws) - (54 + 54 + 10 + 54)) < 0.001, 'counts this week once: ₱172 (queued, paid, legacy and one linked pair), not last week, cancelled, rejected, refunded or declined');

    head('Qualified friends');
    [$u, $w] = player(400000000);
    for ($i = 0; $i < 3; $i++) { [$f] = player(0); DB::run("INSERT INTO pe_referrals(invitee_id,inviter_id,qualified,qualified_at,created_at,guard) VALUES(?,?,1,UTC_TIMESTAMP(),UTC_TIMESTAMP(),'ok')", [$f, $u]); }
    ok(W::allowanceState($u)['limit_php'] == 180 && W::allowanceState($u)['friends'] === 3, 'three qualified friends: ₱120 + 3 × ₱20 = ₱180');

    head('Saved settings: weekly allowance migration');
    $plan = PayoutPolicy::plan();
    ok($plan['allowance']['state'] === 'default_applies' && $plan['catalog']['state'] !== 'update', 'no saved allowance: the ₱120 default already applies');
    P::set('weekly_allowance', ['base_php' => 60, 'per_friend_php' => 20, 'max_php' => 600, 'friend_days' => 30], 'test', 'old saved ₱60 policy');
    ok(W::allowanceConfig()['base_php'] == 60, 'an existing saved ₱60 row is still honoured until migrated');
    $plan = PayoutPolicy::plan();
    ok($plan['allowance']['state'] === 'update' && $plan['allowance']['proposed']['base_php'] === 120 && $plan['allowance']['proposed']['per_friend_php'] === 20, 'dry run proposes ₱60 → ₱120 and keeps the other fields');
    $res = PayoutPolicy::apply('test', 'approved payout policy', ['allowance' => $plan['allowance']['live_id']]);
    ok($res['allowance']['state'] === 'applied' && W::allowanceConfig()['base_php'] == 120 && (int) DB::one("SELECT COUNT(*) n FROM pe_audit_v2 WHERE action='payout-policy:apply'")['n'] >= 1, 'apply writes one audited version, ₱120 live');
    $rows = (int) DB::one("SELECT COUNT(*) n FROM pe_config_v2 WHERE scope='weekly_allowance'")['n'];
    ok(PayoutPolicy::apply('test', 'second run')['allowance']['state'] === 'already_applied' && (int) DB::one("SELECT COUNT(*) n FROM pe_config_v2 WHERE scope='weekly_allowance'")['n'] === $rows, 'second run changes nothing');
    $res = PayoutPolicy::rollback('test', 'rollback drill');
    ok($res['allowance']['state'] === 'rolled_back' && W::allowanceConfig()['base_php'] == 60, 'rollback restores the exact previous ₱60 row');
    PayoutPolicy::apply('test', 're-apply after drill');
    P::set('weekly_allowance', ['base_php' => 150], 'test', 'higher custom');
    ok(PayoutPolicy::plan()['allowance']['state'] === 'kept_higher' && W::allowanceConfig()['base_php'] == 150, 'a higher saved base is never lowered');
    P::set('weekly_allowance', ['base_php' => 80], 'test', 'custom');
    ok(PayoutPolicy::plan()['allowance']['conflict'] === 'custom_base', 'a custom ₱80 base is reported, not changed');
    P::set('weekly_allowance', ['base_php' => 60, 'max_php' => 100], 'test', 'cap under 120');
    ok(PayoutPolicy::plan()['allowance']['conflict'] === 'cap_below_new_base', 'a positive cap under ₱120 is flagged');
    P::set('weekly_allowance', ['per_friend_php' => 25], 'test', 'partial');
    ok(PayoutPolicy::plan()['allowance']['state'] === 'default_applies' && W::allowanceConfig()['base_php'] == 120 && W::allowanceConfig()['per_friend_php'] == 25, 'a partial row takes the ₱120 base and keeps its own friend bonus');
    P::set('weekly_allowance', ['base_php' => 60], 'test', 'moved');
    $stale = PayoutPolicy::plan(); P::set('weekly_allowance', ['base_php' => 60, 'max_php' => 600], 'test', 'moved again');
    ok(PayoutPolicy::apply('test', 'stale plan', ['allowance' => $stale['allowance']['live_id']])['allowance']['state'] === 'changed_since_plan', 'apply refuses when the row changed after the dry run');
    P::set('weekly_allowance', ['base_php' => 120], 'test', 'tidy up after the cases');

    head('Saved settings: catalog migration');
    $old = R::defaults(); $old['options'] = array_values(array_filter($old['options'], fn($o) => $o['id'] !== 'cash-1'));
    array_unshift($old['options'], ['id' => 'promo-x', 'cat' => 'cash', 'blue' => 300, 'usd' => 3, 'label' => 'Promo $3', 'icon' => 'wallet', 'active' => false]);
    R::saveCatalog($old, 'test', 'operator catalog without $1');
    $savedText = (string) DB::one("SELECT payload FROM pe_config_v2 WHERE scope='redeem_catalog' ORDER BY id DESC LIMIT 1")['payload'];
    ok(!in_array(100000000, R::cashAmounts(), true), 'a saved catalog without $1 keeps refusing $1 until migrated');
    $plan = PayoutPolicy::plan();
    ok($plan['catalog']['state'] === 'update', 'dry run proposes adding cash-1');
    PayoutPolicy::apply('test', 'add $1 option', ['catalog' => $plan['catalog']['live_id']]);
    $ids = array_column(R::catalog()['options'], 'id');
    ok(in_array(100000000, R::cashAmounts(), true) && in_array(200000000, R::cashAmounts(), true), '$1 and $2 both offered after the migration');
    ok($ids[0] === 'cash-1' && $ids[1] === 'promo-x' && count($ids) === count($old['options']) + 1 && R::option('promo-x')['active'] === false, 'cash-1 sits before the first cash row; custom rows, order and paused states kept');
    ok(PayoutPolicy::plan()['catalog']['state'] === 'already_applied', 'second run: already applied');
    PayoutPolicy::rollback('test', 'catalog rollback drill');
    ok((string) DB::one("SELECT payload FROM pe_config_v2 WHERE scope='redeem_catalog' ORDER BY id DESC LIMIT 1")['payload'] === $savedText && !in_array(100000000, R::cashAmounts(), true), 'rollback restores the byte-identical previous catalog');
    $c1 = $old; array_unshift($c1['options'], R::cashOne() + ['active' => false]); $c1['options'][0]['active'] = false;
    R::saveCatalog($c1, 'test', 'disabled cash-1');
    ok(PayoutPolicy::plan()['catalog']['conflict'] === 'cash_1_customized', 'a disabled cash-1 is reported, never duplicated or enabled');
    $c2 = $old; $c2['options'][] = ['id' => 'one-dollar', 'cat' => 'cash', 'blue' => 100, 'usd' => 1, 'label' => 'One', 'icon' => 'wallet', 'active' => true];
    R::saveCatalog($c2, 'test', '$1 under another id');
    ok(PayoutPolicy::plan()['catalog']['conflict'] === 'one_dollar_other_id', 'a $1 row under another id is reported');
    $c3 = $old; foreach ($c3['categories'] as &$c) if ($c['id'] === 'cash') $c['active'] = false; unset($c);
    R::saveCatalog($c3, 'test', 'paused cash');
    ok(PayoutPolicy::plan()['catalog']['conflict'] === 'cash_paused' && R::cashAmounts() === [], 'a paused Cash category stays paused');
    DB::run("INSERT INTO pe_config_v2(scope,payload,actor,reason,created_at) VALUES('redeem_catalog','{\"categories\":[],\"options\":[]}','test','damaged',UTC_TIMESTAMP())");
    $p = PayoutPolicy::plan(); $n = (int) DB::one("SELECT COUNT(*) n FROM pe_config_v2 WHERE scope='redeem_catalog'")['n'];
    PayoutPolicy::apply('test', 'must not overwrite damage');
    ok($p['catalog']['conflict'] === 'invalid_saved_catalog' && (int) DB::one("SELECT COUNT(*) n FROM pe_config_v2 WHERE scope='redeem_catalog'")['n'] === $n, 'a damaged catalog is reported and never overwritten with defaults');
} catch (Throwable $e) {
    $fail++;
    echo "\n  FAIL unexpected " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    @unlink($keyFile);
    if (!in_array('--keep', $argv, true)) { $root->exec("DROP DATABASE `$dbName`"); echo "\nDropped $dbName.\n"; }
}
echo "\n" . ($fail ? 'FAIL' : 'PASS') . " · $pass passed · $fail failed\n";
exit($fail ? 1 : 0);

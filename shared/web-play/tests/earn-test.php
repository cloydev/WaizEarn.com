<?php
declare(strict_types=1);
/**
 * Browser earning (2026-12-16) — integration suite for shared/web-play/earn.php and the three apps' browser engines
 * (Learnify, Hearnify, Pald Earn) on the local MariaDB, with throwaway databases only:
 *
 *   wzt_main_<run>  the shared identity + Learnify/platform database (structure cloned from the local copy, plus its
 *                   settings rows and the quiz bank)
 *   wzt_hf_<run>    Hearnify (structure + settings rows)       wzt_pe_<run>  Pald Earn (built by its own migrations)
 *
 * Synthetic people and players only, a fake clock, a recording Telegram transport: Telegram, Google and Monetag are never
 * contacted and no live database is ever named. Every database is dropped at the end (--keep keeps them).
 *
 *   php shared/web-play/tests/earn-test.php [--app=learnify|hearnify|paldearn] [--keep]
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

const SRC_MAIN = 'u450699559_waiz_ding';
const SRC_HF = 'u450699559_db_hearnify';
const PHP_BIN = PHP_BINARY;

$o = getopt('', ['app:', 'run:', 'child', 'keep', 'claim:', 'player:', 'now:', 'at:']);
$apps = isset($o['app']) ? [(string) $o['app']] : ['paldearn', 'learnify', 'hearnify'];
foreach ($apps as $a) if (!in_array($a, ['learnify', 'hearnify', 'paldearn'], true)) { fwrite(STDERR, "Unknown app.\n"); exit(2); }

function rootPdo(): PDO
{
    return new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
}

/** Copies every base table's structure (and the listed tables' rows) from $src to a new database $dst. */
function cloneDb(PDO $r, string $src, string $dst, string $rowsLike): void
{
    $r->exec("CREATE DATABASE `$dst` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $q = $r->prepare("SELECT TABLE_NAME, TABLE_ROWS FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'");
    $q->execute([$src]);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $t) {
        $n = $t['TABLE_NAME'];
        $r->exec("CREATE TABLE `$dst`.`$n` LIKE `$src`.`$n`");
        if (preg_match($rowsLike, $n)) $r->exec("INSERT INTO `$dst`.`$n` SELECT * FROM `$src`.`$n`");
    }
}

// ------------------------------------------------------------------------------------------------------------ parent
if (!isset($o['child'])) {
    $run = bin2hex(random_bytes(4));
    $dbs = ['main' => 'wzt_main_' . $run, 'hf' => 'wzt_hf_' . $run, 'pe' => 'wzt_pe_' . $run];
    $r = rootPdo();
    $t0 = microtime(true);
    try {
        // Rows: the quiz bank, the app list and the settings/config tables (economy, ad limits), nothing about people.
        cloneDb($r, SRC_MAIN, $dbs['main'], '/^(quiz_questions|wh_apps)$|settings|config/');
        if (in_array('hearnify', $apps, true)) cloneDb($r, SRC_HF, $dbs['hf'], '/settings|config/');
        if (in_array('paldearn', $apps, true)) $r->exec("CREATE DATABASE `{$dbs['pe']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        printf("Throwaway databases ready (%.1f s)\n", microtime(true) - $t0);
        $fail = 0;
        foreach ($apps as $app) {
            echo "\n=== $app ===\n";
            passthru(escapeshellarg(PHP_BIN) . ' ' . escapeshellarg(__FILE__) . ' --child --app=' . $app . ' --run=' . $run, $code);
            if ($code !== 0) $fail++;
        }
        echo "\n" . ($fail ? "FAILED in $fail app(s)\n" : "ALL APPS PASSED\n");
    } finally {
        if (!isset($o['keep'])) foreach ($dbs as $d) $r->exec("DROP DATABASE IF EXISTS `$d`");
        else echo "Kept: " . implode(', ', $dbs) . "\n";
    }
    exit($fail ?? 1);
}

// ------------------------------------------------------------------------------------------------------------- child
$app = $apps[0];
$run = (string) ($o['run'] ?? '');
if (!preg_match('/^[a-f0-9]{8}$/D', $run)) { fwrite(STDERR, "Bad run.\n"); exit(2); }
$MAIN = 'wzt_main_' . $run;
// Every database name the apps could pick points at the throwaway main database on this machine.
foreach (['DB_LOCAL_HOST' => '127.0.0.1', 'DB_LOCAL_NAME' => $MAIN, 'DB_LOCAL_USER' => 'root', 'DB_LOCAL_PASS' => '', 'DB_HOST' => '127.0.0.1', 'DB_FALLBACK_HOST' => '127.0.0.1',
          'DB_NAME' => $MAIN, 'DB_USER' => 'root', 'DB_PASS' => '', 'MINI_DB_NAME' => $MAIN, 'MINI_DB_USER' => 'root', 'MINI_DB_PASS' => '', 'MINI_DB_HOST' => '127.0.0.1',
          'LEGACY_DB_NAME' => $MAIN, 'LEGACY_DB_USER' => 'root', 'LEGACY_DB_PASS' => '', 'LEGACY_DB_LOCAL_NAME' => $MAIN, 'LEGACY_DB_HOST' => '127.0.0.1'] as $k => $v) define($k, $v);
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$GLOBALS['waiz_web_now'] = isset($o['now']) ? (int) $o['now'] : 1797408000;   // a fixed Wednesday, 2026-12-16 16:00 Manila
$GLOBALS['waiz_web_now_ms'] = $GLOBALS['waiz_web_now'] * 1000;
$GLOBALS['waiz_web_bot_transport'] = static fn(string $m, array $p): array => ['ok' => true, 'result' => true];
$GLOBALS['pald_bot_transport'] = static fn(string $m, array $p, string $photo = ''): array => ['ok' => true, 'result' => ['message_id' => 1]];

if ($app === 'hearnify') {
    foreach (['HEARNIFY_DB_HOST' => '127.0.0.1', 'HEARNIFY_DB_PORT' => '3306', 'HEARNIFY_DB_NAME' => 'wzt_hf_' . $run, 'HEARNIFY_DB_USER' => 'root'] as $k => $v) putenv("$k=$v");
}
if ($app === 'paldearn') {
    $cfg = require dirname(__DIR__, 3) . '/paldearn/config/app.php';
    $cfg['dsn'] = 'mysql:host=127.0.0.1;port=3306;dbname=wzt_pe_' . $run . ';charset=utf8mb4';
    $cfg['user'] = 'root';
    $cfg['pass'] = '';
    $cfg['auto_migrate'] = true;
    $cfg['bot_token'] = '';
    $GLOBALS['pald_config'] = $cfg;
}
if ($app === 'learnify') require_once dirname(__DIR__, 3) . '/learnify/functions.php';

$GLOBALS['waiz_web_settings_override'][$app] = ['mode' => 'on', 'direct_links' => ['https://sponsor.example.test/go?z=1', 'https://sponsor.example.test/go?z=2'],
    'dwell_seconds' => 5, 'cooldown_seconds' => 0, 'daily_claims' => 100, 'reward_percent' => 200, 'funding_percent' => 110, 'guard_adblock' => true, 'guard_brave' => true];

require_once dirname(__DIR__) . '/router.php';

$pass = 0; $failed = 0;
function ok(bool $c, string $what): void { global $pass, $failed; if ($c) { $pass++; if (getenv('WAIZ_TEST_VERBOSE')) echo "  ok: $what\n"; } else { $failed++; echo "  FAIL: $what\n"; } }
function expectErr(callable $fn, string $code, string $what): void
{
    try { $fn(); ok(false, "$what (expected $code, got success)"); }
    catch (WaizWebError $e) { ok($e->reason === $code, "$what (expected $code, got {$e->reason}: {$e->getMessage()})"); }
    catch (Throwable $e) { ok(false, "$what (expected $code, got " . get_class($e) . ': ' . $e->getMessage() . ')'); }
}
function tick(int $s): void { $GLOBALS['waiz_web_now'] += $s; $GLOBALS['waiz_web_now_ms'] += $s * 1000; }

$a = waizWebApp($app);
/** @var WaizWebEarn $earn */
$earn = $a['earn'];
$adapter = $a['adapter'];
if (isset($o['claim'])) {
    // A concurrency worker: one claim of one ticket at the parent's clock, started at the same instant as the others.
    if (isset($o['at'])) time_sleep_until((float) $o['at']);
    try { $c = $earn->claim((int) $o['player'], (string) $o['claim']); echo $c['repeat'] ? 'REPEAT' : 'PAID ' . (int) ($c['paid'][$earn->cashAsset()] ?? 0); }
    catch (WaizWebError $e) { echo 'ERR ' . $e->reason; }
    catch (Throwable $e) { echo 'FAIL ' . get_class($e) . ': ' . $e->getMessage(); }
    exit(0);
}
$main = waizWebDb();
ok($main->query('SELECT DATABASE()')->fetchColumn() === $MAIN, 'the identity store is the throwaway main database');
ok($earn->db()->query('SELECT DATABASE()')->fetchColumn() === ($app === 'learnify' ? $MAIN : ($app === 'hearnify' ? 'wzt_hf_' : 'wzt_pe_') . $run), 'the app database is its throwaway database');

/** A person signed in with Google, with a session (as waizWebSignInGoogle leaves it). */
function person(string $tag): array
{
    $db = waizWebDb();
    $now = waizWebNow();
    $db->prepare('INSERT INTO waiz_web_principals (issuer, subject, email, email_verified, name, created_at, last_login_at) VALUES (?, ?, ?, 1, ?, ?, ?)')
       ->execute(['https://accounts.google.com', 'sub-' . $tag . '-' . bin2hex(random_bytes(4)), $tag . '@example.test', 'Tester ' . ucfirst($tag) . ' Person', $now, $now]);
    return waizWebCreateSession((int) $db->lastInsertId(), $GLOBALS['app']);
}

// Raw balance in the cash asset's smallest unit.
$cash = $earn->cashAsset();
$raw = static function (int $player) use ($app, $earn): int {
    $db = $earn->db();
    return match ($app) {
        'paldearn' => (int) \PaldEarn\LedgerService::balances($player)['points'],
        'learnify' => (int) round((float) $db->query('SELECT waiz_cash FROM users WHERE id = ' . $player)->fetchColumn() * 100),
        'hearnify' => (int) round((float) $db->query('SELECT cash_balance FROM hf_users WHERE id = ' . $player)->fetchColumn() * 10000),
    };
};

// ---------------------------------------------------------------------------------------------------- start / identity
$s1 = person('alpha');
$st1 = waizWebStartInBrowser($s1, $adapter);
$p1 = (int) $st1['player_id'];
ok($p1 > 0 && $st1['created'] === true, 'Start in browser creates the player');
ok(waizWebStartInBrowser($s1, $adapter)['player_id'] === $p1, 'Start in browser again returns the same player');
if ($app !== 'learnify') {
    $tg = (int) $earn->db()->query($app === 'paldearn' ? "SELECT tg_id FROM pe_users WHERE id = $p1" : "SELECT telegram_id FROM hf_users WHERE id = $p1")->fetchColumn();
    ok($tg === waizWebSentinel((int) $s1['principal_id']) && waizWebIsSentinel($tg), 'a browser-only player carries the reserved Telegram ID');
    ok($adapter->findTelegramPlayer(abs($tg)) === null, 'the reserved ID never matches a Telegram lookup');
} else {
    ok($earn->db()->query("SELECT telegram_id FROM users WHERE id = $p1")->fetchColumn() === null, 'a browser-only Learnify player has no Telegram ID');
    $sub = (string) $main->query('SELECT subject FROM waiz_web_principals WHERE id = ' . (int) $s1['principal_id'])->fetchColumn();
    ok($earn->db()->query("SELECT google_id FROM users WHERE id = $p1")->fetchColumn() === $sub, 'the Learnify account carries the Google subject');
}
ok($adapter->hasProgress($p1) === false, 'a new browser player has no progress');

// ------------------------------------------------------------------------------------------------------- the guard
$earn->schema();
$st = $earn->state($p1);
ok($st['available'] === true && $st['sponsor'] === null && $st['guard']['ok'] === false, 'no ticket before the ad-blocker check passes');
$earn->guardReport($p1, false, 'blocked');
ok($earn->state($p1)['sponsor'] === null, 'a failed check hands out no ticket');
$earn->guardReport($p1, true, 'ok');
$st = $earn->state($p1);
ok(is_array($st['sponsor']) && preg_match('/^[a-f0-9]{32}$/D', $st['sponsor']['id']) === 1 && str_starts_with($st['sponsor']['url'], 'https://sponsor.example.test/'), 'a passed check hands out a sponsor ticket');
ok($earn->state($p1)['sponsor']['id'] === $st['sponsor']['id'], 'the open ticket is reused, not multiplied');

// 2× rewards (owner 2026-12-17), funding kept at the Watch Value + 10 %.
$d = waizWebDefaults();
ok($d['reward_percent'] === 200 && $d['funding_percent'] === 110, 'defaults: rewards 200 % of the Mini App, funding 110 % of the Watch Value');
$n = waizWebNormalizeSettings(['bonus_percent' => 10] + $d);
ok($n['reward_percent'] === 200 && !array_key_exists('bonus_percent', $n), 'a row saved before 2× (bonus_percent 10) gets 2× and loses the old field');
$n = waizWebNormalizeSettings(['reward_percent' => 500, 'funding_percent' => 900] + $d);
ok($n['reward_percent'] === 200 && $n['funding_percent'] === 200, 'rewards are capped at 2× and funding at 200 %');
$n = waizWebNormalizeSettings(['reward_percent' => 20, 'funding_percent' => 1] + $d);
ok($n['reward_percent'] === 100 && $n['funding_percent'] === 50, 'rewards never fall below the Mini App, funding never below 50 %');
ok($st['reward_pct'] === 200 && $st['boost'] === 100, 'the screens are told 2× (reward_pct 200, boost +100 %)');
$base = (new ReflectionMethod($earn, 'adRewardExact'))->invoke($earn, $p1, 0, true);
ok($base > 0 && abs($st['per_claim'][$cash] - round($base * 2, 4)) < 0.0001, 'the Earn screen shows twice the Mini App per-ad reward (' . round($base, 4) . ' → ' . $st['per_claim'][$cash] . ')');
ok(abs($st['cycle']['per_ad_usd'] - round($earn->adValueNano() * 1.1 / 1e9, 8)) < 1e-9, 'the funding per ad stays the Watch Value × 1.10, not × 2');
$maxBonus = $earn->activity()->reward($earn->activity()->maxScore(), 1, $earn->settings()['activity']);
$shown = $st['activity']['max_reward'];
ok(!array_diff_key($shown, array_filter($maxBonus)) && !array_filter(array_map(fn($a) => abs(($shown[$a] ?? 0) - $maxBonus[$a] * 1.1) > 0.01, array_keys(array_filter($maxBonus)))), 'a round bonus is shown × 1.10, not × 2 (' . json_encode($shown) . ')');

// ------------------------------------------------------------------------------------------------- one sponsor claim
$t = $st['sponsor']['id'];
expectErr(fn() => $earn->claim($p1, $t), 'NOT_OPENED', 'a claim before the sponsor was opened');
$o1 = $earn->opened($p1, $t);
ok($o1['ready_in'] === 5, 'opening starts the dwell time on the server clock');
expectErr(fn() => $earn->claim($p1, $t), 'TOO_SOON', 'a claim before the dwell time');
tick(5);
$b0 = $raw($p1);
$c1 = $earn->claim($p1, $t);
$b1 = $raw($p1);
ok(($c1['paid'][$cash] ?? 0) > 0 && $c1['repeat'] === false, 'the claim pays the per-ad reward (' . json_encode($c1['paid']) . ')');
ok($b1 - $b0 === (int) $c1['paid'][$cash], 'the balance grew by exactly what was paid');
$c1b = $earn->claim($p1, $t);
ok($c1b['repeat'] === true && $raw($p1) === $b1 && $c1b['claim_id'] === $c1['claim_id'], 'claiming the same ticket again pays nothing more');
expectErr(fn() => $earn->opened($p1, $t), 'TICKET_EXPIRED', 'a used ticket cannot be opened again');
expectErr(fn() => $earn->claim($p1, str_repeat('a', 32)), 'TICKET_EXPIRED', 'an unknown ticket');
expectErr(fn() => $earn->claim($p1, '../../etc'), 'TICKET_EXPIRED', 'a malformed ticket');
$value = (int) $earn->db()->query('SELECT value_nano FROM waiz_web_claims WHERE id = ' . (int) $c1['claim_id'])->fetchColumn();
ok($value === intdiv($earn->adValueNano() * 110, 100) && $value > 0, 'the claim is funded at the Watch Value × 1.10, not × 2 (' . $value . ' nano)');
if ($app === 'paldearn') ok((int) $c1['paid']['points'] === 50, 'Pald Earn: 25 Points × 2 → 50');

// Another person cannot use this person's ticket.
$s2 = person('bravo');
$p2 = (int) waizWebStartInBrowser($s2, $adapter)['player_id'];
$earn->guardReport($p2, true, 'ok');
$t2 = $earn->state($p2)['sponsor']['id'];
expectErr(fn() => $earn->opened($p1, $t2), 'TICKET_EXPIRED', "opening someone else's ticket");
$earn->opened($p2, $t2);
tick(5);
expectErr(fn() => $earn->claim($p1, $t2), 'TICKET_EXPIRED', "claiming someone else's ticket");

// Sponsors 2–5. Claims 4–5 run at 110 % so the carry is still proven (Pald Earn: 27.5 → 27, then 28).
$sum = (int) $c1['paid'][$cash];
for ($i = 2; $i <= 5; $i++) {
    if ($i === 4) $GLOBALS['waiz_web_settings_override'][$app]['reward_percent'] = 110;
    $tk = $earn->state($p1)['sponsor']['id'];
    $earn->opened($p1, $tk);
    tick(5);
    $c = $earn->claim($p1, $tk);
    $sum += (int) ($c['paid'][$cash] ?? 0);
    if ($app === 'paldearn' && $i === 2) ok((int) $c['paid']['points'] === 50, 'Pald Earn: every claim at 2× pays 50 (nothing to carry)');
    if ($app === 'paldearn' && $i === 5) ok((int) $c['paid']['points'] === 28, 'Pald Earn: at 110 % the carry pays 28 after 27');
}
$GLOBALS['waiz_web_settings_override'][$app]['reward_percent'] = 200;
if ($app === 'paldearn') ok($sum === 50 + 50 + 50 + 27 + 28, 'Pald Earn: five claims pay exactly 205 Points (3 × 50, then 27.5 + 27.5 carried)');
ok($raw($p1) - $b0 === $sum, 'five claims: the balance grew by exactly their sum');

// ------------------------------------------------------------------------------------------------------- a round
/** Plays one round of the app's activity perfectly (reading the server's secret, as only a test may). */
$play = static function (int $player) use ($earn, $app): array {
    $r = $earn->runStart($player);
    $id = $r['run'];
    $secret = static fn() => json_decode((string) $earn->db()->query('SELECT secret_json FROM waiz_web_runs WHERE id = ' . $earn->db()->quote($id))->fetchColumn(), true);
    $last = [];
    if ($app === 'learnify') {
        $n = $r['total'];
        for ($i = 0; $i < $n; $i++) { tick(2); $last = $earn->dispatch($player, 'run.step', ['run' => $id, 'data' => ['answer' => (int) $secret()['items'][$i]['answer']]]); }
    } elseif ($app === 'hearnify') {
        tick(43);
        $last = $earn->dispatch($player, 'run.step', ['run' => $id, 'data' => ['taps' => $r['beats']]]);
    } else {
        $deck = $secret()['deck'];
        $pos = [];
        foreach ($deck as $k => $sym) $pos[$sym][] = $k;
        foreach ($pos as $pair) { foreach ($pair as $k) { $GLOBALS['waiz_web_now_ms'] += 400; $last = $earn->dispatch($player, 'run.step', ['run' => $id, 'data' => ['card' => $k]]); } }
    }
    return [$id, $last];
};
[$rid, $res] = $play($p1);
ok(($res['finished'] ?? false) === true && (int) ($res['perfect'] ?? 0) === 1, 'a perfect round finishes as perfect (' . json_encode(['score' => $res['score'] ?? null, 'perfect' => $res['perfect'] ?? null]) . ')');
ok(is_array($res['ticket'] ?? null), 'a finished round offers its claim ticket');
expectErr(fn() => $earn->dispatch($p1, 'run.step', ['run' => $rid, 'data' => $app === 'learnify' ? ['answer' => 0] : ($app === 'hearnify' ? ['taps' => []] : ['card' => 0])]), 'ROUND_ENDED', 'a finished round takes no more moves');
$rt = $res['ticket']['id'];
$earn->opened($p1, $rt);
tick(5);
$before = $raw($p1);
$rc = $earn->claim($p1, $rt);
ok($rc['kind'] === 'run' && ($rc['paid'][$cash] ?? 0) > 0, 'the round claim pays the per-ad reward and its bonus (' . json_encode($rc['paid']) . ')');
ok($earn->db()->query('SELECT status FROM waiz_web_runs WHERE id = ' . $earn->db()->quote($rid))->fetchColumn() === 'claimed', 'the round is marked claimed');
ok($earn->claim($p1, $rt)['repeat'] === true, 'the round ticket pays once');
// A forged second ticket for the same round is refused by the unique reference.
$forged = bin2hex(random_bytes(16));
$earn->db()->prepare('INSERT INTO waiz_web_intents (id, app, player_id, slot, link_idx, created_at, opened_at, expires_at) VALUES (?, ?, ?, ?, 0, ?, ?, ?)')
     ->execute([$forged, $app, $p1, 'run:' . $rid, waizWebNow() - 60, waizWebNow() - 30, waizWebNow() + 3600]);
expectErr(fn() => $earn->claim($p1, $forged), 'ALREADY_CLAIMED', 'a second ticket for a claimed round');

// A second round, so the daily round mission is done.
[$rid2, $res2] = $play($p1);
$earn->opened($p1, $res2['ticket']['id']);
tick(5);
$earn->claim($p1, $res2['ticket']['id']);

// ---------------------------------------------------------------------------------------------------------- missions
$view = $earn->state($p1)['missions'];
$byKey = [];
foreach (array_merge($view['day'], $view['week']) as $m) $byKey[$m['key']] = $m;
$sponsorKey = 'sponsor_day';
ok(($byKey[$sponsorKey]['done'] ?? false) === true && is_array($byKey[$sponsorKey]['ticket']), 'the daily sponsor mission is done after 5 sponsors and offers a ticket');
$runKey = array_values(array_filter(array_keys($byKey), fn($k) => $byKey[$k]['metric'] === 'runs' && ($byKey[$k]['target'] ?? 0) === 2))[0] ?? '';
ok($runKey !== '' && $byKey[$runKey]['done'] === true, 'the daily round mission is done after 2 claimed rounds');
$weekly = array_values(array_filter($view['week'], fn($m) => !$m['done']));
ok(count($weekly) >= 1 && $weekly[0]['ticket'] === null, 'an unfinished weekly mission offers no ticket');
$mt = $byKey[$sponsorKey]['ticket']['id'];
$earn->opened($p1, $mt);
tick(5);
$before = $raw($p1);
$mc = $earn->claim($p1, $mt);
$def = $earn->missions()[$sponsorKey]['reward'];
ok($mc['kind'] === 'mission' && count($mc['paid']) >= 1, 'the mission claim pays (' . json_encode($mc['paid']) . ' for ' . json_encode($def) . ')');
foreach ($def as $asset => $n) if ($asset !== $cash) ok(abs(($mc['paid'][$asset] ?? 0) - $n * 1.1) <= 1 || ($app === 'learnify' && $asset === 'points'), "the mission pays its $asset × 1.10 (a bonus follows the funding, not the 2×)");
if ($app === 'paldearn') ok(abs((int) ($mc['paid']['points'] ?? 0) - (50 + 1.1 * (int) $def['points'])) <= 1, 'Pald Earn: the mission claim pays 50 (the ad, × 2) + its ' . $def['points'] . ' Points × 1.10 (' . ($mc['paid']['points'] ?? 0) . ')');
$again = $earn->state($p1)['missions'];
$m2 = array_values(array_filter($again['day'], fn($m) => $m['key'] === $sponsorKey))[0];
ok($m2['claimed'] === true && $m2['ticket'] === null, 'a claimed mission offers no new ticket');
$forged = bin2hex(random_bytes(16));
$earn->db()->prepare('INSERT INTO waiz_web_intents (id, app, player_id, slot, link_idx, created_at, opened_at, expires_at) VALUES (?, ?, ?, ?, 0, ?, ?, ?)')
     ->execute([$forged, $app, $p1, 'mission:' . $sponsorKey . ':' . WaizWebEarn::dayOf(waizWebNow()), waizWebNow() - 60, waizWebNow() - 30, waizWebNow() + 3600]);
expectErr(fn() => $earn->claim($p1, $forged), 'ALREADY_CLAIMED', 'a second ticket for a claimed mission');
$forged2 = bin2hex(random_bytes(16));
$earn->db()->prepare('INSERT INTO waiz_web_intents (id, app, player_id, slot, link_idx, created_at, opened_at, expires_at) VALUES (?, ?, ?, ?, 0, ?, ?, ?)')
     ->execute([$forged2, $app, $p1, 'mission:' . $weekly[0]['key'] . ':' . WaizWebEarn::weekOf(waizWebNow()), waizWebNow() - 60, waizWebNow() - 30, waizWebNow() + 3600]);
expectErr(fn() => $earn->claim($p1, $forged2), 'NOT_FINISHED', 'a forged ticket for an unfinished mission');

// --------------------------------------------------------------------------------------------------- limits
$GLOBALS['waiz_web_settings_override'][$app]['cooldown_seconds'] = 30;
$tk = $earn->state($p1)['sponsor']['id'];
$earn->opened($p1, $tk);
tick(5);
expectErr(fn() => $earn->claim($p1, $tk), 'COOLDOWN', 'a claim inside the cooldown');
tick(30);
$earn->claim($p1, $tk);
$GLOBALS['waiz_web_settings_override'][$app]['cooldown_seconds'] = 0;
$today = $earn->metrics($p1, 'day', WaizWebEarn::dayOf(waizWebNow()))['claims'];
$GLOBALS['waiz_web_settings_override'][$app]['daily_claims'] = $today;
ok($earn->state($p1)['sponsor'] === null && $earn->state($p1)['today']['left'] === 0, 'at the daily limit no ticket is handed out');
$earn->db()->prepare('INSERT INTO waiz_web_intents (id, app, player_id, slot, link_idx, created_at, opened_at, expires_at) VALUES (?, ?, ?, ?, 0, ?, ?, ?)')
     ->execute([$forged3 = bin2hex(random_bytes(16)), $app, $p1, 'sponsor', waizWebNow() - 60, waizWebNow() - 30, waizWebNow() + 3600]);
expectErr(fn() => $earn->claim($p1, $forged3), 'DAILY_LIMIT', 'a claim past the daily limit');
$GLOBALS['waiz_web_settings_override'][$app]['daily_claims'] = 100;
$earn->guardReport($p1, true, 'ok');
tick(WAIZ_WEB_GUARD_TTL + 1);
expectErr(fn() => $earn->claim($p1, $forged3), 'GUARD_REQUIRED', 'a claim after the ad-blocker check expired');
$earn->guardReport($p1, true, 'ok');

// ---------------------------------------------------------------------------------------------------- concurrency
$tk = $earn->state($p1)['sponsor']['id'];
$earn->opened($p1, $tk);
tick(6);
$before = $raw($p1);
$cmd = escapeshellarg(PHP_BIN) . ' ' . escapeshellarg(__FILE__) . " --child --app=$app --run=$run --claim=$tk --player=$p1";
$procs = [];
$pipes = [];
$at = microtime(true) + 4.0;
for ($i = 0; $i < 3; $i++) $procs[] = proc_open($cmd . ' --now=' . $GLOBALS['waiz_web_now'] . ' --at=' . sprintf('%.3f', $at), [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]);
$outs = [];
foreach ($procs as $i => $p) { $outs[] = trim(stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2])); proc_close($p); }
$paidOnce = count(array_filter($outs, fn($x) => str_starts_with($x, 'PAID ')));
ok($paidOnce === 1, 'three simultaneous claims of one ticket: exactly one pays (' . implode(' | ', array_map(fn($x) => substr($x, 0, 60), $outs)) . ')');
ok($raw($p1) - $before === (int) (explode(' ', array_values(array_filter($outs, fn($x) => str_starts_with($x, 'PAID ')))[0] ?? 'PAID 0')[1] ?? 0), 'the balance grew by exactly one payment');

// -------------------------------------------------------------------------------------------------------- ledgers
$db = $earn->db();
$claims = $db->query("SELECT COUNT(*) n, COALESCE(SUM(value_nano), 0) v FROM waiz_web_claims WHERE app = '$app' AND player_id = $p1")->fetch(PDO::FETCH_ASSOC);
$paidCash = 0;
foreach ($db->query("SELECT paid_json FROM waiz_web_claims WHERE app = '$app' AND player_id = $p1")->fetchAll(PDO::FETCH_COLUMN) as $j) $paidCash += (int) ((json_decode($j, true) ?: [])[$cash] ?? 0);
if ($app === 'paldearn') {
    $b = [];
    foreach ($db->query("SELECT bucket, available, reserved, awarded FROM pe_budgets WHERE bucket IN ('web', 'operating', 'receivable')")->fetchAll(PDO::FETCH_ASSOC) as $r) $b[$r['bucket']] = $r;
    $all = (int) $db->query("SELECT COALESCE(SUM(value_nano), 0) FROM waiz_web_claims WHERE app = 'paldearn'")->fetchColumn();
    $web = (int) $db->query("SELECT COALESCE(SUM(value_nano * 60 DIV 100), 0) FROM waiz_web_claims WHERE app = 'paldearn'")->fetchColumn();
    ok((int) $b['receivable']['available'] === $all, 'Pald Earn: every claim is accrued as a receivable');
    ok((int) $b['web']['available'] + (int) $b['web']['reserved'] + (int) $b['web']['awarded'] === $web, 'Pald Earn: the web budget holds exactly 60 % of browser funding');
    ok((int) $b['operating']['available'] === $all - $web, 'Pald Earn: operating receives the other 40 %');
    $grants = (int) $db->query("SELECT COALESCE(SUM(e.delta), 0) FROM pe_entries e JOIN pe_ledger l ON l.id = e.transaction_id WHERE l.kind = 'web_reward' AND e.owner = 'user:$p1' AND e.asset = 'points'")->fetchColumn();
    ok($grants === (int) \PaldEarn\LedgerService::balances($p1)['points'], 'Pald Earn: the Points balance equals the web_reward ledger');
    $rec = \PaldEarn\LedgerService::reconcile();
    ok(empty($rec['ledger_differences']), 'Pald Earn: the ledger reconciles (accounts = entries)');
    ok((int) $db->query('SELECT COUNT(*) FROM pe_ad_attempts_v2')->fetchColumn() === 0, 'Pald Earn: no Mini App ad attempt was created');
} elseif ($app === 'learnify') {
    $tx = (float) $db->query("SELECT COALESCE(SUM(amount), 0) FROM waiz_cash_transactions WHERE user_id = $p1 AND type = 'credit' AND description LIKE 'Browser:%'")->fetchColumn();
    ok((int) round($tx * 100) === $paidCash && $raw($p1) === $paidCash, 'Learnify: users.waiz_cash = the Waiz Cash ledger = what the claims paid');
    ok((int) $db->query('SELECT COUNT(*) FROM monetag_app_claims')->fetchColumn() === 0, 'Learnify: no Mini App ad claim was created');
} else {
    $led = (float) $db->query("SELECT COALESCE(SUM(amount), 0) FROM hf_cash_ledger WHERE user_id = $p1 AND event_type = 'web_reward'")->fetchColumn();
    ok((int) round($led * 10000) === $paidCash && $raw($p1) === $paidCash, 'Hearnify: cash_balance = the Hearn Cash ledger = what the claims paid');
    $pts = (int) $db->query("SELECT COALESCE(SUM(points), 0) FROM hf_point_ledger WHERE user_id = $p1 AND event_type = 'web_reward'")->fetchColumn();
    ok($pts === (int) $db->query("SELECT points_balance FROM hf_users WHERE id = $p1")->fetchColumn(), 'Hearnify: points_balance = the Points ledger');
}
// 5 sponsors + 2 rounds + 1 mission + the cooldown claim + the one concurrent winner.
ok((int) $claims['n'] === 10, 'claims recorded: ' . $claims['n'] . ', funded ' . round($claims['v'] / 1e9, 6) . ' USD');
ok($adapter->hasProgress($p1) === true, 'after earning, the player has progress (a link would never discard it)');

// --------------------------------------------------------------------------------------------------- controller views
$home = ($a['dispatch'])($p1, 'home', []);
ok(isset($home['balances']), 'home answers with balances');
$hist = $earn->history($p1, 0);
ok(count($hist['rows']) >= 10 && isset($hist['rows'][0]['paid']), 'the browser history lists the claims');
try { $w = ($a['dispatch'])($p1, 'wallet', []); ok(is_array($w), 'the wallet screen answers'); }
catch (Throwable $e) { ok(false, 'the wallet screen answers (' . get_class($e) . ': ' . $e->getMessage() . ')'); }
$fc = $earn->fundingCheck();
$unfunded = array_keys(array_filter($fc, fn($m) => !$m['funded']));
ok(!$unfunded, 'every default mission is paid for by its own claims' . ($unfunded ? ' (not: ' . implode(', ', array_map(fn($k) => $k . ' costs $' . $fc[$k]['cost_usd'] . ' > $' . $fc[$k]['funded_usd'], $unfunded)) . ')' : ''));
$rep = waizWebFundingReport($earn);
ok(($rep['all']['claims'] ?? 0) === 10 && $rep['cycle']['size'] === 1000 && $rep['cycle']['done'] === 10, 'the dashboard funding report counts the claims and the 1,000-ad cycle');
ok($rep['reward_pct'] === 200 && $rep['funding_pct'] === 110, 'the funding report names 2× rewards and 110 % funding');

// ---------------------------------------------------------------------------------------------- Telegram Login Widget
$fake = '123456789:' . str_repeat('A', 35);
$auth = ['id' => 987654321, 'first_name' => 'Tele', 'username' => 'tele_tester', 'auth_date' => waizWebNow() - 30];
$data = $auth; ksort($data);
$auth['hash'] = hash_hmac('sha256', implode("\n", array_map(fn($k, $v) => "$k=$v", array_keys($data), $data)), hash('sha256', $fake, true));
$s1['auth_at'] = waizWebNow();
$pr = waizWebTelegramWidgetProve($s1, $adapter, $auth, $fake);
ok($pr['stage'] === 'confirmed' && $pr['preview']['has_player'] === false, 'a correctly signed Telegram login is accepted (no Telegram player yet)');
expectErr(fn() => waizWebTelegramWidgetProve($s1, $adapter, $auth, $fake), 'NONCE_INVALID', 'the same Telegram login cannot be used twice');
$bad = $auth; $bad['id'] = 111; $bad['auth_date'] = waizWebNow() - 20;
expectErr(fn() => waizWebTelegramWidgetProve($s1, $adapter, $bad, $fake), 'TELEGRAM_INVALID', 'a changed Telegram ID fails the signature');
$old = ['id' => 5, 'first_name' => 'X', 'auth_date' => waizWebNow() - 4000]; $d = $old; ksort($d);
$old['hash'] = hash_hmac('sha256', implode("\n", array_map(fn($k, $v) => "$k=$v", array_keys($d), $d)), hash('sha256', $fake, true));
expectErr(fn() => waizWebTelegramWidgetProve($s1, $adapter, $old, $fake), 'TELEGRAM_EXPIRED', 'an old Telegram login is refused');
$link = waizWebLinkConfirm($s1, $adapter, $pr['confirm']);
ok($link['state'] === 'linked' && $link['player_id'] === $p1, 'confirming attaches the verified Telegram ID to the browser player');
$tgNow = (int) $earn->db()->query($app === 'paldearn' ? "SELECT tg_id FROM pe_users WHERE id = $p1" : ($app === 'hearnify' ? "SELECT telegram_id FROM hf_users WHERE id = $p1" : "SELECT telegram_id FROM users WHERE id = $p1"))->fetchColumn();
ok($tgNow === 987654321 && $adapter->findTelegramPlayer(987654321) === $p1, 'the Telegram ID is now on the same player (one account, both platforms)');

// MultiTag (2026-12-17): Monetag's exact snippet must be accepted. Before this date no snippet ever was (see
// waizWebParseMultitag), so signed-in pages never carried the tag.
$snippet = '<script src="https://quge5.com/88/tag.min.js" data-zone="999111" async data-cfasync="false"></script>';
$tag = waizWebParseMultitag($snippet);
ok(($tag['zone'] ?? '') === '999111' && ($tag['src'] ?? '') === 'https://quge5.com/88/tag.min.js' && ($tag['host'] ?? '') === 'quge5.com', "Monetag's MultiTag snippet is accepted as given");
ok(waizWebParseMultitag('<script async data-cfasync="false" data-zone="999111" src="https://quge5.com/88/tag.min.js"></script>') !== null, 'attribute order does not matter');
ok(waizWebNormalizeSettings(['multitag' => $snippet] + waizWebDefaults())['multitag'] === $snippet, 'a valid MultiTag is kept when settings are saved');
ok(waizWebParseMultitag(str_replace('999111', '323783', $snippet)) === null, "Lorcove's zone 323783 is never accepted");
ok(waizWebParseMultitag(str_replace(' async', ' onload="alert(1)"', $snippet)) === null, 'an extra attribute (onload) is refused');
ok(waizWebParseMultitag(str_replace('https://', 'http://', $snippet)) === null, 'a plain-http tag is refused');
ok(in_array('https://quge5.com/88/tag.min.js', waizWebProbes($app, $tag), true), 'the ad-blocker check probes the MultiTag script');

echo "  $pass passed, $failed failed\n";
exit($failed ? 1 : 0);

<?php
declare(strict_types=1);
/**
 * Obsidian Mining invariants (CLI only; tests/ is denied over HTTP). Everything runs inside ONE database transaction
 * that is rolled back at the end, so the local database keeps no trace. Usage: php tests/obsidian-mining-test.php
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $_SERVER['HTTP_HOST'] = 'localhost';
require dirname(__DIR__) . '/bootstrap.php';
use PaldEarn\{DB, Schema, ObsidianService as O, LedgerService, AdService, BudgetService, IdentityService, ProductService};

$pass = 0; $fail = 0;
function ok(bool $c, string $what): void { global $pass, $fail; if ($c) { $pass++; echo "  ok   $what\n"; } else { $fail++; echo "  FAIL $what\n"; } }
function throws(callable $f, string $needle, string $what): void { try { $f(); ok(false, $what . ' (no error)'); } catch (Throwable $e) { ok(str_contains($e->getMessage(), $needle), $what . ' → ' . $e->getMessage()); } }

Schema::ensure();
IdentityService::asLocalDemo();
echo "Units and math\n";
foreach (['seed-a', 'seed-b', bin2hex(random_bytes(32))] as $seed) {
    $w = O::weights($seed)['w'];
    ok(count($w) === 300 && array_sum($w) === 300000 && min($w) >= 700 && max($w) <= 1300, "weights of $seed: 300 values, 700…1300, Σ = 300,000");
    ok(O::weights($seed)['w'] === $w, 'same seed → same schedule (never rerolled)');
}
$s = ['starts_ms' => 1000000, 'ends_ms' => 1300000, 'base_units' => 1000000, 'seed' => 'seed-a'];
$prev = 0; $mono = true; for ($t = 1000000; $t <= 1300000; $t += 777) { $c = O::creditedAt($s, $t); if ($c < $prev) $mono = false; $prev = $c; }
ok($mono, 'cumulative credit never decreases');
ok(O::creditedAt($s, 1300000) === 1000000 && O::creditedAt($s, 2000000) === 1000000 && O::creditedAt($s, 999999) === 0, 'exactly the quoted 0.1000 OBS at 300 s, nothing before the start');
ok(12500 * 800 === O::UNITS && 1000 * 80000 === 8 * O::UNITS && 125 * 100 * 800 === O::UNITS, '12,500 Points = 1 OBS · 1,000 Gold = 8 OBS · 125 Iron → 12,500 Points = 1 OBS');
ok(intdiv(100 * O::UNITS, O::MICRO_UNITS) === 1000000 && intdiv(10 * O::UNITS, O::MICRO_UNITS) === 100000, '100 OBS = 1 USDT · 10 OBS = 0.10 USDT (6 decimals)');
// ×5 = base + 4 extra (constant-pace worked example from the brief: 180 s boosted + 120 s normal).
$b = 1000000; $boostBase = intdiv($b * 180, 300); ok($boostBase + 4 * $boostBase + intdiv($b * 120, 300) === 3400000, '×5 example: 0.3400 OBS total (0.1000 base + 0.2400 extra), not ×6');
$h = 500000; $hb = intdiv($h * 180, 300); ok($hb * 5 + intdiv($h * 120, 300) === 1700000, 'half-rate example: 0.1700 OBS total');

$db = DB::get();
$db->beginTransaction();
try {
    // This suite covers the system-wallet release path. A fresh/local install
    // defaults to the operator's own wallet, so select system mode inside this
    // transaction and roll the setting back with the rest of the test data.
    \PaldEarn\Ton\TonPayout::setSource('system', 'test', 'system payout test mode (rolled back)');
    $uid = (int) DB::one('SELECT user_id FROM pe_profiles ORDER BY user_id LIMIT 1')['user_id'];
    DB::run("UPDATE pe_profiles SET level=9,status='active' WHERE user_id=?", [$uid]);
    DB::run('DELETE FROM pe_obs_sessions WHERE user_id=?', [$uid]); DB::run('DELETE FROM pe_obs_quotes WHERE user_id=?', [$uid]);
    DB::run('DELETE FROM pe_obs_days WHERE user_id=?', [$uid]); DB::run('DELETE FROM pe_obs_tickets WHERE user_id=?', [$uid]); DB::run('DELETE FROM pe_obs_boosts WHERE user_id=?', [$uid]);
    DB::run("DELETE FROM pe_ad_attempts_v2 WHERE user_id=? AND status='pending'", [$uid]);
    ProductService::set('obsidian_mining', ['task_block_id' => '', 'task_gap_seconds' => 0, 'fee_mode' => 'operator'], 'test', 'test policy (rolled back)');
    O::policy(true);
    BudgetService::add('obs-mining', 50000000000); BudgetService::add('obs-boost', 50000000000);

    echo "Access\n";
    $st = O::state($uid);
    ok($st['level_ok'] === false && !isset($st['quote']['base_units']), 'level 9 can open the page (no prospective amounts in the view)');
    throws(fn() => O::quote($uid), 'level 10', 'level 9 cannot start mining');
    // Brief §6: conversion and withdrawal keep their own eligibility — the mining level never gates them.
    $why = function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
    ok(!str_contains($why(fn() => O::convertQuote($uid, 'points', 12500)), 'level'), 'level 9 conversion is not gated by the mining level');
    ok(!str_contains($why(fn() => O::withdrawQuote($uid, '100000000')), 'level'), 'level 9 withdrawal is not gated by the mining level');
    throws(fn() => O::adAttempt($uid, 'base'), 'level 10', 'level 9 gets no mining ad (no earning work before level 10)');
    ok(O::homeCard($uid)['up_to'] === 10000 && O::homeCard($uid)['level_ok'] === false, 'level 9 sees the home card (Explore) with its UP TO headline');
    DB::run('UPDATE pe_profiles SET level=10 WHERE user_id=?', [$uid]);
    throws(fn() => O::boostPrepare($uid), 'MINING_NOT_ACTIVE', 'idle player cannot prepare a boost');

    echo "Base activation\n";
    $q = O::quote($uid)['quote'];
    ok(!empty($q['id']) && !$q['ad_done'] && !$q['task_done'] && !array_key_exists('base_units', $q), 'quote reserved before any ad; view has no reward amount');
    ok(O::quote($uid)['quote']['id'] === $q['id'], 'a second quote resumes the same activation');
    $watch = function (string $purpose) use ($uid) {
        $o = O::adAttempt($uid, $purpose);
        DB::run('UPDATE pe_ad_attempts_v2 SET created_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 SECOND) WHERE id=?', [$o['ymid']]);
        AdService::demoPostback($uid, $o['ymid']);
        return $o;
    };
    $first = $watch('base');
    ok((int) DB::one('SELECT ad_done FROM pe_obs_quotes WHERE id=?', [$q['id']])['ad_done'] === 0, 'Monetag alone does not complete the watched ad');
    $second = $watch('base');
    ok($first['pair']['id'] === $second['pair']['id'] && (int) DB::one('SELECT ad_done FROM pe_obs_quotes WHERE id=?', [$q['id']])['ad_done'] === 1, 'Monetag + AdsGram pair = ONE watched ad');
    ok((int) DB::one("SELECT COUNT(*) n FROM pe_obs_claims WHERE ref_id=? AND kind='ad'", [$q['id']])['n'] === 1, 'the pair is one claim');
    AdService::demoPostback($uid, $second['ymid']);
    ok((int) DB::one("SELECT COUNT(*) n FROM pe_obs_claims WHERE ref_id=? AND kind='ad'", [$q['id']])['n'] === 1, 'a duplicate callback does not count again');
    throws(fn() => O::commit($uid, $q['id']), 'Finish the ad and the task', 'cannot start before the task');
    O::taskArm($uid, 'base'); O::taskDemo($uid);
    ok((int) DB::one('SELECT task_done FROM pe_obs_quotes WHERE id=?', [$q['id']])['task_done'] === 1, 'AdsGram task verified by its callback');
    $r1 = O::commit($uid, $q['id']); $r2 = O::commit($uid, $q['id']);
    ok($r1['started'] && !empty($r2['duplicate']) && $r1['session'] === $r2['session'], 'Start mining commits once (double tap returns the same session)');
    $st = O::state($uid);
    ok($st['mining']['running'] && $st['mining']['ends_ms'] - $st['now_ms'] > 290000, 'mining runs for 300 s');
    throws(fn() => O::quote($uid), 'seconds', '180-second activation cooldown');

    echo "Boost\n";
    $t = O::boostPrepare($uid)['ticket'];
    ok($t['ads'] === 0 && $t['tasks'] === 0 && !$t['ready'], 'boost preparation opens only while mining runs');
    // The break between boost steps (owner, 2026-11-14): 60 s after each counted boost video before the next one, and
    // after each counted boost task before the next one. $later ages this ticket's claims as if the minute had passed.
    $later = fn(string $kind) => DB::run('UPDATE pe_obs_claims SET created_ms=created_ms-61000 WHERE ref_id=? AND kind=?', [$t['id'], $kind]);
    $watch('boost');
    $half = O::state($uid)['boost']['ticket'];
    ok($half['ads'] === 0 && $half['next_ad_ms'] === 0, 'half a pair (Monetag only): no break yet — its AdsGram half follows straight away');
    $watch('boost');
    $st = O::state($uid);
    ok($st['boost']['gap_s'] === 60 && $st['boost']['ticket']['ads'] === 1 && $st['boost']['ticket']['next_ad_ms'] > $st['now_ms'] + 55000, 'after a counted boost video the next one waits 60 s (ticket next_ad_ms)');
    throws(fn() => O::adAttempt($uid, 'boost'), 'BOOST_WAIT', 'a boost video right after the last one is refused');
    O::taskArm($uid, 'boost'); O::taskDemo($uid);
    ok((int) DB::one('SELECT tasks_done FROM pe_obs_tickets WHERE id=?', [$t['id']])['tasks_done'] === 1, 'the video break does not hold up a task');
    throws(fn() => O::taskArm($uid, 'boost'), 'BOOST_WAIT', 'a boost task right after the last one is refused');
    ok(O::state($uid)['boost']['ticket']['next_task_ms'] > O::nowMs() + 55000, 'the ticket says when the next task may start (next_task_ms)');
    for ($i = 0; $i < 2; $i++) { $later('ad'); $watch('boost'); $watch('boost'); }
    $tk = DB::one('SELECT * FROM pe_obs_tickets WHERE id=?', [$t['id']]);
    ok((int) $tk['ads_done'] === 3 && $tk['status'] === 'preparing', '3 pairs a minute apart = 3 watched ads (not 6); not ready without tasks');
    $later('task'); O::taskArm($uid, 'boost'); O::taskDemo($uid);
    throws(fn() => O::boostActivate($uid, $t['id']), 'Finish all boost', '3 ads + 2 tasks cannot activate');
    $later('task'); O::taskArm($uid, 'boost'); O::taskDemo($uid);
    // Only 100 s of mining left: the ready boost must wait (no daily use consumed).
    DB::run('UPDATE pe_obs_sessions SET starts_ms=starts_ms-200000,ends_ms=ends_ms-200000 WHERE user_id=?', [$uid]);
    throws(fn() => O::boostActivate($uid, $t['id']), 'NEEDS_TIME', 'a boost needs 180 s of funded mining time left');
    ok(O::state($uid)['boost']['remaining'] === 3, 'a refused activation consumes no daily boost');
    // Give the timeline more funded time: queue a second session (cooldown cleared for the test).
    DB::run('UPDATE pe_obs_days SET last_commit_ms=0 WHERE user_id=?', [$uid]);
    $q2 = O::quote($uid)['quote']; $watch('base'); $watch('base'); O::taskArm($uid, 'base'); O::taskDemo($uid); O::commit($uid, $q2['id']);
    $act = O::boostActivate($uid, $t['id']);
    $boost = DB::one('SELECT * FROM pe_obs_boosts WHERE ticket_id=?', [$t['id']]);
    $sess = DB::all('SELECT * FROM pe_obs_sessions WHERE user_id=? ORDER BY starts_ms', [$uid]);
    $win = 0; foreach ($sess as $x) $win += O::creditedAt($x, (int) $boost['ends_ms']) - O::creditedAt($x, (int) $boost['starts_ms']);
    ok($act['active'] && (int) $boost['ends_ms'] - (int) $boost['starts_ms'] === 180000, 'boost lasts exactly 180 s');
    ok((int) $boost['extra_units'] === 4 * $win, '×5 reserves exactly 4 × the base increments of its window');
    ok(!empty(O::boostActivate($uid, $t['id'])['duplicate']), 'a repeated Activate returns the same boost');
    $st = O::state($uid);
    ok($st['boost']['remaining'] === 2 && $st['boost']['active'] !== null, '3/3 → 2/3 after one activation');

    echo "Settlement\n";
    $before = LedgerService::balances($uid)['obsidian'];
    $shift = 400000; DB::run('UPDATE pe_obs_sessions SET starts_ms=starts_ms-?,ends_ms=ends_ms-? WHERE user_id=?', [$shift + 300000, $shift + 300000, $uid]);
    DB::run('UPDATE pe_obs_boosts SET starts_ms=starts_ms-?,ends_ms=ends_ms-? WHERE user_id=?', [$shift + 300000, $shift + 300000, $uid]);
    O::state($uid);
    $after = LedgerService::balances($uid)['obsidian'];
    $expect = (int) DB::one('SELECT COALESCE(SUM(base_units),0) n FROM pe_obs_sessions WHERE user_id=?', [$uid])['n'] + (int) $boost['extra_units'];
    ok($after - $before === $expect, 'finished sessions + boost paid exactly once: ' . number_format(($after - $before) / O::UNITS, 4) . ' OBS');
    O::state($uid);
    ok(LedgerService::balances($uid)['obsidian'] === $after, 'settling again pays nothing more');
    $xp = DB::all('SELECT xp FROM pe_obs_sessions WHERE user_id=?', [$uid]);
    ok(count(array_filter($xp, fn($r) => (int) $r['xp'] >= 5 && (int) $r['xp'] <= 10)) === count($xp), 'each session gave one 5–10 XP');

    echo "Daily rules\n";
    $pol = O::policy(); DB::run('UPDATE pe_obs_days SET last_commit_ms=0 WHERE user_id=?', [$uid]);
    ok((int) DB::one('SELECT factor_bp FROM pe_obs_sessions WHERE user_id=? ORDER BY starts_ms LIMIT 1', [$uid])['factor_bp'] === 10000 || O::watchedToday($uid) >= $pol['high_ads'], 'first sessions are full rate (unless 30+ watched ads today)');

    echo "Conversion\n";
    DB::run("INSERT INTO pe_accounts(owner,asset,balance) VALUES(?,?,0) ON DUPLICATE KEY UPDATE balance=balance", ['user:' . $uid, 'points']);
    LedgerService::post('test-points:' . $uid, $uid, 'test', [['system:issuance', 'points', -200000], ['user:' . $uid, 'points', 200000]]);
    $cq = O::convertQuote($uid, 'points', 100000);
    ok($cq['credit'] === (string) (8 * O::UNITS), '100,000 Points → 8 OBS exactly');
    $obs0 = LedgerService::balances($uid)['obsidian'];
    $c1 = O::convertConfirm($uid, $cq['id']); $c2 = O::convertConfirm($uid, $cq['id']);
    ok($c1 === $c2 && LedgerService::balances($uid)['obsidian'] - $obs0 === 8 * O::UNITS, 'double confirm converts once');
    throws(fn() => O::convertQuote($uid, 'points', 10 ** 11), 'Insufficient', 'insufficient Points are refused');
    throws(fn() => O::convertQuote($uid, 'iron', 125), 'Points or Gold', 'no Iron → Obsidian');

    echo "Withdrawal\n";
    throws(fn() => O::walletSave($uid, ['address' => 'EQ123']), 'valid TON', 'malformed address refused');
    $addr = 'EQCxE6mUtQJKFnGfaROTKOt1lZbDiiX1kCixRv7Nw2Id_sDs';
    ok(O::walletSave($uid, ['address' => $addr])['saved'], 'mainnet address saved (encrypted)');
    $cq2 = O::convertQuote($uid, 'points', 100000); O::convertConfirm($uid, $cq2['id']);
    throws(fn() => O::withdrawQuote($uid, 99999999), 'outside the allowed range', '9.9999 OBS refused (minimum 10 OBS)');
    $wq = O::withdrawQuote($uid, 100000000 + 999);
    ok($wq['gross_micro'] === '100000' && $wq['remainder_units'] === '999' && $wq['fee_micro'] === '0', '10 OBS → 0.10 USDT; the unrepresentable remainder stays in the balance');
    $w1 = O::withdrawConfirm($uid, $wq['id']); $w2 = O::withdrawConfirm($uid, $wq['id']);
    ok($w1 === $w2 && $w1['status'] === 'held', 'a first payout is held for review (never auto-sent) and confirmed once');
    $po = DB::one('SELECT * FROM pe_obs_payouts WHERE public_id=?', [$w1['withdrawal']]);
    ok((int) DB::one("SELECT COUNT(*) n FROM pe_obs_payouts WHERE status='queued' AND id=?", [$po['id']])['n'] === 0, 'the automatic sender does not see a held payout');
    LedgerService::post('test-points-2:' . $uid, $uid, 'test', [['system:issuance', 'points', -500000], ['user:' . $uid, 'points', 500000]]);
    $cq3 = O::convertQuote($uid, 'points', 125000); O::convertConfirm($uid, $cq3['id']);
    throws(fn() => O::withdrawQuote($uid, 100000000), 'once a day', 'a second withdrawal the same day is refused');
    O::resolvePayout(['id' => $po['id'], 'op' => 'release'], 'test', 'reviewed (test)');
    ok(DB::one('SELECT status FROM pe_obs_payouts WHERE id=?', [$po['id']])['status'] === 'queued', 'an operator release moves it to the automatic queue');
    throws(fn() => O::resolvePayout(['id' => $po['id'], 'op' => 'release'], 'test', 'again (test)'), 'held for review', 'release only applies to a held payout');
    throws(fn() => O::convertQuote($uid, 'points', 375000), 'a day', 'Points → OBS is capped per player per day (50 OBS)');
    ok((int) LedgerService::balances($uid)['obsidian'] >= 0 && (int) DB::one("SELECT balance FROM pe_accounts WHERE owner=? AND asset='obsidian'", ['hold:obs-' . $po['public_id']])['balance'] === 100000000, 'the hold carries exactly the paid units');
    O::refund((int) $po['id'], 'test', 'never sent (test)');
    ok(DB::one('SELECT status FROM pe_obs_payouts WHERE id=?', [$po['id']])['status'] === 'refunded', 'a never-sent payout refunds once');
    $bal = LedgerService::balances($uid)['obsidian']; O::refund((int) $po['id'], 'test', 'again');
    ok(LedgerService::balances($uid)['obsidian'] === $bal, 'refund is idempotent (no second credit)');

    echo "Payout guard (2026-11-13)\n";
    // Only the guard rules may hold here: first-payout / new-account / large-amount holds and the daily caps are off.
    ProductService::set('obsidian_mining', ['task_block_id' => '', 'task_gap_seconds' => 0, 'fee_mode' => 'operator', 'review_first_payout' => 0,
        'review_new_account_days' => 0, 'review_above_micro' => 0, 'user_daily_requests' => 20, 'user_daily_micro' => 0, 'max_daily_micro' => 0,
        'hourly_all_micro' => 0, 'address_cooldown_hours' => 24, 'hold_shared_address' => 1, 'auto_send' => 1], 'test', 'guard policy (rolled back)');
    O::policy(true);
    $friendly = function (string $hex, int $tag = 0x51): string { // a valid basechain address for 32 hash bytes
        $raw = chr($tag) . "\x00" . hex2bin($hex); $crc = 0;
        for ($i = 0; $i < 34; $i++) { $crc ^= ord($raw[$i]) << 8; for ($j = 0; $j < 8; $j++) $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) & 0xffff : ($crc << 1) & 0xffff; }
        return strtr(base64_encode($raw . pack('n', $crc)), '+/', '-_');
    };
    $hexA = str_repeat('a1', 32); $addrUQ = $friendly($hexA, 0x51); $addrEQ = $friendly($hexA, 0x11);
    ok(O::addressHash($addrUQ) === O::addressHash($addrEQ) && O::addressHash($addrUQ) === O::addressHash('0:' . $hexA) && O::addressHash($addrUQ) !== '', 'one wallet has one fingerprint (UQ…, EQ… and raw 0:… forms)');
    $wd = function () use ($uid): array {
        $q = O::withdrawQuote($uid, 100000000); $r = O::withdrawConfirm($uid, $q['id']);
        $po = DB::one('SELECT * FROM pe_obs_payouts WHERE public_id=?', [$r['withdrawal']]);
        $ev = json_decode((string) DB::one('SELECT detail_json FROM pe_obs_payout_events WHERE payout_id=? ORDER BY id DESC LIMIT 1', [$po['id']])['detail_json'], true);
        return [$po, (string) ($ev['review'] ?? '')];
    };
    $back = fn(array $po) => O::refund((int) $po['id'], 'test', 'guard test (rolled back)');
    $integrity = new ReflectionMethod(O::class, 'integrity'); $integrity->setAccessible(true);

    O::walletSave($uid, ['address' => $addrUQ]);
    [$po, $why] = $wd(); ok($po['status'] === 'held' && $why === 'payout address changed recently', 'a new payout address waits for review (24 h)'); $back($po);
    DB::run('UPDATE pe_obs_wallets SET address_changed_at=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 25 HOUR) WHERE user_id=?', [$uid]);
    O::walletSave($uid, ['address' => $addrEQ, 'memo' => 'note 1']);
    ok(strtotime(DB::one('SELECT address_changed_at a FROM pe_obs_wallets WHERE user_id=?', [$uid])['a'] . ' UTC') < time() - 24 * 3600, 'the same wallet in another form, or a memo edit, does not restart the wait');
    [$po, $why] = $wd(); ok($po['status'] === 'queued' && $why === '', 'after the wait a consistent payout goes to the automatic sender'); $back($po);

    $uid2 = (int) DB::one('SELECT user_id FROM pe_profiles WHERE user_id<>? ORDER BY user_id LIMIT 1', [$uid])['user_id'];
    O::walletSave($uid2, ['address' => '0:' . $hexA]);
    [$po, $why] = $wd(); ok($po['status'] === 'held' && $why === 'payout address used by another account', 'one wallet on two accounts waits for review'); $back($po);
    DB::run('DELETE FROM pe_obs_wallets WHERE user_id=?', [$uid2]);

    DB::run("UPDATE pe_accounts SET balance=balance+5000000000 WHERE owner=? AND asset='obsidian'", ['user:' . $uid]);
    ok($integrity->invoke(null, $uid, O::policy()) === 'balance does not match its ledger', 'a balance changed outside the ledger is caught');
    [$po, $why] = $wd(); ok($po['status'] === 'held' && $why === 'balance does not match its ledger', '… and its payout is held, never auto-sent'); $back($po);
    DB::run("UPDATE pe_accounts SET balance=balance-5000000000 WHERE owner=? AND asset='obsidian'", ['user:' . $uid]);
    ok($integrity->invoke(null, $uid, O::policy()) === '', 'the consistent balance passes again');

    LedgerService::post('test-obs-adjust:' . $uid, $uid, 'admin_adjustment', [['system:test', 'obsidian', -1000], ['user:' . $uid, 'obsidian', 1000]]);
    ok($integrity->invoke(null, $uid, O::policy()) === 'Obsidian credited by admin_adjustment', 'Obsidian from an unexpected source is caught');
    LedgerService::post('test-obs-adjust-back:' . $uid, $uid, 'test', [['user:' . $uid, 'obsidian', -1000], ['system:test', 'obsidian', 1000]]);
    DB::run("DELETE e FROM pe_entries e JOIN pe_ledger l ON l.id=e.transaction_id WHERE l.business_key IN (?,?)", ['test-obs-adjust:' . $uid, 'test-obs-adjust-back:' . $uid]);
    DB::run("DELETE FROM pe_ledger WHERE business_key IN (?,?)", ['test-obs-adjust:' . $uid, 'test-obs-adjust-back:' . $uid]);

    LedgerService::post('test-obs-mine:' . $uid, $uid, 'obs_mining', [['system:test', 'obsidian', -10000000000], ['user:' . $uid, 'obsidian', 10000000000]]);
    ok($integrity->invoke(null, $uid, O::policy()) === 'mining credits above what the rules can pay', '1,000 OBS of mining in a day (a minting bug) is caught');
    [$po, $why] = $wd(); ok($po['status'] === 'held', '… and its payout is held'); $back($po);
    LedgerService::post('test-obs-mine-back:' . $uid, $uid, 'test', [['user:' . $uid, 'obsidian', -10000000000], ['system:test', 'obsidian', 10000000000]]);
    DB::run("DELETE e FROM pe_entries e JOIN pe_ledger l ON l.id=e.transaction_id WHERE l.business_key IN (?,?)", ['test-obs-mine:' . $uid, 'test-obs-mine-back:' . $uid]);
    DB::run("DELETE FROM pe_ledger WHERE business_key IN (?,?)", ['test-obs-mine:' . $uid, 'test-obs-mine-back:' . $uid]);

    ProductService::set('obsidian_mining', ['hourly_all_micro' => 50000] + ProductService::setting('obsidian_mining', []), 'test', 'hourly cap (rolled back)'); O::policy(true);
    [$po, $why] = $wd(); ok($po['status'] === 'held' && $why === 'unusual withdrawal volume this hour', 'more than the hourly volume for everyone waits for review'); $back($po);
    ProductService::set('obsidian_mining', ['hourly_all_micro' => 0, 'auto_send' => 0] + ProductService::setting('obsidian_mining', []), 'test', 'auto-send off (rolled back)'); O::policy(true);
    [$po, $why] = $wd(); ok($po['status'] === 'held' && $why === 'automatic sending is paused', 'with automatic sending off every payout waits for review'); $back($po);
} catch (Throwable $e) {
    $fail++; echo "  ERROR " . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    if ($db->inTransaction()) $db->rollBack();
}
echo "\n$pass passed, $fail failed (all changes rolled back)\n";
exit($fail ? 1 : 0);

<?php
declare(strict_types=1);
/**
 * Dashboard › Hearnify › Pulse & Tour (2026-10-02, v2 2026-10-03).
 *
 * One board, one Save (assets/js/hf-board.js): every operation writes a whole
 * board inside one transaction, so a bad row saves nothing. Boards:
 *   pulse_game      the run: duration, runs a day, the GRADE → points table,
 *                   XP per grade, tempo, power-ups (Boost / Shield), extra runs
 *   pulse_levels    the XP ladder and each level's bonus
 *   pulse_ladder    the invite ladder (a friend's Pulse level pays the inviter)
 *   pulse_weekly    SOLO weekly prizes (open to everyone)
 *   tour            the Listening Tour: stops, chest ranges, lucky stop
 *   gift            the Gift drop: timing, limits, reward, cash budget
 * plus results / release_held (Pulse weeks and the retired boards) and stats.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
require_once __DIR__ . '/_admin.php';
if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');
if ($op === 'save_board' && ($input['board'] ?? '') === 'pulse_friends') {
    dashJson(['success' => false, 'message' => 'Invite ranking management has been retired. Existing payouts remain available in history.'], 422);
}
if (!hfHasDatabase()) dashJson(['success' => false, 'message' => 'Connect the Hearnify database first.'], 503);

$db = getHearnifyDB();
PulseService::ensureSchema($db);
TourService::ensureSchema($db);
AutobotService::ensureSchema($db);

$int = static fn($v, int $lo, int $hi): int => max($lo, min($hi, (int) $v));
$money = static fn($v, float $hi = 1000000.0): float => round(max(0.0, min($hi, (float) $v)), 2);
$text = static fn($v, int $max, string $fallback = ''): string => mb_substr(trim((string) $v), 0, $max) ?: $fallback;
$set = static function (string $k, string $v, string $type = 'int') use ($db): void { hfAdminSetting($db, $k, $v, $type); };
$onOff = static function (array $s, array $keys) use ($set): void {
    foreach ($keys as $k) if (array_key_exists($k, $s)) $set($k, !empty($s[$k]) ? '1' : '0');
};
/* Results boards: the two Pulse weeks, and the retired ones kept for history. */
$RESULT_BOARDS = ['pulsew', 'pulsef', 'weekly', 'monthly', 'pulsem', 'roomw', 'roomm'];

try {
    if ($op === 'save_board') {
        $board = (string) ($input['board'] ?? '');
        $s = is_array($input['settings'] ?? null) ? $input['settings'] : [];
        $rows = is_array($input['rows'] ?? null) ? $input['rows'] : [];
        $db->beginTransaction();
        try {
            switch ($board) {
                case 'pulse_game': {
                    $map = ['pulse_duration' => [60, 60], 'pulse_daily_runs' => [0, 100], 'pulse_bpm_min' => [72, 100], 'pulse_bpm_max' => [72, 100],
                            'pulse_xp_s' => [0, 1000], 'pulse_xp_a' => [0, 1000], 'pulse_xp_b' => [0, 1000], 'pulse_xp_c' => [0, 1000], 'pulse_xp_d' => [0, 1000],
                            'pulse_reward_s' => [0, 100000], 'pulse_reward_a' => [0, 100000], 'pulse_reward_b' => [0, 100000], 'pulse_reward_c' => [0, 100000], 'pulse_reward_d' => [0, 100000],
                            'pulse_boost_mult' => [1, 5], 'pulse_shield_misses' => [1, 50], 'pulse_extra_runs' => [0, 20]];
                    // A better grade never pays less than a worse one.
                    $g = []; foreach (['s', 'a', 'b', 'c', 'd'] as $k) $g[$k] = (int) ($s['pulse_reward_' . $k] ?? 0);
                    if ($g['s'] < $g['a'] || $g['a'] < $g['b'] || $g['b'] < $g['c'] || $g['c'] < $g['d']) throw new DomainException('A better grade must pay at least as much as a worse one (S ≥ A ≥ B ≥ C ≥ D).');
                    if ((int) ($s['pulse_bpm_max'] ?? 200) < (int) ($s['pulse_bpm_min'] ?? 0)) throw new DomainException('The fastest tempo must be at least the slowest.');
                    foreach ($map as $k => [$lo, $hi]) if (array_key_exists($k, $s)) $set($k, (string) $int($s[$k], $lo, $hi));
                    // Hearn Cash per collected run, in pesos (real, withdrawable money).
                    if (array_key_exists('pulse_cash_min', $s) || array_key_exists('pulse_cash_max', $s)) {
                        $cMin = $money($s['pulse_cash_min'] ?? 0, 1000.0);
                        $cMax = $money($s['pulse_cash_max'] ?? 0, 1000.0);
                        if ($cMax < $cMin) throw new DomainException('The Hearn Cash for a perfect run must be at least the lowest score’s.');
                        $set('pulse_cash_min', (string) $cMin, 'float');
                        $set('pulse_cash_max', (string) $cMax, 'float');
                    }
                    $onOff($s, ['pulse_enabled', 'pulse_boost_enabled', 'pulse_shield_enabled', 'pulse_invites_enabled', 'pulse_cash_enabled']);
                    $msg = 'Pulse saved.';
                    break;
                }
                case 'pulse_levels': {
                    $up = $db->prepare('INSERT INTO hf_pulse_levels(level, xp_required, title, reward_points) VALUES(?,?,?,?)
                                        ON DUPLICATE KEY UPDATE xp_required = VALUES(xp_required), title = VALUES(title), reward_points = VALUES(reward_points)');
                    $last = -1; $seen = [];
                    $clean = [];
                    foreach ($rows as $r) {
                        $lv = $int($r['level'] ?? 0, 1, 200);
                        if (isset($seen[$lv])) throw new DomainException("Level {$lv} appears twice.");
                        $seen[$lv] = true;
                        $clean[$lv] = [$lv, $int($r['xp_required'] ?? 0, 0, 100000000), $text($r['title'] ?? '', 40, 'Level ' . $lv), $int($r['reward_points'] ?? 0, 0, 10000000)];
                    }
                    ksort($clean);
                    if (!isset($clean[1])) throw new DomainException('Level 1 must exist.');
                    foreach ($clean as $c) {
                        if ($c[0] === 1) $c[1] = 0;
                        if ($c[1] <= $last && $c[0] !== 1) throw new DomainException("Level {$c[0]} must need more XP than the level before it.");
                        $last = $c[1];
                        $up->execute($c);
                    }
                    $marks = implode(',', array_fill(0, count($clean), '?'));
                    $db->prepare("DELETE FROM hf_pulse_levels WHERE level NOT IN ({$marks})")->execute(array_keys($clean));
                    $msg = 'Levels saved.';
                    break;
                }
                case 'pulse_ladder': {
                    $up = $db->prepare('INSERT INTO hf_pulse_invite_ladder(level, reward_points, reward_cash, active) VALUES(?,?,?,?)
                                        ON DUPLICATE KEY UPDATE reward_points = VALUES(reward_points), reward_cash = VALUES(reward_cash), active = VALUES(active)');
                    $keep = [];
                    foreach ($rows as $r) {
                        $lv = $int($r['level'] ?? 0, 2, 200);
                        if (isset($keep[$lv])) throw new DomainException("Level {$lv} appears twice.");
                        $keep[$lv] = true;
                        $up->execute([$lv, $int($r['reward_points'] ?? 0, 0, 10000000), $money($r['reward_cash'] ?? 0, 10000), !empty($r['active']) ? 1 : 0]);
                    }
                    if ($keep) { $marks = implode(',', array_fill(0, count($keep), '?')); $db->prepare("DELETE FROM hf_pulse_invite_ladder WHERE level NOT IN ({$marks})")->execute(array_keys($keep)); }
                    else $db->exec('DELETE FROM hf_pulse_invite_ladder');
                    $onOff($s, ['pulse_invites_enabled']);
                    $msg = 'Invite ladder saved. Already-paid rungs are never paid again.';
                    break;
                }
                case 'pulse_weekly': {
                    $b = 'weekly';
                    $up = $db->prepare('INSERT INTO hf_pulse_rewards(board, place, reward_type, reward_amount, cash_amount, min_score, min_invites, active) VALUES(?,?,?,?,?,?,0,?)
                                        ON DUPLICATE KEY UPDATE reward_type = VALUES(reward_type), reward_amount = VALUES(reward_amount), cash_amount = VALUES(cash_amount),
                                            min_score = VALUES(min_score), min_invites = 0, active = VALUES(active)');
                    foreach ($rows as $r) {
                        $type = in_array((string) ($r['reward_type'] ?? ''), ['points', 'cash', 'streak'], true) ? (string) $r['reward_type'] : 'points';
                        $up->execute([$b, $int($r['place'] ?? 0, 1, 30), $type, $money($r['reward_amount'] ?? 0, 100000000), $money($r['cash_amount'] ?? 0, 100000),
                                      0, !empty($r['active']) ? 1 : 0]);
                    }
                    PulseService::validatePrizeSchedule(PulseService::rewards($b,false));
                    $onOff($s, ["pulse_{$b}_enabled", "pulse_{$b}_autopay"]);
                    $msg = 'Solo prizes saved.';
                    break;
                }
                case 'tour': {
                    $clean = [];
                    foreach ($rows as $r) {
                        $min = $int($r['minutes'] ?? 0, 1, 100000);
                        $lo = $int($r['reward_min'] ?? 0, 0, 10000000);
                        $hi = $int($r['reward_max'] ?? 0, 0, 10000000);
                        if ($hi < $lo) throw new DomainException('A chest\'s "up to" must be at least its lowest amount.');
                        $clean[] = [$text($r['name'] ?? '', 40, 'Stop'), $min, $lo, $hi, !empty($r['active']) ? 1 : 0];
                    }
                    if (!$clean) throw new DomainException('Keep at least one stop.');
                    usort($clean, static fn($a, $b) => $a[1] <=> $b[1]);
                    $mins = array_column($clean, 1);
                    if (count(array_unique($mins)) !== count($mins)) throw new DomainException('Two stops need the same minutes. Each stop needs more listening than the one before.');
                    // Stops are renumbered in minute order; opened chests keep their own record.
                    $db->exec('DELETE FROM hf_tour_stops');
                    $ins = $db->prepare('INSERT INTO hf_tour_stops(stop_no, name, minutes, reward_min, reward_max, active) VALUES(?,?,?,?,?,?)');
                    foreach ($clean as $i => $c) $ins->execute(array_merge([$i + 1], $c));
                    $onOff($s, ['tour_enabled', 'tour_lucky_enabled']);
                    if (array_key_exists('tour_lucky_mult', $s)) $set('tour_lucky_mult', (string) $int($s['tour_lucky_mult'], 1, 5));
                    $msg = 'Listening Tour saved.';
                    break;
                }
                case 'gift': {
                    $map = ['gift_enabled' => [0, 1], 'gift_idle_seconds' => [30, 86400], 'gift_interval_seconds' => [60, 86400], 'gift_decline_cooldown' => [60, 86400],
                            'gift_first_delay' => [0, 3600], 'gift_daily_offers' => [0, 200], 'gift_daily_claims' => [0, 200], 'gift_points_min' => [0, 100000],
                            'gift_points_max' => [0, 100000], 'gift_cash_daily_max' => [0, 50], 'gift_offer_ttl' => [60, 3600]];
                    foreach ($map as $k => [$lo, $hi]) if (array_key_exists($k, $s)) $set($k, (string) $int($s[$k], $lo, $hi));
                    foreach (['gift_cash_php' => 1000.0, 'gift_cash_chance' => 100.0, 'gift_cash_budget_day' => 1000000.0] as $k => $hi) {
                        if (array_key_exists($k, $s)) $set($k, (string) $money($s[$k], $hi), 'float');
                    }
                    if ((int) ($s['gift_points_max'] ?? 1) < (int) ($s['gift_points_min'] ?? 0)) throw new DomainException('The most points must be at least the fewest.');
                    $msg = 'Gift drop saved.';
                    break;
                }
                default:
                    throw new DomainException('Unknown board.');
            }
            $db->commit();
            dashJson(['success' => true, 'message' => $msg ?? 'Saved.']);
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    if ($op === 'results') {
        $board = (string) ($input['board'] ?? 'pulsew');
        if (!in_array($board, $RESULT_BOARDS, true)) throw new DomainException('Unknown board.');
        RankingService::settleDue();
        dashJson(['success' => true, 'board' => $board, 'periods' => RankingService::results($board, 6)]);
    }

    if ($op === 'release_held') {
        $board = (string) ($input['board'] ?? '');
        $key = (string) ($input['period_key'] ?? '');
        if (!in_array($board, $RESULT_BOARDS, true)) throw new DomainException('Unknown board.');
        if (!preg_match('/^[WM][0-9]{4}-[0-9]{2}$/', $key)) throw new DomainException('Choose a closed period.');
        $paid = RankingService::releaseHeld($board, $key);
        dashJson(['success' => true, 'message' => $paid ? "Paid {$paid} held prize" . ($paid === 1 ? '' : 's') . '.' : 'Nothing was waiting in that period.']);
    }

    /* Confirmed Hearnify ads grow the Solo weekly pool (shared 30% / 70% descending split). */
    if ($op === 'adpool') {
        require_once dirname(__DIR__, 3) . '/shared/rank-split.php';
        $p = PulseService::period('weekly');
        $pool = PulseService::adPool($db, $p);
        $n = count(PulseService::standings($db, $p['start_at'], $p['end_at'], 'weekly'));
        $cashShares = waizRankShares(max(0, (int) round((float) ($pool['cash_pool_php'] ?? 0) * 100)), $n, (int) $pool['places']);
        $cashShares = array_map(static fn($v) => round($v / 100, 2), $cashShares);
        dashJson(['success' => true, 'settings' => PulseService::adPoolSettings(), 'pool' => $pool, 'period' => $p['label'] ?? $p['key'], 'participants' => $n,
                  'shares' => array_slice(waizRankShares((int) $pool['points'], $n, (int) $pool['places']), 0, 10), 'cash_shares_php' => array_slice($cashShares, 0, 10)]);
    }
    if ($op === 'adpool_save') {
        if (function_exists('isMainAdmin') && !isMainAdmin()) throw new DomainException('Only the admin can change the Ad Bonus Pool.');
        $s = is_array($input['settings'] ?? null) ? $input['settings'] : [];
        $usd = (float) ($s['usd_per_1000'] ?? 1.0); $php = (float) ($s['php_per_usd'] ?? 60); $places = (int) ($s['places'] ?? 50);
        if ($usd < 0 || $usd > 100) throw new DomainException('Dollars per 1,000 ads must be 0–100.');
        if ($php < 1 || $php > 1000) throw new DomainException('Pesos per dollar must be 1–1,000.');
        if ($places < 3 || $places > 100) throw new DomainException('Paid places must be 3–100.');
        $set('pulse_adpool_enabled', !empty($s['enabled']) ? '1' : '0');
        $set('pulse_adpool_usd_per_1000', (string) round($usd, 4), 'string');
        // The dollar value is Hearnify's Watch Value (shared/watch-value.php): keep that copy in step — in its own row
        // (2026-11-30), because the whole copy does not fit hf_reward_settings' 255 characters on the strict live database.
        $wv = PulseService::watchValue();
        $wv['usd_per_1000'] = round($usd, 4);
        unset($wv['usd_per_1000_set']);
        PulseService::watchValueSave($db, $wv);
        $set('pulse_adpool_php_per_usd', (string) round($php, 4), 'string');
        $set('pulse_adpool_places', (string) $places);
        dashJson(['success' => true, 'message' => 'Ad Bonus Pool saved. It applies to this week and every week after.', 'settings' => PulseService::adPoolSettings()]);
    }
    /* Missing prizes: shown to real listeners but never paid (old minimum scores, held). Paid once. */
    if ($op === 'makegood_scan') dashJson(['success' => true] + RankingService::makeGoodScan(300));
    if ($op === 'makegood_pay') {
        if (function_exists('isMainAdmin') && !isMainAdmin()) throw new DomainException('Only the admin can pay missing prizes.');
        $r = RankingService::makeGoodPay();
        dashJson(['success' => true, 'result' => $r, 'message' => $r['paid'] ? 'Paid ' . number_format($r['paid']) . ' missing prize' . ($r['paid'] === 1 ? '' : 's') . ' — each listener is told in the app.' . ($r['failed'] ? ' ' . $r['failed'] . ' could not be paid; try again.' : '') : 'Nothing was missing.']);
    }

    if ($op === 'stats') {
        $days = 7;
        $runs = $db->query("SELECT DATE(claimed_at) d, COUNT(*) runs, COUNT(DISTINCT user_id) players, SUM(reward_points) points, ROUND(SUM(reward_cash), 2) cash,
                                   ROUND(AVG(accuracy),1) acc, SUM(rank_score = 0 AND score > 0) flagged, SUM(boost) boosted, SUM(shield_ms IS NOT NULL) shielded
                              FROM hf_pulse_runs WHERE status = 'claimed' AND claimed_at >= CURDATE() - INTERVAL {$days} DAY
                             GROUP BY DATE(claimed_at) ORDER BY d DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ads = $db->query("SELECT placement, COUNT(*) served, SUM(ad_value = 'valued') valued, SUM(ad_value = 'non_valued') non_valued,
                                  ROUND(SUM(IF(ad_value = 'valued', ad_price, 0)), 4) revenue
                             FROM hf_ad_claims WHERE status = 'consumed' AND placement IN ('pulse_claim','pulse_power','pulse_extra','tour_chest','gift_claim')
                              AND consumed_at >= CURDATE() - INTERVAL {$days} DAY
                            GROUP BY placement")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $invites = (int) $db->query('SELECT COUNT(*) FROM hf_pulse_invite_rewards WHERE created_at >= CURDATE() - INTERVAL 7 DAY')->fetchColumn();
        $invitePts = (int) $db->query('SELECT COALESCE(SUM(reward_points),0) FROM hf_pulse_invite_rewards WHERE created_at >= CURDATE() - INTERVAL 7 DAY')->fetchColumn();
        $rate = max(1.0, (float) (hfSettings()['ph_points_per_php'] ?? 1500));
        // What the two weekly boards can pay in one week, at most.
        $liab = [];
        foreach (['weekly', 'friends'] as $b) {
            $p = 0; $c = 0.0;
            foreach (PulseService::rewards($b) as $r) { if (!$r['active']) continue; if ($r['type'] === 'points') $p += (int) $r['amount']; elseif ($r['type'] === 'cash') $c += $r['amount']; $c += $r['cash']; }
            $liab[$b] = ['points' => $p, 'cash' => $c];
        }
        $tourMax = 0; $cfgT = TourService::settings();
        foreach (TourService::stops($db) as $st) $tourMax += $st['max'];
        $tourMax += $cfgT['lucky'] ? (int) max(array_merge([0], array_column(TourService::stops($db), 'max'))) * ($cfgT['lucky_mult'] - 1) : 0;
        dashJson(['success' => true, 'runs' => $runs, 'gift' => GiftService::stats($days), 'ads' => $ads, 'tour' => TourService::stats(),
                  'invites' => ['paid' => $invites, 'points' => $invitePts], 'points_per_php' => $rate,
                  'liability' => $liab + ['tour_per_listener' => $tourMax]]);
    }

    dashJson(['success' => false, 'message' => 'Unknown request.'], 422);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify pulse admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That could not be saved. Nothing was changed.'], 500);
}

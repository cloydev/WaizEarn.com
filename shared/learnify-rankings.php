<?php
declare(strict_types=1);
/**
 * LEARNIFY RANKINGS — the Weekly Ranking and the Weekly Invite Ranking.
 * (They replace the Weekly Keys Ranking; Keys were retired on 2026-09-11.)
 *
 * Loaded by BOTH monoliths — learnify/functions.php (the app) and the root
 * functions.php (the dashboard) — which each define what this needs: getDB(),
 * getRewardSetting(), saveRewardSetting(), waizCreditUserReward(),
 * insertPointsHistory(), maskUsername(), waizNormalizeAvatarForClient(),
 * getUserLevelLabel(), addNotification().
 *
 *   WEEKLY RANKING   Monday 00:00 → next Monday 00:00 (Manila). Score = the
 *                    player's own NEW correct answers that week: quiz answers
 *                    and first-attempt exam answers. Ad-skips, the quiz
 *                    correction bonus and 1v1 battles never count. No invites
 *                    needed. Ties go to whoever reached the score first.
 *   WEEKLY INVITE    Monday 00:00 → next Monday 00:00 (Manila), since
 *   RANKING          2026-10-05 (it was a calendar month). Score = correct
 *                    answers made THIS week by the friends the player invited
 *                    THIS week (referrals.created_at). When the week closes
 *                    those friends stop counting. Stored as board 'monthly'
 *                    (period keys I<year>-<week>) so the operator's prize
 *                    settings and every old payout row keep working.
 *
 * Both boards calculate decreasing prizes for places 1–30 from five funding tiers
 * in Points, Waiz Cash and XP by final position. Only real players rank: managed
 * (dummy) accounts and Auto Bot answers were removed from both boards on 2026-10-21.
 * Prizes pay their full final calculated amount outside activity caps. The first
 * request after a period closes settles it exactly once: waiz_rank_periods is
 * claimed with an INSERT, the standings are frozen into it, and every prized
 * place gets one payout row (UNIQUE board + period + user) written BEFORE its
 * credit, so a retry can never pay twice. Periods that closed before the
 * rankings launched are never settled. Payout status: 'paying' (claimed, its
 * credit in flight — see wlrFinishPay), 'paid', 'held' (autopay off — released
 * from the dashboard, or a credit that failed), 'unmet' (the place has no
 * configured prize), 'topup' (a past prize's missing remainder, being paid).
 *
 * 2026-10-19 / 2026-11-20 (operator):
 *   - AD BONUS POOL: confirmed Learnify ads fund the configured Watch Value, split 50/50
 *     between Points and Waiz Cash. At the default $0.60 Watch Value and ₱60/$, each
 *     fully funded 1,000 ads add 18,000 Points (₱18 equivalent) and 300 WC (also ₱18).
 *     Both parts use 30% / 70% descending rank shares (shared/rank-split.php) and are
 *     paid on top of each place's tier (bonus_points; period ad_ads/ad_points/ad_cash_wc).
 *   - The WEEKLY INVITE RANKING is retired (learnify_invite_retired_at): weeks that
 *     ended before it still settle and pay; no later week opens.
 *   - MAKE-GOOD: wlrMakeGoodScan/wlrMakeGoodQueue find and pay, once, prizes real
 *     players were shown but never fully received under older rules (per-place
 *     minimums → 'unmet' with a prize, 'held', Points clamped by the old daily
 *     ceiling). Operator-triggered from Dashboard › Learnify › Rankings.
 *   - wlrSettleDue runs each side job (bot ticks, reconcile) on its own, looks back
 *     8 weeks, and a managed-bot campaign can delay a week by 30 minutes at most.
 */

if (!defined('WLR_TZ')) define('WLR_TZ', 'Asia/Manila');
if (!defined('WLR_CUTOFF')) define('WLR_CUTOFF', 30);
if (!defined('WLR_SCHEMA_VERSION')) define('WLR_SCHEMA_VERSION', '7');

if (!function_exists('wlrEnsureSchema')) {

/* ========================================================================= */
/*  SCHEMA + ONE-TIME MIGRATIONS                                              */
/* ========================================================================= */

function wlrHasColumn(PDO $db, string $table, string $column): bool
{
    if (function_exists('tableHasColumn')) return tableHasColumn($db, $table, $column);
    try {
        $q = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $q->execute([$table, $column]);
        return (bool) $q->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function wlrEnsureSchema(?PDO $db = null): void
{
    static $done = false;
    if ($done) return;
    $db = $db ?: getDB();
    // DDL implicit-commits in MySQL: never inside a caller's transaction, and
    // latch only once the work has actually been looked at.
    if ($db->inTransaction()) return;
    $done = true;
    if (function_exists('ensureRewardSettingsSchema')) { try { ensureRewardSettingsSchema($db); } catch (Throwable $e) {} }
    try {
        $v = $db->query("SELECT setting_value FROM waiz_reward_settings WHERE setting_key = 'learnify_rankings_schema' LIMIT 1")->fetchColumn();
        if (trim((string) $v, '"') === WLR_SCHEMA_VERSION) return;
    } catch (Throwable $e) { /* settings table missing: fall through */ }

    $ok = true;
    $run = static function (string $sql, bool $required = false) use ($db, &$ok): void {
        try { $db->exec($sql); }
        catch (Throwable $e) { if ($required) { $ok = false; error_log('Learnify rankings schema: ' . $e->getMessage()); } }
    };
    $run("CREATE TABLE IF NOT EXISTS waiz_rank_counts (
        user_id INT(11) NOT NULL, day DATE NOT NULL,
        correct INT UNSIGNED NOT NULL DEFAULT 0,
        bot_correct INT UNSIGNED NOT NULL DEFAULT 0,
        bot_friend_correct INT UNSIGNED NOT NULL DEFAULT 0,
        bot_friends INT UNSIGNED NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (user_id, day), KEY idx_wrc_day (day, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true);
    $run("CREATE TABLE IF NOT EXISTS waiz_rank_periods (
        board VARCHAR(10) NOT NULL, period_key VARCHAR(16) NOT NULL,
        starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL,
        status ENUM('settling','settled') NOT NULL DEFAULT 'settling',
        standings_json MEDIUMTEXT NULL, participants INT UNSIGNED NOT NULL DEFAULT 0,
        settled_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (board, period_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true);
    $run("CREATE TABLE IF NOT EXISTS waiz_rank_payouts (
        id INT(11) NOT NULL AUTO_INCREMENT,
        board VARCHAR(10) NOT NULL, period_key VARCHAR(16) NOT NULL,
        user_id INT(11) NOT NULL, rank_pos SMALLINT UNSIGNED NOT NULL,
        score INT UNSIGNED NOT NULL DEFAULT 0, friends INT UNSIGNED NOT NULL DEFAULT 0,
        reward_points BIGINT UNSIGNED NOT NULL DEFAULT 0,
        reward_wc DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0,
        reward_xp INT UNSIGNED NOT NULL DEFAULT 0,
        credited_points BIGINT UNSIGNED NULL,
        status ENUM('paid','held','unmet','paying') NOT NULL,
        note VARCHAR(160) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        paid_at DATETIME NULL, claimed_at DATETIME NULL, seen_at DATETIME NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_wrp_once (board, period_key, user_id),
        KEY idx_wrp_user (user_id, seen_at),
        KEY idx_wrp_status (status, claimed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true);
    // v2: 'paying' + claimed_at — a prize whose credit was cut off half-way is
    // finished later (wlrReconcilePaying) instead of being lost or paid twice.
    $run("ALTER TABLE waiz_rank_payouts MODIFY status ENUM('paid','held','unmet','paying') NOT NULL", true);
    if (!wlrHasColumn($db, 'waiz_rank_payouts', 'claimed_at')) {
        $run("ALTER TABLE waiz_rank_payouts ADD COLUMN claimed_at DATETIME NULL AFTER paid_at", true);
        $run("ALTER TABLE waiz_rank_payouts ADD KEY idx_wrp_status (status, claimed_at)");
    }
    // v3: the Points a credit really paid — the daily earning ceiling can clamp
    // a prize. Operator-only: wlrUnseenPrizes() never sends it to the app.
    if (!wlrHasColumn($db, 'waiz_rank_payouts', 'credited_points')) {
        $run("ALTER TABLE waiz_rank_payouts ADD COLUMN credited_points BIGINT UNSIGNED NULL AFTER reward_xp", true);
    }
    // v4: Auto Bot answers are kept apart from real ones — bot_correct counts on
    // the account's own Weekly Ranking only, bot_friend_correct on its Monthly
    // Ranking only. Neither ever reaches an inviter's monthly score.
    if (!wlrHasColumn($db, 'waiz_rank_counts', 'bot_correct')) {
        $run("ALTER TABLE waiz_rank_counts ADD COLUMN bot_correct INT UNSIGNED NOT NULL DEFAULT 0 AFTER correct", true);
    }
    if (!wlrHasColumn($db, 'waiz_rank_counts', 'bot_friend_correct')) {
        $run("ALTER TABLE waiz_rank_counts ADD COLUMN bot_friend_correct INT UNSIGNED NOT NULL DEFAULT 0 AFTER bot_correct", true);
    }
    // Auto Bot "Invite friends" drip: the friend COUNT it grants used to touch
    // only users.successful_invites, so the Weekly Invite Ranking (which counts
    // referral rows) always showed 0 for it. bot_friends carries it there.
    if (!wlrHasColumn($db, 'waiz_rank_counts', 'bot_friends')) {
        $run("ALTER TABLE waiz_rank_counts ADD COLUMN bot_friends INT UNSIGNED NOT NULL DEFAULT 0 AFTER bot_friend_correct", true);
    }
    // v6–v7: the Ad Bonus Pool stores its Points and Waiz Cash shares by period; 'topup' pays the missing remainder
    // of a past prize the old daily ceiling clamped. The Weekly
    // Invite Ranking (board 'monthly') is retired: weeks that ended before learnify_invite_retired_at still settle.
    $run("ALTER TABLE waiz_rank_payouts MODIFY status ENUM('paid','held','unmet','paying','topup') NOT NULL", true);
    if (!wlrHasColumn($db, 'waiz_rank_payouts', 'bonus_points')) {
        $run("ALTER TABLE waiz_rank_payouts ADD COLUMN bonus_points BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER reward_xp", true);
    }
    if (!wlrHasColumn($db, 'waiz_rank_periods', 'ad_ads')) {
        $run("ALTER TABLE waiz_rank_periods ADD COLUMN ad_ads INT UNSIGNED NOT NULL DEFAULT 0 AFTER participants", true);
    }
    if (!wlrHasColumn($db, 'waiz_rank_periods', 'ad_points')) {
        $run("ALTER TABLE waiz_rank_periods ADD COLUMN ad_points BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER ad_ads", true);
    }
    if (!wlrHasColumn($db, 'waiz_rank_periods', 'ad_cash_wc')) {
        $run("ALTER TABLE waiz_rank_periods ADD COLUMN ad_cash_wc DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0 AFTER ad_points", true);
    }
    $run("INSERT IGNORE INTO waiz_reward_settings (setting_key, setting_value, updated_at) VALUES ('learnify_invite_retired_at', "
        . $db->quote(json_encode(['at' => date('Y-m-d H:i:s')])) . ", NOW())");
    try {
        $all = function_exists('getRewardSetting') ? getRewardSetting('learnify_rankings') : null;
        if (is_array($all) && (int) ($all['monthly']['enabled'] ?? 1) === 1 && function_exists('saveRewardSetting')) {
            $all['monthly']['enabled'] = 0;
            saveRewardSetting('learnify_rankings', $all);
        }
    } catch (Throwable $e) {}
    // The monthly board reads referrals by inviter and date.
    $run("ALTER TABLE referrals ADD INDEX idx_ref_referrer_created (referrer_id, created_at)");
    $run("INSERT IGNORE INTO waiz_reward_settings (setting_key, setting_value, updated_at) VALUES ('learnify_rankings_launch_at', "
        . $db->quote(json_encode(['at' => date('Y-m-d H:i:s')])) . ", NOW())");
    // Seed the prize ladder once, from the retired Keys Ranking's own prize
    // settings, so the operator's levels carry straight over.
    try {
        $has = $db->query("SELECT 1 FROM waiz_reward_settings WHERE setting_key = 'learnify_rankings' LIMIT 1")->fetchColumn();
        if (!$has && function_exists('saveRewardSetting')) {
            saveRewardSetting('learnify_rankings', ['weekly' => wlrDefaultBoard('weekly') + ['enabled' => 1, 'autopay' => 1],
                                                    'monthly' => wlrDefaultBoard('monthly') + ['enabled' => 1, 'autopay' => 1]]);
        }
    } catch (Throwable $e) {}
    wlrRetireKeys($db);
    if ($ok) {
        $run("INSERT INTO waiz_reward_settings (setting_key, setting_value, updated_at) VALUES ('learnify_rankings_schema', '\"" . WLR_SCHEMA_VERSION . "\"', NOW())
              ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()");
    }
}

/**
 * Retire the Keys, once. Every key still held and every unclaimed retained
 * bundle becomes Points at the Keys Ranking's own point_per_key, with a
 * points-history row, and the player is told once (users.key_convert_notice,
 * shown by the app). The migration row is claimed FIRST, so two requests can
 * never both convert.
 */
function wlrRetireKeys(PDO $db): void
{
    try {
        $claim = $db->prepare("INSERT IGNORE INTO waiz_reward_settings (setting_key, setting_value, updated_at) VALUES ('keys_retired_v1', ?, NOW())");
        $claim->execute([json_encode(['started_at' => date('c')])]);
        if ($claim->rowCount() !== 1) return;
        if (!wlrHasColumn($db, 'users', 'key_count')) return;
        $rate = 10.0;
        $cfg = function_exists('getRewardSetting') ? getRewardSetting('key_ranking') : null;
        if (is_array($cfg) && isset($cfg['point_per_key']) && is_numeric($cfg['point_per_key'])) $rate = max(0.0, (float) $cfg['point_per_key']);

        $keys = [];
        foreach ($db->query('SELECT id, key_count FROM users WHERE key_count > 0')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $keys[(int) $r['id']] = (int) $r['key_count'];
        }
        try {
            foreach ($db->query('SELECT user_id, SUM(key_count) k FROM waiz_key_retained WHERE claimed_at IS NULL GROUP BY user_id')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $keys[(int) $r['user_id']] = ($keys[(int) $r['user_id']] ?? 0) + (int) $r['k'];
            }
        } catch (Throwable $e) { /* no retained table */ }

        $set = ['key_count = 0'];
        if (wlrHasColumn($db, 'users', 'key_carry_claimed')) $set[] = 'key_carry_claimed = 0';
        $notice = wlrHasColumn($db, 'users', 'key_convert_notice');
        if ($notice) $set[] = 'key_convert_notice = ?';
        $zero = $db->prepare('UPDATE users SET ' . implode(', ', $set) . ' WHERE id = ?');
        $users = 0; $points = 0;
        foreach ($keys as $uid => $n) {
            $pts = (int) floor($n * $rate);
            $db->beginTransaction();
            try {
                if ($pts > 0) {
                    $db->prepare('UPDATE users SET points = points + ? WHERE id = ?')->execute([$pts, $uid]);
                    insertPointsHistory($db, [
                        'user_id' => $uid, 'source' => 'Keys retired', 'points' => $pts, 'status' => 'success',
                        'reason_detail' => number_format($n) . ' key' . ($n === 1 ? '' : 's') . ' converted at ' . rtrim(rtrim(number_format($rate, 2, '.', ''), '0'), '.') . ' points each when Keys were retired for the new Weekly Quiz and Invite Rankings.',
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                }
                $zero->execute($notice ? [$pts, $uid] : [$uid]);
                $db->commit();
                $users++; $points += $pts;
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                error_log("wlrRetireKeys user {$uid}: " . $e->getMessage());
            }
        }
        try { $db->exec('UPDATE waiz_key_retained SET claimed_at = NOW() WHERE claimed_at IS NULL'); } catch (Throwable $e) {}
        $db->prepare("UPDATE waiz_reward_settings SET setting_value = ?, updated_at = NOW() WHERE setting_key = 'keys_retired_v1'")
           ->execute([json_encode(['completed_at' => date('c'), 'rate' => $rate, 'users' => $users, 'points' => $points])]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('wlrRetireKeys: ' . $e->getMessage());
    }
}

/** The one-time "your keys became N points" notice, popped (and cleared) once. */
function wlrPopKeysNotice(int $userId): int
{
    if ($userId <= 0) return 0;
    try {
        $db = getDB();
        if (!wlrHasColumn($db, 'users', 'key_convert_notice')) return 0;
        $q = $db->prepare('SELECT key_convert_notice FROM users WHERE id = ?');
        $q->execute([$userId]);
        $pts = (int) ($q->fetchColumn() ?: 0);
        if ($pts > 0) $db->prepare('UPDATE users SET key_convert_notice = 0 WHERE id = ?')->execute([$userId]);
        return $pts;
    } catch (Throwable $e) {
        return 0;
    }
}

/* ========================================================================= */
/*  SETTINGS                                                                  */
/* ========================================================================= */

/**
 * Built-in prize ladder. The first seed copies the retired Keys Ranking's
 * prizes (top-3 points/Waiz Cash/XP; ranks 4–100 ladder → 4–10 and 11–30).
 */
function wlrDefaultBoard(string $board): array
{
    $k = function_exists('getRewardSetting') ? getRewardSetting('key_ranking') : null;
    $k = is_array($k) ? $k : [];
    $pts = array_values(array_map('intval', (array) ($k['top_points'] ?? [5000, 3000, 2000])));
    $wc  = array_values(array_map('floatval', (array) ($k['rank_wc'] ?? [0, 0, 0])));
    $xp  = array_values(array_map('intval', (array) ($k['top_xp'] ?? [0, 0, 0])));
    $p4 = (int) ($k['rank_4_100_points_from'] ?? 1000); $p100 = (int) ($k['rank_4_100_points_to'] ?? 50);
    $w4 = (float) ($k['rank_4_100_wc_from'] ?? 0);     $w100 = (float) ($k['rank_4_100_wc_to'] ?? 0);
    $xpRest = (int) ($k['rank_reward_xp'] ?? 25);
    $min = $board === 'monthly' ? [300, 250, 200, 100, 30] : [150, 120, 100, 50, 20];
    return ['tiers' => [
        'r1'     => ['points' => $pts[0] ?? 0, 'wc' => $wc[0] ?? 0, 'xp' => $xp[0] ?? 0, 'min' => $min[0], 'active' => 1],
        'r2'     => ['points' => $pts[1] ?? 0, 'wc' => $wc[1] ?? 0, 'xp' => $xp[1] ?? 0, 'min' => $min[1], 'active' => 1],
        'r3'     => ['points' => $pts[2] ?? 0, 'wc' => $wc[2] ?? 0, 'xp' => $xp[2] ?? 0, 'min' => $min[2], 'active' => 1],
        'r4_10'  => ['points' => $p4, 'wc' => round($w4, 2), 'xp' => $xpRest, 'min' => $min[3], 'active' => 1],
        'r11_30' => ['points' => (int) round(($p4 + $p100) / 2), 'wc' => round(($w4 + $w100) / 2, 2), 'xp' => $xpRest, 'min' => $min[4], 'active' => 1],
    ]];
}

/** Rank span and name of each tier. Structural — not editable. */
function wlrTierShape(): array
{
    return [
        'r1'     => ['from' => 1,  'to' => 1,  'label' => 'Champion'],
        'r2'     => ['from' => 2,  'to' => 2,  'label' => 'Runner-up'],
        'r3'     => ['from' => 3,  'to' => 3,  'label' => 'Third place'],
        'r4_10'  => ['from' => 4,  'to' => 10, 'label' => 'Top 10'],
        'r11_30' => ['from' => 11, 'to' => 30, 'label' => 'Top 30'],
    ];
}

function wlrSettings(bool $fresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$fresh) return $cache;
    // Safe default rewards, applied once on upload (owner, 2026-11-24): shared/reward-defaults.php.
    require_once __DIR__ . '/reward-defaults.php';
    waizRewardDefaultsLearnify();
    $cfg = function_exists('getRewardSetting') ? getRewardSetting('learnify_rankings', $fresh) : null;
    $cfg = is_array($cfg) ? $cfg : [];
    $out = [];
    foreach (['weekly', 'monthly'] as $board) {
        $c = is_array($cfg[$board] ?? null) ? $cfg[$board] : [];
        $d = wlrDefaultBoard($board)['tiers'];
        $tiers = [];
        foreach (wlrTierShape() as $key => $shape) {
            $t = is_array($c['tiers'][$key] ?? null) ? $c['tiers'][$key] : [];
            $tiers[$key] = [
                'key' => $key, 'rank_from' => $shape['from'], 'rank_to' => $shape['to'], 'label' => $shape['label'],
                'points' => max(0, (int) ($t['points'] ?? $d[$key]['points'])),
                'wc'     => max(0.0, round((float) ($t['wc'] ?? $d[$key]['wc']), 2)),
                'xp'     => max(0, (int) ($t['xp'] ?? $d[$key]['xp'])),
                'min'    => 0, // Final position determines the prize for every participant.
                'active' => (int) ($t['active'] ?? 1) === 1,
            ];
        }
        $out[$board] = [
            'enabled' => (int) ($c['enabled'] ?? 1) === 1,
            'autopay' => (int) ($c['autopay'] ?? 1) === 1,
            // A manual close belongs to one period only. The next natural
            // week/month therefore opens without an operator having to do it.
            'closed_period' => preg_match('/^[WM]\d{4}-\d{2}$/', (string) ($c['closed_period'] ?? '')) ? (string) $c['closed_period'] : '',
            'closed_at' => (string) ($c['closed_at'] ?? ''),
            'tiers'   => $tiers,
            // Places 31-100 used to convert their correct answers to Points. Retired 2026-11-15 (owner: "the
            // ranking tops are 1 to 30 only, and the fund splits over 1 to 30"): nothing below place 30 is ranked or paid.
            'convert_enabled' => false,
            'convert_ppa'     => max(0, min(100000, (int) ($c['convert_ppa'] ?? 1))),
        ];
    }
    return $cache = $out;
}

/** Save ONE board's switches and tiers (the dashboard edits one at a time). */
function wlrSaveBoardSettings(string $board, array $in): bool
{
    if (!in_array($board, ['weekly', 'monthly'], true) || !function_exists('saveRewardSetting')) return false;
    $all = wlrSettings(true);
    $cur = $all[$board];
    $tiers = [];
    foreach (wlrTierShape() as $key => $shape) {
        $t = is_array($in['tiers'][$key] ?? null) ? $in['tiers'][$key] : [];
        $old = $cur['tiers'][$key];
        $tiers[$key] = [
            'points' => array_key_exists('points', $t) ? max(0, min(2000000000, (int) $t['points'])) : $old['points'],
            'wc'     => array_key_exists('wc', $t) ? max(0.0, min(10000000.0, round((float) $t['wc'], 2))) : $old['wc'],
            'xp'     => array_key_exists('xp', $t) ? max(0, min(10000000, (int) $t['xp'])) : $old['xp'],
            'min'    => array_key_exists('min', $t) ? max(0, min(1000000, (int) $t['min'])) : $old['min'],
            'active' => array_key_exists('active', $t) ? (!empty($t['active']) ? 1 : 0) : ($old['active'] ? 1 : 0),
        ];
    }
    $candidate=[];
    foreach(wlrTierShape() as $key=>$shape)$candidate[$key]=$tiers[$key]+['key'=>$key,'rank_from'=>$shape['from'],'rank_to'=>$shape['to'],'label'=>$shape['label']];
    $calculated=wlrPrizeSchedule($candidate);
    if(array_sum(array_column($calculated,'points'))>0)waizRankAssertDistinct($calculated,['points'=>1]);
    $stored = [];
    foreach (['weekly', 'monthly'] as $b) {
        $src = $b === $board ? ['enabled' => array_key_exists('enabled', $in) ? (!empty($in['enabled']) ? 1 : 0) : ($cur['enabled'] ? 1 : 0),
                                'autopay' => array_key_exists('autopay', $in) ? (!empty($in['autopay']) ? 1 : 0) : ($cur['autopay'] ? 1 : 0),
                                'closed_period' => $cur['closed_period'], 'closed_at' => $cur['closed_at'],
                                'convert_enabled' => array_key_exists('convert_enabled', $in) ? (!empty($in['convert_enabled']) ? 1 : 0) : ($cur['convert_enabled'] ? 1 : 0),
                                'convert_ppa' => array_key_exists('convert_ppa', $in) ? max(0, min(100000, (int) $in['convert_ppa'])) : $cur['convert_ppa'],
                                'tiers' => $tiers]
                             : ['enabled' => $all[$b]['enabled'] ? 1 : 0, 'autopay' => $all[$b]['autopay'] ? 1 : 0,
                                'closed_period' => $all[$b]['closed_period'], 'closed_at' => $all[$b]['closed_at'],
                                'convert_enabled' => $all[$b]['convert_enabled'] ? 1 : 0, 'convert_ppa' => $all[$b]['convert_ppa'],
                                'tiers' => array_map(static fn($t) => ['points' => $t['points'], 'wc' => $t['wc'], 'xp' => $t['xp'], 'min' => $t['min'], 'active' => $t['active'] ? 1 : 0], $all[$b]['tiers'])];
        $stored[$b] = $src;
    }
    $ok = saveRewardSetting('learnify_rankings', $stored);
    wlrSettings(true);
    return $ok;
}

/** Close and freeze the current board once. This is intentionally irreversible
 * for that period: reopening after prizes were created could pay one result and
 * display another. The next week/month opens automatically. */
function wlrCloseCurrent(string $board, ?DateTimeImmutable $at = null): array
{
    $board = $board === 'monthly' ? 'monthly' : 'weekly';
    $db = getDB();
    wlrEnsureSchema($db);
    $p = $board === 'monthly' ? wlrMonth($at) : wlrWeek($at);
    $all = wlrSettings(true);
    if (!$all[$board]['enabled']) throw new DomainException('Turn this ranking on before closing it.');
    if ($all[$board]['closed_period'] === $p['key']) return ['closed' => true, 'period' => $p['key'], 'already' => true];

    // Claiming the normal period key makes settlement idempotent. Its stored
    // standings are the immutable snapshot used by both dashboard and app.
    wlrSettle($db, $p, true);
    $q = $db->prepare("SELECT status FROM waiz_rank_periods WHERE board = ? AND period_key = ?");
    $q->execute([$board, $p['key']]);
    if ($q->fetchColumn() !== 'settled') throw new RuntimeException('The ranking could not be frozen. Please try again.');

    $all[$board]['closed_period'] = $p['key'];
    $all[$board]['closed_at'] = (new DateTimeImmutable('now', new DateTimeZone(WLR_TZ)))->format(DATE_ATOM);
    $stored = [];
    foreach (['weekly', 'monthly'] as $b) {
        $c = $all[$b];
        $stored[$b] = ['enabled' => $c['enabled'] ? 1 : 0, 'autopay' => $c['autopay'] ? 1 : 0,
            'closed_period' => $c['closed_period'], 'closed_at' => $c['closed_at'],
            'tiers' => array_map(static fn($t) => ['points' => $t['points'], 'wc' => $t['wc'], 'xp' => $t['xp'], 'min' => $t['min'], 'active' => $t['active'] ? 1 : 0], $c['tiers'])];
    }
    if (!saveRewardSetting('learnify_rankings', $stored)) throw new RuntimeException('The frozen result was saved, but its closed switch could not be saved.');
    wlrSettings(true);

    if (wlrAutobotSchema($db)) {
        $col = $board === 'monthly' ? 'month_period' : 'week_period';
        $what = $board === 'monthly' ? "Weekly Invite Ranking closed; invited friends' answers stopped." : 'Weekly Ranking closed; weekly drops stopped.';
        $u = $db->prepare("UPDATE waiz_user_autobot SET {$col} = '', ended_note = LEFT(CONCAT_WS(' ', NULLIF(ended_note, ''), ?), 190), updated_at = NOW() WHERE user_id > 0 AND {$col} = ?");
        $u->execute([$what, $p['key']]);
        $db->exec("UPDATE waiz_user_autobot SET active = 0, updated_at = NOW() WHERE user_id > 0 AND active = 1 AND week_period = '' AND month_period = ''");
    }
    return ['closed' => true, 'period' => $p['key'], 'already' => false];
}

function wlrTierFor(array $tiers, int $rank): ?array
{
    foreach ($tiers as $t) {
        if ($t['active'] && $rank >= $t['rank_from'] && $rank <= $t['rank_to'] && ($t['points'] > 0 || $t['wc'] > 0 || $t['xp'] > 0)) return $t;
    }
    return null;
}

/** Only Points use the descending ladder. Cash and XP retain their configured per-place amounts. */
function wlrPrizeSchedule(array $tiers): array
{
    require_once __DIR__.'/rank-split.php';
    $rows=[];
    for($rank=1;$rank<=WLR_CUTOFF;$rank++){
        $tier=wlrTierFor($tiers,$rank);
        if($tier)$rows[$rank]=array_replace($tier,['key'=>'rank_'.$rank,'rank_from'=>$rank,'rank_to'=>$rank]);
    }
    return waizRankPrizeLadder($rows,['points'=>1]);
}

/** The same base rewards are used by the live board and its frozen settlement. */
function wlrPrizesForEntries(array $cfg,array $entries): array
{
    $schedule=wlrPrizeSchedule($cfg['tiers']);$rows=[];$converted=false;
    foreach($entries as $i=>$entry){
        $rank=$i+1;
        if(isset($schedule[$rank]))$rows[$rank]=$schedule[$rank];
        elseif($rank>WLR_CUTOFF&&$rank<=100&&!empty($cfg['convert_enabled'])&&(int)$entry['score']>0){
            $points=(int)$entry['score']*(int)$cfg['convert_ppa'];
            if($points>0){$rows[$rank]=['key'=>'rank_'.$rank,'rank_from'=>$rank,'rank_to'=>$rank,'label'=>'Answer conversion','points'=>$points,'wc'=>0.0,'xp'=>0,'min'=>0,'active'=>true];$converted=true;}
        }
    }
    // Answer conversions also belong to their final-ranked recipients. Their
    // combined Points budget must not make a lower rank outrank a higher one.
    return $converted?waizRankPrizeLadder($rows,['points'=>1]):$rows;
}

/* ========================================================================= */
/*  PERIODS                                                                   */
/* ========================================================================= */

function wlrWeek(?DateTimeImmutable $at = null): array
{
    $tz = new DateTimeZone(WLR_TZ);
    $at = $at ? $at->setTimezone($tz) : new DateTimeImmutable('now', $tz);
    $start = $at->modify('monday this week')->setTime(0, 0);
    $end = $start->modify('+7 days');
    return wlrPeriod('weekly', 'W' . $start->format('o-W'), $start, $end, $start->format('M j') . ' – ' . $end->modify('-1 day')->format('M j'));
}

function wlrMonth(?DateTimeImmutable $at = null): array
{
    $tz = new DateTimeZone(WLR_TZ);
    $at = $at ? $at->setTimezone($tz) : new DateTimeImmutable('now', $tz);
    // The former invite board now has its own seven-day weekly period.
    // Keep the stored board identifier for existing settings and prize history;
    // new I-prefixed keys cannot collide with old calendar-month snapshots.
    $start = $at->setTime(0, 0)->modify('-' . ((int) $at->format('N') - 1) . ' days');
    $end = $start->modify('+7 days');
    return wlrPeriod('monthly', 'I' . $start->format('o-W'), $start, $end,
        $start->format('M j') . ' – ' . $end->modify('-1 day')->format('M j'));
}

function wlrPeriod(string $board, string $key, DateTimeImmutable $s, DateTimeImmutable $e, string $label): array
{
    return [
        'board' => $board, 'key' => $key, 'label' => $label,
        'start_at' => $s->format('Y-m-d H:i:s'), 'end_at' => $e->format('Y-m-d H:i:s'),
        'start_date' => $s->format('Y-m-d'), 'end_date' => $e->format('Y-m-d'),
        'start_iso' => $s->format(DATE_ATOM), 'end_iso' => $e->format(DATE_ATOM),
        'ends_in' => max(0, $e->getTimestamp() - time()),
    ];
}

function wlrLaunchTs(): int
{
    $v = function_exists('getRewardSetting') ? getRewardSetting('learnify_rankings_launch_at') : null;
    $ts = is_array($v) && !empty($v['at']) ? strtotime((string) $v['at']) : false;
    return $ts ?: time();
}

/* ========================================================================= */
/*  COUNTING                                                                  */
/* ========================================================================= */

/**
 * One (or more) NEW correct answers for today's Manila date. Pure DML, safe
 * inside or outside a caller's transaction. Called from the quiz and the exam
 * — never from 1v1 battles or the correction bonus.
 */
function wlrRecordCorrect(int $userId, int $n = 1): void
{
    if ($userId <= 0 || $n <= 0) return;
    $day = (new DateTimeImmutable('now', new DateTimeZone(WLR_TZ)))->format('Y-m-d');
    $sql = 'INSERT INTO waiz_rank_counts (user_id, day, correct, updated_at) VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE correct = correct + VALUES(correct), updated_at = NOW()';
    $db = getDB();
    try {
        $db->prepare($sql)->execute([$userId, $day, $n]);
    } catch (Throwable $e) {
        // First answer after a fresh deploy: create the table (never inside a
        // transaction) and try once more.
        if ($db->inTransaction()) { error_log('wlrRecordCorrect: ' . $e->getMessage()); return; }
        try { wlrEnsureSchema($db); $db->prepare($sql)->execute([$userId, $day, $n]); }
        catch (Throwable $e2) { error_log('wlrRecordCorrect: ' . $e2->getMessage()); }
    }
}

/* ========================================================================= */
/*  AUTO BOT × RANKINGS  (dashboard › Users › Auto Bot)                       */
/* ========================================================================= */

/**
 * Auto Bot answers for today's Manila date, kept apart from real answers so
 * they move exactly one board and nothing else (no quests, tasks or rewards):
 *   'weekly'  → bot_correct: this account's OWN Weekly Ranking.
 *   'monthly' → bot_friend_correct: this account's Weekly Invite Ranking, as answers
 *               of the friends it invited.
 */
function wlrRecordBotAnswers(int $userId, int $n, string $board): void
{
    // Retired 2026-10-21: simulated answers never enter a ranking again.
    return;
    if ($userId <= 0 || $n <= 0) return;
    $col = match ($board) { 'monthly' => 'bot_friend_correct', 'friends' => 'bot_friends', default => 'bot_correct' };
    $day = (new DateTimeImmutable('now', new DateTimeZone(WLR_TZ)))->format('Y-m-d');
    $db = getDB();
    wlrEnsureSchema($db);
    $db->prepare("INSERT INTO waiz_rank_counts (user_id, day, {$col}, updated_at) VALUES (?, ?, ?, NOW())
                  ON DUPLICATE KEY UPDATE {$col} = {$col} + VALUES({$col}), updated_at = NOW()")
       ->execute([$userId, $day, $n]);
}

/**
 * The Auto Bot's ranking columns on waiz_user_autobot (both monoliths call
 * this; the dashboard creates the table). week_period / month_period name the
 * ranking period a group was switched on in. Returns false while the table
 * does not exist yet.
 */
function wlrAutobotSchema(PDO $db): bool
{
    static $ready = false;
    if ($ready) return true;
    if ($db->inTransaction()) return false;
    try {
        $has = $db->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_user_autobot'")->fetchColumn();
        if (!$has) return false;
        $newWeek = !wlrHasColumn($db, 'waiz_user_autobot', 'week_period');
        foreach ([
            'friends_amount'  => 'INT(11) NOT NULL DEFAULT 0',
            'friends_hours'   => 'INT(11) NOT NULL DEFAULT 0',
            'friends_last_at' => 'DATETIME DEFAULT NULL',
            'week_period'     => "VARCHAR(16) NOT NULL DEFAULT ''",
            'month_period'    => "VARCHAR(16) NOT NULL DEFAULT ''",
            'ended_note'      => "VARCHAR(190) NOT NULL DEFAULT ''",
            'weekly_enabled'  => 'TINYINT(1) NOT NULL DEFAULT 1',
            'monthly_enabled' => 'TINYINT(1) NOT NULL DEFAULT 1',
            'other_enabled'   => 'TINYINT(1) NOT NULL DEFAULT 1',
            'invites_enabled' => 'TINYINT(1) NOT NULL DEFAULT 1',
        ] as $col => $def) {
            if (!wlrHasColumn($db, 'waiz_user_autobot', $col)) $db->exec("ALTER TABLE waiz_user_autobot ADD COLUMN {$col} {$def}");
        }
        // Assignments switched on before drips had periods were running this week.
        if ($newWeek) {
            $db->prepare("UPDATE waiz_user_autobot SET week_period = ? WHERE user_id > 0 AND active = 1")->execute([wlrWeek()['key']]);
        }
        return $ready = true;
    } catch (Throwable $e) {
        error_log('wlrAutobotSchema: ' . $e->getMessage());
        return false;
    }
}

/** "Sep 8 – Sep 14" for W2026-37, "September 2026" for M2026-09. */
function wlrPeriodLabelForKey(string $key): string
{
    $tz = new DateTimeZone(WLR_TZ);
    if (preg_match('/^[WI](\d{4})-(\d{1,2})$/', $key, $m)) {
        return wlrWeek((new DateTimeImmutable('now', $tz))->setISODate((int) $m[1], (int) $m[2])->setTime(12, 0))['label'];
    }
    if (preg_match('/^M(\d{4})-(\d{2})$/', $key, $m)) {
        return (new DateTimeImmutable("{$m[1]}-{$m[2]}-15 12:00:00", $tz))->format('F Y');
    }
    return $key;
}

/**
 * Auto Bot drips end with the ranking they feed. The weekly drops — "my
 * ranking answers", Points, XP, Waiz Cash and invites — stop when the Weekly
 * Ranking week they were switched on in closes; "invited friends' answers"
 * stop when their Weekly Invite Ranking month closes. A note says which ranking
 * closed, and an Auto Bot with nothing left running is switched off. Safe to
 * call any time: it compares stored periods with the current ones.
 */
function wlrAutobotExpire(PDO $db): int
{
    if (!wlrAutobotSchema($db)) return 0;
    $ended = 0;
    try {
        foreach ([['week_period', wlrWeek()['key'], 'Weekly Ranking', 'weekly drops'],
                  ['month_period', wlrMonth()['key'], 'Weekly Invite Ranking', "invited friends' answers"]] as [$col, $current, $board, $what]) {
            $q = $db->prepare("SELECT DISTINCT {$col} FROM waiz_user_autobot WHERE user_id > 0 AND {$col} <> '' AND {$col} <> ?");
            $q->execute([$current]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $old) {
                $note = "The {$board} (" . wlrPeriodLabelForKey((string) $old) . ") closed, so its {$what} stopped.";
                $flags = $col === 'week_period' ? 'weekly_enabled = 0, other_enabled = 0, invites_enabled = 0,' : 'monthly_enabled = 0,';
                $u = $db->prepare("UPDATE waiz_user_autobot SET {$col} = '', {$flags} ended_note = LEFT(CONCAT_WS(' ', NULLIF(ended_note, ''), ?), 190), updated_at = NOW()
                                    WHERE user_id > 0 AND {$col} = ?");
                $u->execute([$note, $old]);
                $ended += $u->rowCount();
            }
        }
        $db->exec("UPDATE waiz_user_autobot SET active = 0, updated_at = NOW()
                    WHERE user_id > 0 AND active = 1 AND week_period = '' AND month_period = ''");
    } catch (Throwable $e) {
        error_log('wlrAutobotExpire: ' . $e->getMessage());
    }
    return $ended;
}

/** Weekly standings: own correct answers in the week (plus this account's own Auto Bot answers), best first. */
function wlrWeeklyEntries(PDO $db, array $p): array
{
    $st = $db->prepare(
        "SELECT x.user_id, x.score, x.last_at, u.username, u.avatar, u.level
           FROM (SELECT user_id, SUM(correct) AS score, MAX(updated_at) AS last_at
                   FROM waiz_rank_counts WHERE day >= ? AND day < ?
                  GROUP BY user_id) x
           JOIN users u ON u.id = x.user_id AND (u.status IS NULL OR u.status = 'active') AND COALESCE(u.is_dummy, 0) = 0
          WHERE x.score > 0
          ORDER BY x.score DESC, x.last_at ASC, x.user_id ASC");
    $st->execute([$p['start_date'], $p['end_date']]);
    return array_map(static fn($r) => [
        'user_id' => (int) $r['user_id'], 'username' => (string) $r['username'], 'avatar' => $r['avatar'],
        'level' => (int) ($r['level'] ?? 1), 'score' => (int) $r['score'], 'friends' => 0, 'last_at' => (string) $r['last_at'],
    ], $st->fetchAll(PDO::FETCH_ASSOC) ?: []);
}

/**
 * Monthly standings: correct answers made in the month by the friends each
 * player invited in the month. Friends invited earlier never count.
 */
function wlrMonthlyEntries(PDO $db, array $p): array
{
    // Until the v5 migration has added bot_friends (a deploy race, or a host that
    // refused the ALTER) the board must keep working, so fall back to 0.
    $bf = wlrHasColumn($db, 'waiz_rank_counts', 'bot_friends') ? 'bot_friends' : '0';
    // Real friends' answers come only from `correct`; an account's own Auto Bot
    // "invited friends' answers" (bot_friend_correct) join its OWN standing only.
    $st = $db->prepare(
        "SELECT y.user_id, SUM(y.friends) AS friends, SUM(y.score) AS score, MAX(y.last_at) AS last_at,
                u.username, u.avatar, u.level
           FROM (SELECT f.referrer_id AS user_id, COUNT(DISTINCT f.referred_id) AS friends,
                        COALESCE(SUM(c.correct), 0) AS score, MAX(c.updated_at) AS last_at, 0 AS botf
                   FROM (SELECT DISTINCT referrer_id, referred_id FROM referrals
                          WHERE created_at >= ? AND created_at < ? AND referrer_id <> referred_id) f
                   LEFT JOIN waiz_rank_counts c ON c.user_id = f.referred_id AND c.day >= ? AND c.day < ?
                  GROUP BY f.referrer_id) y
           JOIN users u ON u.id = y.user_id AND (u.status IS NULL OR u.status = 'active') AND COALESCE(u.is_dummy, 0) = 0
          GROUP BY y.user_id, u.username, u.avatar, u.level
         HAVING score > 0
          ORDER BY score DESC, friends DESC, last_at ASC, y.user_id ASC");
    unset($bf); // (bot friends no longer count — 2026-10-21)
    $st->execute([$p['start_at'], $p['end_at'], $p['start_date'], $p['end_date']]);
    return array_map(static fn($r) => [
        'user_id' => (int) $r['user_id'], 'username' => (string) $r['username'], 'avatar' => $r['avatar'],
        'level' => (int) ($r['level'] ?? 1), 'score' => (int) $r['score'], 'friends' => (int) $r['friends'], 'last_at' => (string) $r['last_at'],
    ], $st->fetchAll(PDO::FETCH_ASSOC) ?: []);
}

function wlrEntries(PDO $db, array $p): array
{
    return $p['board'] === 'monthly' ? wlrMonthlyEntries($db, $p) : wlrWeeklyEntries($db, $p);
}

function wlrMask(string $name, bool $isSelf = false): string
{
    require_once __DIR__ . '/public-names.php';
    return waizMaskPublicName($name, $isSelf);
}

function wlrAvatar($avatar): string
{
    return function_exists('waizNormalizeAvatarForClient') ? waizNormalizeAvatarForClient((string) ($avatar ?? 'default')) : (string) ($avatar ?? '');
}

/** One public row: masked name, never an id. */
function wlrPublicRow(array $e, int $rank, int $uid): array
{
    return [
        // Your own row shows your real name; everyone else is masked.
        'rank' => $rank, 'name' => wlrMask((string) $e['username'], $e['user_id'] === $uid), 'avatar' => wlrAvatar($e['avatar']),
        'score' => $e['score'], 'friends' => $e['friends'],
        'level_name' => function_exists('getUserLevelLabel') ? getUserLevelLabel((int) $e['level']) : '',
        'you' => $e['user_id'] === $uid,
    ];
}

/** This player's position on a live board (1 = leader, 0 = not ranked). */
function wlrUserRank(int $userId, string $board = 'weekly'): int
{
    if ($userId <= 0) return 0;
    try {
        $db = getDB();
        wlrEnsureSchema($db);
        $p = $board === 'monthly' ? wlrMonth() : wlrWeek();
        foreach (wlrEntries($db, $p) as $i => $e) if ($e['user_id'] === $userId) return $i + 1;
        return 0;
    } catch (Throwable $e) {
        return 0;
    }
}

/* ========================================================================= */
/*  WHAT THE APP DRAWS                                                        */
/* ========================================================================= */

function wlrBoard(int $uid, string $board): array
{
    $board = $board === 'monthly' ? 'monthly' : 'weekly';
    $db = getDB();
    wlrEnsureSchema($db);
    wlrSettleDue();
    $cfg = wlrSettings()[$board];
    $p = $board === 'monthly' ? wlrMonth() : wlrWeek();
    $closed = $cfg['closed_period'] === $p['key'];
    $entries = $closed ? wlrFrozenEntries($db, $board, $p['key']) : wlrEntries($db, $p);
    $schedule=$closed?[]:wlrPrizeSchedule($cfg['tiers']);
    $baseRewards=$closed?[]:wlrPrizesForEntries($cfg,$entries);
    if($closed)foreach($entries as $i=>$entry){
        if(is_array($entry['prize']??null))$baseRewards[$i+1]=array_replace($entry['prize'],[
            'points'=>max(0,(int)$entry['prize']['points']-(int)($entry['bonus']??0)),
            'wc'=>max(0.0,(float)$entry['prize']['wc']-(float)($entry['cash_bonus_wc']??0)),
        ]);
    }
    foreach($baseRewards as $rank=>$reward)$schedule[$rank]=array_replace($reward,['key'=>'rank_'.$rank,'rank_from'=>$rank,'rank_to'=>$rank,'label'=>'#'.$rank,'active'=>true,'min'=>0]);
    ksort($schedule,SORT_NUMERIC);
    // Ad Bonus Pool (weekly): a live estimate over the current standings; a closed week shows its frozen pool.
    $pool = null; $shares = [];
    $cashShares = [];
    if ($board === 'weekly') {
        $pool = wlrAdPool($db, $p);
        if ($closed) {
            try {
                $f = $db->prepare('SELECT ad_ads, ad_points, ad_cash_wc FROM waiz_rank_periods WHERE board = ? AND period_key = ?');
                $f->execute([$board, $p['key']]);
                if ($fz = $f->fetch(PDO::FETCH_ASSOC)) {
                    $pool['ads'] = (int) $fz['ad_ads'];
                    $pool['points'] = (int) $fz['ad_points'];
                    $pool['cash_pool_wc'] = (float) $fz['ad_cash_wc'];
                }
            } catch (Throwable $e) {}
        }
        $shares = $closed?array_map(static fn($e)=>(int)($e['bonus']??0),$entries):($pool['enabled'] ? wlrAdShares((int) $pool['points'], count($entries), (int) $pool['places']) : []);
        $cashShares = $closed
            ? array_map(static fn($e) => round((float) ($e['cash_bonus_wc'] ?? 0), 2), $entries)
            : ($pool['enabled'] ? wlrAdCashShares((float) ($pool['cash_pool_wc'] ?? 0), count($entries), (int) $pool['places']) : []);
    }
    if ($pool) {
        require_once __DIR__ . '/ranking-ad-cooldown.php';
        $pool += waizRankingAdState($db, 'learnify', $uid);
        if (!empty($pool['enabled']) && !$closed) $pool['next_each'] = wlrAdPointsForNext($db, $uid);
    }
    $rows = []; $me = null; $above = null;
    $displayCutoff = WLR_CUTOFF;   // the board shows places 1–30 only (2026-11-15; the Weekly board showed 100)
    foreach ($entries as $i => $e) {
        $rank = $i + 1;
        if ($rank <= $displayCutoff) $rows[] = wlrPublicRow($e, $rank, $uid);
        if ($e['user_id'] === $uid) {
            $me = wlrPublicRow($e, $rank, $uid);
            if ($above) { $me['gap'] = $above['score'] - $e['score'] + 1; $me['next_name'] = wlrMask($above['username']); }
        }
        $above = $e;
    }
    if (!$me) $me = wlrUnrankedMe($db, $p, $uid);
    $me['logged_in'] = $uid > 0;
    foreach ($rows as &$row) {
        $row['bonus'] = (int) ($shares[$row['rank'] - 1] ?? 0);
        $row['cash_bonus_wc'] = (float) ($cashShares[$row['rank'] - 1] ?? 0);
    }
    unset($row);
    $me['bonus'] = !empty($me['rank']) ? (int) ($shares[(int) $me['rank'] - 1] ?? 0) : 0;
    $me['cash_bonus_wc'] = !empty($me['rank']) ? (float) ($cashShares[(int) $me['rank'] - 1] ?? 0) : 0.0;
    $tiers = array_values(array_map(static fn($t) => [
        'key' => $t['key'], 'rank_from' => $t['rank_from'], 'rank_to' => $t['rank_to'], 'label' => $t['label'],
        'points' => $t['points'], 'wc' => $t['wc'], 'xp' => $t['xp'], 'min' => $t['min'], 'active' => $t['active'],
    ], $schedule));
    $prevStart = (new DateTimeImmutable($p['start_at'], new DateTimeZone(WLR_TZ)))->modify('-1 day');
    $prev = $board === 'monthly' ? wlrMonth($prevStart) : wlrWeek($prevStart);
    return [
        'ok' => true, 'board' => $board, 'enabled' => $cfg['enabled'],
        'closed' => $closed, 'closed_at' => $closed ? $cfg['closed_at'] : '',
        'period' => array_diff_key($p, ['start_date' => 1, 'end_date' => 1]),
        'rows' => $rows, 'me' => $me, 'participants' => count($entries),
        'leader_score' => (int) ($entries[0]['score'] ?? 0),
        'to_top30' => count($entries) >= WLR_CUTOFF ? $entries[WLR_CUTOFF - 1]['score'] + 1 : 1,
        'tiers' => $tiers,
        'champions' => wlrChampions($db, $board, $prev['key']),
        'last_week_winners' => wlrLastWeekWinners($db, $board, $prev['key'], $uid),
        // Every shown place's ad share (2026-10-23): the app adds it to the place's prize and shows ONE number.
        'ad_pool' => $pool ? $pool + ['first' => (int) ($shares[0] ?? 0), 'shares' => array_slice($shares, 0, $displayCutoff),
            'cash_first_wc' => (float) ($cashShares[0] ?? 0), 'cash_shares_wc' => array_slice($cashShares, 0, $displayCutoff)] : null,
        'retired' => $board === 'monthly' && wlrInviteRetiredAt() > 0,
        'prizes' => wlrUnseenPrizes($uid),
        'keys_notice' => wlrPopKeysNotice($uid),
    ];
}

/** Convert a settled snapshot back to the private entry shape used by the
 * renderers. No live score can move a manually closed board. */
function wlrFrozenEntries(PDO $db, string $board, string $key): array
{
    try {
        $q = $db->prepare("SELECT standings_json FROM waiz_rank_periods WHERE board = ? AND period_key = ? AND status = 'settled'");
        $q->execute([$board, $key]);
        $rows = json_decode((string) ($q->fetchColumn() ?: '[]'), true) ?: [];
        $q=$db->prepare('SELECT user_id,reward_points,reward_wc,reward_xp,bonus_points FROM waiz_rank_payouts WHERE board=? AND period_key=?');$q->execute([$board,$key]);
        $paid=array_column($q->fetchAll(PDO::FETCH_ASSOC),null,'user_id');
        foreach($rows as &$row){
            $award=$paid[(int)($row['uid']??0)]??null;
            if($award){$row['prize']=['points'=>(int)$award['reward_points'],'wc'=>(float)$award['reward_wc'],'xp'=>(int)$award['reward_xp']];$row['bonus']=(int)$award['bonus_points'];}
        }unset($row);
        return array_map(static fn($r) => [
            'user_id' => (int) ($r['uid'] ?? 0), 'username' => (string) ($r['username'] ?? $r['name'] ?? ''),
            'avatar' => (string) ($r['avatar'] ?? ''), 'level' => 1,
            'score' => (int) ($r['score'] ?? 0), 'friends' => (int) ($r['friends'] ?? 0), 'last_at' => '', 'prize'=>$r['prize']??null,
            'bonus'=>(int)($r['bonus']??0), 'cash_bonus_wc'=>round((float)($r['cash_bonus_wc']??0),2),
        ], $rows);
    } catch (Throwable $e) { return []; }
}

/** "You" while outside the board: your score (and friends) so far, no rank. */
function wlrUnrankedMe(PDO $db, array $p, int $uid): array
{
    $me = ['rank' => 0, 'name' => '', 'avatar' => '', 'score' => 0, 'friends' => 0, 'level_name' => '', 'you' => true];
    if ($uid <= 0) return $me;
    try {
        $u = $db->prepare('SELECT username, avatar, level FROM users WHERE id = ?');
        $u->execute([$uid]);
        $row = $u->fetch(PDO::FETCH_ASSOC) ?: [];
        $me['name'] = (string) ($row['username'] ?? '');   // the viewer
        $me['avatar'] = wlrAvatar($row['avatar'] ?? 'default');
        $me['level_name'] = function_exists('getUserLevelLabel') ? getUserLevelLabel((int) ($row['level'] ?? 1)) : '';
        if ($p['board'] === 'monthly') {
            $f = $db->prepare('SELECT COUNT(DISTINCT referred_id) FROM referrals WHERE referrer_id = ? AND created_at >= ? AND created_at < ?');
            $f->execute([$uid, $p['start_at'], $p['end_at']]);
            $me['friends'] = (int) $f->fetchColumn();
        } else {
            $s = $db->prepare('SELECT COALESCE(SUM(correct), 0) FROM waiz_rank_counts WHERE user_id = ? AND day >= ? AND day < ?');
            $s->execute([$uid, $p['start_date'], $p['end_date']]);
            $me['score'] = (int) $s->fetchColumn();
        }
    } catch (Throwable $e) {}
    return $me;
}

function wlrChampions(PDO $db, string $board, string $key): array
{
    try {
        $q = $db->prepare("SELECT standings_json FROM waiz_rank_periods WHERE board = ? AND period_key = ? AND status = 'settled'");
        $q->execute([$board, $key]);
        $rows = json_decode((string) ($q->fetchColumn() ?: '[]'), true) ?: [];
        return array_map(static fn($r) => ['rank' => (int) $r['rank'], 'name' => (string) $r['name'], 'avatar' => (string) ($r['avatar'] ?? ''),
                                           'score' => (int) ($r['score'] ?? 0), 'friends' => (int) ($r['friends'] ?? 0)], array_slice($rows, 0, 3));
    } catch (Throwable $e) {
        return [];
    }
}

/** The complete, frozen prize list from the previous settled ranking period. */
function wlrLastWeekWinners(PDO $db, string $board, string $key, int $viewerId): array
{
    $out = ['period' => wlrPeriodLabelForKey($key), 'available' => false, 'rows' => []];
    try {
        $q = $db->prepare("SELECT standings_json FROM waiz_rank_periods WHERE board = ? AND period_key = ? AND status = 'settled'");
        $q->execute([$board, $key]);
        $snapshot = $q->fetchColumn();
        if (!is_string($snapshot) || $snapshot === '') return $out;
        $standings = json_decode($snapshot, true);
        if (!is_array($standings)) return $out;
        $out['available'] = true;

        $q = $db->prepare('SELECT user_id, rank_pos, score, friends, reward_points, reward_wc, reward_xp, bonus_points, status
                              FROM waiz_rank_payouts WHERE board = ? AND period_key = ?');
        $q->execute([$board, $key]);
        $payouts = array_column($q->fetchAll(PDO::FETCH_ASSOC) ?: [], null, 'user_id');
        foreach ($standings as $entry) {
            $uid = (int) ($entry['uid'] ?? 0);
            $payout = $payouts[$uid] ?? null;
            $bonus = (int) ($payout['bonus_points'] ?? $entry['bonus'] ?? (($entry['prize']['bonus'] ?? 0)));
            $prize = $payout ? [
                // Payout records store the combined Points amount. The UI
                // displays the ad bonus separately, so split it back out here.
                'points' => max(0, (int) $payout['reward_points'] - $bonus), 'wc' => (float) $payout['reward_wc'],
                'xp' => (int) $payout['reward_xp'], 'bonus' => (int) $payout['bonus_points'],
            ] : (array) ($entry['prize'] ?? []);
            if (!$payout) $prize['points'] = max(0, (int) ($prize['points'] ?? 0) - $bonus);
            $prize['bonus'] = $bonus;
            if ((int) ($prize['points'] ?? 0) + (int) $prize['bonus'] <= 0
                && (float) ($prize['wc'] ?? 0) <= 0 && (int) ($prize['xp'] ?? 0) <= 0) continue;

            $name = (string) ($entry['username'] ?? $entry['name'] ?? '');
            $out['rows'][] = [
                'rank' => (int) ($entry['rank'] ?? $payout['rank_pos'] ?? 0),
                'name' => wlrMask($name, $uid > 0 && $uid === $viewerId),
                'avatar' => wlrAvatar($entry['avatar'] ?? ''),
                'score' => (int) ($entry['score'] ?? $payout['score'] ?? 0),
                'friends' => (int) ($entry['friends'] ?? $payout['friends'] ?? 0),
                'prize' => $prize,
                // A snapshot records the intended autopay policy, not proof a
                // balance changed. Missing durable payout rows stay pending.
                'status' => (string) ($payout['status'] ?? 'pending'),
            ];
        }
    } catch (Throwable $e) {
        return ['period' => $out['period'], 'available' => false, 'rows' => []];
    }
    return $out;
}

/* ========================================================================= */
/*  SETTLEMENT                                                                */
/* ========================================================================= */

/** Settle every closed, unsettled period since launch. One cheap lookup when nothing is due. */
function wlrSettleDue(): void
{
    static $ran = false;
    if ($ran) return;
    $ran = true;
    try {
        $db = getDB();
        if ($db->inTransaction()) return;
        wlrEnsureSchema($db);
    } catch (Throwable $e) {
        error_log('wlrSettleDue: ' . $e->getMessage());
        return;
    }
    // Each side job runs on its own (2026-10-19): a failing bot tick or reconcile used to abort this whole
    // function, so closed weeks never settled and prizes never arrived.
    foreach ([
        // The managed-account and Auto Bot cleanup (2026-10-23) runs once after the upload, then costs one lookup.
        'cleanup'   => static function () use ($db): void { require_once __DIR__ . '/managed-cleanup.php'; waizManagedCleanupRun('learnify', $db, 3.0); },
        'reconcile' => static function () use ($db): void { wlrReconcilePaying($db); },
        'nov1_prizes' => static function () use ($db): void { wlrRecoverNovemberPrizes($db); },
    ] as $job => $fn) {
        try { $fn(); }
        catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log("wlrSettleDue {$job}: " . $e->getMessage()); }
    }
    try {
        $launch = wlrLaunchTs();
        $cfg = wlrSettings();
        $tz = new DateTimeZone(WLR_TZ);
        $due = [];
        if ($cfg['weekly']['enabled']) {
            $w = new DateTimeImmutable(wlrWeek()['start_at'], $tz);
            for ($i = 1; $i <= 8; $i++) {
                $p = wlrWeek($w->modify("-{$i} weeks"));
                if ((new DateTimeImmutable($p['end_at'], $tz))->getTimestamp() <= $launch) break;
                $due['weekly|' . $p['key']] = $p;
            }
        }
        // Retired invite board: weeks that ended before the retirement still settle and pay; none after it.
        $retired = wlrInviteRetiredAt();
        if ($cfg['monthly']['enabled'] || $retired) {
            $m = new DateTimeImmutable(wlrMonth()['start_at'], $tz);
            $inviteSetting = function_exists('getRewardSetting') ? getRewardSetting('learnify_invite_weekly_launch_at') : null;
            $inviteLaunch = is_array($inviteSetting) ? (int) ($inviteSetting['at'] ?? 0) : 0;
            if (!$inviteLaunch && function_exists('saveRewardSetting')) {
                $inviteLaunch = (new DateTimeImmutable('2026-10-05 00:00:00', $tz))->getTimestamp();
                saveRewardSetting('learnify_invite_weekly_launch_at', ['at' => $inviteLaunch]);
            }
            for ($i = 1; $i <= 8; $i++) {
                $p = wlrMonth($m->modify("-{$i} weeks"));
                $endTs = (new DateTimeImmutable($p['end_at'], $tz))->getTimestamp();
                if ($endTs <= (int) ($inviteLaunch ?: time())) break;
                if ($endTs <= $launch) break;
                if ($retired && $endTs > $retired) continue;
                $due['monthly|' . $p['key']] = $p;
            }
        }
        if (!$due) return;
        $q = $db->query("SELECT CONCAT(board, '|', period_key) FROM waiz_rank_periods WHERE status = 'settled'");
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $k) unset($due[$k]);
        foreach (array_reverse($due) as $p) {
            // One broken week never blocks the others.
            try { wlrSettle($db, $p); }
            catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log("wlrSettle {$p['board']} {$p['key']}: " . $e->getMessage()); }
        }
    } catch (Throwable $e) {
        error_log('wlrSettleDue: ' . $e->getMessage());
    }
}

/**
 * Win the right to settle a period (the INSERT is the lock). A settlement
 * stuck in 'settling' for ten minutes can be taken over and resumed — payout
 * rows are unique per user, so resuming never pays anyone twice.
 */
function wlrClaimPeriod(PDO $db, array $p): bool
{
    $ins = $db->prepare("INSERT IGNORE INTO waiz_rank_periods (board, period_key, starts_at, ends_at, status) VALUES (?, ?, ?, ?, 'settling')");
    $ins->execute([$p['board'], $p['key'], $p['start_at'], $p['end_at']]);
    if ($ins->rowCount() === 1) return true;
    $take = $db->prepare("UPDATE waiz_rank_periods SET created_at = NOW()
                           WHERE board = ? AND period_key = ? AND status = 'settling' AND created_at < NOW() - INTERVAL 10 MINUTE");
    $take->execute([$p['board'], $p['key']]);
    return $take->rowCount() === 1;
}

function wlrSettle(PDO $db, array $p, bool $manualClose = false): void
{
    if (!$manualClose && (new DateTimeImmutable($p['end_at'], new DateTimeZone(WLR_TZ)))->getTimestamp() > time()) {
        throw new DomainException('This ranking period has not closed.');
    }
    // Ranking entry queries exclude dummy accounts, so their pending automation
    // must never delay a real player's payout past Monday 00:00 Manila.
    if (!wlrClaimPeriod($db, $p)) return;
    $cfg = wlrSettings()[$p['board']];
    $frozen = $db->prepare('SELECT standings_json, participants FROM waiz_rank_periods WHERE board = ? AND period_key = ?');
    $frozen->execute([$p['board'], $p['key']]);
    $period = $frozen->fetch(PDO::FETCH_ASSOC);
    $standings = json_decode((string) ($period['standings_json'] ?? ''), true);
    if (!is_array($standings)) {
        $entries = wlrEntries($db, $p);
        $standings = [];
        // Ad Bonus Pool: its existing Watch Value budget is split evenly between Points and Waiz Cash.
        // Both halves use the same confirmed ads and the same 30% / 70% descending rank allocation.
        $pool = $p['board'] === 'weekly' ? wlrAdPool($db, $p) : ['ads' => 0, 'points' => 0, 'cash_pool_wc' => 0.0, 'places' => 0];
        $shares = wlrAdShares((int) $pool['points'], count($entries), (int) $pool['places']);
        $cashShares = wlrAdCashShares((float) ($pool['cash_pool_wc'] ?? 0), count($entries), (int) $pool['places']);
        $baseRewards=wlrPrizesForEntries($cfg,$entries);
        // Keep every participant for result notices; prizes and the ad bonus stop at place 30 (2026-11-15).
        $snapshotCutoff = WLR_CUTOFF;
        foreach ($entries as $i => $e) {
            $rank = $i + 1;
            $standings[] = ['rank' => $rank, 'uid' => $e['user_id'], 'name' => wlrMask($e['username']), 'username' => $e['username'],
                            'avatar' => wlrAvatar($e['avatar']), 'score' => $e['score'], 'friends' => $e['friends']];
            $tier = $baseRewards[$rank] ?? null;
            $bonus = (int) ($shares[$i] ?? 0);
            $cashBonus = (float) ($cashShares[$i] ?? 0);
            if ($bonus > 0 || $cashBonus > 0) {
                $tier = $tier ?: ['points' => 0, 'wc' => 0.0, 'xp' => 0, 'min' => 0];
                if ($bonus > 0) {
                    $tier['points'] = (int) $tier['points'] + $bonus;
                    $tier['bonus'] = $bonus;
                }
                if ($cashBonus > 0) $tier['wc'] = round((float) $tier['wc'] + $cashBonus, 2);
            }
            $winner = $tier && ($tier['points'] > 0 || $tier['wc'] > 0 || $tier['xp'] > 0);
            $last = count($standings) - 1;
            $standings[$last]['bonus'] = $bonus;
            $standings[$last]['cash_bonus_wc'] = $cashBonus;
            $standings[$last]['prize'] = $winner ? $tier : ['points' => 0, 'wc' => 0, 'xp' => 0];
            $standings[$last]['payout_status'] = $winner ? ($cfg['autopay'] ? 'paid' : 'held') : 'unmet';
        }
        $period['participants'] = count($entries);
        // Freeze every recipient and prize before paying. Resuming uses this exact
        // snapshot even when the operator edits next week's prize settings.
        $db->prepare('UPDATE waiz_rank_periods SET standings_json = ?, participants = ?, ad_ads = ?, ad_points = ?, ad_cash_wc = ? WHERE board = ? AND period_key = ?')
           ->execute([json_encode($standings, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), count($entries), (int) $pool['ads'], (int) $pool['points'],
               (float) ($pool['cash_pool_wc'] ?? 0), $p['board'], $p['key']]);
    }
    foreach ($standings as $e) {
        wlrAward($db, $p, ['user_id' => $e['uid'], 'score' => $e['score'], 'friends' => $e['friends']], $e['rank'],
            $e['prize'], $e['payout_status'], $e['payout_status'] === 'unmet' ? 'Thank you for participating. This position has no configured prize.' : '');
    }
    $db->prepare("UPDATE waiz_rank_periods SET status = 'settled', standings_json = ?, participants = ?, settled_at = NOW() WHERE board = ? AND period_key = ?")
       ->execute([json_encode($standings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $period['participants'], $p['board'], $p['key']]);
    if (in_array($p['key'],['W2026-44','I2026-44'],true)) wlrRecoverNovemberPrizes($db);
    // Auto Bot drips end with the ranking they feed (wlrAutobotExpire): the
    // weekly drops with the Weekly Ranking week, the invited friends' answers
    // with the Weekly Invite Ranking week — only once a period has really closed.
    if ((new DateTimeImmutable($p['end_at'], new DateTimeZone(WLR_TZ)))->getTimestamp() <= time()) {
        try { wlrAutobotExpire($db); } catch (Throwable $e) {}
    }
}

function wlrBoardName(string $board): string
{
    return $board === 'monthly' ? 'Weekly Invite Ranking' : 'Weekly Ranking';
}

function wlrPrizeTitle(string $board, int $rank): string
{
    return wlrBoardName($board) . ' · #' . $rank;
}

/**
 * The text a prize is credited under in the points / XP / Waiz Cash ledgers.
 * Plain ASCII on purpose: wlrCreditLanded() finds a credit again by this exact
 * text, whatever the ledger columns' character set.
 */
function wlrLedgerSource(string $board, int $rank, array $p): string
{
    return wlrBoardName($board) . ' #' . $rank . ' (' . strtr((string) $p['label'], ['–' => '-']) . ')';
}

/** A settled period as it was, from its board and key ('W2026-37' / 'M2026-09'). */
function wlrPeriodForKey(PDO $db, string $board, string $key): ?array
{
    $q = $db->prepare('SELECT starts_at FROM waiz_rank_periods WHERE board = ? AND period_key = ?');
    $q->execute([$board, $key]);
    $start = $q->fetchColumn();
    if (!$start) return null;
    $at = new DateTimeImmutable((string) $start, new DateTimeZone(WLR_TZ));
    $p = $board === 'monthly' ? wlrMonth($at) : wlrWeek($at);
    return $p['key'] === $key ? $p : null;
}

/**
 * Record one prized place. A prize paid now is written as 'paying' — the
 * claim — BEFORE its credit and finished by wlrFinishPay(), so a retry finds
 * the row and never pays twice.
 */
function wlrAward(PDO $db, array $p, array $e, int $rank, array $tier, string $status, string $note): void
{
    $uid = (int) $e['user_id'];
    $row = $status === 'paid' ? 'paying' : $status;
    // Decide the claim timestamp in PHP. Comparing a bound text parameter to
    // the SQL literal 'paying' can mix utf8mb4_general_ci connection strings
    // with utf8mb4_unicode_ci literals on Hostinger and abort the first payout.
    $claimedAt = $row === 'paying'
        ? (wlrCanPay() ? 'NOW()' : 'NOW() - INTERVAL 11 MINUTE')
        : 'NULL';
    try {
        $ins = $db->prepare("INSERT IGNORE INTO waiz_rank_payouts
            (board, period_key, user_id, rank_pos, score, friends, reward_points, reward_wc, reward_xp, bonus_points, status, note, claimed_at)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?, {$claimedAt})");
        $ins->execute([$p['board'], $p['key'], $uid, $rank, $e['score'], $e['friends'], $tier['points'], $tier['wc'], $tier['xp'], (int) ($tier['bonus'] ?? 0),
                       $row, mb_substr($note, 0, 160)]);
        if ($ins->rowCount() !== 1) return;          // already recorded by an earlier (resumed) run
        if ($row === 'paying') {
            // Outside the app the claim is left due at once: the app's next
            // request credits it (wlrReconcilePaying).
            if (wlrCanPay()) wlrFinishPay($db, (int) $db->lastInsertId(), $p);
        } elseif ($row === 'unmet') {
            wlrNotify($uid, wlrPrizeTitle($p['board'], $rank), 'You finished #' . $rank . ' in the ' . wlrBoardName($p['board']) . ' (' . $p['label'] . '). ' . $note);
        }
    } catch (Throwable $ex) {
        error_log("wlrAward {$p['board']} {$p['key']} #{$rank}: " . $ex->getMessage());
        throw $ex;
    }
}

/**
 * Pay one 'paying' row exactly once. If an earlier attempt died between the
 * credit and the flip, the credit is already in the ledgers — then the row is
 * only flipped. A credit that fails is held for the dashboard.
 */
function wlrFinishPay(PDO $db, int $id, ?array $p = null): bool
{
    if (!wlrCanPay()) return false;
    $lockName = 'wlr_pay_' . substr(hash('sha256', (string) $db->query('SELECT DATABASE()')->fetchColumn()), 0, 16) . '_' . $id;
    $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) return false;
    try {
    $q = $db->prepare('SELECT * FROM waiz_rank_payouts WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r || $r['status'] !== 'paying') return false;
    $p = $p ?: wlrPeriodForKey($db, (string) $r['board'], (string) $r['period_key']);
    if (!$p) return false;
    $uid = (int) $r['user_id'];
    $rank = (int) $r['rank_pos'];
    $tier = ['points' => (int) $r['reward_points'], 'wc' => (float) $r['reward_wc'], 'xp' => (int) $r['reward_xp']];
    $source = wlrLedgerSource((string) $r['board'], $rank, $p);
    $landed = wlrCreditLanded($db, $uid, $source, (string) $r['created_at'], $tier);
    $credited = $landed ? null : wlrCredit($uid, $tier, $source);
    if (!$landed && $credited === null) {
        $db->prepare("UPDATE waiz_rank_payouts SET status = 'held', note = 'The credit did not go through — release it from the dashboard.' WHERE id = ? AND status = 'paying'")
           ->execute([$id]);
        return false;
    }
    $db->prepare("UPDATE waiz_rank_payouts SET status = 'paid', paid_at = NOW(), note = '', credited_points = COALESCE(?, credited_points) WHERE id = ? AND status = 'paying'")
       ->execute([$credited, $id]);
    if (!$landed) {
        wlrNotify($uid, wlrPrizeTitle((string) $r['board'], $rank), 'You finished #' . $rank . ' in the ' . wlrBoardName((string) $r['board']) . ' (' . $p['label'] . '). Your prize — '
            . wlrPrizeText($tier) . ((int) ($r['bonus_points'] ?? 0) > 0 ? ' (incl. ' . number_format((int) $r['bonus_points']) . ' ad bonus points)' : '') . ' — has been added to your balance.');
    }
    return true;
    } finally {
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}

/**
 * Is this prize's credit already in the ledgers? waizCreditUserReward writes
 * them inside its own transaction, together with the balance. The window
 * opens a day before the payout row was written (PHP and database clocks may
 * differ by hours), which still keeps a same-titled prize a year apart out.
 */
function wlrCreditLanded(PDO $db, int $uid, string $source, string $rowCreatedAt, array $tier): bool
{
    $checks = [];
    if ((int) $tier['points'] > 0) $checks[] = 'SELECT 1 FROM points_history WHERE user_id = ? AND source = ? AND created_at >= DATE_SUB(?, INTERVAL 1 DAY) LIMIT 1';
    if ((int) $tier['xp'] > 0) $checks[] = 'SELECT 1 FROM waiz_xp_history WHERE user_id = ? AND source = ? AND created_at >= DATE_SUB(?, INTERVAL 1 DAY) LIMIT 1';
    if ((float) $tier['wc'] > 0) $checks[] = 'SELECT 1 FROM waiz_cash_transactions WHERE user_id = ? AND description = ? AND created_at >= DATE_SUB(?, INTERVAL 1 DAY) LIMIT 1';
    foreach ($checks as $sql) {
        try {
            $q = $db->prepare($sql);
            $q->execute([$uid, $source, $rowCreatedAt]);
            if ($q->fetchColumn()) return true;
        } catch (Throwable $e) { /* a ledger this install does not have */ }
    }
    return false;
}

/** Finish every prize left 'paying' for ten minutes (its request died mid-credit). */
function wlrReconcilePaying(PDO $db): int
{
    if (!wlrCanPay()) return 0;
    $done = 0;
    try {
        $ids = $db->query("SELECT id, status FROM waiz_rank_payouts WHERE status IN ('paying','topup') AND claimed_at < NOW() - INTERVAL 10 MINUTE ORDER BY claimed_at LIMIT 60")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        $take = $db->prepare("UPDATE waiz_rank_payouts SET claimed_at = NOW() WHERE id = ? AND status = ? AND claimed_at < NOW() - INTERVAL 10 MINUTE");
        foreach ($ids as $id => $status) {
            $take->execute([(int) $id, (string) $status]);
            if ($take->rowCount() !== 1) continue;
            if ($status === 'topup' ? wlrFinishTopup($db, (int) $id) : wlrFinishPay($db, (int) $id)) $done++;
        }
    } catch (Throwable $e) {
        error_log('wlrReconcilePaying: ' . $e->getMessage());
    }
    return $done;
}

/**
 * Ranking prizes are credited ONLY through the Learnify app's own reward
 * chokepoint (learnify/functions.php), where region rules, XP history, mission
 * progress and ledger writes live. The dashboard's copy of
 * waizCreditUserReward has none of them, so in the dashboard a prize is
 * settled or released and left due ('paying'), and the app's next request
 * credits it — one prize can never pay two amounts depending on which request
 * reached it first.
 */
function wlrCanPay(): bool
{
    return function_exists('waizCreditUserReward') && function_exists('waizDailyEarnCap');
}

/** The daily earning ceiling (Points per player per day), read the same way in both monoliths. */
function wlrDailyCap(): int
{
    if (function_exists('waizDailyEarnCap')) return (int) waizDailyEarnCap();
    $cfg = function_exists('getRewardSetting') ? getRewardSetting('economy') : null;
    $v = (is_array($cfg) && isset($cfg['daily_earn_cap']) && is_numeric($cfg['daily_earn_cap'])) ? (int) $cfg['daily_earn_cap'] : 20000;
    return max(0, min(1000000000, $v));
}

/**
 * Pay the exact frozen prize through the app's reward writer. Fixed ranking
 * prizes bypass activity caps and region boosts; display currency is separate.
 * Returns the points actually credited, or null on failure.
 */
function wlrCredit(int $uid, array $tier, string $source): ?int
{
    if (!function_exists('waizCreditUserReward')) return null;
    try {
        $r = waizCreditUserReward($uid, ['points' => (int) $tier['points'], 'xp' => (int) $tier['xp'], 'waiz_cash' => (float) $tier['wc']], $source,
            ['notify' => false, 'no_daily_cap' => true, 'no_region_boost' => true]);
        return !empty($r['ok']) ? max(0, (int) ($r['points'] ?? 0)) : null;
    } catch (Throwable $e) {
        error_log('wlrCredit: ' . $e->getMessage());
        return null;
    }
}

function wlrPrizeText(array $t): string
{
    $bits = [];
    if ((int) $t['points'] > 0) $bits[] = number_format((int) $t['points']) . ' points';
    if ((float) $t['wc'] > 0) $bits[] = rtrim(rtrim(number_format((float) $t['wc'], 2), '0'), '.') . ' Waiz Cash';
    if ((int) $t['xp'] > 0) $bits[] = number_format((int) $t['xp']) . ' XP';
    return $bits ? implode(' + ', $bits) : 'a prize';
}

function wlrNotify(int $uid, string $title, string $message): void
{
    if (!function_exists('addNotification')) return;
    try { addNotification($uid, 'ranking', $title, $message); } catch (Throwable $e) {}
}

/* ========================================================================= */
/*  RESULT NOTICES                                                            */
/* ========================================================================= */

function wlrUnseenPrizes(int $uid): array
{
    if ($uid <= 0) return [];
    try {
        $db = getDB();
        $q = $db->prepare(
            "SELECT p.id, p.board, p.period_key, p.rank_pos, IF(p.status = 'paid', COALESCE(p.credited_points,p.reward_points),p.reward_points) reward_points, p.reward_wc, p.reward_xp, p.bonus_points,
                    IF(p.status IN ('paying','topup'), 'held', p.status) AS status, p.note, r.starts_at
               FROM waiz_rank_payouts p
               JOIN waiz_rank_periods r ON r.board = p.board AND r.period_key = p.period_key
              WHERE p.user_id = ? AND p.seen_at IS NULL AND r.status = 'settled'
              ORDER BY p.id DESC LIMIT 4");
        $q->execute([$uid]);
        $tz = new DateTimeZone(WLR_TZ);
        return array_map(static function (array $r) use ($tz): array {
            $start = new DateTimeImmutable((string) $r['starts_at'], $tz);
            return [
                'id' => (int) $r['id'], 'board' => (string) $r['board'],
                'label' => $r['board'] === 'monthly' ? wlrMonth($start)['label'] : wlrWeek($start)['label'],
                'rank' => (int) $r['rank_pos'], 'points' => (int) $r['reward_points'], 'wc' => (float) $r['reward_wc'],
                'xp' => (int) $r['reward_xp'], 'bonus' => (int) ($r['bonus_points'] ?? 0), 'status' => (string) $r['status'], 'note' => (string) $r['note'],
            ];
        }, $q->fetchAll(PDO::FETCH_ASSOC) ?: []);
    } catch (Throwable $e) {
        return [];
    }
}

function wlrMarkSeen(int $uid, array $ids): int
{
    $ids = array_slice(array_values(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)), 0, 20);
    if ($uid <= 0 || !$ids) return 0;
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $q = getDB()->prepare("UPDATE waiz_rank_payouts SET seen_at = NOW() WHERE user_id = ? AND seen_at IS NULL AND status <> 'paying' AND id IN ({$marks})");
    $q->execute(array_merge([$uid], $ids));
    return $q->rowCount();
}

/* ========================================================================= */
/*  THE OPERATOR'S SIDE                                                       */
/* ========================================================================= */

/** Live standings with real usernames, for the dashboard. */
function wlrLiveStandings(string $board, int $limit = 50): array
{
    $db = getDB();
    wlrEnsureSchema($db);
    $p = $board === 'monthly' ? wlrMonth() : wlrWeek();
    $cfg = wlrSettings()[$board === 'monthly' ? 'monthly' : 'weekly'];
    $closed = $cfg['closed_period'] === $p['key'];
    $entries = $closed ? wlrFrozenEntries($db, $board, $p['key']) : wlrEntries($db, $p);
    $participants = count($entries);
    $out = [];
    foreach (array_slice($entries, 0, max(1, $limit)) as $i => $e) {
        $out[] = ['rank' => $i + 1, 'user_id' => $e['user_id'], 'username' => $e['username'], 'score' => $e['score'], 'friends' => $e['friends']];
    }
    return ['period' => array_diff_key($p, ['start_date' => 1, 'end_date' => 1]), 'rows' => $out, 'participants' => $participants,
        'closed' => $closed, 'closed_at' => $closed ? $cfg['closed_at'] : ''];
}

/** Recent periods of one board, each with its standings and every prize. */
function wlrResults(string $board, int $limit = 6): array
{
    $db = getDB();
    wlrEnsureSchema($db);
    $q = $db->prepare('SELECT * FROM waiz_rank_periods WHERE board = ? ORDER BY starts_at DESC LIMIT ?');
    $q->bindValue(1, $board === 'monthly' ? 'monthly' : 'weekly');
    $q->bindValue(2, max(1, min(24, $limit)), PDO::PARAM_INT);
    $q->execute();
    $pay = $db->prepare('SELECT p.*, u.username FROM waiz_rank_payouts p LEFT JOIN users u ON u.id = p.user_id
                          WHERE p.board = ? AND p.period_key = ? ORDER BY p.rank_pos');
    $out = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
        $pay->execute([$r['board'], $r['period_key']]);
        $out[] = [
            'key' => (string) $r['period_key'], 'status' => (string) $r['status'],
            'starts_at' => (string) $r['starts_at'], 'ends_at' => (string) $r['ends_at'],
            'settled_at' => $r['settled_at'], 'participants' => (int) $r['participants'],
            'standings' => json_decode((string) ($r['standings_json'] ?? '[]'), true) ?: [],
            'payouts' => $pay->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ];
    }
    return $out;
}

/**
 * Release every held prize of one period. In the app each one is paid at once;
 * in the dashboard each one is left due for the app's next request. Returns
 * how many were paid or queued.
 */
function wlrReleaseHeld(string $board, string $key): int
{
    $db = getDB();
    wlrEnsureSchema($db);
    $q = $db->prepare("SELECT id FROM waiz_rank_payouts WHERE board = ? AND period_key = ? AND status = 'held'");
    $q->execute([$board, $key]);
    $pay = wlrCanPay();
    // Claim first: only the request that moves held → paying handles it.
    $claim = $db->prepare("UPDATE waiz_rank_payouts SET status = 'paying', claimed_at = " . ($pay ? 'NOW()' : 'NOW() - INTERVAL 11 MINUTE')
                        . ", seen_at = NULL, note = '' WHERE id = ? AND status = 'held'");
    $moved = 0;
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
        $claim->execute([(int) $id]);
        if ($claim->rowCount() !== 1) continue;
        if (!$pay || wlrFinishPay($db, (int) $id)) $moved++;
    }
    return $moved;
}
/* ========================================================================= */
/*  AD BONUS POOL (2026-10-19) — ads grow the Weekly Ranking prizes           */
/* ========================================================================= */

/**
 * Every confirmed ad in Learnify during the week — a valued Monetag impression, or (2026-10-23) a served
 * AdsGram / RichAds rewarded ad, which report no postback — adds
 * usd_per_1000 / 1000 US dollars → pesos (php_per_usd) → Points (points_per_php,
 * the hub registry: 1,000 Points = ₱1) to that week's Weekly Ranking pool. The
 * pool uses descending rewards: ranks 1–3 share 30%, later paid ranks share
 * 70%, on top of the configured base budget. Sparse boards adjust the split
 * to preserve rank order; integer rounding preserves the
 * whole pool. Operator settings: reward setting 'learnify_rank_adpool'.
 */
/** Learnify's copy of the platform Watch Value (shared/watch-value.php): $ per 1,000 videos and the daily funding curve. */
function wlrWatchValue(bool $fresh = false): array
{
    require_once __DIR__ . '/watch-value.php';
    $c = function_exists('getRewardSetting') ? getRewardSetting('watch_value', $fresh) : null;
    // Ad value revision 3 (owner, 2026-11-30: 3,000 ads ≈ $1): the first read outside a transaction stores the lowered copy
    // once, which fixes the day of the change — ads counted up to that day keep their value (shared/watch-value.php).
    $up = waizWatchValueUpgrade($c);
    if ($up !== null && function_exists('saveRewardSetting') && function_exists('getDB')) {
        try { if (!getDB()->inTransaction() && saveRewardSetting('watch_value', $up)) $c = getRewardSetting('watch_value', true); }
        catch (Throwable $e) { error_log('wlrWatchValue upgrade: ' . $e->getMessage()); }
    }
    return waizWatchValueNormalize($c);
}

function wlrAdPoolSettings(): array
{
    $c = function_exists('getRewardSetting') ? getRewardSetting('learnify_rank_adpool') : null;
    $c = is_array($c) ? $c : [];
    // 2026-11-12 (operator): every app values 1,000 ads at $0.60 (was $1). The value lives in the Watch Value
    // setting, which this screen and Company → Watch Value both edit. Today's value (2026-11-30): on the day of a change the
    // ads still fund at the earlier value, so the "+N" an ad shows matches what the pool counts for it.
    // Two statements on purpose (hotfix 2026-11-30): PHP looks up the OUTER function before it runs the inner call, and the
    // inner call is what loads shared/watch-value.php — nested, every ranking read failed with "undefined function".
    require_once __DIR__ . '/watch-value.php';
    $wv = wlrWatchValue();
    $usd = waizWatchRateToday($wv);
    return [
        'enabled'        => (int) ($c['enabled'] ?? 1) === 1,
        'usd_per_1000'   => max(0.0, min(100.0, round($usd, 4))),
        'php_per_usd'    => max(1.0, min(1000.0, round((float) ($c['php_per_usd'] ?? 60), 4))),
        'points_per_php' => max(1.0, min(1000000.0, round((float) ($c['points_per_php'] ?? wlrPointsPerPeso()), 4))),
        // The ad bonus pool splits over places 1–30 at most (owner, 2026-11-15; it allowed up to 100, default 50).
        'places'         => max(3, min(WLR_CUTOFF, (int) ($c['places'] ?? WLR_CUTOFF))),
    ];
}

function wlrSaveAdPoolSettings(array $in): array
{
    $cur = wlrAdPoolSettings();
    $out = [
        'enabled'        => !empty($in['enabled']) ? 1 : 0,
        'usd_per_1000'   => is_numeric($in['usd_per_1000'] ?? null) ? (float) $in['usd_per_1000'] : $cur['usd_per_1000'],
        'php_per_usd'    => is_numeric($in['php_per_usd'] ?? null) ? (float) $in['php_per_usd'] : $cur['php_per_usd'],
        'points_per_php' => is_numeric($in['points_per_php'] ?? null) ? (float) $in['points_per_php'] : $cur['points_per_php'],
        'places'         => is_numeric($in['places'] ?? null) ? (int) $in['places'] : $cur['places'],
        'rev'            => 3,
    ];
    if ($out['usd_per_1000'] < 0 || $out['usd_per_1000'] > 100) throw new DomainException('Dollars per 1,000 ads must be 0–100.');
    if ($out['php_per_usd'] < 1 || $out['php_per_usd'] > 1000) throw new DomainException('Pesos per dollar must be 1–1,000.');
    if ($out['points_per_php'] < 1) throw new DomainException('Points per peso must be at least 1.');
    if ($out['places'] < 3 || $out['places'] > WLR_CUTOFF) throw new DomainException('Paid places must be 3–' . WLR_CUTOFF . ' (the ranking pays places 1–' . WLR_CUTOFF . ' only).');
    if (!function_exists('saveRewardSetting')) throw new RuntimeException('Settings are unavailable.');
    saveRewardSetting('learnify_rank_adpool', $out);
    // The dollar value is the app's Watch Value: keep the one copy every Learnify meter reads in step.
    $wv = wlrWatchValue(true);
    if (abs($wv['usd_per_1000'] - $out['usd_per_1000']) > 0.00001) {
        $wv['usd_per_1000'] = round($out['usd_per_1000'], 4);
        saveRewardSetting('watch_value', $wv);
    }
    return wlrAdPoolSettings();
}

/** Learnify's Points per peso from the hub registry (wh_apps), else 1,000. */
function wlrPointsPerPeso(): float
{
    static $v = null;
    if ($v !== null) return $v;
    try {
        $q = getDB()->query("SELECT points_per_peso FROM wh_apps WHERE slug = 'learnify' LIMIT 1");
        $x = $q ? (float) $q->fetchColumn() : 0.0;
        return $v = $x > 0 ? $x : 1000.0;
    } catch (Throwable $e) {
        return $v = 1000.0;
    }
}

/** Confirmed (valued) Learnify ad impressions inside a period (Manila window, read on the database clock). */
function wlrAdCount(PDO $db, array $p): int
{
    return (int) wlrAdFunding($db, $p)['ads'];
}

/**
 * The period's confirmed ads and what they FUND (2026-11-12): the same ads wlrAdCount always counted, grouped
 * per player and Manila day, each day run through the Watch Value curve — a player's first 50 ads of a day fund
 * in full, later ones less and less (shared/watch-value.php). Scores never change; only the pool does.
 * Returns ['ads' => confirmed ads, 'units' => funded ads (≤ ads), 'reduced_ads' => ads past the full allowance].
 */
function wlrAdFunding(PDO $db, array $p): array
{
    static $memo = [];
    $none = ['ads' => 0, 'units' => 0.0, 'reduced_ads' => 0];
    try {
        require_once __DIR__ . '/autobot-clock.php';
        require_once __DIR__ . '/watch-value.php';
        $off = WaizAutobotClock::offset($db);
        $tz = new DateTimeZone(WLR_TZ);
        $from = WaizAutobotClock::toDb(new DateTimeImmutable($p['start_at'], $tz), $off);
        $to = WaizAutobotClock::toDb(new DateTimeImmutable(min($p['end_at'], (new DateTimeImmutable('now +1 second', $tz))->format('Y-m-d H:i:s')), $tz), $off);
        $memoKey = $from . '|' . $to;
        if (isset($memo[$memoKey])) return $memo[$memoKey];
        // Performance (2026-11-30): while the week is open its funding is shared for 45 seconds — every ranking view, prize
        // widget and "+N" read counted the week's ads again. A closed week (settlement) is always counted fresh.
        $open = (new DateTimeImmutable($p['end_at'], $tz))->getTimestamp() > time();
        $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'waiz_fund_learnify_' . md5(__DIR__ . '|' . ($p['board'] ?? 'weekly') . '|' . ($p['key'] ?? $p['start_at'])) . '.json';
        if ($open) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached) && time() - (int) ($cached['at'] ?? 0) < 45 && is_array($cached['r'] ?? null)) return $memo[$memoKey] = $cached['r'];
        }
        // Database clock → Manila (+08:00, no daylight saving) for the per-day grouping.
        $shift = 28800 - $off;
        $others = [];
        try { $others = array_map('strval', $db->query("SELECT monetag_zone FROM waiz_ad_network_settings WHERE app_slug <> 'learnify' AND monetag_zone <> ''")->fetchAll(PDO::FETCH_COLUMN) ?: []); } catch (Throwable $e) {}
        $not = $others ? ' AND (zone_id IS NULL OR zone_id NOT IN (' . implode(',', array_map(static fn($z) => (int) $z, $others)) . '))' : '';
        $q = $db->prepare("SELECT COALESCE(telegram_id, 0) who, DATE(created_at + INTERVAL {$shift} SECOND) d, COUNT(*) n
                             FROM monetag_postbacks
                            WHERE event_type = 'impression' AND reward_event_type = 'valued' AND created_at >= ? AND created_at < ?{$not}
                         GROUP BY who, d");
        $q->execute([$from, $to]);
        $rows = $q->fetchAll(PDO::FETCH_NUM) ?: [];
        // AdsGram and RichAds send no postback (2026-10-23): their served rewarded ads count from the claims.
        wlrClaimsIndex($db);
        $c = $db->prepare("SELECT COALESCE(u.telegram_id, 0) who, DATE(c.consumed_at + INTERVAL {$shift} SECOND) d, COUNT(*) n
                             FROM monetag_app_claims c LEFT JOIN users u ON u.id = c.user_id
                            WHERE c.status = 'consumed' AND c.consumed_at >= ? AND c.consumed_at < ? AND c.ad_network IN ('adsgram','richads')
                         GROUP BY who, d");
        $c->execute([$from, $to]);
        $rows = array_merge($rows, $c->fetchAll(PDO::FETCH_NUM) ?: []);
        require_once __DIR__ . '/global-ad-funding.php';
        // The period's own end (an undefined $end here made every call fail since 2026-11-18, so the pool stayed at 0).
        $periodEnd = new DateTimeImmutable($p['end_at'], $tz);
        $fundStartDay = (new DateTimeImmutable($p['start_at'], $tz))->format('Y-m-d');
        $fundEndDay = $periodEnd->modify('-1 second')->format('Y-m-d');
        $globalDaily = waizGlobalAdDailyCounts($fundStartDay, $fundEndDay);
        $wv = wlrWatchValue();
        $result = waizFundingFromCounts($wv, 'learnify', $rows, $globalDaily);
        if ($open) {
            $tmp = $cacheFile . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmp, json_encode(['at' => time(), 'r' => $result])) !== false) @rename($tmp, $cacheFile); else @unlink($tmp);
        }
        return $memo[$memoKey] = $result;
    } catch (Throwable $e) {
        error_log('wlrAdFunding: ' . $e->getMessage());
        return $none;
    }
}

/**
 * How many confirmed ads this player has watched today (Manila), counting the one just consumed — the position
 * that decides what their latest ad funds. Valued Monetag postbacks arrive a moment after the claim, so the
 * larger of (postbacks + no-postback claims) and (all consumed claims) is used.
 */
function wlrPlayerAdsToday(PDO $db, int $userId): array
{
    $day = (new DateTimeImmutable('now', new DateTimeZone(WLR_TZ)))->format('Y-m-d');
    $out = ['day' => $day, 'n' => 0, 'who' => (string) $userId];
    try {
        require_once __DIR__ . '/autobot-clock.php';
        $off = WaizAutobotClock::offset($db);
        $tz = new DateTimeZone(WLR_TZ);
        $from = WaizAutobotClock::toDb(new DateTimeImmutable($day . ' 00:00:00', $tz), $off);
        $tg = $db->prepare('SELECT telegram_id FROM users WHERE id = ?');
        $tg->execute([$userId]);
        $telegram = (string) ($tg->fetchColumn() ?: '');
        if ($telegram !== '' && $telegram !== '0') $out['who'] = $telegram;
        $pb = 0;
        if ($telegram !== '' && $telegram !== '0') {
            $q = $db->prepare("SELECT COUNT(*) FROM monetag_postbacks WHERE telegram_id = ? AND created_at >= ? AND event_type = 'impression' AND reward_event_type = 'valued'");
            $q->execute([$telegram, $from]);
            $pb = (int) $q->fetchColumn();
        }
        $q = $db->prepare("SELECT COUNT(*) n, COALESCE(SUM(ad_network IN ('adsgram','richads')), 0) other FROM monetag_app_claims WHERE user_id = ? AND status = 'consumed' AND consumed_at >= ?");
        $q->execute([$userId, $from]);
        $r = $q->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'other' => 0];
        $out['n'] = max($pb + (int) $r['other'], (int) $r['n']);
    } catch (Throwable $e) { error_log('wlrPlayerAdsToday: ' . $e->getMessage()); }
    return $out;
}

/** What this player's latest ad added to the weekly Points pool (one half of the funded value). */
function wlrAdPointsForLatest(PDO $db, int $userId): int
{
    require_once __DIR__ . '/watch-value.php';
    require_once __DIR__ . '/global-ad-funding.php';
    $s = wlrAdPoolSettings();
    $each = $s['usd_per_1000'] / 1000 * $s['php_per_usd'] * $s['points_per_php'] * 0.5;
    $me = wlrPlayerAdsToday($db, $userId);
    $share = waizFundingShare(wlrWatchValue(), max(1, (int) $me['n']), waizWatchSeed('learnify', $me['who'], $me['day']));
    $global = waizGlobalAdCountToday();
    // monetagConsumePendingClaim runs inside this transaction; the shared
    // counter uses another connection and cannot see the just-consumed ad yet.
    if ($global !== null && $db->inTransaction()) $global++;
    return (int) round($each * $share * waizGlobalAdFundingRate($global, wlrWatchValue()['global_tiers'] ?? null));
}

/**
 * What this player's NEXT ad would add to the weekly Points pool (2026-11-13) — the number on the
 * "Watch ad = +N" button, so it never promises the full value once the player is past 50 ads today.
 */
function wlrAdPointsForNext(PDO $db, int $userId): int
{
    require_once __DIR__ . '/watch-value.php';
    require_once __DIR__ . '/global-ad-funding.php';
    $s = wlrAdPoolSettings();
    $each = $s['usd_per_1000'] / 1000 * $s['php_per_usd'] * $s['points_per_php'] * 0.5;
    if ($userId <= 0) {
        $global = waizGlobalAdCountToday();
        if ($global !== null) $global++;
        return (int) floor($each * waizGlobalAdFundingRate($global, wlrWatchValue()['global_tiers'] ?? null));
    }
    $me = wlrPlayerAdsToday($db, $userId);
    $share = waizFundingShare(wlrWatchValue(), (int) $me['n'] + 1, waizWatchSeed('learnify', $me['who'], $me['day']));
    $global = waizGlobalAdCountToday();
    if ($global !== null) $global++;
    return (int) round($each * $share * waizGlobalAdFundingRate($global, wlrWatchValue()['global_tiers'] ?? null));
}

/** The index the weekly AdsGram / RichAds count reads — added once, online, never inside a transaction. */
function wlrClaimsIndex(PDO $db): void
{
    static $done = false;
    if ($done || $db->inTransaction()) return;
    $done = true;
    try {
        $has = (int) $db->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
                                  AND TABLE_NAME = 'monetag_app_claims' AND INDEX_NAME = 'idx_monetag_app_consumed'")->fetchColumn();
        if (!$has) $db->exec('ALTER TABLE monetag_app_claims ADD INDEX idx_monetag_app_consumed (status, consumed_at)');
    } catch (Throwable $e) { error_log('wlrClaimsIndex: ' . $e->getMessage()); }
}

/** The week's ad-funded budget is shared equally by Points and Waiz Cash, then frozen at settlement. */
function wlrAdPool(PDO $db, array $p): array
{
    $s = wlrAdPoolSettings();
    if (!$s['enabled'] || ($p['board'] ?? 'weekly') !== 'weekly') return ['enabled' => false, 'ads' => 0, 'points' => 0, 'peso' => 0.0,
        'budget_peso' => 0.0, 'cash_peso' => 0.0, 'cash_pool_wc' => 0.0, 'per_1000' => 0, 'cash_per_1000_wc' => 0.0, 'places' => $s['places']];
    $f = wlrAdFunding($db, $p);
    $per1000 = (int) floor($s['usd_per_1000'] * $s['php_per_usd'] * $s['points_per_php'] * 0.5);
    // Funded ads, not raw ads: past a player's first 50 ads of a day each ad adds less (shared/watch-value.php). Each day's
    // ads at that day's value (2026-11-30): the lower value of 3,000 ads ≈ $1 never re-prices ads the week already counted.
    $budgetPeso = (isset($f['usd']) ? (float) $f['usd'] : $f['units'] * $s['usd_per_1000'] / 1000) * $s['php_per_usd'];
    $cashPeso = floor($budgetPeso * 50) / 100;
    $cashWc = floor($cashPeso / $s['php_per_usd'] * 100000) / 100;
    $points = (int) floor($budgetPeso * 0.5 * $s['points_per_php']);
    return ['enabled' => true, 'ads' => (int) $f['ads'], 'funded_ads' => (float) $f['units'], 'reduced_ads' => (int) $f['reduced_ads'],
            'points' => $points, 'peso' => round($points / $s['points_per_php'], 2), 'budget_peso' => round($budgetPeso, 2),
            'cash_peso' => $cashPeso, 'cash_pool_wc' => $cashWc, 'per_1000' => $per1000,
            'cash_per_1000_wc' => floor($s['usd_per_1000'] * 50000) / 100, 'places' => $s['places']];
}

/** Shared exact ranking allocation; legacy weight/divide wrappers remain for compatibility. */
function wlrWeights(int $n): array { require_once __DIR__ . '/rank-split.php'; return waizRankWeights($n); }
function wlrDivide(int $pool, array $weights): array { require_once __DIR__ . '/rank-split.php'; return waizRankDivide($pool, $weights); }
function wlrAdShares(int $pool, int $participants, int $places): array { require_once __DIR__ . '/rank-split.php'; return waizRankShares($pool, $participants, $places); }
/** Allocate Waiz Cash in hundredths so ranking shares sum exactly to the funded pool. */
function wlrAdCashShares(float $pool, int $participants, int $places): array
{
    require_once __DIR__ . '/rank-split.php';
    return array_map(static fn($v) => round($v / 100, 2), waizRankShares(max(0, (int) round($pool * 100)), $participants, $places));
}

/** When the Weekly Invite Ranking was retired (0 = never). */
function wlrInviteRetiredAt(): int
{
    $v = function_exists('getRewardSetting') ? getRewardSetting('learnify_invite_retired_at') : null;
    $ts = is_array($v) && !empty($v['at']) ? strtotime((string) $v['at']) : false;
    return $ts ?: 0;
}

/* ========================================================================= */
/*  MAKE-GOOD (2026-10-19) — prizes players were shown but never fully got    */
/* ========================================================================= */

/** Pay the missing remainder of a prize that was paid short (the old daily ceiling clamped its Points). */
function wlrFinishTopup(PDO $db, int $id): bool
{
    if (!wlrCanPay()) return false;
    $lockName = 'wlr_pay_' . substr(hash('sha256', (string) $db->query('SELECT DATABASE()')->fetchColumn()), 0, 16) . '_' . $id;
    $lock = $db->prepare('SELECT GET_LOCK(?, 5)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) return false;
    try {
        $q = $db->prepare('SELECT * FROM waiz_rank_payouts WHERE id = ?');
        $q->execute([$id]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r || $r['status'] !== 'topup') return false;
        $p = wlrPeriodForKey($db, (string) $r['board'], (string) $r['period_key']);
        if (!$p) return false;
        $uid = (int) $r['user_id'];
        $rank = (int) $r['rank_pos'];
        $missing = max(0, (int) $r['reward_points'] - (int) ($r['credited_points'] ?? 0));
        if ($missing > 0) {
            $source = wlrLedgerSource((string) $r['board'], $rank, $p) . ' top-up';
            $tier = ['points' => $missing, 'wc' => 0.0, 'xp' => 0];
            $landed = wlrCreditLanded($db, $uid, $source, (string) $r['created_at'], $tier);
            // A failed credit stays 'topup' and is retried by the next reconcile.
            if (!$landed && wlrCredit($uid, $tier, $source) === null) return false;
            if (!$landed) {
                wlrNotify($uid, wlrPrizeTitle((string) $r['board'], $rank), 'Your ' . wlrBoardName((string) $r['board']) . ' prize for #' . $rank
                    . ' (' . $p['label'] . ') is now paid in full: +' . number_format($missing) . ' points added to your balance.');
            }
        }
        $db->prepare("UPDATE waiz_rank_payouts SET status = 'paid', paid_at = COALESCE(paid_at, NOW()), credited_points = reward_points, note = '' WHERE id = ? AND status = 'topup'")
           ->execute([$id]);
        return true;
    } finally {
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    }
}

/** Exact real-account awards reconstructed from a complete frozen period snapshot. */
function wlrNovemberPrizeSpecs(PDO $db,array $snapshots): ?array
{
    $raw=[];$uids=[];
    foreach($snapshots as $snapshot){
        $entries=json_decode((string)($snapshot['standings_json']??''),true);
        if(!is_array($entries)||!$entries||count($entries)!==(int)($snapshot['participants']??-1))return null;
        foreach($entries as $entry){
            $uid=(int)($entry['uid']??0);if($uid<=0)continue;
            $tier=$entry['prize']??[];if($tier!==null&&!is_array($tier))return null;$tier=is_array($tier)?$tier:[];
            $points=max(0,(int)($tier['points']??0));$wc=max(0.0,(float)($tier['wc']??0));$xp=max(0,(int)($tier['xp']??0));
            $bonus=max(0,(int)($entry['bonus']??$tier['bonus']??0));
            $raw[]=['board'=>(string)$snapshot['board'],'period_key'=>(string)$snapshot['period_key'],'user_id'=>$uid,
                'rank'=>(int)($entry['rank']??0),'score'=>(int)($entry['score']??0),'friends'=>(int)($entry['friends']??0),
                'tier'=>['points'=>$points,'wc'=>$wc,'xp'=>$xp,'bonus'=>$bonus],
                'unmet'=>(string)($entry['payout_status']??'')==='unmet'];
            $uids[$uid]=$uid;
        }
    }
    if(!$uids)return $raw;
    $marks=implode(',',array_fill(0,count($uids),'?'));
    $q=$db->prepare("SELECT id FROM users WHERE COALESCE(is_dummy,0)=0 AND id IN ({$marks})");
    $q->execute(array_values($uids));$real=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)?:[]),true);
    $specs=array_values(array_filter($raw,static fn(array $spec):bool=>isset($real[$spec['user_id']])));
    return $specs?:null;
}

/** Check that the saved payout rows still match the immutable winner snapshot. */
function wlrNovemberPayoutAudit(PDO $db,array $snapshots,array $specs): array
{
    $complete=true;$ready=true;$missing=[];$mismatch=false;
    foreach($snapshots as $snapshot){
        $q=$db->prepare('SELECT user_id,rank_pos,score,friends,reward_points,reward_wc,reward_xp,bonus_points,credited_points,status FROM waiz_rank_payouts WHERE board=? AND period_key=?');
        $q->execute([$snapshot['board'],$snapshot['period_key']]);
        $rows=array_column($q->fetchAll(PDO::FETCH_ASSOC)?:[],null,'user_id');
        foreach($specs as $spec){
            if($spec['board']!==$snapshot['board']||$spec['period_key']!==$snapshot['period_key'])continue;
            $row=$rows[$spec['user_id']]??null;
            if(!$row){$missing[]=$spec; $complete=false; $ready=false; continue;}
            $tier=$spec['tier'];
            if((int)$row['rank_pos']!==$spec['rank']||(int)$row['score']!==$spec['score']||(int)$row['friends']!==$spec['friends']||
                (int)$row['reward_points']!==$tier['points']||abs((float)$row['reward_wc']-$tier['wc'])>=0.005||
                (int)$row['reward_xp']!==$tier['xp']||(int)$row['bonus_points']!==$tier['bonus']){$mismatch=true;$complete=false;$ready=false;continue;}
            $hasPrize=$tier['points']>0||$tier['wc']>0||$tier['xp']>0;
            $won=$hasPrize&&!$spec['unmet'];$status=(string)$row['status'];
            if($won){
                if(!in_array($status,['paid','paying','topup'],true)||($status==='paid'&&$row['credited_points']!==null&&(int)$row['credited_points']<(int)$row['reward_points']))$ready=false;
            }elseif($status!=='unmet'){$ready=false;}
        }
    }
    return ['complete'=>$complete,'ready'=>$ready,'missing'=>$missing,'mismatch'=>$mismatch];
}

/** Resume the frozen November 1 snapshots; pay in-app or queue the exact saved awards for the app. */
function wlrRecoverNovemberPrizes(PDO $db): array
{
    $out=['completed'=>0,'queued'=>0,'failed'=>0];$canPay=wlrCanPay();
    $mark=getRewardSetting('ranking_prizes_20261101_recovered');
    $snapshots=$db->query("SELECT board,period_key,ends_at,participants,standings_json FROM waiz_rank_periods
        WHERE period_key IN ('W2026-44','I2026-44') AND status IN ('settling','settled')")->fetchAll(PDO::FETCH_ASSOC);
    $tz=new DateTimeZone(WLR_TZ);
    $snapshots=array_values(array_filter($snapshots,static function(array $snapshot)use($tz):bool{
        try{return new DateTimeImmutable((string)$snapshot['ends_at'],$tz)<=new DateTimeImmutable('now',$tz);}
        catch(Throwable $e){return false;}
    }));
    if(!$snapshots)return $out;
    $specs=wlrNovemberPrizeSpecs($db,$snapshots);
    if($specs===null){$out['failed']++;return $out;}
    $audit=wlrNovemberPayoutAudit($db,$snapshots,$specs);
    if(is_array($mark)&&!empty($mark['done'])&&$audit['complete']&&$audit['ready'])return $out;
    if($audit['mismatch']){$out['failed']++;return $out;}
    foreach($audit['missing'] as $spec){
        $period=wlrPeriodForKey($db,$spec['board'],$spec['period_key']);
        if(!$period){$out['failed']++;continue;}
        $tier=$spec['tier'];
        $hasPrize=$tier['points']>0||$tier['wc']>0||$tier['xp']>0;
        $status=$hasPrize&&!$spec['unmet']?'paid':'unmet';
        $note=$status==='unmet'?'Thank you for participating. This position has no configured prize.':'Recovering saved November 1 prize';
        wlrAward($db,$period,['user_id'=>$spec['user_id'],'score'=>$spec['score'],'friends'=>$spec['friends']],$spec['rank'],$tier,$status,$note);
    }
    $audit=wlrNovemberPayoutAudit($db,$snapshots,$specs);
    if(!$audit['complete']){$out['failed']++;return $out;}
    // If an earlier buggy run labelled an exact frozen winner as unmet, restore
    // it to the normal retry queue. Non-winning ranks remain unmet and unpaid.
    foreach($specs as $spec){
        $tier=$spec['tier'];
        if($spec['unmet']||($tier['points']<=0&&$tier['wc']<=0&&$tier['xp']<=0))continue;
        $db->prepare("UPDATE waiz_rank_payouts SET status='paying',claimed_at=".($canPay?'NOW()':'NOW() - INTERVAL 11 MINUTE').",seen_at=NULL,note=''
            WHERE board=? AND period_key=? AND user_id=? AND rank_pos=? AND score=? AND friends=?
              AND reward_points=? AND reward_wc=? AND reward_xp=? AND bonus_points=? AND status IN ('unmet','held','pending')")
            ->execute([$spec['board'],$spec['period_key'],$spec['user_id'],$spec['rank'],$spec['score'],$spec['friends'],
                $tier['points'],$tier['wc'],$tier['xp'],$tier['bonus']]);
    }
    if($canPay){
        $q=$db->query("SELECT p.id,p.status,p.reward_points,p.credited_points
            FROM waiz_rank_payouts p JOIN users u ON u.id=p.user_id
            WHERE p.period_key IN ('W2026-44','I2026-44') AND COALESCE(u.is_dummy,0)=0
            AND (p.reward_points>0 OR p.reward_wc>0 OR p.reward_xp>0)
            AND (p.status IN ('held','pending','paying','topup') OR
                (p.status='paid' AND p.credited_points IS NOT NULL AND p.credited_points<p.reward_points)) ORDER BY p.id");
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){
            $id=(int)$row['id'];$status=(string)$row['status'];
            if($status==='paid'){$db->prepare("UPDATE waiz_rank_payouts SET status='topup',claimed_at=NOW(),seen_at=NULL WHERE id=? AND status='paid' AND credited_points<reward_points")->execute([$id]);$status='topup';}
            elseif(in_array($status,['held','pending'],true)){$db->prepare("UPDATE waiz_rank_payouts SET status='paying',claimed_at=NOW(),seen_at=NULL WHERE id=? AND status IN ('held','pending')")->execute([$id]);$status='paying';}
            $ok=$status==='topup'?wlrFinishTopup($db,$id):wlrFinishPay($db,$id);
            $out[$ok?'completed':'failed']++;
        }
    }else{
        $db->exec("UPDATE waiz_rank_payouts SET status='paying',claimed_at=NOW()-INTERVAL 11 MINUTE,seen_at=NULL
                    WHERE period_key IN ('W2026-44','I2026-44') AND status IN ('held','pending')
                      AND (reward_points>0 OR reward_wc>0 OR reward_xp>0)");
        $q=$db->query("SELECT COUNT(*) FROM waiz_rank_payouts WHERE period_key IN ('W2026-44','I2026-44')
                        AND status IN ('paying','topup') AND (reward_points>0 OR reward_wc>0 OR reward_xp>0)");
        $out['queued']=(int)$q->fetchColumn();
    }
    // Finish the period only after every real participant's frozen result is recorded.
    foreach($snapshots as $snapshot){
        $db->prepare("UPDATE waiz_rank_periods SET status='settled',settled_at=COALESCE(settled_at,NOW()) WHERE board=? AND period_key=?")
            ->execute([$snapshot['board'],$snapshot['period_key']]);
    }
    $audit=wlrNovemberPayoutAudit($db,$snapshots,$specs);
    if($audit['complete']&&$audit['ready']&&!$out['failed'])saveRewardSetting('ranking_prizes_20261101_recovered',['done'=>true,'at'=>date(DATE_ATOM)]);
    return $out;
}

function wlrMakeGoodKinds(): array
{
    return [
        'unmet' => "p.status = 'unmet' AND (p.reward_points > 0 OR p.reward_wc > 0 OR p.reward_xp > 0)",
        'held'  => "p.status = 'held' AND (p.reward_points > 0 OR p.reward_wc > 0 OR p.reward_xp > 0)",
        'short' => "p.status = 'paid' AND p.credited_points IS NOT NULL AND p.credited_points < p.reward_points",
    ];
}

function wlrMakeGoodScan(?PDO $db = null, int $limit = 200): array
{
    $db = $db ?: getDB();
    wlrEnsureSchema($db);
    $from = "FROM waiz_rank_payouts p JOIN users u ON u.id = p.user_id WHERE COALESCE(u.is_dummy, 0) = 0 AND ";
    $out = ['kinds' => [], 'rows' => [], 'total_points' => 0, 'total_wc' => 0.0, 'total_xp' => 0, 'players' => 0];
    $players = [];
    foreach (wlrMakeGoodKinds() as $kind => $where) {
        $short = $kind === 'short';
        $t = $db->query("SELECT COUNT(*) n, COALESCE(SUM(" . ($short ? 'p.reward_points - p.credited_points' : 'p.reward_points') . "), 0) pts,
                                COALESCE(SUM(" . ($short ? '0' : 'p.reward_wc') . "), 0) wc, COALESCE(SUM(" . ($short ? '0' : 'p.reward_xp') . "), 0) xp
                           {$from}{$where}")->fetch(PDO::FETCH_ASSOC) ?: [];
        $out['kinds'][$kind] = ['count' => (int) ($t['n'] ?? 0), 'points' => (int) ($t['pts'] ?? 0), 'wc' => round((float) ($t['wc'] ?? 0), 2), 'xp' => (int) ($t['xp'] ?? 0)];
        $out['total_points'] += $out['kinds'][$kind]['points'];
        $out['total_wc'] += $out['kinds'][$kind]['wc'];
        $out['total_xp'] += $out['kinds'][$kind]['xp'];
        foreach ($db->query("SELECT DISTINCT p.user_id {$from}{$where}")->fetchAll(PDO::FETCH_COLUMN) ?: [] as $u) $players[(int) $u] = true;
        $rows = $db->query("SELECT p.id, p.board, p.period_key, p.rank_pos, p.score, p.reward_points, p.reward_wc, p.reward_xp, p.credited_points, p.status, p.note, u.username
                              {$from}{$where} ORDER BY p.period_key DESC, p.rank_pos LIMIT " . max(1, min(500, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($rows as $r) {
            $missing = $short ? max(0, (int) $r['reward_points'] - (int) $r['credited_points']) : (int) $r['reward_points'];
            $out['rows'][] = ['kind' => $kind, 'id' => (int) $r['id'], 'board' => wlrBoardName((string) $r['board']), 'period_key' => (string) $r['period_key'],
                              'rank' => (int) $r['rank_pos'], 'score' => (int) $r['score'], 'player' => wlrMask((string) $r['username']),
                              'points' => $missing, 'wc' => $short ? 0.0 : (float) $r['reward_wc'], 'xp' => $short ? 0 : (int) $r['reward_xp'], 'note' => (string) $r['note']];
        }
    }
    $out['total_wc'] = round($out['total_wc'], 2);
    $out['players'] = count($players);
    return $out;
}

/**
 * Queue every make-good found by wlrMakeGoodScan for payment. Full prizes go
 * back to 'paying' and short ones to 'topup'; each is paid exactly once by the
 * Learnify app's own reward writer (in the dashboard they are left due, and the
 * app's next requests credit them — wlrReconcilePaying, 60 per request).
 */
function wlrMakeGoodQueue(?PDO $db = null): array
{
    $db = $db ?: getDB();
    wlrEnsureSchema($db);
    $kinds = wlrMakeGoodKinds();
    $due = 'NOW() - INTERVAL 11 MINUTE'; // due at once for the next reconcile
    $real = 'JOIN users u ON u.id = p.user_id AND COALESCE(u.is_dummy, 0) = 0';
    $full = $db->exec("UPDATE waiz_rank_payouts p {$real} SET p.status = 'paying', p.claimed_at = {$due}, p.seen_at = NULL, p.note = ''
                        WHERE ({$kinds['unmet']}) OR ({$kinds['held']})");
    $top = $db->exec("UPDATE waiz_rank_payouts p {$real} SET p.status = 'topup', p.claimed_at = {$due}, p.seen_at = NULL
                       WHERE {$kinds['short']}");
    $paid = 0;
    if (wlrCanPay()) { for ($i = 0; $i < 10; $i++) { $n = wlrReconcilePaying($db); $paid += $n; if ($n < 1) break; } }
    return ['queued_full' => (int) $full, 'queued_topup' => (int) $top, 'paid_now' => $paid];
}

/**
 * This week's live #1 prize for the home Rankings button (owner, 2026-11-26: "display … the reward waizcash in the
 * homepage ranking button like that increasing amount"): #1's place prize plus #1's share of the Ad Bonus Pool — the
 * same numbers the Rankings sheet shows. Cached 60 s in the system temp folder, so opening the app stays fast.
 */
function wlrTopPrizeLive(): array
{
    static $memo = null;
    if ($memo !== null) return $memo;
    $file = rtrim(sys_get_temp_dir(), '/\\') . '/waiz-wlr-top-' . md5(__DIR__) . '.json';
    $c = @json_decode((string) @file_get_contents($file), true);
    if (is_array($c) && (int) ($c['at'] ?? 0) > time() - 60) return $memo = ['wc' => (float) ($c['wc'] ?? 0), 'points' => (int) ($c['points'] ?? 0)];
    $out = ['wc' => 0.0, 'points' => 0];
    try {
        $db = getDB();
        wlrEnsureSchema($db);
        $cfg = wlrSettings()['weekly'];
        $p = wlrWeek();
        if (!empty($cfg['enabled']) && $cfg['closed_period'] !== $p['key']) {
            $entries = wlrEntries($db, $p);
            $top = wlrPrizesForEntries($cfg, $entries)[1] ?? (wlrPrizeSchedule($cfg['tiers'])[1] ?? null);
            if ($top && ($top['active'] ?? true)) $out = ['wc' => (float) ($top['wc'] ?? 0), 'points' => (int) ($top['points'] ?? 0)];
            $pool = wlrAdPool($db, $p);
            if (!empty($pool['enabled'])) {
                $out['wc'] += (float) (wlrAdCashShares((float) ($pool['cash_pool_wc'] ?? 0), count($entries), (int) $pool['places'])[0] ?? 0);
                $out['points'] += (int) (wlrAdShares((int) $pool['points'], count($entries), (int) $pool['places'])[0] ?? 0);
            }
            $out['wc'] = round($out['wc'], 2);
        }
    } catch (Throwable $e) { error_log('Learnify home prize: ' . $e->getMessage()); }
    @file_put_contents($file, json_encode(['at' => time()] + $out), LOCK_EX);
    return $memo = $out;
}

} // function_exists guard

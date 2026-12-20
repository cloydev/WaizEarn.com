<?php
declare(strict_types=1);
/**
 * Safe default rewards (owner, 2026-11-24: "the reward amount default is the reward amount in weekly task, daily task,
 * ranking … not make our system bankrupt … when i upload this … it automatically change the default amount rewards …
 * 30% for users and 70% for the developers").
 *
 * Applied ONCE per app database (a marker setting + a database lock, so two requests can never apply it twice). It never
 * RAISES a reward: every amount becomes the lower of what is stored and the safe default below. The old values are kept
 * in the marker so they can be restored, and anything an operator saves on the dashboard afterwards is kept as saved.
 *
 * Why these numbers. With players' share at 30% (shared/watch-value.php, cash-v2.php) one rewarded ad is worth about
 * ₱0.005–0.018 and one AdsGram task about ₱0.09 to players. Learnify's full Daily Mission (≈12 ads + 5 tasks) is worth
 * ≈ ₱0.5 to players in total, and its tasks already pay +50 Points each — so the mission itself gets ≈ ₱0.2. The weekly
 * Season Task bonus gets ≈ ₱1.8, and the rankings' FIXED prizes go back to the app's own built-in ladder because the
 * ad-funded pools (Points + Waiz Cash / Hearn Cash, 50/50) already pay the top places from real ads.
 *
 * Not changed here: Hearnify's weekly task reward (500 Hearn Cash + 3-day ×2 boost — the owner asked on 2026-11-19 to
 * keep it), Hearnify's daily tasks (≈ ₱0.11 a day), and Pald Earn (its rewards are already paid from its ad-funded
 * budgets and are tiny in money).
 */

if (!function_exists('waizRewardDefaultsPlan')) {

    if (!defined('WAIZ_REWARD_DEFAULTS_KEY')) define('WAIZ_REWARD_DEFAULTS_KEY', 'reward_defaults_v2');

    function waizRewardDefaultsPlan(): array
    {
        return [
            'learnify' => [
                // Daily Mission milestone rewards (stars 1–5): Points only; Waiz Cash comes from the funded cash paths.
                'missions' => [1 => 20, 2 => 30, 3 => 30, 4 => 40, 5 => 80],
                // Weekly Season Task: the Waiz Cash bonus, and a points target players can still reach after the cut.
                'season_reward_wc' => 30.0,
                'season_points_target' => 6000,
                // Weekly Ranking fixed prizes (Points; no fixed Waiz Cash — the ad-funded pool pays Waiz Cash).
                'ranking_weekly' => ['r1' => 5000, 'r2' => 3000, 'r3' => 2000, 'r4_10' => 1000, 'r11_30' => 500],
            ],
            'hearnify' => [
                // Pulse place prizes: Points at most the built-in ladder, no fixed cash (the ad-funded pool pays Hearn Cash).
                'pulse' => [
                    'weekly' => [1 => 6000, 2 => 4000, 3 => 2500, 4 => 1000, 5 => 1000, 6 => 1000, 7 => 1000, 8 => 1000, 9 => 1000, 10 => 1000],
                    'monthly' => [1 => 15000, 2 => 10000, 3 => 6000, 4 => 2000, 5 => 2000, 6 => 2000, 7 => 2000, 8 => 2000, 9 => 2000, 10 => 2000],
                ],
                'pulse_other_place' => 500,
            ],
        ];
    }

    /** Every safe-default pass for Learnify, oldest first (each runs once per database; shared/reward-defaults-v3.php). */
    function waizRewardDefaultsLearnify(): void
    {
        waizRewardDefaultsLearnifyV2();
        require_once __DIR__ . '/reward-defaults-v3.php';
        waizRewardDefaultsLearnifyV3();
        // Economy v4 (owner, 2026-12-08: 10,000 ads ≈ $1): half of every activity reward, once (shared/reward-defaults-v4.php).
        require_once __DIR__ . '/reward-defaults-v4.php';
        waizRewardDefaultsLearnifyV4();
    }

    /** Every safe-default pass for Hearnify, oldest first. */
    function waizRewardDefaultsHearnify(PDO $db): void
    {
        waizRewardDefaultsHearnifyV2($db);
        require_once __DIR__ . '/reward-defaults-v3.php';
        waizRewardDefaultsHearnifyV3($db);
        require_once __DIR__ . '/reward-defaults-v4.php';
        waizRewardDefaultsHearnifyV4($db);
    }

    /** Learnify: Daily Mission rewards, Season Task bonus + points target, Weekly Ranking fixed prizes. */
    function waizRewardDefaultsLearnifyV2(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        if (!function_exists('getRewardSetting') || !function_exists('saveRewardSetting') || !function_exists('getDB')) return;
        try {
            $mark = getRewardSetting(WAIZ_REWARD_DEFAULTS_KEY);
            if (is_array($mark) && !empty($mark['at'])) return;
            $db = getDB();
            if ($db->inTransaction()) { $checked = false; return; }   // settings writes must not ride a caller's transaction
            if (!(int) $db->query("SELECT GET_LOCK('learnify_reward_defaults_v2', 5)")->fetchColumn()) { $checked = false; return; }
            try {
                $mark = getRewardSetting(WAIZ_REWARD_DEFAULTS_KEY, true);
                if (is_array($mark) && !empty($mark['at'])) return;
                $plan = waizRewardDefaultsPlan()['learnify'];
                $old = ['missions' => getRewardSetting('missions', true), 'season_task' => getRewardSetting('season_task', true),
                        'learnify_rankings' => getRewardSetting('learnify_rankings', true)];
                $new = [];

                // Daily Mission: only a stored override can be above the safe level (the built-in rewards are 4–50 Points).
                if (is_array($old['missions']) && is_array($old['missions']['rewards'] ?? null)) {
                    $m = $old['missions'];
                    foreach ($m['rewards'] as $tier => $r) {
                        if (!is_array($r)) continue;
                        $cap = $plan['missions'][(int) $tier] ?? 0;
                        if (isset($r['points']) && is_numeric($r['points'])) $r['points'] = min(max(0, (int) $r['points']), $cap);
                        $r['waiz_cash'] = 0;
                        $m['rewards'][$tier] = $r;
                    }
                    $new['missions'] = $m;
                }

                // Season Task: the bonus and a reachable points target (never raised).
                $s = is_array($old['season_task']) ? $old['season_task'] : [];
                $wcNow = is_numeric($s['reward_wc'] ?? null) ? (float) $s['reward_wc'] : (defined('WAIZ_SEASON_REWARD_WC') ? (float) WAIZ_SEASON_REWARD_WC : 100.0);
                $ptNow = is_numeric($s['points_target'] ?? null) ? (int) $s['points_target'] : (defined('WAIZ_SEASON_POINTS_TARGET') ? (int) WAIZ_SEASON_POINTS_TARGET : 5000);
                $s['reward_wc'] = round(min($wcNow, $plan['season_reward_wc']), 2);
                $s['points_target'] = min($ptNow, $plan['season_points_target']);
                $new['season_task'] = $s;

                // Weekly Ranking fixed prizes.
                if (is_array($old['learnify_rankings']) && is_array($old['learnify_rankings']['weekly']['tiers'] ?? null)) {
                    $rk = $old['learnify_rankings'];
                    foreach ($rk['weekly']['tiers'] as $tier => $t) {
                        if (!is_array($t)) continue;
                        $cap = $plan['ranking_weekly'][$tier] ?? 500;
                        if (isset($t['points']) && is_numeric($t['points'])) $t['points'] = min(max(0, (int) $t['points']), $cap);
                        $t['wc'] = 0;
                        $rk['weekly']['tiers'][$tier] = $t;
                    }
                    $new['learnify_rankings'] = $rk;
                }

                foreach ($new as $key => $value) {
                    if (!saveRewardSetting($key, $value)) throw new RuntimeException('could not save ' . $key);
                }
                saveRewardSetting(WAIZ_REWARD_DEFAULTS_KEY, ['at' => date('Y-m-d H:i:s'), 'old' => $old, 'new' => $new]);
                foreach (array_keys($new) as $key) getRewardSetting($key, true);
                if (function_exists('wlrSettings')) wlrSettings(true);
            } finally {
                $db->query("SELECT RELEASE_LOCK('learnify_reward_defaults_v2')");
            }
        } catch (Throwable $e) {
            error_log('waizRewardDefaultsLearnify: ' . $e->getMessage());
        }
    }

    /** Hearnify: Pulse place prizes (weekly and monthly boards). */
    function waizRewardDefaultsHearnifyV2(PDO $db): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        try {
            if ($db->inTransaction()) { $checked = false; return; }
            $q = $db->prepare('SELECT setting_value FROM hf_reward_settings WHERE setting_key = ?');
            $q->execute([WAIZ_REWARD_DEFAULTS_KEY]);
            if ($q->fetchColumn() !== false) return;
            $exists = $db->query("SHOW TABLES LIKE 'hf_pulse_rewards'")->fetchColumn();
            if (!$exists) { $checked = false; return; }   // Pulse not installed yet: try again on a later request
            // hf_reward_settings.setting_value is VARCHAR(255): the old prize rows (for a rollback) go to their own table,
            // created BEFORE the transaction (DDL would commit it), and the marker stays a few bytes.
            $db->exec("CREATE TABLE IF NOT EXISTS hf_reward_defaults_log (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, marker VARCHAR(40) NOT NULL,
                old_json MEDIUMTEXT NOT NULL, new_json MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if (!(int) $db->query("SELECT GET_LOCK('hearnify_reward_defaults_v2', 5)")->fetchColumn()) { $checked = false; return; }
            try {
                $q->execute([WAIZ_REWARD_DEFAULTS_KEY]);
                if ($q->fetchColumn() !== false) return;
                $plan = waizRewardDefaultsPlan()['hearnify'];
                $rows = $db->query("SELECT board, place, reward_type, reward_amount, cash_amount FROM hf_pulse_rewards WHERE board IN ('weekly','monthly')")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $db->beginTransaction();
                $up = $db->prepare('UPDATE hf_pulse_rewards SET reward_type = ?, reward_amount = ?, cash_amount = 0 WHERE board = ? AND place = ?');
                $changed = [];
                foreach ($rows as $r) {
                    $cap = (float) ($plan['pulse'][$r['board']][(int) $r['place']] ?? $plan['pulse_other_place']);
                    $type = (string) $r['reward_type'];
                    $amount = (float) $r['reward_amount'];
                    if ($type === 'cash') { $type = 'points'; $amount = $cap; }       // a fixed cash prize becomes the safe Points prize
                    elseif ($type === 'points') $amount = min($amount, $cap);
                    if ($type === (string) $r['reward_type'] && abs($amount - (float) $r['reward_amount']) < 0.001 && (float) $r['cash_amount'] <= 0) continue;
                    $up->execute([$type, $amount, $r['board'], (int) $r['place']]);
                    $changed[] = ['board' => $r['board'], 'place' => (int) $r['place'], 'type' => $type, 'amount' => $amount];
                }
                $db->prepare('INSERT INTO hf_reward_defaults_log (marker, old_json, new_json, created_at) VALUES (?, ?, ?, NOW())')
                   ->execute([WAIZ_REWARD_DEFAULTS_KEY, json_encode($rows, JSON_UNESCAPED_UNICODE), json_encode($changed, JSON_UNESCAPED_UNICODE)]);
                $db->prepare('INSERT INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at) VALUES (?, ?, ?, NOW())
                              ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()')
                   ->execute([WAIZ_REWARD_DEFAULTS_KEY, json_encode(['at' => date('Y-m-d H:i:s'), 'changed' => count($changed), 'log' => (int) $db->lastInsertId()]), 'string']);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            } finally {
                $db->query("SELECT RELEASE_LOCK('hearnify_reward_defaults_v2')");
            }
        } catch (Throwable $e) {
            error_log('waizRewardDefaultsHearnify: ' . $e->getMessage());
        }
    }
}

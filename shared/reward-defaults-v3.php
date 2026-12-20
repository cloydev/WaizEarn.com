<?php
declare(strict_types=1);
/**
 * Economy v3 — reward amounts that fit the real ad income (owner, 2026-11-30: "our daily income for 3000+ watched ads
 * = 1$+ … adjust all reward amount … so that will avoid our system bankrupt … the default still admin can edit … it doesnt
 * change the rewards in ranking").
 *
 * The yardstick. 3,000 rewarded ads ≈ US$1, so one ad earns ≈ $0.000333 (₱0.02); players' share is 30% (Watch Value), so a
 * reward may cost at most ≈ $0.0001 per ad behind it:
 *   Learnify  1 ad ≈ 6 Points (1,000 Points = ₱1)  ≈ 0.1 Waiz Cash (1,000 WC = $1)
 *   Hearnify  1 ad ≈ 10 Points (100,000 Points = $1) ≈ 0.1 Hearn Cash (1,000 HC = $1)
 * Each reward below is that value times the ads it needs, rounded to a friendly number. Bonus-task ads keep the dashboard's
 * own value (Waiz Cash / Hearn Cash page, "Revenue per bonus task").
 *
 * Applied ONCE per app database (marker 'reward_defaults_v3' + a database lock): every amount becomes the LOWER of what is
 * stored and the cap below (a requirement becomes the higher), so nothing is ever raised; the old values are kept in the
 * marker (Learnify) or in hf_reward_defaults_log (Hearnify) and everything an operator saves afterwards is kept as saved.
 *
 * Not touched: ranking prizes (Learnify Weekly Ranking tiers, Hearnify Pulse places, exam top 3, Pald Earn boards — the
 * owner: "do not reset the current ranking reward"; their ad-funded pools follow the new Watch Value from the day after the
 * upload), operator campaign cards (bonus / download cards), Pald Earn (its rewards come out of ad-funded budgets, which the
 * new Watch Value already shrinks; its withdrawals get a fee — WalletService::fee()).
 */

if (!function_exists('waizRewardDefaultsPlanV3')) {

    if (!defined('WAIZ_REWARD_DEFAULTS_V3_KEY')) define('WAIZ_REWARD_DEFAULTS_V3_KEY', 'reward_defaults_v3');

    function waizRewardDefaultsPlanV3(): array
    {
        return [
            'learnify' => [
                // Weekly Task (owner's example: "the weekly task reward is only 30 waizcash").
                'season_reward_wc' => 30.0,
                // Take a Quiz: 20 correct ≈ 3 ads → 20 Points; a bonus question = 1 ad → 5 Points; no Waiz Cash.
                'take_quiz' => ['bundle_points' => 20, 'bonus_points' => 5, 'bundle_waiz_cash' => 0.0],
                // Get Code: 3 codes × 2 ad pages = 6 ads → 30 Points, no Waiz Cash.
                'getcode' => ['reward_points' => 30, 'reward_wc' => 0.0],
                // Home object: 1 ad per drag → 5 Points.
                'hero_drag_points' => 5,
                // 1v1: about 5 ads per player per match → win 30 / tie 15 / lose 10 Points, no Waiz Cash.
                'battle' => ['win' => 30, 'tie' => 15, 'lose' => 10],
                // Most Points one player can be credited in a day: 200 ads ≈ 1,200 Points (ranking prizes are outside it).
                'daily_earn_cap' => 1500,
                // Quiz Cash Bonus keeps its peso amounts (a GCash payout needs them) and asks for the correct answers that pay
                // for them: one correct answer ≈ 0.15 ads → ₱4.90 needs ≈ 5,300.
                'quiz_cash_required' => [5000, 11000, 55000],
                // Waiz Cash: the daily ceiling (200 ads + 5 tasks ≈ 25 WC), the daily 5/5 set (3 ads + 3 tasks ≈ 5 WC) and the
                // daily invite ladder (a qualified friend has watched ≥ 5 ads).
                'wc_daily_cap' => 25.0,
                'wc_daily_set' => 5.0,
                'wc_invite_rungs' => [3 => 3.0, 5 => 3.0, 10 => 4.0],
                // Wednesday exam: Points per correct answer (30 questions).
                'exam_points_per_question' => 5,
            ],
            'hearnify' => [
                // Plain settings (hf_reward_settings): points.
                'settings' => [
                    'checkin_points' => 5, 'daily_login_points' => 5,
                    // A listening minute shows no ad: a token reward.
                    'points_per_listen_cycle' => 5,
                    // Get Code: 4 ad fragments → 50 Points.
                    'getcode_reward_points' => 50,
                    'points_per_audio_upload' => 50,
                ],
                // Daily / season task rows (hf_task_definitions, Points only).
                'tasks' => ['login' => 5, 'listen' => 20, 'ads' => 30, 'invite_5' => 10000, 'upload_20' => 300],
                // Daily progress ring rewards (Points rows): 25% and 50%.
                'daily_progress' => [25 => 10, 50 => 20],
                'daily_progress_other' => 20,
                // Streak badges paying Points: half.
                'streak_badge_pct' => 50,
                // Hearn Cash (hf_hc_config): weekly tasks reward + its boost cap, "5 streak =" and the invite ladder minutes.
                'hc' => ['weekly_hc' => 50.0, 'weekly_boost_cap' => 15.0, 'streak_hc' => 10.0, 'inv_minutes' => 5],
            ],
        ];
    }

    /** A capped amount: the lower of the stored value (or the code default) and the cap. */
    function waizRdCap($stored, float $default, float $cap): float
    {
        $v = is_numeric($stored) ? max(0.0, (float) $stored) : $default;
        return min($v, $cap);
    }

    /** Learnify (waiz_reward_settings + waiz_exam_settings). */
    function waizRewardDefaultsLearnifyV3(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        if (!function_exists('getRewardSetting') || !function_exists('saveRewardSetting') || !function_exists('getDB')) return;
        try {
            $mark = getRewardSetting(WAIZ_REWARD_DEFAULTS_V3_KEY);
            if (is_array($mark) && !empty($mark['at'])) return;
            $db = getDB();
            if ($db->inTransaction()) { $checked = false; return; }   // settings writes must not ride a caller's transaction
            if (!(int) $db->query("SELECT GET_LOCK('learnify_reward_defaults_v3', 5)")->fetchColumn()) { $checked = false; return; }
            try {
                $mark = getRewardSetting(WAIZ_REWARD_DEFAULTS_V3_KEY, true);
                if (is_array($mark) && !empty($mark['at'])) return;
                $p = waizRewardDefaultsPlanV3()['learnify'];
                $keys = ['season_task', 'take_quiz', 'getcode', 'hero_drag', 'battle_1v1', 'economy', 'quiz_cash_bonus', 'wc_cash'];
                $old = [];
                foreach ($keys as $k) $old[$k] = getRewardSetting($k, true);
                $arr = static fn(string $k): array => is_array($old[$k]) ? $old[$k] : [];
                $new = [];

                $s = $arr('season_task');
                $s['reward_wc'] = round(waizRdCap($s['reward_wc'] ?? null, defined('WAIZ_SEASON_REWARD_WC') ? (float) WAIZ_SEASON_REWARD_WC : 100.0, $p['season_reward_wc']), 2);
                $new['season_task'] = $s;

                $t = $arr('take_quiz');
                $t['bundle_points'] = (int) waizRdCap($t['bundle_points'] ?? null, 50, $p['take_quiz']['bundle_points']);
                $t['bonus_points'] = max(1, (int) waizRdCap($t['bonus_points'] ?? null, 25, $p['take_quiz']['bonus_points']));
                $t['bundle_waiz_cash'] = round(waizRdCap($t['bundle_waiz_cash'] ?? null, 0.0, $p['take_quiz']['bundle_waiz_cash']), 2);
                $new['take_quiz'] = $t;

                $g = $arr('getcode');
                $g['reward_points'] = max(1, (int) waizRdCap($g['reward_points'] ?? null, 20, $p['getcode']['reward_points']));
                $g['reward_wc'] = round(waizRdCap($g['reward_wc'] ?? null, 0.0, $p['getcode']['reward_wc']), 2);
                $new['getcode'] = $g;

                $h = $arr('hero_drag');
                $h['points'] = max(1, (int) waizRdCap($h['points'] ?? null, 1, $p['hero_drag_points']));
                $new['hero_drag'] = $h;

                $b = $arr('battle_1v1');
                $bd = ['win' => 250, 'lose' => 30, 'tie' => 120];
                foreach ($p['battle'] as $outcome => $cap) {
                    $r = is_array($b['rewards'][$outcome] ?? null) ? $b['rewards'][$outcome] : [];
                    $r['points'] = (int) waizRdCap($r['points'] ?? null, (float) $bd[$outcome], (float) $cap);
                    $r['wc'] = 0;
                    $b['rewards'][$outcome] = $r;
                }
                $new['battle_1v1'] = $b;

                $e = $arr('economy');
                $cap = is_numeric($e['daily_earn_cap'] ?? null) ? (int) $e['daily_earn_cap'] : 20000;
                $e['daily_earn_cap'] = $cap <= 0 ? $p['daily_earn_cap'] : min($cap, $p['daily_earn_cap']);   // 0 was "no ceiling"
                $new['economy'] = $e;

                $q = $arr('quiz_cash_bonus');
                $qd = [300, 1500, 10000];
                foreach ($p['quiz_cash_required'] as $i => $need) {
                    $tier = is_array($q['tiers'][$i] ?? null) ? $q['tiers'][$i] : [];
                    $tier['required'] = max(is_numeric($tier['required'] ?? null) ? (int) $tier['required'] : $qd[$i], $need);
                    if (!isset($tier['amount'])) $tier['amount'] = [4.90, 10.00, 50.00][$i];
                    $q['tiers'][$i] = $tier;
                }
                ksort($q['tiers']);
                $new['quiz_cash_bonus'] = $q;

                $w = $arr('wc_cash');
                $dc = is_numeric($w['daily_cap'] ?? null) ? (float) $w['daily_cap'] : 150.0;
                $w['daily_cap'] = $dc <= 0 ? $p['wc_daily_cap'] : min($dc, $p['wc_daily_cap']);
                $w['daily_wc'] = round(waizRdCap($w['daily_wc'] ?? null, 10.0, $p['wc_daily_set']), 2);
                $rungs = [];
                foreach (is_array($w['inv_rungs'] ?? null) ? $w['inv_rungs'] : [[3, 50], [5, 50], [10, 50]] as $r) {
                    if (!is_array($r) || count($r) < 2) continue;
                    $cnt = max(1, (int) $r[0]);
                    $rungs[] = [$cnt, round(min(max(0.0, (float) $r[1]), $p['wc_invite_rungs'][$cnt] ?? 3.0), 2)];
                }
                $w['inv_rungs'] = $rungs;
                $new['wc_cash'] = $w;

                foreach ($new as $key => $value) {
                    if (!saveRewardSetting($key, $value)) throw new RuntimeException('could not save ' . $key);
                }
                // Wednesday exam: Points per correct answer (its own table, created by the exam code).
                $examOld = null;
                try {
                    $examOld = $db->query('SELECT points_per_question FROM waiz_exam_settings WHERE id = 1')->fetchColumn();
                    if ($examOld !== false) $db->prepare('UPDATE waiz_exam_settings SET points_per_question = LEAST(points_per_question, ?) WHERE id = 1')->execute([$p['exam_points_per_question']]);
                } catch (Throwable $ex) { $examOld = null; }
                saveRewardSetting(WAIZ_REWARD_DEFAULTS_V3_KEY, ['at' => date('Y-m-d H:i:s'), 'old' => $old, 'new' => $new,
                    'exam_points_per_question_old' => $examOld === false ? null : $examOld]);
                foreach (array_keys($new) as $key) getRewardSetting($key, true);
                if (function_exists('lwcSettings')) lwcSettings(true);
            } finally {
                $db->query("SELECT RELEASE_LOCK('learnify_reward_defaults_v3')");
            }
        } catch (Throwable $e) {
            error_log('waizRewardDefaultsLearnifyV3: ' . $e->getMessage());
        }
    }

    /** Hearnify (hf_reward_settings, task / progress / badge tables, hf_hc_config). */
    function waizRewardDefaultsHearnifyV3(PDO $db): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        try {
            if ($db->inTransaction()) { $checked = false; return; }
            $q = $db->prepare('SELECT setting_value FROM hf_reward_settings WHERE setting_key = ?');
            $q->execute([WAIZ_REWARD_DEFAULTS_V3_KEY]);
            if ($q->fetchColumn() !== false) return;
            if (!$db->query("SHOW TABLES LIKE 'hf_task_definitions'")->fetchColumn()) { $checked = false; return; }   // not installed yet
            // Old values go to their own table (setting_value is VARCHAR(255)), created BEFORE the transaction: DDL commits.
            $db->exec("CREATE TABLE IF NOT EXISTS hf_reward_defaults_log (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, marker VARCHAR(40) NOT NULL,
                old_json MEDIUMTEXT NOT NULL, new_json MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->exec("CREATE TABLE IF NOT EXISTS hf_hc_config (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, data MEDIUMTEXT NOT NULL,
                updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if (!(int) $db->query("SELECT GET_LOCK('hearnify_reward_defaults_v3', 5)")->fetchColumn()) { $checked = false; return; }
            try {
                $q->execute([WAIZ_REWARD_DEFAULTS_V3_KEY]);
                if ($q->fetchColumn() !== false) return;
                $p = waizRewardDefaultsPlanV3()['hearnify'];
                $old = []; $changed = [];
                $table = static fn(string $t): bool => (bool) $db->query("SHOW TABLES LIKE " . $db->quote($t))->fetchColumn();
                $db->beginTransaction();

                // 1. Plain settings (a missing key gets the safe value too: the code defaults were higher).
                $codeDefaults = ['checkin_points' => 25, 'daily_login_points' => 25, 'points_per_listen_cycle' => 25, 'getcode_reward_points' => 2500, 'points_per_audio_upload' => 250];
                $set = $db->prepare('INSERT INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at) VALUES (?, ?, ?, NOW())
                                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()');
                foreach ($p['settings'] as $k => $cap) {
                    $q->execute([$k]);
                    $cur = $q->fetchColumn();
                    $old['settings'][$k] = $cur === false ? null : $cur;
                    $v = (int) waizRdCap($cur === false ? null : $cur, (float) $codeDefaults[$k], (float) $cap);
                    if ($cur === false || (string) $v !== (string) (int) $cur) { $set->execute([$k, (string) $v, 'int']); $changed['settings'][$k] = $v; }
                }

                // 2. Task rows (Points only).
                $rows = $db->query("SELECT id, task_key, reward_type, reward_amount FROM hf_task_definitions")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $up = $db->prepare('UPDATE hf_task_definitions SET reward_amount = ? WHERE id = ?');
                foreach ($rows as $r) {
                    $cap = $p['tasks'][(string) $r['task_key']] ?? null;
                    if ($cap === null || (string) $r['reward_type'] !== 'points' || (float) $r['reward_amount'] <= $cap) continue;
                    $old['tasks'][] = $r;
                    $up->execute([$cap, (int) $r['id']]);
                    $changed['tasks'][(string) $r['task_key']] = $cap;
                }

                // 3. Daily progress ring rewards (Points rows).
                if ($table('hf_daily_progress_rewards')) {
                    $rows = $db->query("SELECT percent, reward_type, reward_amount FROM hf_daily_progress_rewards")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    $up = $db->prepare('UPDATE hf_daily_progress_rewards SET reward_amount = ? WHERE percent = ?');
                    foreach ($rows as $r) {
                        if ((string) $r['reward_type'] !== 'points') continue;
                        $cap = (float) ($p['daily_progress'][(int) $r['percent']] ?? $p['daily_progress_other']);
                        if ((float) $r['reward_amount'] <= $cap) continue;
                        $old['daily_progress'][] = $r;
                        $up->execute([$cap, (int) $r['percent']]);
                        $changed['daily_progress'][(int) $r['percent']] = $cap;
                    }
                }

                // 4. Streak badges paying Points: half (at least 1).
                if ($table('hf_streak_badges')) {
                    $rows = $db->query("SELECT id, days, reward_type, reward_amount FROM hf_streak_badges WHERE reward_type = 'points'")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    $up = $db->prepare('UPDATE hf_streak_badges SET reward_amount = ? WHERE id = ?');
                    foreach ($rows as $r) {
                        $v = max(1.0, floor((float) $r['reward_amount'] * $p['streak_badge_pct'] / 100));
                        if ($v >= (float) $r['reward_amount']) continue;
                        $old['streak_badges'][] = $r;
                        $up->execute([$v, (int) $r['id']]);
                        $changed['streak_badges'][(int) $r['days']] = $v;
                    }
                }

                // 5. Hearn Cash config (one JSON row; missing = code defaults, which were higher).
                $raw = $db->query('SELECT data FROM hf_hc_config WHERE id = 1')->fetchColumn();
                $hc = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
                $old['hc'] = $hc;
                $hc['weekly_hc'] = round(waizRdCap($hc['weekly_hc'] ?? null, 500.0, $p['hc']['weekly_hc']), 2);
                $hc['weekly_boost_cap'] = round(waizRdCap($hc['weekly_boost_cap'] ?? null, 150.0, $p['hc']['weekly_boost_cap']), 2);
                $hc['streak_hc'] = round(waizRdCap($hc['streak_hc'] ?? null, 100.0, $p['hc']['streak_hc']), 2);
                $rungs = [];
                foreach (is_array($hc['inv_rungs'] ?? null) ? $hc['inv_rungs'] : [[5, 10, 1], [10, 10, 1], [20, 10, 2]] as $r) {
                    if (!is_array($r) || count($r) < 2) continue;
                    $rungs[] = [max(1, (int) $r[0]), max(1, min((int) $r[1], $p['hc']['inv_minutes'])), round(max(1.0, (float) ($r[2] ?? 1)), 2)];
                }
                $hc['inv_rungs'] = $rungs;
                $db->prepare('INSERT INTO hf_hc_config (id, data, updated_at) VALUES (1, ?, NOW()) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = NOW()')
                   ->execute([json_encode($hc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
                $changed['hc'] = ['weekly_hc' => $hc['weekly_hc'], 'weekly_boost_cap' => $hc['weekly_boost_cap'], 'streak_hc' => $hc['streak_hc'], 'inv_rungs' => $rungs];

                $db->prepare('INSERT INTO hf_reward_defaults_log (marker, old_json, new_json, created_at) VALUES (?, ?, ?, NOW())')
                   ->execute([WAIZ_REWARD_DEFAULTS_V3_KEY, json_encode($old, JSON_UNESCAPED_UNICODE), json_encode($changed, JSON_UNESCAPED_UNICODE)]);
                $set->execute([WAIZ_REWARD_DEFAULTS_V3_KEY, json_encode(['at' => date('Y-m-d H:i:s'), 'log' => (int) $db->lastInsertId()]), 'string']);
                $db->commit();
                if (class_exists('HearnRunService')) HearnRunService::settings(true);
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            } finally {
                $db->query("SELECT RELEASE_LOCK('hearnify_reward_defaults_v3')");
            }
        } catch (Throwable $e) {
            error_log('waizRewardDefaultsHearnifyV3: ' . $e->getMessage());
        }
    }
}

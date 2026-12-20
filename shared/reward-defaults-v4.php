<?php
declare(strict_types=1);
/**
 * Economy v4 — rewards that fit 10,000 ads ≈ US$1 (owner, 2026-12-08: "we are now bankrupt … the income in our Monetag,
 * Adsgram, Richads is too small 0.1 for 1000 watched ads … adjust it aggressively but do not make users notice the changes
 * … each apps should changes of reward functions").
 *
 * Applied ONCE per app database (marker 'reward_defaults_v4' + a database lock), after v3:
 *   - every activity reward (quiz, Get Code, home object, 1v1, Wednesday exam, listening, check-in, login, tasks, progress
 *     ring, streak badges, weekly Waiz Cash / Hearn Cash tasks) becomes HALF of what is stored now — never raised, never
 *     below 1 where it was at least 1, so no button suddenly shows 0;
 *   - the daily ceilings: Learnify Points 600 a day (v3: 1,500), Waiz Cash 10 a day (v3: 25);
 *   - the Quiz Cash Bonus asks for twice the correct answers;
 *   - invite rewards keep their amounts (a new player's first ads pay the most — owner: "when user invite our system gain
 *     a high cpm because of first timer user invited").
 * Ranking prize tables (Learnify Weekly Ranking, Hearnify Pulse weekly and monthly boards; the friends board, which only
 * inviters reach, keeps its prizes) are halved by a second marker, 'reward_defaults_v4_ranks', from the first Manila
 * Monday after v4 was applied, so a board that is already running pays exactly what it showed.
 *
 * Not here: the ad value (shared/watch-value.php revision 4), the cash revenue assumptions (shared/cash-v2.php econ_rev 4),
 * the daily ad limit (shared/ad-management.php), Obsidian mining (paldearn ObsidianService econ_rev 4) and the weekly
 * withdrawal allowance (shared/weekly-allowance.php). Pald Earn's rewards are paid from ad-funded budgets that the new ad
 * value shrinks by itself.
 *
 * The old values are kept (Learnify: in the marker; Hearnify: hf_reward_defaults_log) and anything an operator saves
 * afterwards is kept as saved.
 */

if (!function_exists('waizRewardDefaultsLearnifyV4')) {

    if (!defined('WAIZ_REWARD_DEFAULTS_V4_KEY')) define('WAIZ_REWARD_DEFAULTS_V4_KEY', 'reward_defaults_v4');
    if (!defined('WAIZ_REWARD_DEFAULTS_V4_RANKS_KEY')) define('WAIZ_REWARD_DEFAULTS_V4_RANKS_KEY', 'reward_defaults_v4_ranks');

    /** Half of a stored amount (or of $default when nothing is stored): never raised, never below $min when it was ≥ $min. */
    function waizRdHalf($stored, float $default, float $min = 1.0, int $dec = 0): float
    {
        $v = is_numeric($stored) ? max(0.0, (float) $stored) : $default;
        if ($v <= 0) return 0.0;
        $h = $dec > 0 ? round($v / 2, $dec) : floor($v / 2);
        if ($v >= $min) $h = max($min, $h);
        return min($v, $h);
    }

    /** The first Manila Monday 00:00 after $at ('Y-m-d H:i:s', Manila) — when the ranking tables may change. */
    function waizRdNextMonday(string $at): int
    {
        $mnl = new DateTimeZone('Asia/Manila');
        $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $at, $mnl) ?: new DateTimeImmutable('now', $mnl);
        return $d->setTime(0, 0)->modify('next monday')->getTimestamp();
    }

    /* ================================================================================================================= */
    /*  LEARNIFY (waiz_reward_settings + waiz_exam_settings)                                                              */
    /* ================================================================================================================= */

    function waizRewardDefaultsLearnifyV4(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        if (!function_exists('getRewardSetting') || !function_exists('saveRewardSetting') || !function_exists('getDB')) return;
        try {
            $mark = getRewardSetting(WAIZ_REWARD_DEFAULTS_V4_KEY);
            if (is_array($mark) && !empty($mark['at'])) { waizRewardDefaultsLearnifyV4Ranks($mark); return; }
            $db = getDB();
            if ($db->inTransaction()) { $checked = false; return; }   // settings writes must not ride a caller's transaction
            if (!(int) $db->query("SELECT GET_LOCK('learnify_reward_defaults_v4', 5)")->fetchColumn()) { $checked = false; return; }
            try {
                $mark = getRewardSetting(WAIZ_REWARD_DEFAULTS_V4_KEY, true);
                if (is_array($mark) && !empty($mark['at'])) return;
                $keys = ['season_task', 'take_quiz', 'getcode', 'hero_drag', 'battle_1v1', 'economy', 'quiz_cash_bonus', 'wc_cash'];
                $old = [];
                foreach ($keys as $k) $old[$k] = getRewardSetting($k, true);
                $arr = static fn(string $k): array => is_array($old[$k]) ? $old[$k] : [];
                $new = [];

                $s = $arr('season_task');
                $s['reward_wc'] = waizRdHalf($s['reward_wc'] ?? null, 30.0, 1.0, 2);
                $new['season_task'] = $s;

                $t = $arr('take_quiz');
                $t['bundle_points'] = (int) waizRdHalf($t['bundle_points'] ?? null, 20.0);
                $t['bonus_points'] = (int) waizRdHalf($t['bonus_points'] ?? null, 5.0);
                $t['bundle_waiz_cash'] = waizRdHalf($t['bundle_waiz_cash'] ?? null, 0.0, 0.0, 2);
                $new['take_quiz'] = $t;

                $g = $arr('getcode');
                $g['reward_points'] = (int) waizRdHalf($g['reward_points'] ?? null, 30.0);
                $g['reward_wc'] = waizRdHalf($g['reward_wc'] ?? null, 0.0, 0.0, 2);
                $new['getcode'] = $g;

                $h = $arr('hero_drag');
                $h['points'] = (int) waizRdHalf($h['points'] ?? null, 5.0);
                $new['hero_drag'] = $h;

                $b = $arr('battle_1v1');
                foreach (['win' => 30.0, 'tie' => 15.0, 'lose' => 10.0] as $outcome => $def) {
                    $r = is_array($b['rewards'][$outcome] ?? null) ? $b['rewards'][$outcome] : [];
                    $r['points'] = (int) waizRdHalf($r['points'] ?? null, $def);
                    $r['wc'] = waizRdHalf($r['wc'] ?? null, 0.0, 0.0, 2);
                    $b['rewards'][$outcome] = $r;
                }
                $new['battle_1v1'] = $b;

                $e = $arr('economy');
                $cap = is_numeric($e['daily_earn_cap'] ?? null) ? (int) $e['daily_earn_cap'] : 1500;
                $e['daily_earn_cap'] = $cap <= 0 ? 600 : min($cap, 600);   // 0 was "no ceiling"
                $new['economy'] = $e;

                $q = $arr('quiz_cash_bonus');
                foreach ([5000, 11000, 55000] as $i => $def) {
                    $tier = is_array($q['tiers'][$i] ?? null) ? $q['tiers'][$i] : [];
                    $tier['required'] = 2 * max(1, is_numeric($tier['required'] ?? null) ? (int) $tier['required'] : $def);
                    if (!isset($tier['amount'])) $tier['amount'] = [4.90, 10.00, 50.00][$i];
                    $q['tiers'][$i] = $tier;
                }
                ksort($q['tiers']);
                $new['quiz_cash_bonus'] = $q;

                $w = $arr('wc_cash');
                $dc = is_numeric($w['daily_cap'] ?? null) ? (float) $w['daily_cap'] : 25.0;
                $w['daily_cap'] = $dc <= 0 ? 10.0 : min($dc, 10.0);
                $w['daily_wc'] = waizRdHalf($w['daily_wc'] ?? null, 5.0, 1.0, 2);
                $new['wc_cash'] = $w;

                foreach ($new as $key => $value) {
                    if (!saveRewardSetting($key, $value)) throw new RuntimeException('could not save ' . $key);
                }
                $examOld = null;
                try {
                    $examOld = $db->query('SELECT points_per_question FROM waiz_exam_settings WHERE id = 1')->fetchColumn();
                    if ($examOld !== false && (int) $examOld > 1) $db->exec('UPDATE waiz_exam_settings SET points_per_question = GREATEST(1, FLOOR(points_per_question / 2)) WHERE id = 1');
                } catch (Throwable $ex) { $examOld = null; }
                saveRewardSetting(WAIZ_REWARD_DEFAULTS_V4_KEY, ['at' => date('Y-m-d H:i:s'), 'old' => $old, 'new' => $new,
                    'exam_points_per_question_old' => $examOld === false ? null : $examOld]);
                foreach (array_keys($new) as $key) getRewardSetting($key, true);
                if (function_exists('lwcSettings')) lwcSettings(true);
            } finally {
                $db->query("SELECT RELEASE_LOCK('learnify_reward_defaults_v4')");
            }
        } catch (Throwable $e) {
            error_log('waizRewardDefaultsLearnifyV4: ' . $e->getMessage());
        }
    }

    /** Learnify's Weekly Ranking prizes halved — from the first Manila Monday after v4, once. */
    function waizRewardDefaultsLearnifyV4Ranks(array $mark): void
    {
        try {
            if (time() < waizRdNextMonday((string) $mark['at'])) return;
            $done = getRewardSetting(WAIZ_REWARD_DEFAULTS_V4_RANKS_KEY);
            if (is_array($done) && !empty($done['at'])) return;
            $db = getDB();
            if ($db->inTransaction()) return;
            if (!(int) $db->query("SELECT GET_LOCK('learnify_reward_defaults_v4_ranks', 5)")->fetchColumn()) return;
            try {
                $done = getRewardSetting(WAIZ_REWARD_DEFAULTS_V4_RANKS_KEY, true);
                if (is_array($done) && !empty($done['at'])) return;
                $old = getRewardSetting('learnify_rankings', true);
                $all = is_array($old) ? $old : [];
                foreach (['weekly', 'monthly'] as $board) {
                    foreach (is_array($all[$board]['tiers'] ?? null) ? $all[$board]['tiers'] : [] as $tk => $tier) {
                        if (!is_array($tier)) continue;
                        $tier['points'] = (int) waizRdHalf($tier['points'] ?? null, 0.0);
                        $tier['wc'] = waizRdHalf($tier['wc'] ?? null, 0.0, 0.0, 2);
                        $all[$board]['tiers'][$tk] = $tier;
                    }
                }
                if ($all && !saveRewardSetting('learnify_rankings', $all)) throw new RuntimeException('could not save learnify_rankings');
                saveRewardSetting(WAIZ_REWARD_DEFAULTS_V4_RANKS_KEY, ['at' => date('Y-m-d H:i:s'), 'old' => $old, 'new' => $all]);
                getRewardSetting('learnify_rankings', true);
            } finally {
                $db->query("SELECT RELEASE_LOCK('learnify_reward_defaults_v4_ranks')");
            }
        } catch (Throwable $e) {
            error_log('waizRewardDefaultsLearnifyV4Ranks: ' . $e->getMessage());
        }
    }

    /* ================================================================================================================= */
    /*  HEARNIFY (hf_reward_settings, task / progress / badge tables, hf_hc_config, hf_pulse_rewards)                     */
    /* ================================================================================================================= */

    function waizRewardDefaultsHearnifyV4(PDO $db): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        try {
            if ($db->inTransaction()) { $checked = false; return; }
            $q = $db->prepare('SELECT setting_value FROM hf_reward_settings WHERE setting_key = ?');
            $q->execute([WAIZ_REWARD_DEFAULTS_V4_KEY]);
            $mark = $q->fetchColumn();
            if ($mark !== false) { waizRewardDefaultsHearnifyV4Ranks($db, json_decode((string) $mark, true) ?: []); return; }
            if (!$db->query("SHOW TABLES LIKE 'hf_task_definitions'")->fetchColumn()) { $checked = false; return; }   // not installed yet
            // Old values go to their own table (setting_value is VARCHAR(255)), created BEFORE the transaction: DDL commits.
            $db->exec("CREATE TABLE IF NOT EXISTS hf_reward_defaults_log (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, marker VARCHAR(40) NOT NULL,
                old_json MEDIUMTEXT NOT NULL, new_json MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->exec("CREATE TABLE IF NOT EXISTS hf_hc_config (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, data MEDIUMTEXT NOT NULL,
                updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if (!(int) $db->query("SELECT GET_LOCK('hearnify_reward_defaults_v4', 5)")->fetchColumn()) { $checked = false; return; }
            try {
                $q->execute([WAIZ_REWARD_DEFAULTS_V4_KEY]);
                if ($q->fetchColumn() !== false) return;
                $old = []; $changed = [];
                $table = static fn(string $t): bool => (bool) $db->query("SHOW TABLES LIKE " . $db->quote($t))->fetchColumn();
                $db->beginTransaction();

                // 1. Plain settings (Points). A missing key gets half of the v3 amount: those were the effective values.
                $set = $db->prepare('INSERT INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at) VALUES (?, ?, ?, NOW())
                                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()');
                foreach (['checkin_points' => 5, 'daily_login_points' => 5, 'points_per_listen_cycle' => 5, 'getcode_reward_points' => 50, 'points_per_audio_upload' => 50] as $k => $def) {
                    $q->execute([$k]);
                    $cur = $q->fetchColumn();
                    $old['settings'][$k] = $cur === false ? null : $cur;
                    $v = (int) waizRdHalf($cur === false ? null : $cur, (float) $def);
                    if ($cur === false || (string) $v !== (string) (int) $cur) { $set->execute([$k, (string) $v, 'int']); $changed['settings'][$k] = $v; }
                }

                // 2. Task rows paying Points — invite tasks keep their amounts.
                $rows = $db->query("SELECT id, task_key, reward_type, reward_amount FROM hf_task_definitions")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $up = $db->prepare('UPDATE hf_task_definitions SET reward_amount = ? WHERE id = ?');
                foreach ($rows as $r) {
                    if ((string) $r['reward_type'] !== 'points' || str_contains(strtolower((string) $r['task_key']), 'invite')) continue;
                    $v = waizRdHalf($r['reward_amount'], 0.0);
                    if ($v >= (float) $r['reward_amount']) continue;
                    $old['tasks'][] = $r;
                    $up->execute([$v, (int) $r['id']]);
                    $changed['tasks'][(string) $r['task_key']] = $v;
                }

                // 3. Daily progress ring rewards (Points rows).
                if ($table('hf_daily_progress_rewards')) {
                    $rows = $db->query("SELECT percent, reward_type, reward_amount FROM hf_daily_progress_rewards")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    $up = $db->prepare('UPDATE hf_daily_progress_rewards SET reward_amount = ? WHERE percent = ?');
                    foreach ($rows as $r) {
                        if ((string) $r['reward_type'] !== 'points') continue;
                        $v = waizRdHalf($r['reward_amount'], 0.0);
                        if ($v >= (float) $r['reward_amount']) continue;
                        $old['daily_progress'][] = $r;
                        $up->execute([$v, (int) $r['percent']]);
                        $changed['daily_progress'][(int) $r['percent']] = $v;
                    }
                }

                // 4. Streak badges paying Points.
                if ($table('hf_streak_badges')) {
                    $rows = $db->query("SELECT id, days, reward_type, reward_amount FROM hf_streak_badges WHERE reward_type = 'points'")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    $up = $db->prepare('UPDATE hf_streak_badges SET reward_amount = ? WHERE id = ?');
                    foreach ($rows as $r) {
                        $v = waizRdHalf($r['reward_amount'], 0.0);
                        if ($v >= (float) $r['reward_amount']) continue;
                        $old['streak_badges'][] = $r;
                        $up->execute([$v, (int) $r['id']]);
                        $changed['streak_badges'][(int) $r['days']] = $v;
                    }
                }

                // 5. Hearn Cash config: the weekly tasks' reward, its boost cap and "5 streak =" (the invite ladder stays).
                $raw = $db->query('SELECT data FROM hf_hc_config WHERE id = 1')->fetchColumn();
                $hc = is_string($raw) ? (json_decode($raw, true) ?: []) : [];
                $old['hc'] = $hc;
                $hc['weekly_hc'] = waizRdHalf($hc['weekly_hc'] ?? null, 50.0, 1.0, 2);
                $hc['weekly_boost_cap'] = waizRdHalf($hc['weekly_boost_cap'] ?? null, 15.0, 1.0, 2);
                $hc['streak_hc'] = waizRdHalf($hc['streak_hc'] ?? null, 10.0, 1.0, 2);
                $db->prepare('INSERT INTO hf_hc_config (id, data, updated_at) VALUES (1, ?, NOW()) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = NOW()')
                   ->execute([json_encode($hc, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
                $changed['hc'] = ['weekly_hc' => $hc['weekly_hc'], 'weekly_boost_cap' => $hc['weekly_boost_cap'], 'streak_hc' => $hc['streak_hc']];

                $db->prepare('INSERT INTO hf_reward_defaults_log (marker, old_json, new_json, created_at) VALUES (?, ?, ?, NOW())')
                   ->execute([WAIZ_REWARD_DEFAULTS_V4_KEY, json_encode($old, JSON_UNESCAPED_UNICODE), json_encode($changed, JSON_UNESCAPED_UNICODE)]);
                $set->execute([WAIZ_REWARD_DEFAULTS_V4_KEY, json_encode(['at' => date('Y-m-d H:i:s'), 'log' => (int) $db->lastInsertId()]), 'string']);
                $db->commit();
                if (class_exists('HearnRunService')) HearnRunService::settings(true);
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            } finally {
                $db->query("SELECT RELEASE_LOCK('hearnify_reward_defaults_v4')");
            }
        } catch (Throwable $e) {
            error_log('waizRewardDefaultsHearnifyV4: ' . $e->getMessage());
        }
    }

    /** Hearnify's Pulse weekly and monthly prizes (Points and cash) halved — from the first Manila Monday after v4, once. */
    function waizRewardDefaultsHearnifyV4Ranks(PDO $db, array $mark): void
    {
        try {
            if (empty($mark['at']) || time() < waizRdNextMonday((string) $mark['at'])) return;
            $q = $db->prepare('SELECT setting_value FROM hf_reward_settings WHERE setting_key = ?');
            $q->execute([WAIZ_REWARD_DEFAULTS_V4_RANKS_KEY]);
            if ($q->fetchColumn() !== false) return;
            if (!$db->query("SHOW TABLES LIKE 'hf_pulse_rewards'")->fetchColumn()) return;
            if (!(int) $db->query("SELECT GET_LOCK('hearnify_reward_defaults_v4_ranks', 5)")->fetchColumn()) return;
            try {
                $q->execute([WAIZ_REWARD_DEFAULTS_V4_RANKS_KEY]);
                if ($q->fetchColumn() !== false) return;
                $db->beginTransaction();
                $rows = $db->query("SELECT board, place, reward_type, reward_amount, cash_amount FROM hf_pulse_rewards WHERE board IN ('weekly','monthly')")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                $db->exec("UPDATE hf_pulse_rewards SET reward_amount = IF(reward_amount >= 2, FLOOR(reward_amount / 2), reward_amount),
                                  cash_amount = ROUND(cash_amount / 2, 2) WHERE board IN ('weekly','monthly')");
                $db->prepare('INSERT INTO hf_reward_defaults_log (marker, old_json, new_json, created_at) VALUES (?, ?, ?, NOW())')
                   ->execute([WAIZ_REWARD_DEFAULTS_V4_RANKS_KEY, json_encode($rows, JSON_UNESCAPED_UNICODE), json_encode(['halved' => count($rows)])]);
                $db->prepare('INSERT INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at) VALUES (?, ?, ?, NOW())')
                   ->execute([WAIZ_REWARD_DEFAULTS_V4_RANKS_KEY, json_encode(['at' => date('Y-m-d H:i:s'), 'log' => (int) $db->lastInsertId()]), 'string']);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            } finally {
                $db->query("SELECT RELEASE_LOCK('hearnify_reward_defaults_v4_ranks')");
            }
        } catch (Throwable $e) {
            error_log('waizRewardDefaultsHearnifyV4Ranks: ' . $e->getMessage());
        }
    }
}

<?php
declare(strict_types=1);
/**
 * Weekly task counts, raised once (owner, 2026-11-20: "add more count of weekly task … to avoid loss or bankrupt").
 *
 * Effective from Monday 2026-11-23 00:00 Manila, so a week already running keeps the counts it started with. Learnify and
 * Hearnify raise what is stored at that moment (an admin's own numbers are raised too, never replaced) exactly once —
 * a marker plus a database lock, so two requests at midnight can never raise twice. Pald Earn's targets live in code
 * (ProgressionService::weeklyTargets) and switch on the same date.
 *
 * Every raised count stays doable inside the daily limits: 200 ads per player per app, Learnify's AdsGram task 5 a day,
 * Pald Earn's partner tasks 25 a day, its spin tickets about 11 a day, 15 energy plus refills for runs.
 */

const WAIZ_WEEKLY_COUNTS_FROM = '2026-11-23 00:00:00';

function waizWeeklyCountsDue(): bool
{
    $tz = new DateTimeZone('Asia/Manila');
    return new DateTimeImmutable('now', $tz) >= new DateTimeImmutable(WAIZ_WEEKLY_COUNTS_FROM, $tz);
}

/** Learnify Season Task: both day counts +1 (at most 7), weekly points ×1.5, correct answers a day ×1.2. */
function waizWeeklyCountsLearnify(bool $force = false): void
{
    static $checked = false;
    if ($checked && !$force) return;
    $checked = true;
    if ((!$force && !waizWeeklyCountsDue()) || !function_exists('getRewardSetting') || !function_exists('saveRewardSetting') || !function_exists('getDB')) return;
    $mark = getRewardSetting('weekly_counts_v2');
    if (is_array($mark) && !empty($mark['at'])) return;
    try {
        $db = getDB();
        $l = $db->query("SELECT GET_LOCK('learnify_weekly_counts_v2', 5)")->fetchColumn();
        if (!(int) $l) return;
        try {
            $mark = getRewardSetting('weekly_counts_v2', true);
            if (is_array($mark) && !empty($mark['at'])) return;
            $old = getRewardSetting('season_task', true);
            $old = is_array($old) ? $old : [];
            $new = $old;
            $new['correct_days'] = min(7, (int) ($old['correct_days'] ?? 5) + 1);
            $new['mission_days'] = min(7, (int) ($old['mission_days'] ?? 5) + 1);
            $new['points_target'] = (int) (ceil(max(1, (int) ($old['points_target'] ?? 5000)) * 1.5 / 500) * 500);
            $new['correct_target'] = (int) (ceil(max(1, (int) ($old['correct_target'] ?? 50)) * 1.2 / 10) * 10);
            if (saveRewardSetting('season_task', $new)) {
                saveRewardSetting('weekly_counts_v2', ['at' => date('Y-m-d H:i:s'), 'old' => $old, 'new' => $new]);
                getRewardSetting('season_task', true);
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('learnify_weekly_counts_v2')");
        }
    } catch (Throwable $e) {
        error_log('waizWeeklyCountsLearnify: ' . $e->getMessage());
    }
}

/**
 * Hearnify weekly ("season") tasks: Get Codes, bonus tasks, listening minutes, Pulse rounds and reward breaks ×1.4 (the
 * number in each title follows). The streak check-ins stay at 6 of 7 days and the optional invite task is unchanged.
 */
function waizWeeklyCountsHearnify(PDO $db, bool $force = false): void
{
    static $checked = false;
    if ($checked && !$force) return;
    $checked = true;
    if ((!$force && !waizWeeklyCountsDue()) || $db->inTransaction()) return;
    try {
        $q = $db->prepare('SELECT setting_value FROM hf_reward_settings WHERE setting_key = ?');
        $q->execute(['weekly_counts_v2']);
        if ($q->fetchColumn() !== false) return;
        $l = $db->query("SELECT GET_LOCK('hearnify_weekly_counts_v2', 5)")->fetchColumn();
        if (!(int) $l) return;
        try {
            $q->execute(['weekly_counts_v2']);
            if ($q->fetchColumn() !== false) return;
            $rows = $db->query("SELECT id, metric, target_value, title FROM hf_task_definitions
                                WHERE scope = 'season' AND metric IN ('get_codes','bonus_tasks','listen_minutes','pulse_runs','reward_breaks')")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $log = [];
            foreach ($rows as $r) {
                $old = (int) $r['target_value'];
                if ($old <= 0) continue;
                $new = (int) ceil($old * 1.4);
                $title = preg_replace('/(?<![0-9])' . $old . '(?![0-9])/', (string) $new, (string) $r['title'], 1) ?? (string) $r['title'];
                $db->prepare('UPDATE hf_task_definitions SET target_value = ?, title = ? WHERE id = ?')->execute([$new, mb_substr($title, 0, 100), (int) $r['id']]);
                $log[] = $r['metric'] . ' ' . $old . '>' . $new;
            }
            // setting_value is VARCHAR(255): the date and a short summary.
            $db->prepare("INSERT INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at) VALUES ('weekly_counts_v2', ?, 'string', NOW())
                          ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()")
               ->execute([mb_substr(date('Y-m-d H:i') . ' ' . implode(', ', $log), 0, 250)]);
        } finally {
            $db->query("SELECT RELEASE_LOCK('hearnify_weekly_counts_v2')");
        }
    } catch (Throwable $e) {
        error_log('waizWeeklyCountsHearnify: ' . $e->getMessage());
    }
}

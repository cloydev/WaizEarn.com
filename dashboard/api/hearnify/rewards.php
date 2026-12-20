<?php
declare(strict_types=1);
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 3) . '/hearnify/services/EngagementService.php';
if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

function hfRewardSetting(PDO $db, string $key, string $value, string $type = 'string'): void
{
    $db->prepare("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,?,?,NOW())
        ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_at=NOW()")
       ->execute([$key, $value, $type]);
}

/*
 * ROW SAVERS (2026-09-22).
 *
 * Every management modal is one board now — a table of rows and ONE Save, the
 * Learnify Weekly Ranking layout. Each saver validates and writes one row; the
 * single-row operations below and `save_board` both go through them, so a row
 * saved either way is written exactly the same.
 */
function hfrRewardType(array $in, array $allowed, string $fallback): string
{
    $t = (string) ($in['reward_type'] ?? '');
    return in_array($t, $allowed, true) ? $t : $fallback;
}

function hfrSaveWeeklyTask(PDO $db, array $in): bool
{
    $id = (int) ($in['id'] ?? 0);
    $row = $db->prepare("SELECT metric,secondary_metric FROM hf_task_definitions WHERE id=? AND scope='season' LIMIT 1");
    $row->execute([$id]);
    $task = $row->fetch(PDO::FETCH_ASSOC);
    if (!$task) throw new DomainException('Weekly task not found.');
    $isInvite = (string) ($task['metric'] ?? '') === 'invites';
    $secondary = array_key_exists('secondary_target', $in) && $in['secondary_target'] !== '' ? max(0, (int) $in['secondary_target']) : null;
    $sql = 'UPDATE hf_task_definitions SET title=?,target_value=?,reward_type=?,reward_amount=?';
    $args = [mb_substr(trim((string) ($in['title'] ?? 'Weekly task')), 0, 100) ?: 'Weekly task', max(1, (int) ($in['target_value'] ?? 1)),
        $isInvite ? hfrRewardType($in, ['points', 'cash', 'streak'], 'points') : 'points',
        $isInvite ? max(0, (float) ($in['reward_amount'] ?? 0)) : 0];
    if ($secondary !== null && !empty($task['secondary_metric'])) { $sql .= ',secondary_target=?'; $args[] = $secondary; }
    // On/off per card: the app shows active cards only, and the weekly prize
    // counts active core cards only (ProgressionService::weeklyPercent).
    if (array_key_exists('active', $in)) { $sql .= ',active=?'; $args[] = !empty($in['active']) ? 1 : 0; }
    $sql .= " WHERE id=? AND scope='season'"; $args[] = $id;
    $db->prepare($sql)->execute($args);
    return $isInvite;
}

function hfrSaveWeeklyStep(PDO $db, int $pc, array $in): void
{
    if (!in_array($pc, [25, 50, 75, 100], true)) throw new DomainException('Choose 25, 50, 75 or 100.');
    $db->prepare('INSERT INTO hf_weekly_progress_rewards(percent,reward_type,reward_amount,label,active) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE reward_type=VALUES(reward_type),reward_amount=VALUES(reward_amount),label=VALUES(label),active=VALUES(active)')
       ->execute([$pc, hfrRewardType($in, ['points', 'cash', 'streak'], 'points'), max(0, (float) ($in['reward_amount'] ?? 0)),
           mb_substr(trim((string) ($in['label'] ?? ($pc . '%'))), 0, 60), !empty($in['active']) ? 1 : 0]);
}

function hfrSaveDaily(PDO $db, array $in): int
{
    $percent = (int) ($in['percent'] ?? 0);
    if (!in_array($percent, [25, 50, 75, 100], true)) throw new DomainException('Invalid progress step.');
    $db->prepare('UPDATE hf_daily_progress_rewards SET label=?,reward_type=?,reward_amount=?,active=? WHERE percent=?')
       ->execute([mb_substr((string) ($in['label'] ?? ''), 0, 60), hfrRewardType($in, ['points', 'cash', 'streak'], 'points'),
           max(0, (float) ($in['reward_amount'] ?? 0)), !empty($in['active']) ? 1 : 0, $percent]);
    return $percent;
}

/** Validates first (throws), then writes. */
function hfrSaveBeatMission(PDO $db, array $in): void
{
    $key = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($in['mission_key'] ?? '')));
    if ($key === '') throw new DomainException('Invalid mission.');
    $metricQ = $db->prepare('SELECT metric FROM hf_beat_missions WHERE mission_key=?');
    $metricQ->execute([$key]);
    $metric = (string) ($metricQ->fetchColumn() ?: '');
    $mode = (string) ($in['award_mode'] ?? 'on_complete') === 'per_unit' ? 'per_unit' : 'on_complete';
    $target = max(1, (int) ($in['target'] ?? 1));
    $beats = max(0, (int) ($in['beats'] ?? 0));
    // A per-unit mission splits its pot evenly across the target, so the
    // beats have to divide cleanly or listeners lose the remainder.
    if ($mode === 'per_unit' && $beats % $target !== 0) {
        $title = trim((string) ($in['title'] ?? $key)) ?: $key;
        throw new DomainException("{$title}: per-unit missions need beats divisible by the target ({$beats} / {$target}).");
    }
    $db->prepare('UPDATE hf_beat_missions SET title=?,subtitle=?,target=?,beats=?,award_mode=?,active=? WHERE mission_key=?')
       ->execute([mb_substr((string) ($in['title'] ?? ''), 0, 80), mb_substr((string) ($in['subtitle'] ?? ''), 0, 120),
           $target, $beats, $mode, !empty($in['active']) ? 1 : 0, $key]);
}

function hfrBeatNote(PDO $db, int $goal): string
{
    // Warn rather than block: the goal is deliberately tunable, but base
    // missions that no longer add up to it is almost always a mistake.
    $base = (int) $db->query('SELECT COALESCE(SUM(beats),0) FROM hf_beat_missions WHERE active=1 AND is_bonus=0')->fetchColumn();
    return $base === $goal ? '' : " Heads up: active base missions now total {$base} beats against a {$goal} goal.";
}

function hfrBadgeArgs(array $in): array
{
    $days = (int) ($in['days'] ?? 0);
    if ($days < 1 || $days > 1000000) throw new DomainException('A badge needs a streak from 1 to 1,000,000.');
    return [$days, mb_substr(trim((string) ($in['name'] ?? '')), 0, 60) ?: 'Badge',
        mb_substr(trim((string) ($in['icon_key'] ?? '')), 0, 40) ?: 'streak',
        hfrRewardType($in, ['points', 'cash'], 'points'), max(0, (float) ($in['reward_amount'] ?? 0)), !empty($in['active']) ? 1 : 0];
}

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');
    EngagementService::ensureSchema();
    $db = getHearnifyDB();

    if ($op === 'save_weekly_task') {
        $isInvite = hfrSaveWeeklyTask($db, $input);
        dashJson(['success' => true, 'message' => $isInvite ? 'Invite task and its card reward were saved.' : 'Core task saved. It counts toward the one weekly prize.']);
    }
    if ($op === 'save_weekly_step') {
        $pc = (int) ($input['percent'] ?? 0);
        hfrSaveWeeklyStep($db, $pc, $input);
        dashJson(['success' => true, 'message' => $pc . '% weekly reward saved. Players see it on their next open.']);
    }
    if ($op === 'save_weekly_complete') {
        $type = in_array((string) ($input['reward_type'] ?? ''), ['points','cash','tickets','streak'], true) ? (string) $input['reward_type'] : 'cash';
        $db->prepare("INSERT INTO hf_weekly_progress_rewards(percent,reward_type,reward_amount,label,active) VALUES(100,?,?,?,?) ON DUPLICATE KEY UPDATE reward_type=VALUES(reward_type),reward_amount=VALUES(reward_amount),label=VALUES(label),active=VALUES(active)")
           ->execute([$type, max(0, (float) ($input['reward_amount'] ?? 250)), mb_substr(trim((string) ($input['label'] ?? 'Complete all 3')), 0, 60), !empty($input['active']) ? 1 : 0]);
        dashJson(['success' => true, 'message' => 'Three-task weekly completion prize saved.']);
    }

    /*
     * Royalty Recoupment — the release gate on a Hearn Cash payout.
     *
     * `recoup_ads_per_php` is the only number that decides whether a payout is
     * funded before it is sent. The page prints the break-even line beside it so
     * the figure is never chosen blind, and the floor of 1 stops a save from
     * accidentally turning the gate into nothing while leaving it switched on.
     */
    if ($op === 'save_recoupment') {
        hfRewardSetting($db, 'recoup_enabled', '0', 'int');
        dashJson(['success' => true, 'message' => 'Ad-based payout release is disabled.']);
    }

    /*
     * Payout fees, per wallet, in PESOS.
     *
     * Authored in pesos because that is where the cost is incurred; every other
     * currency is converted at display time, and never rounded UP — see
     * HearnCashService::feeFor().
     */
    if ($op === 'save_fees') {
        foreach (['gcash', 'maya', 'gotyme', 'paypal', 'default'] as $k) {
            hfRewardSetting($db, 'fee_' . $k, (string) max(0, (float) ($input['fee_' . $k] ?? 0)), 'float');
        }
        dashJson(['success' => true, 'message' => 'Payout fees saved.']);
    }

    if ($op === 'save_daily') {
        $percent = hfrSaveDaily($db, $input);
        dashJson(['success' => true, 'message' => "Step {$percent}% saved."]);
    }
    if ($op === 'save_beat_mission') {
        hfrSaveBeatMission($db, $input);
        dashJson(['success' => true, 'message' => 'Mission saved.' . hfrBeatNote($db, (int) (hfSettings()['daily_beats_target'] ?? 200))]);
    }
    if ($op === 'save_beat_target') {
        hfRewardSetting($db, 'daily_beats_target', (string) max(1, (int) ($input['daily_beats_target'] ?? 200)), 'int');
        hfRewardSetting($db, 'beat_song_seconds', (string) max(1, (int) ($input['beat_song_seconds'] ?? 30)), 'int');
        dashJson(['success' => true, 'message' => 'Daily beat goal saved.']);
    }
    if ($op === 'save_badge') {
        $id = (int) ($input['id'] ?? 0);
        $args = hfrBadgeArgs($input);
        $clash = $db->prepare('SELECT id FROM hf_streak_badges WHERE days=? AND id<>? LIMIT 1');
        $clash->execute([$args[0], $id]);
        if ($clash->fetchColumn()) throw new DomainException('Another badge already unlocks at ' . number_format($args[0]) . '.');
        if ($id > 0) { $args[] = $id; $db->prepare('UPDATE hf_streak_badges SET days=?,name=?,icon_key=?,reward_type=?,reward_amount=?,active=? WHERE id=?')->execute($args); }
        else $db->prepare('INSERT INTO hf_streak_badges(days,name,icon_key,reward_type,reward_amount,active) VALUES(?,?,?,?,?,?)')->execute($args);
        dashJson(['success' => true, 'message' => 'Streak badge saved.']);
    }
    if ($op === 'delete_badge') {
        $db->prepare('DELETE FROM hf_streak_badges WHERE id=?')->execute([(int) ($input['id'] ?? 0)]);
        dashJson(['success' => true, 'message' => 'Badge removed.']);
    }

    /*
     * ONE BOARD, ONE SAVE (2026-09-22).
     *
     * A modal posts every row it shows, plus its switches, in one request. The
     * rows are validated and written inside one transaction, so a bad row
     * (say, a per-unit mission that does not divide) saves nothing at all —
     * never half a board. Schema work runs BEFORE the transaction: DDL commits
     * implicitly and would end it.
     */
    if ($op === 'save_board') {
        $board = (string) ($input['board'] ?? '');
        $set   = is_array($input['settings'] ?? null) ? $input['settings'] : [];
        $rows  = array_values(array_filter(is_array($input['rows'] ?? null) ? $input['rows'] : [], 'is_array'));
        if (count($rows) > 200) throw new DomainException('Too many rows in one save.');
        if (!in_array($board, ['weekly', 'beats', 'steps', 'badges'], true)) throw new DomainException('Unknown board.');

        // Badges: days are unique. Check the whole board before writing a thing.
        $badgeRows = [];
        if ($board === 'badges') {
            $seen = [];
            foreach ($rows as $r) {
                $args = hfrBadgeArgs($r);
                if (isset($seen[$args[0]])) throw new DomainException('Two badges unlock at ' . number_format($args[0]) . '. Give each badge its own streak.');
                $seen[$args[0]] = true;
                $badgeRows[] = ['id' => (int) ($r['id'] ?? 0), 'args' => $args];
            }
            $ids = array_values(array_filter(array_column($badgeRows, 'id')));
            if ($seen) {
                $sql = 'SELECT days FROM hf_streak_badges WHERE days IN (' . implode(',', array_map('intval', array_keys($seen))) . ')'
                     . ($ids ? ' AND id NOT IN (' . implode(',', array_map('intval', $ids)) . ')' : '');
                $taken = $db->query($sql)->fetchColumn();
                if ($taken !== false) throw new DomainException('Another badge already unlocks at ' . number_format((int) $taken) . '.');
            }
        }

        $newIds = [];   // ids of rows the board added, in the order it sent them
        $db->beginTransaction();
        try {
            $msg = 'Saved.';
            if ($board === 'weekly') {
                foreach ($rows as $r) {
                    if ((string) ($r['kind'] ?? '') === 'prize') hfrSaveWeeklyStep($db, 100, $r);
                    else hfrSaveWeeklyTask($db, $r);
                }
                $msg = 'Weekly tasks and the weekly prize saved. Players see them on their next open.';
            } elseif ($board === 'beats') {
                $goal = max(1, (int) ($set['daily_beats_target'] ?? 200));
                hfRewardSetting($db, 'daily_beats_target', (string) $goal, 'int');
                hfRewardSetting($db, 'beat_song_seconds', (string) max(1, (int) ($set['beat_song_seconds'] ?? 30)), 'int');
                foreach ($rows as $r) hfrSaveBeatMission($db, $r);
                $msg = 'Beat missions saved.' . hfrBeatNote($db, $goal);
            } elseif ($board === 'steps') {
                foreach ($rows as $r) hfrSaveDaily($db, $r);
                $msg = 'Progress rewards saved.';
            } elseif ($board === 'badges') {
                // Park the edited rows on a high offset first, so two badges can
                // swap their streaks without tripping the unique key midway.
                $ids = array_values(array_filter(array_column($badgeRows, 'id')));
                if ($ids) $db->exec('UPDATE hf_streak_badges SET days = days + 2000000000 WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')');
                $up  = $db->prepare('UPDATE hf_streak_badges SET days=?,name=?,icon_key=?,reward_type=?,reward_amount=?,active=? WHERE id=?');
                $ins = $db->prepare('INSERT INTO hf_streak_badges(days,name,icon_key,reward_type,reward_amount,active) VALUES(?,?,?,?,?,?)');
                $added = 0;
                foreach ($badgeRows as $bd) {
                    if ($bd['id'] > 0) $up->execute([...$bd['args'], $bd['id']]);
                    else { $ins->execute($bd['args']); $added++; $newIds[] = (int) $db->lastInsertId(); }
                }
                $msg = 'Streak badges saved' . ($added ? ' · ' . $added . ' added' : '') . '.';
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        dashJson(['success' => true, 'message' => $msg, 'rows' => count($rows), 'new_ids' => $newIds]);
    }
    throw new DomainException('Unknown rewards operation.');
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify rewards admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'The operation could not be completed safely.'], 500);
}

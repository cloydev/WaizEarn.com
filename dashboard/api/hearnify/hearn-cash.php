<?php
declare(strict_types=1);

/**
 * Hearn Cash payout amounts, fees, streak conversion, and payout review status.
 *
 * Every write here is a settings write or an editable ladder row. No balance is
 * ever touched from this file: money moves through HearnCashService and
 * StreakService only, which is why Player Operations lives in users.php next to
 * the balance desk rather than here.
 */

require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 3) . '/hearnify/services/HearnCashService.php';
require_once dirname(__DIR__, 3) . '/hearnify/services/EngagementService.php';
require_once dirname(__DIR__, 3) . '/hearnify/services/GetCodeService.php';
require_once __DIR__ . '/_admin.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

/*
 * SAVERS (2026-09-22) — shared by the single-section operations and the
 * one-Save boards, so a value saved either way is written the same.
 */
function hcSaveAmounts(PDO $db, array $in): string
{
    // Blank means "use HearnCashService::TIERS_PHP", the canonical list — an
    // operator who clears the box gets the shipped ladder back rather than an
    // empty withdraw screen.
    $raw = trim((string) ($in['hearn_tiers_php'] ?? ''));
    if ($raw !== '') {
        $parsed = [];
        foreach (preg_split('/[^0-9.]+/', $raw) ?: [] as $piece) {
            $v = (int) round((float) $piece);
            if ($v > 0) $parsed[] = $v;
        }
        if (!$parsed) throw new DomainException('Enter amounts in pesos, separated by commas.');
        $parsed = array_values(array_unique($parsed));
        sort($parsed);
        $raw = implode(',', $parsed);
    }
    hfAdminSetting($db, 'hearn_tiers_php', $raw, 'string');
    return $raw === '' ? 'Back to the shipped amounts.' : 'Amounts saved.';
}

function hcSaveFees(PDO $db, array $in): void
{
    foreach (['gcash', 'maya', 'gotyme', 'paypal', 'default'] as $k) {
        hfAdminSetting($db, 'fee_' . $k, (string) max(0, (float) ($in['fee_' . $k] ?? 0)), 'float');
    }
}

function hcSaveStreakDials(PDO $db, array $in): void
{
    $warn  = max(1, min(60, (int) ($in['streak_absence_warn_days'] ?? 3)));
    $reset = max($warn + 1, min(365, (int) ($in['streak_absence_reset_days'] ?? 5)));
    hfAdminSetting($db, 'streak_convert_cost', (string) max(1, min(1000, (int) ($in['streak_convert_cost'] ?? 5))), 'int');
    hfAdminSetting($db, 'streak_convert_php',  (string) max(0, min(100000, (float) ($in['streak_convert_php'] ?? 110))), 'float');
    hfAdminSetting($db, 'checkin_streak',      (string) max(0, min(100, (int) ($in['checkin_streak'] ?? 1))), 'int');
    hfAdminSetting($db, 'streak_absence_warn_days',  (string) $warn, 'int');
    hfAdminSetting($db, 'streak_absence_reset_days', (string) $reset, 'int');
}

/**
 * The withdrawal rule for NEW requests and the four task stages (for ₱600; bigger amounts multiply them).
 * Requests already made keep the stages they were made with.
 */
function hcSaveStages(PDO $db, array $in): string
{
    $model = (string) ($in['hearn_payout_model'] ?? 'tasks') === 'fund' ? 'fund' : 'tasks';
    $raw = [];
    foreach (range(1, PayoutTaskService::STAGES) as $n) {
        foreach (array_keys(PayoutTaskService::defaults()[$n]) as $k) {
            $v = $in['s' . $n . '_' . $k] ?? null;
            if ($v === null || $v === '') continue;
            if (!is_numeric($v) || (float) $v < 0) throw new DomainException("Stage {$n}: enter whole numbers of 0 or more.");
            $raw['s' . $n][$k] = (int) round((float) $v);
        }
    }
    $raw['v'] = PayoutTaskService::PLAN_VERSION;   // a plan without it is replaced by the defaults (2026-11-13 levels)
    $stages = PayoutTaskService::stages($raw);
    foreach ($stages as $n => $s) {
        if ($s['song_days'] > 0 && $s['songs_per_day'] > 37) throw new DomainException("Stage {$n}: listening energy allows about 37 songs a day, so {$s['songs_per_day']} a day can never be reached.");
    }
    $store = ['v' => PayoutTaskService::PLAN_VERSION];
    foreach ($stages as $n => $s) $store['s' . $n] = $s;
    hfAdminSetting($db, 'hearn_payout_model', $model, 'string');
    hfAdminSetting($db, 'hearn_task_plan', json_encode($store), 'json');
    try { logDashboardActivity('hearnify_payout_stages', 'settings', 0, 'Hearn Cash release rule: ' . $model, ['stages' => $store]); } catch (Throwable $e) {}
    return $model === 'tasks'
        ? 'Saved. New requests use these ten progress levels; requests already made keep theirs.'
        : 'Saved. New requests join the payout line; task requests already made keep their stages.';
}

function hcSaveRung(PDO $db, array $in): void
{
    $rung = (int) ($in['rung'] ?? 0);
    if ($rung < 1 || $rung > 255) throw new DomainException('A rung needs a number from 1 to 255.');
    $db->prepare('INSERT INTO hf_streak_invite_ladder(rung,invites,streak_reward,beats,active) VALUES(?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE invites=VALUES(invites),streak_reward=VALUES(streak_reward),beats=VALUES(beats),active=VALUES(active)')
       ->execute([$rung, max(0, (int) ($in['invites'] ?? 0)), max(0, (int) ($in['streak_reward'] ?? 0)),
                  max(0, min(200, (int) ($in['beats'] ?? 30))), !empty($in['active']) ? 1 : 0]);
}

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');
    if (function_exists('waizLocaleEngine')) waizLocaleEngine();
    EngagementService::ensureSchema();
    QueueService::ensureSchema();
    StreakService::ensureSchema();
    $db = getHearnifyDB();

    if ($op === 'load') {
        $s     = hfSettings();
        $tiers = HearnCashService::tiers();

        // Per-region conversion of every amount, from the same table the app
        // converts with. An operator setting the 9,600 peso rung needs to see
        // what that is in dong before a listener does.
        $currencies = function_exists('waizCurrencyTable') ? array_keys(waizCurrencyTable()) : ['PHP'];
        $regions = [];
        foreach ($currencies as $code) {
            $row = ['code' => $code, 'amounts' => []];
            foreach ($tiers as $t) $row['amounts'][] = hfAdminMoney((float) $t, $code);
            $regions[] = $row;
        }

        $fees = [];
        foreach (['gcash', 'maya', 'gotyme', 'paypal', 'default'] as $k) {
            $php = (float) ($s['fee_' . $k] ?? 0);
            $fees[] = ['key' => $k, 'php' => $php, 'sample' => hfAdminMoney($php, 'USD')];
        }

        $ladder = $db->query('SELECT rung,invites,streak_reward,beats,active FROM hf_streak_invite_ladder ORDER BY rung')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $badges = $db->query('SELECT id,days,name,icon_key,reward_type,reward_amount,active FROM hf_streak_badges ORDER BY days')->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $live = ['queued' => 0, 'released' => 0, 'streak_out' => 0, 'tasks' => 0, 'by_stage' => array_fill(1, PayoutTaskService::STAGES, 0)];
        try {
            $live['queued']     = (int) $db->query("SELECT COUNT(*) FROM hf_cash_queue WHERE status='queued' AND model='fund'")->fetchColumn();
            foreach ($db->query("SELECT stage s, COUNT(*) n FROM hf_cash_queue WHERE status='queued' AND model='tasks' GROUP BY stage")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [] as $st => $n) {
                $live['by_stage'][(int) $st] = (int) $n;
                $live['tasks'] += (int) $n;
            }
            $live['released']   = (int) $db->query("SELECT COUNT(*) FROM hf_cash_queue WHERE status='released'")->fetchColumn();
            $live['streak_out'] = (int) $db->query('SELECT COALESCE(SUM(streak_balance),0) FROM hf_users')->fetchColumn();
        } catch (Throwable $e) { /* a fresh install has no queue rows yet */ }

        dashJson(['success' => true,
            'settings' => [
                'hearn_tiers_php'    => (string) ($s['hearn_tiers_php'] ?? ''),
                'queue_jump_streak'  => 0,
                'queue_auto_hours'   => 0,
                'queue_auto_max_steps' => 0,
                'queue_bonus_php'    => 0,
                'queue_bonus_every'  => 0,
                'queue_bonus_max'    => 0,
                'streak_convert_cost'=> (int) ($s['streak_convert_cost'] ?? 5),
                'streak_convert_php' => (float) ($s['streak_convert_php'] ?? 110),
                'checkin_streak'     => (int) ($s['checkin_streak'] ?? 1),
                'streak_absence_warn_days'  => (int) ($s['streak_absence_warn_days'] ?? 3),
                'streak_absence_reset_days' => (int) ($s['streak_absence_reset_days'] ?? 5),
                'queue_fund_ads_per_php'    => QueueService::fundSettings()['ads_per_php'],
                'hearn_payout_model'        => PayoutTaskService::model(),
            ],
            // Task stages (2026-10-24): the numbers for ₱600, and how they read with today's daily limits.
            'stages'        => PayoutTaskService::stages(),
            'stage_preview' => PayoutTaskService::describe(PayoutTaskService::stages()),
            // The payout line (2026-10-23): the fund, and the first 30 requests in the order they will be paid.
            'fund'    => QueueService::fund($db),
            'line'    => (static function () use ($db): array {
                try {
                    $rows = $db->query("SELECT q.id, q.user_id, q.tier_php, q.method, q.created_at, u.username, u.first_name
                                          FROM hf_cash_queue q LEFT JOIN hf_users u ON u.id = q.user_id
                                         WHERE q.status = 'queued' AND q.model = 'fund' ORDER BY q.id LIMIT 30")->fetchAll(PDO::FETCH_ASSOC) ?: [];
                    $sum = 0.0;
                    foreach ($rows as $i => &$r) { $r['position'] = $i + 1; $sum += (float) $r['tier_php']; $r['cumulative_php'] = round($sum, 2); }
                    unset($r);
                    return $rows;
                } catch (Throwable $e) { return []; }
            })(),
            'tiers'   => array_map(static fn($t) => ['php' => (int) $t, 'label' => hfAdminMoney((float) $t)], $tiers),
            'shipped' => implode(', ', HearnCashService::TIERS_PHP),
            'regions' => $regions, 'fees' => $fees, 'gate' => [],
            'ladder'  => $ladder, 'badges' => $badges, 'live' => $live,

            'convert_label' => hfAdminMoney(StreakService::convertPhp()),
        ]);
    }

    if ($op === 'save_amounts') {
        dashJson(['success' => true, 'message' => hcSaveAmounts($db, $input)]);
    }

    if ($op === 'save_stages') {
        dashJson(['success' => true, 'message' => hcSaveStages($db, $input)]);
    }

    if ($op === 'save_fees') {
        hcSaveFees($db, $input);
        dashJson(['success' => true, 'message' => 'Payout fees saved.']);
    }
    if ($op === 'save_queue') {
        foreach ([
            'queue_jump_streak' => 'int', 'queue_auto_hours' => 'float',
            'queue_auto_max_steps' => 'int', 'queue_bonus_php' => 'float',
            'queue_bonus_every' => 'int', 'queue_bonus_max' => 'int',
        ] as $key => $type) hfAdminSetting($db, $key, '0', $type);
        dashJson(['success' => true, 'message' => 'Legacy queue movement and bonuses are disabled.']);
    }

    if ($op === 'save_streak') {
        hcSaveStreakDials($db, $input);
        dashJson(['success' => true, 'message' => 'Streak dials saved. Reset day is held above the warning day.']);
    }
    /* The payout line's one dial (2026-10-23): confirmed rewarded ads that add ₱1 to the fund. */
    if ($op === 'save_fund') {
        $v = $input['queue_fund_ads_per_php'] ?? null;
        if (!is_numeric($v) || !is_finite((float) $v) || (float) $v < 0.01 || (float) $v > 100000) throw new DomainException('Enter ads per ₱1 from 0.01 to 100,000.');
        hfAdminSetting($db, 'queue_fund_ads_per_php', (string) round((float) $v, 4), 'string');
        try { logDashboardActivity('hearnify_fund_rate', 'settings', 0, 'Payout fund rate set to ' . round((float) $v, 4) . ' ads per ₱1', []); } catch (Throwable $e) {}
        dashJson(['success' => true, 'message' => 'Saved. The fund now grows ₱1 for every ' . round((float) $v, 2) . ' confirmed ads.']);
    }
    /* Top up the fund with operator money (recorded, never removed): the line moves at once. */
    if ($op === 'fund_topup') {
        $php = $input['amount_php'] ?? null;
        $reason = mb_substr(trim((string) ($input['reason'] ?? '')), 0, 160);
        if (!is_numeric($php) || (float) $php <= 0 || (float) $php > 1000000) throw new DomainException('Enter a top-up from ₱1 to ₱1,000,000.');
        if (mb_strlen($reason) < 5) throw new DomainException('Write a short reason (5+ characters) — it is kept with the top-up.');
        $db->beginTransaction();
        try {
            $cur = (float) ($db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'queue_fund_topup_php' FOR UPDATE")->fetchColumn() ?: 0);
            hfAdminSetting($db, 'queue_fund_topup_php', (string) round($cur + (float) $php, 2), 'string');
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        try { logDashboardActivity('hearnify_fund_topup', 'settings', 0, 'Payout fund topped up by ₱' . number_format((float) $php, 2), ['reason' => $reason]); } catch (Throwable $e) {}
        $moved = QueueService::releaseFunded(50);
        dashJson(['success' => true, 'message' => 'Fund topped up by ₱' . number_format((float) $php, 2) . '. ' . $moved['count'] . ' request' . ($moved['count'] === 1 ? '' : 's') . ' moved to payout review.']);
    }

    if ($op === 'save_rung') {
        hcSaveRung($db, $input);
        dashJson(['success' => true, 'message' => 'Rung saved.']);
    }

    /*
     * ONE BOARD, ONE SAVE (2026-09-22).
     *
     *   streak  — the five streak dials and every invite-ladder rung;
     *   amounts — the withdrawal amounts and the five wallet fees.
     *
     * Written in one transaction: a bad value saves nothing at all.
     */
    if ($op === 'save_board') {
        $board = (string) ($input['board'] ?? '');
        $set   = is_array($input['settings'] ?? null) ? $input['settings'] : [];
        $rows  = array_values(array_filter(is_array($input['rows'] ?? null) ? $input['rows'] : [], 'is_array'));
        if (count($rows) > 255) throw new DomainException('Too many rows in one save.');
        if (!in_array($board, ['streak', 'amounts'], true)) throw new DomainException('Unknown board.');
        if ($board === 'streak') {
            $seen = [];
            foreach ($rows as $r) {
                $n = (int) ($r['rung'] ?? 0);
                if (isset($seen[$n])) throw new DomainException('Two rows are rung ' . $n . '. Give each rung its own number.');
                $seen[$n] = true;
            }
        }
        $db->beginTransaction();
        try {
            if ($board === 'streak') {
                hcSaveStreakDials($db, $set);
                foreach ($rows as $r) hcSaveRung($db, $r);
                $msg = 'Streak dials and the invite ladder saved.';
            } else {
                $msg = hcSaveAmounts($db, $set);
                hcSaveFees($db, $set);
                $msg .= ' Fees saved.';
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        dashJson(['success' => true, 'message' => $msg, 'rows' => count($rows)]);
    }
    if ($op === 'delete_rung') {
        $db->prepare('DELETE FROM hf_streak_invite_ladder WHERE rung = ?')->execute([(int) ($input['rung'] ?? 0)]);
        dashJson(['success' => true, 'message' => 'Rung removed.']);
    }

    /*
     * Extend the badge ladder to 10,000.
     *
     * INSERT IGNORE, so rungs an operator has already renamed or repriced are
     * left exactly as they are — re-running this must never undo an edit. The
     * ALTER widens `days` first, because the old column stopped at 200.
     */
    if ($op === 'extend_badges') {
        try { $db->exec('ALTER TABLE hf_streak_badges MODIFY COLUMN days INT UNSIGNED NOT NULL'); } catch (Throwable $e) { }
        $rows = [[300, 'Three hundred', 30000], [500, 'Five hundred', 75000], [750, 'Seven fifty', 150000],
                 [1000, 'One thousand', 250000], [1500, 'Fifteen hundred', 450000], [2000, 'Two thousand', 700000],
                 [3000, 'Three thousand', 1200000], [5000, 'Five thousand', 2400000], [7500, 'Seven and a half', 4000000],
                 [10000, 'Ten thousand', 6000000]];
        $st = $db->prepare("INSERT IGNORE INTO hf_streak_badges(days,name,icon_key,reward_type,reward_amount) VALUES(?,?,'streak','points',?)");
        $added = 0;
        foreach ($rows as $row) { $st->execute([$row[0], $row[1], $row[2]]); $added += $st->rowCount(); }
        dashJson(['success' => true, 'message' => $added > 0
            ? ($added . ' badge' . ($added === 1 ? '' : 's') . ' added.')
            : 'The ladder already reaches 10,000.']);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify hearn-cash admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That change could not be saved.'], 500);
}

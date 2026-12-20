<?php
declare(strict_types=1);
/**
 * Hearnify control centre — the settings that had no screen.
 *
 * Everything the app reads from hf_reward_settings was previously editable only
 * by hand in phpMyAdmin: the energy pool, the check-in, the streak window, the
 * upload limits, the ad governor. An operator tuning a live economy through raw
 * SQL is how a number ends up somewhere it was never meant to be, so each field
 * here is clamped to a range the app can actually survive.
 *
 * The clamps are the point. They are not validation theatre — `energy_max` of
 * 500 or `points_per_listen_cycle` of 10,000 would outrun ad revenue and, in the
 * operator's own words, bankrupt the system.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

/**
 * key => [label, min, max, group, help]
 * Anything not on this list cannot be written from here.
 */
const HF_FIELDS = [
    // ---- the listening loop ------------------------------------------------
    'points_per_listen_cycle' => ['Points per song',            1,   200,  'listening', 'What one finished song pays.'],
    'listen_cycle_seconds'    => ['Seconds to earn a song',    15,   600,  'listening', 'How long a song must genuinely play.'],
    'daily_target_cycles'     => ['Songs for Daily Mix',        1,    50,  'listening', 'Songs that complete the daily card.'],

    // ---- energy ------------------------------------------------------------
    'energy_max'              => ['Max listening minutes',      1,    15,  'energy',    'The listening pool cannot exceed 15 minutes.'],
    'energy_regen_minutes'    => ['Minutes between +1 regen',  120,   120,  'energy',    'One listening minute returns every two hours.'],
    'energy_ad_reward'        => ['Minutes per rewarded ad',    1,     1,  'energy',    'Each optional rewarded ad adds one minute.'],
    'energy_ad_daily_max'     => ['Ad top-ups per day',         0,    10,  'energy',    'Maximum of ten optional energy ads each day.'],

    // ---- streak ------------------------------------------------------------
    'checkin_songs_required'  => ['Songs to check in',          1,    30,  'streak',    'Songs before the check-in unlocks.'],
    'checkin_points'          => ['Check-in points',            0,  5000,  'streak',    'Paid on top of the +1 streak day.'],
    'daily_login_points'       => ['Points for opening the app', 0,  5000,  'streak',    'Paid once a day, before anything is listened to.'],
    'streak_grace_days'       => ['Days before a reset',        1,     7,  'streak',    'Miss this many in a row and it restarts.'],
    'streak_max_days'         => ['Longest streak',             7,  1000,  'streak',    'Where the ladder tops out.'],

    // ---- song boosts -------------------------------------------------------
    'boost_max_multiplier'    => ['Max song multiplier',        1,    20,  'songboost', 'Ceiling no admin screen can pass.'],
    'boost_max_bonus'         => ['Max song bonus points',      0,  5000,  'songboost', 'Ceiling on a flat song bonus.'],
    'boost_window_minutes'    => ['Boost duration (minutes)',   1,    10,  'boost',     'One completed ad doubles listening progress for this long.'],
    'boost_daily_limit'       => ['Boosts per day',             0,    10,  'boost',     'Maximum completed Boost ads per listener each day.'],

    // ---- payouts -----------------------------------------------------------
    'ph_points_per_php'       => ['Points per ₱1',              1, 100000, 'payouts',   'The Hearn Coin rate.'],
    'recoup_enabled'          => ['Legacy ad release gate',     0,     0,  'payouts',   'Disabled. Payout review never requires ads.'],
    'recoup_ads_per_php'      => ['Legacy ads per ₱1 setting',  0,     0,  'payouts',   'Retained for old records; it no longer gates release.'],
    'fee_gcash'               => ['GCash fee (₱)',              0,  1000,  'payouts',   'Deducted before sending.'],
    'fee_maya'                => ['Maya fee (₱)',               0,  1000,  'payouts',   ''],
    'fee_gotyme'              => ['GoTyme fee (₱)',             0,  1000,  'payouts',   ''],
    'fee_paypal'              => ['PayPal fee (₱)',             0,  1000,  'payouts',   ''],

    // ---- ads ---------------------------------------------------------------
    'ad_gate_enabled'         => ['Rewarded actions enabled',    0,     1,  'ads',       'Controls all user-initiated Hearnify rewarded actions.'],
    'ad_min_gap_seconds'      => ['Extra energy-ad wait',       0,     0,  'ads',       'No energy-specific cooldown. Shared ad-network pacing may still apply.'],
    'withdraw_feed_enabled'   => ['Withdrawal ticker on',       0,     1,  'ads',       'Shows only paid transfers with a payment reference.'],
    'withdraw_feed_interval'  => ['Ticker interval (seconds)',  5,   600,  'ads',       ''],

    // ---- rankings ----------------------------------------------------------
    'ranking_bots_enabled'    => ['Ranking bots disabled',      0,     0,  'rankings',  'Rankings use verified listener activity only.'],
];

const HF_GROUPS = [
    'listening' => 'The listening loop',
    'energy'    => 'Listening-minute energy',
    'streak'    => 'Check-in & streak',
    'boost'     => 'Boost',
    'songboost' => 'Song boost ceilings',
    'payouts'   => 'Payouts & fees',
    'ads'       => 'Ads',
    'rankings'  => 'Rankings',
];

try {
    if (!hfHasDatabase()) throw new DomainException('Connect the Hearnify database first.');
    $db = getHearnifyDB();

    if ($op === 'list') {
        $live = hfSettings();
        $out = [];
        foreach (HF_FIELDS as $key => [$label, $min, $max, $group, $help]) {
            $out[] = ['key' => $key, 'label' => $label, 'min' => $min, 'max' => $max,
                      'group' => $group, 'help' => $help,
                      'value' => (string) ($live[$key] ?? '')];
        }
        dashJson(['success' => true, 'fields' => $out, 'groups' => HF_GROUPS]);
    }

    if ($op === 'save') {
        $changed = [];
        foreach ((array) ($input['values'] ?? []) as $key => $raw) {
            if (!isset(HF_FIELDS[$key])) continue;               // closed list
            [$label, $min, $max] = HF_FIELDS[$key];
            $num = (float) $raw;
            if ($num < $min || $num > $max) {
                throw new DomainException("$label must be between $min and $max.");
            }
            // Whole numbers everywhere except the fee fields, which are pesos.
            $val = str_starts_with($key, 'fee_') ? (string) round($num, 2) : (string) (int) round($num);
            $type = str_starts_with($key, 'fee_') ? 'float' : 'int';
            $db->prepare('INSERT INTO hf_reward_settings(setting_key,setting_value,value_type)
                          VALUES(?,?,?)
                          ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)')
               ->execute([$key, $val, $type]);
            $changed[] = $key;
        }
        if (!$changed) throw new DomainException('Nothing to save.');
        dashJson(['success' => true, 'message' => count($changed) . ' setting(s) saved.', 'changed' => $changed]);
    }

    /* ====================================================================
     *  THE STREAK LADDER
     *
     * Rungs are rows (hf_streak_badges), not code, so the operator retunes
     * the ladder without a deploy. This page only READS them; the board saves
     * through api/hearnify/rewards.php save_board, the table's one writer.
     * The old revenue ceiling assumed a 200-day ladder; the operator's ladder
     * runs to 10,000 (6,000,000 points), so the board shows each rung's peso
     * worth instead of refusing it.
     * ==================================================================== */
    if ($op === 'streak_list') {
        $rows = $db->query('SELECT id,days,name,icon_key,reward_type,reward_amount,active
                              FROM hf_streak_badges ORDER BY days')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        dashJson(['success' => true, 'rows' => $rows,
                  'rate'  => (float) (hfSettings()['ph_points_per_php'] ?? 1500),
                  'songs' => (int) (hfSettings()['checkin_songs_required'] ?? 5),
                  'max'   => (int) (hfSettings()['streak_max_days'] ?? 200)]);
    }

    /*
     * Retired 2026-09-22. It deleted every badge and re-inserted it (icons
     * lost) and refused any day above streak_max_days, so it could not save
     * the 10,000-day ladder. The ladder is saved by the one badge writer,
     * api/hearnify/rewards.php save_board (board "badges"), from any page.
     */
    if ($op === 'streak_save') {
        throw new DomainException('The streak ladder is saved from its board now. Reload the page.');
    }
    dashJson(['success' => false, 'message' => 'Unknown operation.'], 422);

} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify control: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That could not be saved.'], 500);
}

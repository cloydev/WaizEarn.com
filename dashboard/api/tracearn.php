<?php
/**
 * Tracearn operator actions.
 *
 * Every write goes through Tracearn's own services, so the operator is bound by
 * the same ledger, the same transactions and the same idempotency rules as a
 * player. §73: every change is recorded with its before and after.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/services/TracearnAdminService.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);

if (($input['scope']??'')==='players' && !TracearnAdminService::playerScope()) {
    dashJson(['success'=>false,'message'=>'Player district unavailable.'],403);
}
if (!TracearnAdminService::available()) {
    dashJson(['success' => false, 'message' => 'Tracearn database is unreachable.'], 503);
}

$admin  = (string) ($_SESSION['dashboard_user'] ?? $_SESSION['admin_username'] ?? 'admin');
$action = (string) ($input['action'] ?? '');

try {
    if (defined('Tracearn\\DB::SCHEMA')) {
        if (!isMainAdmin()) dashJson(['success'=>false,'message'=>'Main administrator required.'],403);
        \Tracearn\District::manage($admin,$input);
        dashJson(['success'=>true,'message'=>'Saved in the local district.']);
    }
    switch ($action) {

        // ---- settings (§42, §48) -----------------------------------------
        /*
         * §27 + §48. Region labels, targets and reward text.
         *
         * The UPDATE deliberately cannot touch `unlocked` on anyone's row: a
         * player who has completed Coast keeps it even if the target is later
         * raised. §27 promises "no financial surprise conditions", and quietly
         * un-completing a set would be exactly that.
         */
        case 'save_atlas':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can change the Atlas.'], 403);
            $regions = (array) ($input['regions'] ?? []);
            if (!$regions) dashJson(['success' => false, 'message' => 'Nothing to save.'], 422);

            $before = \Tracearn\DB::all('SELECT region_key,label,routes_needed,reward_label FROM tr_atlas');
            $saved = 0;
            foreach ($regions as $key => $row) {
                if (!preg_match('/^[a-z0-9_-]{1,30}$/', (string) $key)) continue;
                $label  = trim((string) ($row['label'] ?? ''));
                $need   = (int) ($row['routes_needed'] ?? 0);
                $reward = trim((string) ($row['reward_label'] ?? ''));
                if ($label === '' || $need < 1 || $need > 100000) continue;

                \Tracearn\DB::query(
                    'UPDATE tr_atlas SET label=?, routes_needed=?, reward_label=? WHERE region_key=?',
                    [mb_substr($label, 0, 40), $need, mb_substr($reward, 0, 60), (string) $key]
                );
                $saved++;
            }
            \Tracearn\AdminService::log($admin, 'atlas_regions', $before,
                \Tracearn\DB::all('SELECT region_key,label,routes_needed,reward_label FROM tr_atlas'));
            dashJson(['success' => true, 'message' => $saved . ' region' . ($saved === 1 ? '' : 's') . ' saved.']);

        case 'save_settings':
            // Money-affecting configuration is admin-only. A manager can read
            // every number on these pages but cannot change what is paid.
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can change Tracearn settings.'], 403);
            $values = (array) ($input['values'] ?? []);
            if (!$values) dashJson(['success' => false, 'message' => 'Nothing to save.'], 422);
            \Tracearn\Settings::save($values, $admin);
            dashJson(['success' => true, 'message' => 'Settings saved.']);

        // ---- Trace Rooms and the Payout Route (2026-09-25) --------------
        case 'room_save':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can change room prizes.'], 403);
            \Tracearn\SchemaService::ensure();
            $room = \Tracearn\RoomService::save((int) ($input['id'] ?? 0), (array) ($input['room'] ?? []), $admin);
            dashJson(['success' => true, 'message' => $room['name'] . ' saved.', 'room' => $room]);

        case 'rooms_settle':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can settle rooms.'], 403);
            $week = (string) ($input['week'] ?? '');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $week)) dashJson(['success' => false, 'message' => 'Choose a week (its Monday).'], 422);
            $out = \Tracearn\RoomService::settle($week, $admin);
            dashJson(['success' => true, 'message' => !empty($out['already'])
                ? 'Already settled — nobody was paid twice.'
                : $out['winners'] . ' winner' . ($out['winners'] === 1 ? '' : 's') . ' paid · ' . number_format($out['points']) . ' TP.', 'result' => $out]);

        case 'payout_skip':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can move payouts.'], 403);
            $out = \Tracearn\PayoutRouteService::skip((int) ($input['redemption_id'] ?? 0), $admin);
            dashJson(['success' => true, 'message' => 'Sent to the payout desk (Withdrawals).', 'result' => $out]);

        case 'payout_cancel':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can cancel payouts.'], 403);
            $out = \Tracearn\PayoutRouteService::cancel((int) ($input['user_id'] ?? 0), $admin);
            dashJson(['success' => true, 'message' => number_format($out['refunded']) . ' Trace Points returned.', 'result' => $out]);

        // ---- reward simulator (§46) --------------------------------------
        case 'simulate':
            dashJson(['success' => true, 'result' => TracearnAdminService::simulate(
                max(0, (int) ($input['reward'] ?? 0)),
                isset($input['dau']) ? max(1, (int) $input['dau']) : null
            )]);

        // ---- withdrawals (§36) -------------------------------------------
        case 'redeem_decide':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can settle payouts.'], 403);
            $res = \Tracearn\RedemptionService::decide(
                (int) ($input['id'] ?? 0),
                (string) ($input['status'] ?? ''),
                $admin,
                (string) ($input['note'] ?? '')
            );
            /* The player's receipt, through the Tracearn bot. RedemptionService
               owns the refund on a decline, so this runs after it has decided
               and only reports what happened. */
            try {
                $trId = (int) ($input['id'] ?? 0);
                /* tr_users stores the detected country as `country` — there is
                   no country_code column, so this query threw on every decision
                   and the catch below logged it and moved on. Every Tracearn
                   payout was settled without the player ever being told. */
                $trRow = \Tracearn\DB::one(
                    'SELECT r.id, r.user_id, r.net_php, r.method, r.payout_masked, u.username, u.country
                       FROM tr_redemptions r LEFT JOIN tr_users u ON u.id = r.user_id
                      WHERE r.id = ?', [$trId]);
                if ($trRow) {
                    $trSettled = strtolower((string) ($res['status'] ?? ''));
                    sendTelegramRedeemReceipt([
                        'id' => (int) $trRow['id'],
                        'user_id' => (int) $trRow['user_id'],
                        'username' => (string) ($trRow['username'] ?? ''),
                        'pesos' => (float) ($trRow['net_php'] ?? 0),
                        'currency' => 'PHP',
                        'geo_country' => (string) ($trRow['country'] ?? ''),
                        'account' => (string) ($trRow['payout_masked'] ?? ''),
                        'method' => (string) ($trRow['method'] ?? ''),
                        'admin_comment' => (string) ($input['note'] ?? ''),
                    ], in_array($trSettled, ['declined', 'rejected', 'cancelled'], true) ? 'declined' : 'approved', 'trace');
                }
            } catch (Throwable $e) { error_log('Tracearn redeem receipt: ' . $e->getMessage()); }
            dashJson(['success' => true, 'message' => 'Marked ' . $res['status'] . '.', 'result' => $res]);

        case 'redeem_reveal':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can reveal payout details.'], 403);
            $row = \Tracearn\DB::one('SELECT payout_encrypted FROM tr_redemptions WHERE id=?', [(int) ($input['id'] ?? 0)]);
            if (!$row) dashJson(['success' => false, 'message' => 'Not found.'], 404);
            \Tracearn\AdminService::log($admin, 'redeem_reveal', ['id' => (int) $input['id']], null);
            dashJson(['success' => true, 'account' => \Tracearn\RedemptionService::reveal((string) $row['payout_encrypted'])]);

        // ---- users --------------------------------------------------------
        case 'adjust_balance':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can change balances.'], 403);
            TracearnAdminService::adjust(
                (int) ($input['user_id'] ?? 0),
                (int) ($input['points'] ?? 0),
                (float) ($input['cash'] ?? 0),
                $admin,
                (string) ($input['note'] ?? 'Adjusted by operator')
            );
            dashJson(['success' => true, 'message' => 'Balance updated.']);

        case 'set_status':
            TracearnAdminService::setStatus((int) ($input['user_id'] ?? 0), (string) ($input['status'] ?? ''), $admin);
            dashJson(['success' => true, 'message' => 'Player status updated.']);

        // ---- journey (§17: the operator must be able to refund) -----------
        case 'journey_refund':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can refund a journey.'], 403);
            \Tracearn\MasterJourneyService::abandon((int) ($input['user_id'] ?? 0), $admin);
            dashJson(['success' => true, 'message' => 'Held Trace Cash returned in full.']);

        // ---- ranking (§23) -------------------------------------------------
        case 'rank_settle':
            if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can settle the ranking.'], 403);
            $res = \Tracearn\RankingService::settle((string) ($input['week'] ?? ''), $admin);
            dashJson(['success' => true, 'message' => 'Paid ' . $res['paid'] . ' players.', 'result' => $res]);

        // ---- routes (§47) --------------------------------------------------
        case 'route_test':
            $n = max(1, min(500, (int) ($input['count'] ?? 100)));
            $settings = \Tracearn\Settings::all();
            $seeds = [];
            $bad = 0;
            $lengths = [];
            for ($i = 0; $i < $n; $i++) {
                $seed = 'test-' . bin2hex(random_bytes(6));
                $r = \Tracearn\RouteGeneratorService::generate($seed, 'classic', $i % 5, $settings);
                $pts = $r['public']['points'];
                $seeds[$seed] = true;
                if (count($pts) < 2) { $bad++; continue; }
                foreach ($pts as $p) if ($p[0] < 0 || $p[0] > 1 || $p[1] < 0 || $p[1] > 1) { $bad++; break; }
                $len = 0;
                for ($k = 1; $k < count($pts); $k++) $len += hypot($pts[$k][0] - $pts[$k-1][0], $pts[$k][1] - $pts[$k-1][1]);
                $lengths[] = $len;
            }
            // Determinism: the same seed must produce the same route, or a duel
            // is not a fair contest and a replay check means nothing.
            $a = \Tracearn\RouteGeneratorService::generate('determinism-check', 'classic', 2, $settings);
            $b = \Tracearn\RouteGeneratorService::generate('determinism-check', 'classic', 2, $settings);
            dashJson(['success' => true, 'result' => [
                'generated'   => $n,
                'invalid'     => $bad,
                'unique_seeds'=> count($seeds),
                'avg_length'  => $lengths ? round(array_sum($lengths) / count($lengths), 4) : 0,
                'deterministic' => $a['public'] === $b['public'],
            ]]);

        default:
            dashJson(['success' => false, 'message' => 'Unknown action.'], 400);
    }
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Tracearn dashboard action [' . $action . ']: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'Action failed. Nothing was changed.'], 500);
}

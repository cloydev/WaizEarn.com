<?php
declare(strict_types=1);

/**
 * The balance desk, shared by Learnify, Hearnify and PaldEarn.
 *
 * `snapshot` fills the currency tabs; `adjust` moves one of them. Which
 * currencies exist is decided by DashboardBalanceService, so the same modal
 * renders the right tabs for whichever app the user belongs to.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/services/DashboardBalanceService.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);

$op   = (string) ($input['operation'] ?? '');
$app  = (string) ($input['app'] ?? 'learnify');
$user = (int) ($input['user_id'] ?? 0);

try {
    if (!isset(DashboardBalanceService::MAP[$app])) throw new DomainException('Unknown app.');

    if ($op === 'snapshot') {
        dashJson(['success' => true, 'currencies' => DashboardBalanceService::snapshot($app, $user)]);
    }

    if ($op === 'adjust') {
        $currencies = DashboardBalanceService::adjust(
            $app,
            $user,
            (string) ($input['currency'] ?? ''),
            (float) ($input['amount'] ?? 0),
            (string) ($input['reason'] ?? '')
        );
        $label = DashboardBalanceService::MAP[$app][(string) $input['currency']]['label'] ?? 'Balance';
        dashJson(['success' => true, 'message' => $label . ' updated.', 'currencies' => $currencies]);
    }

    /* Payouts are NOT here. Moving a balance out of an account is
       CompanyUserAdminService::approvedWithdrawal() via api/company-users.php:
       it debits the player, writes a settled row into that app's own payout
       ledger, records an audit row and is what the auto-withdrawal cron calls.
       A second implementation here would be a second money path that drifts. */

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Balance API: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That balance change could not be completed.'], 500);
}

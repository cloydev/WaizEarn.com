<?php
declare(strict_types=1);
/**
 * Hearnify demo balance — kept as its own URL because the Hearnify Economy page
 * posts here, but it is now a thin wrapper.
 *
 * The logic (registry, row locking, clamping, ledger writes) lives in
 * DemoBalanceService, shared with the Demo Center's unified tool. This file
 * used to be a second full implementation; two copies of one idea is how the
 * Learnify version ended up writing no Waiz Cash ledger rows for months without
 * anyone noticing.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/services/BotManagementService.php';
require_once dirname(__DIR__, 2) . '/services/DemoBalanceService.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);
if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can change balances.'], 403);

$userId = (int) ($input['user_id'] ?? 0);
$kind   = (string) ($input['kind'] ?? 'cash');   // cash | coin | tickets
$amount = (float) ($input['amount'] ?? 0);

try {
    $def    = DemoBalanceService::resolve('hearnify', $kind);
    $result = DemoBalanceService::apply('hearnify', $userId, $kind, $amount);
    $dp     = (int) $def['dp'];

    $message = sprintf('%s %s %s for %s. New balance: %s.',
        $result['applied'] >= 0 ? 'Added' : 'Removed',
        number_format(abs($result['applied']), $dp),
        $def['label'], $result['name'],
        number_format($result['balance'], $dp));
    if ($result['clamped']) {
        $message .= sprintf(' (%s requested — the balance stopped at zero.)',
            number_format(abs($amount), $dp));
    }

    logDashboardActivity('demo_balance', 'user', $userId,
        sprintf('%s %s %s for %s (hearnify)',
            $result['applied'] >= 0 ? 'Added' : 'Removed',
            number_format(abs($result['applied']), $dp), $def['label'], $result['name']),
        ['app' => 'hearnify', 'kind' => $kind, 'requested' => $amount, 'applied' => $result['applied']]);

    dashJson(['success' => true, 'message' => $message, 'data' => [
        'user_id' => $userId, 'kind' => $kind, 'label' => $def['label'],
        'applied' => $result['applied'], 'balance' => $result['balance'],
        'clamped' => $result['clamped'],
    ]]);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Hearnify demo balance: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'Could not change that balance.'], 500);
}

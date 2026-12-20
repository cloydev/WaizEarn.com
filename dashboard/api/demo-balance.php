<?php
declare(strict_types=1);
/**
 * Demo balances — Learnify, PaldEarn and Hearnify through one endpoint.
 *
 *   GET  ?app=hearnify[&q=ana]   → the registry for that app + matching players
 *   POST {app,user_id,kind,amount} → apply a delta and ledger it
 *
 * All behaviour lives in DemoBalanceService so the Hearnify Economy page and
 * the Demo Center cannot drift apart. See that file for why this is an ADD and
 * never a SET.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/services/BotManagementService.php';
require_once dirname(__DIR__) . '/services/DemoBalanceService.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
require_once dirname(__DIR__, 2) . '/shared/local-demo.php';
if (!waizLocalDemoRequest()) dashJson(['success' => false, 'message' => 'Demo Center is available on localhost only.'], 403);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/* ---- Read: what this app offers, and who we can point it at ------------- */
if ($method === 'GET') {
    $app = strtolower(trim((string) ($_GET['app'] ?? '')));
    $reg = DemoBalanceService::registry();
    if ($app === '' || !isset($reg[$app])) {
        // No app named: hand back the whole registry so the client can build
        // every dropdown from one round trip.
        dashJson(['success' => true, 'data' => ['registry' => $reg]]);
    }
    dashJson(['success' => true, 'data' => [
        'app'      => $app,
        'registry' => $reg,
        'players'  => DemoBalanceService::players($app, (string) ($_GET['q'] ?? '')),
    ]]);
}

if ($method !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);

// Changing a balance writes to a live account, so it is admin-only. A manager
// should be able to read the directory, not mint a withdrawal.
if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can change balances.'], 403);

$app    = strtolower(trim((string) ($input['app'] ?? '')));
$userId = (int) ($input['user_id'] ?? 0);
$kind   = (string) ($input['kind'] ?? '');
$amount = (float) ($input['amount'] ?? 0);

try {
    $def    = DemoBalanceService::resolve($app, $kind);   // validates the pair
    if (!waizLocalDemoDatabase(DemoBalanceService::db($app))) {
        throw new DomainException('Demo balances require a local database.');
    }
    $result = DemoBalanceService::apply($app, $userId, $kind, $amount);
    $dp     = (int) $def['dp'];
    $label  = (string) $def['label'];

    $message = sprintf('%s %s %s for %s. New balance: %s.',
        $result['applied'] >= 0 ? 'Added' : 'Removed',
        number_format(abs($result['applied']), $dp),
        $label, $result['name'],
        number_format($result['balance'], $dp));

    // Say so when the clamp ate part of the request, instead of reporting the
    // requested figure as if it had all landed.
    if ($result['clamped']) {
        $message .= sprintf(' (%s requested — the balance stopped at zero.)',
            number_format(abs($amount), $dp));
    }
    // And say where they now stand against the bar this tool exists to reach.
    $min = (float) ($def['min'] ?? 0);
    if ($min > 0) {
        $message .= $result['balance'] >= $min
            ? ' Clears the withdrawal minimum.'
            : sprintf(' %s short of the %s minimum.',
                number_format($min - $result['balance'], $dp), number_format($min, $dp));
    }

    logDashboardActivity('demo_balance', 'user', $userId,
        sprintf('%s %s %s for %s (%s)',
            $result['applied'] >= 0 ? 'Added' : 'Removed',
            number_format(abs($result['applied']), $dp), $label, $result['name'], $app),
        ['app' => $app, 'kind' => $kind, 'requested' => $amount, 'applied' => $result['applied']]);

    dashJson(['success' => true, 'message' => $message, 'data' => [
        'app' => $app, 'user_id' => $userId, 'kind' => $kind,
        'applied' => $result['applied'], 'balance' => $result['balance'],
        'clamped' => $result['clamped'], 'min' => $min,
    ]]);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Demo balance (' . $app . '/' . $kind . '): ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'Could not change that balance.'], 500);
}

<?php
declare(strict_types=1);
require_once __DIR__ . '/rewarded-providers.php';
require_once __DIR__ . '/app-dbs.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$app = (string) ($_GET['app'] ?? '');
$token = (string) ($_GET['token'] ?? '');
if (!in_array($app, ['learnify', 'hearnify'], true) || !preg_match('/^[a-f0-9]{64}$/D', $token)) {
    http_response_code(400); echo '{"confirmed":false}'; exit;
}
try {
    // The 256-bit claim is a bearer capability. Return no identity, balance,
    // placement or event data for any other token, and never mutate a claim.
    $db = $app === 'hearnify' ? waizHearnifyPdo() : waizMainPdo();
    $table = $app === 'hearnify' ? 'hf_ad_claims' : 'monetag_app_claims';
    $q = $db->prepare("SELECT token FROM {$table} WHERE token=? AND status='pending' AND created_at >= NOW() - INTERVAL 20 MINUTE LIMIT 1");
    $q->execute([$token]);
    $event = $q->fetchColumn() ? waizPopupConfirmation($db, $app, $token) : null;
    echo json_encode(['confirmed' => $event !== null, 'event' => $event]);
} catch (Throwable $e) { http_response_code(503); echo '{"confirmed":false}'; }

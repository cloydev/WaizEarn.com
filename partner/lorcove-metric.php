<?php
declare(strict_types=1);
/**
 * Private, read-only partner aggregate for Lorcove's "Sponsored by WaizEarn.com" card (2026-12-02).
 *
 * One owner-approved number with an explicit meaning:
 *   "Confirmed rewards paid to members" = SUM(redeem_transactions.pesos) WHERE status = 'success'
 *   in Philippine pesos. Rows whose currency column is empty pre-date that column and are counted as
 *   pesos (pesos is the column's unit); USD rows are excluded.
 *
 * Lorcove signs each request: X-Lorcove-Signature = hex HMAC-SHA256("lorcove-metric\n{ts}\n{nonce}", secret),
 * ±5 minutes, so the endpoint never answers the public. No member data leaves this file.
 * Configuration: protected/lorcove.local.php → ['partner_secret' => '…']
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

$deny = static function (int $code): never { http_response_code($code); echo '{"ok":false}'; exit; };
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') $deny(405);

$cfgFile = dirname(__DIR__) . '/protected/lorcove.local.php';
$cfg = is_file($cfgFile) ? (array) require $cfgFile : [];
$secret = (string) ($cfg['partner_secret'] ?? '');
if (strlen($secret) < 32) $deny(503);

$ts = (string) ($_SERVER['HTTP_X_LORCOVE_TS'] ?? '');
$nonce = (string) ($_SERVER['HTTP_X_LORCOVE_NONCE'] ?? '');
$sig = (string) ($_SERVER['HTTP_X_LORCOVE_SIGNATURE'] ?? '');
if (!ctype_digit($ts) || abs(time() - (int) $ts) > 300 || !preg_match('/^[A-Za-z0-9_-]{8,64}$/', $nonce)) $deny(401);
if (!hash_equals(hash_hmac('sha256', "lorcove-metric\n$ts\n$nonce", $secret), $sig)) $deny(401);

require_once dirname(__DIR__) . '/functions.php';
if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
try {
    $row = getDB()->query("SELECT COALESCE(SUM(pesos), 0) AS total, MAX(COALESCE(paid_at, updated_at, created_at)) AS latest, COUNT(*) AS n
        FROM redeem_transactions WHERE status = 'success' AND (currency IS NULL OR currency = '' OR currency = 'PHP')")->fetch(PDO::FETCH_ASSOC);
    $asOf = $row['latest'] ? new DateTimeImmutable((string) $row['latest'], new DateTimeZone('Asia/Manila')) : new DateTimeImmutable();
    echo json_encode([
        'ok' => true,
        'metric' => 'confirmed_rewards_paid',
        'meaning' => 'Confirmed rewards paid to WaizEarn members (redemptions marked successful), in Philippine pesos',
        'value_cents' => (int) round(((float) $row['total']) * 100),
        'currency' => 'PHP',
        'payouts' => (int) $row['n'],
        'as_of' => $asOf->format(DATE_ATOM),
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('lorcove-metric: ' . $e->getMessage());
    http_response_code(500);
    echo '{"ok":false}';
}

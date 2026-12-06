<?php
/*
 * Mail relay — the single place the whole platform sends transactional email from.
 *
 * The Telegram Mini App (/app) does NOT hold SMTP credentials; instead it POSTs the
 * email here so the MAIN system (which owns the SMTP config) actually sends it.
 * Protected by a shared HMAC secret (WAIZ_MAIL_RELAY_SECRET, identical in both
 * protected/config.local.php files) with a 5-minute timestamp window so it can never
 * act as an open relay.
 */
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/functions.php';
if (function_exists('session_write_close')) {
    @session_write_close(); // this endpoint never needs the session lock
}

$fail = static function (int $code, string $msg): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'msg' => $msg]);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    $fail(405, 'Method not allowed.');
}

$secret = defined('WAIZ_MAIL_RELAY_SECRET') ? (string) WAIZ_MAIL_RELAY_SECRET : '';
if ($secret === '' || $secret === 'change-me-to-a-long-random-shared-secret') {
    // Refuse to run unconfigured rather than as an open relay.
    $fail(503, 'Mail relay is not configured.');
}

$to      = trim((string) ($_POST['to'] ?? ''));
$subject = (string) ($_POST['subject'] ?? '');
$message = (string) ($_POST['message'] ?? '');
$html    = (string) ($_POST['html'] ?? '');
$ts      = (int) ($_POST['ts'] ?? 0);
$sig     = (string) ($_POST['sig'] ?? '');

if ($ts <= 0 || abs(time() - $ts) > 300) {
    $fail(401, 'Expired or invalid request.');
}

$expected = hash_hmac('sha256', $to . "\n" . $subject . "\n" . $message . "\n" . $html . "\n" . $ts, $secret);
if ($sig === '' || !hash_equals($expected, $sig)) {
    $fail(401, 'Bad signature.');
}

if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
    $fail(422, 'Invalid recipient.');
}

$ok = sendSystemEmail($to, $subject, $message, $html !== '' ? $html : null);
if (!$ok) {
    error_log('email_relay: sendSystemEmail failed for ' . $to);
}
echo json_encode([
    'ok' => (bool) $ok,
    'msg' => $ok ? 'Email sent.' : 'Email service is not configured or failed to send.',
]);

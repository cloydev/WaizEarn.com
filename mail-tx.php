<?php
declare(strict_types=1);
/*
 * Sends the queued transactional emails now — withdrawal receipts, account-recovery codes, "account restored"
 * notices (shared/account-mail.php). Learnify, Hearnify and Pald Earn call it right after they queue one, without
 * waiting for the answer; telegram_schedule.php sends whatever is still waiting every minute.
 *
 * It takes no input and only ever sends what the apps already queued, so calling it more often only sends sooner.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }

require_once __DIR__ . '/shared/account-mail.php';
// Nothing due: answer at once, without loading the whole site.
if (!wzrMailDue()) { echo '{"ok":true,"state":"idle"}'; exit; }

ignore_user_abort(true);
@set_time_limit(30);
require_once __DIR__ . '/functions.php';
if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
try {
    $r = wzrMailFlush(6, 15.0);
    echo json_encode(['ok' => true, 'state' => (string) ($r['state'] ?? ''), 'sent' => (int) ($r['sent'] ?? 0)]);
} catch (Throwable $e) {
    error_log('mail-tx: ' . $e->getMessage());
    echo '{"ok":false}';
}

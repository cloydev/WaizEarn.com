<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — sign-up form endpoint (POST only). Stores an email (and an optional name) for a LIVE page's sign-up
 * block in the admin inbox (Dashboard › Linktree › Insights › Sign-ups). Sends no email and enrolls nobody anywhere.
 * JSON for the page's script (ajax=1); a small page with a back link when JavaScript is off.
 */
define('WAIZ_SKIP_AUTO_SESSION', true);
require_once __DIR__ . '/lib/store.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: strict-origin-when-cross-origin');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); header('Allow: POST'); exit; }

$ajax = (string) ($_POST['ajax'] ?? '') === '1';
try {
    wlSchema();
    [$code, $ok, $message] = wlLeadSubmit($_POST, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
} catch (Throwable $e) {
    error_log('Link Studio form: ' . $e->getMessage());
    [$code, $ok, $message] = [503, false, 'We could not save that right now. Please try again in a minute.'];
}
http_response_code($code);
if ($ajax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => $ok, 'message' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$back = (string) ($_SERVER['HTTP_REFERER'] ?? '');
if (!wlFormHostOk($back)) $back = 'https://' . WL_APPS_HOST . '/';
header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
    . '<title>' . ($ok ? 'Thank you' : 'Not sent') . ' · Waiz</title><style>body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#080D22;color:#EEF0FF;font:400 16px/1.5 system-ui,sans-serif;text-align:center}'
    . 'main{max-width:360px}h1{font-size:22px;margin:0 0 8px}p{color:#B6BCE0;margin:0 0 20px}a{display:inline-flex;min-height:46px;align-items:center;padding:0 22px;border-radius:999px;background:#8A46FF;color:#fff;font-weight:700;text-decoration:none}</style></head>'
    . '<body><main><h1>' . ($ok ? 'Thank you' : 'Not sent') . '</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p><a href="' . htmlspecialchars($back, ENT_QUOTES, 'UTF-8') . '">Back to the page</a></main></body></html>';

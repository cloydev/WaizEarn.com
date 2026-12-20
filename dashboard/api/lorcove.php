<?php
declare(strict_types=1);
/**
 * Dashboard › Lorcove — server-to-server adapter (2026-12-02).
 *
 * The browser talks only to this file. It proves the signed-in dashboard identity to Lorcove with a
 * short-lived, single-use HMAC assertion (audience, expiry, nonce, action and body hash) and returns
 * Lorcove's JSON unchanged. Lorcove enforces its own role matrix and audit log; no Lorcove cookie,
 * password or database credential ever reaches this site or the browser.
 *
 * GET  ?action=<read>&…            → {ok, data, staff}
 * GET  ?action=inquiries.file&…    → the customer's reference file
 * POST ?action=<write> {…, csrf_token} → {ok, data, staff}
 * POST ?action=library.upload | templates.card  (multipart: fields, file, poster, csrf_token) → the same
 *
 * Configuration: protected/lorcove.local.php → ['api_base' => 'https://lorcove.com', 'secret' => '…', 'issuer' => 'waizearn-dashboard']
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';

$lcConfigFile = dirname(__DIR__, 2) . '/protected/lorcove.local.php';
$lcConfig = is_file($lcConfigFile) ? (array) require $lcConfigFile : [];
$lcBase = rtrim((string) ($lcConfig['api_base'] ?? ''), '/');
$lcSecret = (string) ($lcConfig['secret'] ?? '');

function lcFail(string $message, int $status, string $code): never
{
    dashJson(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
}

// A copy of this file from a developer's computer points at that computer: on the live site that means "not connected"
// (8 December 2026: the uploaded copy sent every request to http://localhost/… and the pages said "unexpected answer (404)").
$lcLocal = static function (string $h): bool {
    $h = strtolower(trim($h, '[]'));
    if ($h === '' || $h === 'localhost' || str_ends_with($h, '.localhost') || str_ends_with($h, '.test')) return true;
    return filter_var($h, FILTER_VALIDATE_IP) !== false && filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
};
if ($lcBase !== '' && $lcLocal((string) parse_url($lcBase, PHP_URL_HOST)) && !$lcLocal((string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST))) $lcBase = '';
if ($lcBase === '' || strlen($lcSecret) < 32) lcFail('Lorcove is not connected yet. Press "Connect Lorcove" on this page.', 503, 'not_configured');

$lcMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$lcAction = (string) ($_GET['action'] ?? '');
if (!preg_match('/^[a-z]+(\.[a-z-]+)?$/', $lcAction)) lcFail('Unknown Lorcove action.', 400, 'bad_action');

$lcBody = '';
$lcQuery = '';
$lcForm = null; // fields and files of an upload, passed on as they are
if ($lcMethod === 'POST' && str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data')) {
    if (!$_POST && !$_FILES) lcFail('That file is larger than this server accepts (' . ini_get('post_max_size') . 'B).', 413, 'too_large');
    if (!in_array($lcAction, ['library.upload', 'templates.card'], true)) lcFail('Files cannot be sent to this action.', 400, 'bad_action');
    dashRequireCsrf($_POST);
    $fields = array_filter(array_diff_key($_POST, ['csrf_token' => 1, 'action' => 1]), 'is_string');
    ksort($fields);
    $lcForm = $fields;
    $lcBody = (string) json_encode($fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $files = array_intersect_key($_FILES, ['file' => 1, 'poster' => 1]);
    ksort($files);
    foreach ($files as $key => $f) {
        if (!is_string($f['tmp_name'] ?? null) || (int) $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            lcFail(in_array((int) ($f['error'] ?? 0), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'That file is larger than this server accepts (' . ini_get('upload_max_filesize') . 'B).' : 'The upload did not complete. Please try again.', 413, 'upload');
        }
        $lcBody .= "\n$key:" . hash_file('sha256', $f['tmp_name']); // the signature covers every field and every byte of every file
        $lcForm[$key] = new CURLFile($f['tmp_name'], 'application/octet-stream', substr((string) preg_replace('/[^\w .()-]+/u', '', (string) $f['name']), 0, 120) ?: 'file');
    }
} elseif ($lcMethod === 'POST') {
    $in = dashInput();
    dashRequireCsrf($in);
    unset($in['csrf_token'], $in['action']);
    $lcBody = (string) json_encode((object) $in, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} elseif ($lcMethod === 'GET') {
    $q = $_GET;
    unset($q['action']);
    $lcQuery = http_build_query($q);
} else {
    lcFail('Use GET or POST.', 405, 'method');
}

$lcRole = getDashboardAuthRole();
$lcWho = preg_replace('/[^A-Za-z0-9_.@-]/', '', (string) ($_SESSION['dashboard_user_id'] ?? $_SESSION['admin_id'] ?? 'dashboard')) ?: 'dashboard';
$b64u = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
$now = time();
$claims = $b64u((string) json_encode([
    'iss' => (string) ($lcConfig['issuer'] ?? 'waizearn-dashboard'),
    'aud' => 'lorcove-staff',
    'sub' => 'waiz:' . $lcRole . ':' . $lcWho,
    'name' => $lcRole === 'admin' ? 'Admin' : (trim((string) ($_SESSION['dashboard_agent_name'] ?? '')) ?: 'Manager #' . $lcWho), // what the team history shows
    'role' => $lcRole,
    'iat' => $now,
    'exp' => $now + 60,
    'jti' => $b64u(random_bytes(18)),
    'act' => $lcAction,
    'bh' => hash('sha256', $lcMethod === 'GET' ? $lcQuery : $lcBody),
]));
$assertion = $claims . '.' . $b64u(hash_hmac('sha256', $claims, $lcSecret, true));

$url = $lcBase . '/api/staff/' . $lcAction . ($lcQuery !== '' ? '?' . $lcQuery : '');
$respHeaders = [];
$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => $lcMethod,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_CONNECTTIMEOUT => 6,
    CURLOPT_TIMEOUT => $lcForm === null ? 25 : 180,
    CURLOPT_USERAGENT => 'WaizEarnDashboard/1.0',
    CURLOPT_HTTPHEADER => array_merge(['X-Lorcove-Staff: ' . $assertion, 'Accept: application/json', 'Expect:'], $lcForm === null ? ['Content-Type: application/json'] : []),
    CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$respHeaders): int {
        $p = explode(':', $line, 2);
        if (count($p) === 2) $respHeaders[strtolower(trim($p[0]))] = trim($p[1]);
        return strlen($line);
    },
]);
if ($lcMethod === 'POST') curl_setopt($ch, CURLOPT_POSTFIELDS, $lcForm ?? $lcBody);
// Local development: *.localhost is loopback even when the system resolver does not know it.
$host = (string) parse_url($lcBase, PHP_URL_HOST);
if (str_ends_with($host, '.localhost')) curl_setopt($ch, CURLOPT_RESOLVE, [$host . ':' . (parse_url($lcBase, PHP_URL_PORT) ?: 80) . ':127.0.0.1']);
$body = curl_exec($ch);
$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
$error = curl_error($ch);
curl_close($ch);

if ($body === false) {
    error_log('Lorcove adapter: ' . $error);
    lcFail('Lorcove did not answer. Check that lorcove.com is up and try again.', 502, 'unreachable');
}
$type = (string) ($respHeaders['content-type'] ?? '');
http_response_code($status ?: 502);
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (str_contains($type, 'application/json')) {
    header('Content-Type: application/json; charset=utf-8');
} elseif ($lcAction === 'inquiries.file' && $status === 200) {
    header('Content-Type: ' . preg_replace('/[^a-z0-9.+\/-]/i', '', $type));
    if (isset($respHeaders['content-disposition'])) header('Content-Disposition: ' . preg_replace('/[\r\n]/', '', $respHeaders['content-disposition']));
} else {
    error_log('Lorcove adapter: unexpected ' . $status . ' ' . $type);
    lcFail('Lorcove returned an unexpected answer (' . $status . ').', 502, 'bad_gateway');
}
echo $body;

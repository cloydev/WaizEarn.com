<?php
declare(strict_types=1);
/**
 * Dashboard › Lorcove › Connect (2026-12-08). One click links this dashboard with lorcove.com and gets Lorcove ready.
 *
 *   GET  ?do=status                → {ok, data: {base, checks[], connected, ready, lorcove}}
 *   POST ?do=connect {csrf_token}  → new private keys, exchanged with lorcove.com, saved in protected/lorcove.local.php
 *   POST ?do=setup   {csrf_token}  → Lorcove creates its missing tables and loads its designs (only adds), then the status
 *
 * The exchange: a one-time code goes to lorcove.com/api/link/pair. Lorcove then collects the keys with that code from the
 * one WaizEarn address in its own settings file (partner/lorcove-link.php), within three minutes, once. The keys never
 * reach a browser and never travel with the code. Admins only (auth.php). Nothing here touches the WaizEarn database.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';

const LCL_DEFAULT_BASE = 'https://lorcove.com';
$lclRoot = dirname(__DIR__, 2);
$lclConfigFile = $lclRoot . '/protected/lorcove.local.php';
$lclPendingFile = $lclRoot . '/protected/lorcove-link-pending.php';

function lclFail(string $message, int $status, string $code): never
{
    dashJson(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
}

function lclB64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }

/** The link file, read fresh (it may have just been rewritten, so the opcode cache is told first). */
function lclReadConfig(string $file): array
{
    if (!is_file($file)) return [];
    if (function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
    $c = include $file;
    return is_array($c) ? $c : [];
}

function lclWriteConfig(string $file, array $cfg): void
{
    $php = "<?php\n// Lorcove link: written by Dashboard › Lorcove › Connect on " . gmdate('Y-m-d H:i') . " UTC.\n"
        . "// Press Connect again to renew the keys; do not copy this file between computers.\nreturn " . var_export($cfg, true) . ";\n";
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $php, LOCK_EX) === false) lclFail('This server could not save protected/lorcove.local.php (the folder is not writable). lorcove.com has new keys now; fix the folder and press Connect again.', 500, 'storage');
    @chmod($tmp, 0600);
    if (!@rename($tmp, $file)) { @unlink($file); if (!@rename($tmp, $file)) { @unlink($tmp); lclFail('This server could not replace protected/lorcove.local.php.', 500, 'storage'); } }
    if (function_exists('opcache_invalidate')) @opcache_invalidate($file, true);
}

/** localhost, *.localhost, *.test and private addresses: somebody's own computer. */
function lclIsLocal(string $host): bool
{
    $host = strtolower(trim($host, '[]'));
    if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.test')) return true;
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    return false;
}

/** Where Lorcove is: the saved address, unless this is the live site and the address is a computer's own (a copied file). */
function lclBase(array $cfg): string
{
    $base = rtrim((string) ($cfg['api_base'] ?? ''), '/');
    $host = (string) parse_url($base, PHP_URL_HOST);
    if ($base === '' || $host === '') return LCL_DEFAULT_BASE;
    $hereLocal = lclIsLocal((string) parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
    if (!$hereLocal && (lclIsLocal($host) || strtolower((string) parse_url($base, PHP_URL_SCHEME)) !== 'https')) return LCL_DEFAULT_BASE;
    return $base;
}

function lclHttp(string $method, string $url, array $headers, ?string $body, int $timeout): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => $timeout, CURLOPT_USERAGENT => 'WaizEarnDashboard/1.0',
        CURLOPT_HTTPHEADER => array_merge($headers, ['Expect:']),
    ]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $host = (string) parse_url($url, PHP_URL_HOST);
    if (str_ends_with($host, '.localhost')) curl_setopt($ch, CURLOPT_RESOLVE, [$host . ':' . (parse_url($url, PHP_URL_PORT) ?: 80) . ':127.0.0.1']);
    $res = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    return ['status' => $res === false ? 0 : $status, 'body' => is_string($res) ? $res : '', 'error' => $res === false ? $error : ''];
}

/** The same signed, single-use assertion as api/lorcove.php, for this admin. $signed: the query (GET) or the body (POST). */
function lclAssertion(array $cfg, string $action, string $signed): string
{
    $who = preg_replace('/[^A-Za-z0-9_.@-]/', '', (string) ($_SESSION['dashboard_user_id'] ?? $_SESSION['admin_id'] ?? 'dashboard')) ?: 'dashboard';
    $now = time();
    $claims = lclB64u((string) json_encode([
        'iss' => (string) ($cfg['issuer'] ?? 'waizearn-dashboard'), 'aud' => 'lorcove-staff', 'sub' => 'waiz:admin:' . $who, 'name' => 'Admin',
        'role' => 'admin', 'iat' => $now, 'exp' => $now + 60, 'jti' => lclB64u(random_bytes(18)), 'act' => $action, 'bh' => hash('sha256', $signed),
    ]));
    return $claims . '.' . lclB64u(hash_hmac('sha256', $claims, (string) ($cfg['secret'] ?? ''), true));
}

function lclMessage(array $r, ?array $j, string $fallback): string
{
    if ($r['status'] === 0) return 'lorcove.com did not answer (' . ($r['error'] ?: 'no connection') . ').';
    $m = is_array($j) ? (string) ($j['error']['message'] ?? '') : '';
    if ($r['status'] === 404) return 'lorcove.com does not have the Connect feature yet: upload Lorcove\'s new files first, then press Connect again.';
    return $m !== '' ? $m : $fallback . ' (' . $r['status'] . ').';
}

/** Every check in plain words, top to bottom; each one depends on the one above. */
function lclStatus(string $base, array $cfg): array
{
    $checks = [];
    $secret = (string) ($cfg['secret'] ?? '');
    $saved = rtrim((string) ($cfg['api_base'] ?? ''), '/');
    $checks[] = ['id' => 'keys', 'label' => 'This dashboard has its link keys', 'ok' => strlen($secret) >= 32 && $saved === $base,
        'detail' => strlen($secret) < 32 ? 'Not made yet. Connect makes them.' : ($saved !== $base ? "They were made for $saved (a copied file), not for $base." : "Saved for $base.")];

    $h = lclHttp('GET', $base . '/healthz', ['Accept: application/json'], null, 12);
    $hj = json_decode($h['body'], true);
    $online = is_array($hj) && array_key_exists('db', $hj);
    $checks[] = ['id' => 'online', 'label' => 'lorcove.com answers', 'ok' => $online,
        'detail' => $online ? ($hj['db'] ? 'Online, and it reaches its database.' : 'Online, but it cannot reach its database (check DB_* in its .env.production).') : lclMessage($h, null, 'Unexpected answer')];

    $lorcove = null;
    $accepted = false;
    $why = 'Checked after the keys are made.';
    if ($online && strlen($secret) >= 32) {
        $r = lclHttp('GET', $base . '/api/link/status', ['Accept: application/json', 'X-Lorcove-Staff: ' . lclAssertion($cfg, 'link.status', '')], null, 20);
        $j = json_decode($r['body'], true);
        $accepted = $r['status'] === 200 && is_array($j) && ($j['ok'] ?? false) === true;
        $lorcove = $accepted ? (array) $j['data'] : null;
        $why = $accepted ? 'The signed request was accepted.' : lclMessage($r, $j, 'Unexpected answer');
        if (!$accepted && in_array($r['status'], [401, 503], true)) $why .= ' Connect makes new keys for both sites.';
    }
    $checks[] = ['id' => 'accepted', 'label' => 'lorcove.com accepts this dashboard', 'ok' => $accepted, 'detail' => $why];

    $db = $lorcove['database'] ?? null;
    $ready = (bool) ($lorcove['ready'] ?? false);
    $detail = 'Checked after lorcove.com accepts this dashboard.';
    if (is_array($db)) {
        if (!$db['connected']) $detail = 'Lorcove cannot reach its database' . ($db['error'] ? ' (' . $db['error'] . ')' : '') . '.';
        elseif ($db['pending']) $detail = count($db['pending']) . ' set-up step(s) to run: ' . implode(', ', $db['pending']) . '. Only adds tables; nothing is deleted.';
        elseif (!$db['designs']) $detail = 'The tables are there; the designs are not loaded yet.';
        else $detail = $db['tables'] . ' tables, ' . $db['designs'] . ' designs, ' . $db['library'] . ' library items.';
    }
    $checks[] = ['id' => 'ready', 'label' => 'Lorcove is set up', 'ok' => $ready, 'detail' => $detail];

    return ['base' => $base, 'checks' => $checks, 'online' => $online, 'connected' => $accepted, 'ready' => $ready,
        'lorcove' => $lorcove ? ['url' => $lorcove['lorcove']['url'] ?? $base, 'database' => $db, 'link' => $lorcove['link'] ?? null] : null];
}

@set_time_limit(240);
$lclDo = (string) ($_GET['do'] ?? 'status');
$lclMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($lclMethod === 'POST') dashRequireCsrf(dashInput());
elseif ($lclDo !== 'status') lclFail('Use POST.', 405, 'method');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // the calls below can take a while: let other dashboard requests through

$lclConfig = lclReadConfig($lclConfigFile);
$lclBase = lclBase($lclConfig);

if ($lclDo === 'status') dashJson(['ok' => true, 'data' => lclStatus($lclBase, $lclConfig)]);

if ($lclDo === 'connect') {
    $code = lclB64u(random_bytes(32));
    $keys = ['staff' => bin2hex(random_bytes(32)), 'partner' => bin2hex(random_bytes(32)), 'issuer' => 'waizearn-dashboard'];
    $pending = "<?php exit; ?>\n" . json_encode(['code_hash' => hash('sha256', $code), 'expires' => time() + 180, 'claimed' => 0] + $keys);
    if (@file_put_contents($lclPendingFile, $pending, LOCK_EX) === false) lclFail('This server could not write to its protected/ folder.', 500, 'storage');
    @chmod($lclPendingFile, 0600);
    $r = lclHttp('POST', $lclBase . '/api/link/pair', ['Content-Type: application/json', 'Accept: application/json'], (string) json_encode(['code' => $code]), 45);
    $j = json_decode($r['body'], true);
    $after = json_decode(substr((string) @file_get_contents($lclPendingFile), strlen("<?php exit; ?>\n")), true);
    @unlink($lclPendingFile);
    if ($r['status'] !== 200 || !is_array($j) || ($j['ok'] ?? false) !== true) lclFail(lclMessage($r, $j, 'lorcove.com refused the link'), 502, (string) (is_array($j) ? ($j['error']['code'] ?? 'link_failed') : 'link_failed'));
    if (!is_array($after) || empty($after['claimed'])) lclFail('lorcove.com answered but never collected the keys. Nothing was changed; press Connect again.', 502, 'link_failed');
    lclWriteConfig($lclConfigFile, ['api_base' => $lclBase, 'secret' => $keys['staff'], 'issuer' => $keys['issuer'], 'partner_secret' => $keys['partner']]);
    dashJson(['ok' => true, 'data' => lclStatus($lclBase, lclReadConfig($lclConfigFile))]);
}

if ($lclDo === 'setup') {
    if (strlen((string) ($lclConfig['secret'] ?? '')) < 32) lclFail('Press Connect first: this dashboard has no link keys yet.', 409, 'not_connected');
    $r = lclHttp('POST', $lclBase . '/api/link/setup', ['Content-Type: application/json', 'Accept: application/json', 'X-Lorcove-Staff: ' . lclAssertion($lclConfig, 'link.setup', '{}')], '{}', 200);
    $j = json_decode($r['body'], true);
    if ($r['status'] !== 200 || !is_array($j) || ($j['ok'] ?? false) !== true) lclFail(lclMessage($r, $j, 'Lorcove could not finish its set-up'), 502, (string) (is_array($j) ? ($j['error']['code'] ?? 'setup_failed') : 'setup_failed'));
    dashJson(['ok' => true, 'data' => ['log' => (array) ($j['data']['log'] ?? [])] + lclStatus($lclBase, $lclConfig)]);
}

lclFail('Unknown step.', 400, 'bad_action');

<?php
declare(strict_types=1);
// A library: requested directly over HTTP it answers 404 and runs nothing.
if (PHP_SAPI !== 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }
/**
 * Browser play (Phase 2, 2026-12-16) — who is signed in on learnify., hearnify. and paldearn.waizearn.com in a browser.
 *
 * Kits/01-WaizEarn/BROWSER.md "Identity and account continuity". The Telegram Mini Apps are untouched: nothing here is
 * loaded by them, a browser session never authorizes a Telegram route, and Telegram identities are never chosen by ID.
 *
 *  • Google sign-in: a Google Identity Services ID token, verified here against Google's published RS256 keys (issuer,
 *    audience, authorized party, expiry, issue time, nonce). The identity is the canonical issuer + `sub`; the email is
 *    only a contact. Accounts are NEVER selected by email, name or a supplied account ID.
 *  • Sessions: random 256-bit tokens kept only as SHA-256 hashes, `__Host-` cookies (Secure, HttpOnly, SameSite=Lax,
 *    host-only), absolute and idle expiry, hourly rotation, a per-session CSRF secret for writes, logout and
 *    revocation of every other session after an account change.
 *  • One-time nonces for sign-in, link and confirmation steps, bound to a browser state cookie or the session.
 *  • A player's per-app wallet stays in that app's own database. This module only maps a verified person (principal)
 *    to one player per app, with uniqueness constraints and row locks so retries and simultaneous sign-ins converge.
 *  • Telegram linking: a single-use challenge confirmed inside Telegram through a dedicated login bot (the Telegram ID
 *    comes from Telegram's own update), then a second explicit confirmation in the browser showing the masked account.
 *    A browser profile with progress is never merged with a Telegram profile: that goes to a reviewed case.
 *
 * Off unless WAIZ_WEB_PLAY lists the app (e.g. "paldearn"). Configuration is by environment name only (no secrets in
 * code): WAIZ_WEB_PLAY, WAIZ_GOOGLE_CLIENT_IDS (comma list, exact per host and environment), WAIZ_TG_LOGIN_BOT_<APP>
 * ("botname:token" of a dedicated login bot, never an earning bot) and WAIZ_TG_LOGIN_SECRET_<APP> (its webhook secret).
 *
 * Signature verification uses PHP's OpenSSL. No maintained JWT library is installed in this dependency-free codebase;
 * waizWebVerifyGoogleIdToken() is the one place to swap one in (e.g. firebase/php-jwt) once the owner approves adding it.
 */

require_once dirname(__DIR__) . '/app-dbs.php';

const WAIZ_WEB_APPS = ['learnify', 'hearnify', 'paldearn'];
const WAIZ_WEB_GOOGLE_ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];
const WAIZ_WEB_GOOGLE_ISSUER = 'https://accounts.google.com';   // canonical form stored with the subject
const WAIZ_WEB_GOOGLE_CERTS = 'https://www.googleapis.com/oauth2/v3/certs';
const WAIZ_WEB_SESSION_TTL = 7 * 86400;      // absolute lifetime of a browser session
const WAIZ_WEB_SESSION_IDLE = 12 * 3600;     // ends after this long without a request
const WAIZ_WEB_ROTATE_AFTER = 3600;          // a new token every hour of use
const WAIZ_WEB_ROTATE_GRACE = 30;            // two tabs racing a rotation: the old token still works this long
const WAIZ_WEB_RECENT_AUTH = 600;            // linking and unlinking need a sign-in this recent
const WAIZ_WEB_NONCE_TTL = 600;
const WAIZ_WEB_CLOCK_SKEW = 60;

final class WaizWebError extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, int $status = 400, public readonly array $detail = [])
    {
        parent::__construct($message, $status);
    }
}

/**
 * Is browser play switched on for this app? The dashboard's Browser Play page (mode preview or on, config.php), or
 * WAIZ_WEB_PLAY="paldearn,learnify" in the environment. Off everywhere by default.
 */
function waizWebEnabled(string $app): bool
{
    require_once __DIR__ . '/config.php';
    return in_array($app, WAIZ_WEB_APPS, true) && waizWebMode($app) !== 'off';
}

function waizWebNow(): int
{
    return isset($GLOBALS['waiz_web_now']) ? (int) $GLOBALS['waiz_web_now'] : time();
}

function waizWebB64u(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
function waizWebB64uDecode(string $s): string
{
    if ($s === '' || !preg_match('/^[A-Za-z0-9_-]+$/D', $s)) throw new WaizWebError('MALFORMED', 'The sign-in data is malformed.');
    $raw = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    if ($raw === false) throw new WaizWebError('MALFORMED', 'The sign-in data is malformed.');
    return $raw;
}
function waizWebRandom(): string { return waizWebB64u(random_bytes(32)); }
function waizWebHash(string $raw): string { return hash('sha256', $raw); }

/** The shared identity store (the main WaizEarn database: one person, many apps). */
function waizWebDb(): PDO
{
    $db = waizMainPdo();
    if (!$db instanceof PDO) throw new WaizWebError('UNAVAILABLE', 'Sign-in is temporarily unavailable. Try again shortly.', 503);
    waizWebSchema($db);
    return $db;
}

function waizWebSchema(PDO $db): void
{
    static $done = [];
    $k = spl_object_id($db);
    if (isset($done[$k]) || $db->inTransaction()) return;   // DDL would commit an open transaction
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_principals (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, issuer VARCHAR(100) NOT NULL, subject VARCHAR(255) NOT NULL,
        email VARCHAR(190) NULL, email_verified TINYINT NOT NULL DEFAULT 0, name VARCHAR(120) NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'active', created_at INT NOT NULL, last_login_at INT NOT NULL,
        UNIQUE KEY uq_web_principal (issuer, subject)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_players (
        principal_id BIGINT NOT NULL, app VARCHAR(16) NOT NULL, player_id BIGINT NOT NULL, origin VARCHAR(16) NOT NULL,
        telegram_id BIGINT NULL, linked_at INT NULL, created_at INT NOT NULL,
        PRIMARY KEY (principal_id, app), UNIQUE KEY uq_web_app_player (app, player_id), UNIQUE KEY uq_web_app_telegram (app, telegram_id),
        CONSTRAINT fk_web_players_principal FOREIGN KEY (principal_id) REFERENCES waiz_web_principals(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_sessions (
        token_hash CHAR(64) PRIMARY KEY, principal_id BIGINT NOT NULL, app VARCHAR(16) NOT NULL, csrf CHAR(43) NOT NULL,
        created_at INT NOT NULL, expires_at INT NOT NULL, last_seen_at INT NOT NULL, auth_at INT NOT NULL, rotated_from CHAR(64) NULL,
        family CHAR(64) NOT NULL, revoked_at INT NULL, KEY ix_web_sessions_principal (principal_id), KEY ix_web_sessions_family (family),
        KEY ix_web_sessions_rotated (rotated_from), KEY ix_web_sessions_expiry (expires_at),
        CONSTRAINT fk_web_sessions_principal FOREIGN KEY (principal_id) REFERENCES waiz_web_principals(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_nonces (
        nonce_hash CHAR(64) PRIMARY KEY, purpose VARCHAR(24) NOT NULL, app VARCHAR(16) NOT NULL, bind_hash CHAR(64) NOT NULL,
        payload VARCHAR(1000) NULL, created_at INT NOT NULL, expires_at INT NOT NULL, used_at INT NULL, KEY ix_web_nonces_expiry (expires_at))
        ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_reconcile (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, principal_id BIGINT NOT NULL, app VARCHAR(16) NOT NULL, browser_player_id BIGINT NULL,
        telegram_player_id BIGINT NULL, telegram_id BIGINT NULL, status VARCHAR(16) NOT NULL DEFAULT 'open', note VARCHAR(500) NOT NULL,
        created_at INT NOT NULL, resolved_at INT NULL, KEY ix_web_reconcile (principal_id, app, status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_audit (
        id BIGINT AUTO_INCREMENT PRIMARY KEY, principal_id BIGINT NULL, app VARCHAR(16) NOT NULL, action VARCHAR(40) NOT NULL,
        data_json VARCHAR(2000) NOT NULL, created_at INT NOT NULL, KEY ix_web_audit (principal_id, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done[$k] = true;
}

function waizWebAudit(PDO $db, ?int $principalId, string $app, string $action, array $data = []): void
{
    $db->prepare('INSERT INTO waiz_web_audit (principal_id, app, action, data_json, created_at) VALUES (?, ?, ?, ?, ?)')
       ->execute([$principalId, $app, $action, mb_substr(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}', 0, 2000), waizWebNow()]);
}

function waizWebTx(PDO $db, callable $fn): mixed
{
    if ($db->inTransaction()) return $fn();
    for ($try = 1; ; $try++) {
        $db->beginTransaction();
        try { $r = $fn(); $db->commit(); return $r; }
        catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            $code = $e instanceof PDOException ? (int) ($e->errorInfo[1] ?? 0) : 0;
            if ($try < 3 && in_array($code, [1213, 1205], true)) { usleep(random_int(15000, 60000) * $try); continue; }
            throw $e;
        }
    }
}

// --------------------------------------------------------------------------------------------------------------- nonces

/** A single-use nonce for one purpose, app and binding (a state cookie or a session). Returns the raw value. */
function waizWebIssueNonce(string $purpose, string $app, string $bindRaw, array $payload = [], int $ttl = WAIZ_WEB_NONCE_TTL): string
{
    $raw = waizWebRandom();
    $now = waizWebNow();
    waizWebDb()->prepare('INSERT INTO waiz_web_nonces (nonce_hash, purpose, app, bind_hash, payload, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([waizWebHash($raw), $purpose, $app, waizWebHash($bindRaw), $payload ? json_encode($payload, JSON_UNESCAPED_SLASHES) : null, $now, $now + $ttl]);
    return $raw;
}

/** Uses a nonce exactly once (atomic). Wrong purpose, app, binding, expired or used: refused. Returns its payload. */
function waizWebConsumeNonce(string $raw, string $purpose, string $app, string $bindRaw): array
{
    if ($raw === '' || strlen($raw) > 100) throw new WaizWebError('NONCE_INVALID', 'This step expired. Start again.', 400);
    $db = waizWebDb();
    $now = waizWebNow();
    $q = $db->prepare('UPDATE waiz_web_nonces SET used_at = ? WHERE nonce_hash = ? AND purpose = ? AND app = ? AND bind_hash = ? AND used_at IS NULL AND expires_at >= ?');
    $q->execute([$now, waizWebHash($raw), $purpose, $app, waizWebHash($bindRaw), $now]);
    if ($q->rowCount() !== 1) throw new WaizWebError('NONCE_INVALID', 'This step expired or was already used. Start again.', 400);
    $p = $db->prepare('SELECT payload FROM waiz_web_nonces WHERE nonce_hash = ?');
    $p->execute([waizWebHash($raw)]);
    return json_decode((string) ($p->fetchColumn() ?: '[]'), true) ?: [];
}

// ------------------------------------------------------------------------------------------------------- Google tokens

/**
 * The OAuth client IDs this deployment accepts (exact per host and environment). No default: unset means not set up.
 * $app given: that site's own client first (the sign-in button uses it); without: every accepted ID (token audience).
 */
function waizWebGoogleClientIds(?string $app = null): array
{
    if (isset($GLOBALS['waiz_web_google_client_ids'])) return (array) $GLOBALS['waiz_web_google_client_ids'];
    require_once __DIR__ . '/config.php';
    $ids = [];
    foreach ($app !== null ? [$app] : WAIZ_WEB_APPS as $a) {
        $one = waizWebSettings($a)['google_client_id'];
        if ($one !== '') $ids[] = $one;
    }
    foreach (explode(',', (string) getenv('WAIZ_GOOGLE_CLIENT_IDS')) as $one) if (trim($one) !== '') $ids[] = trim($one);
    return array_values(array_unique($ids));
}

/** Google's signing keys (kid => PEM), cached until the published max-age. Tests inject $GLOBALS['waiz_web_jwks']. */
function waizWebGoogleKeys(bool $refresh = false): array
{
    if (isset($GLOBALS['waiz_web_jwks'])) return array_map('waizWebJwkToPem', array_column((array) $GLOBALS['waiz_web_jwks'], null, 'kid'));
    $cache = sys_get_temp_dir() . '/waiz-google-certs.json';
    if (!$refresh && is_file($cache)) {
        $c = json_decode((string) @file_get_contents($cache), true);
        if (is_array($c) && ($c['until'] ?? 0) > time() && !empty($c['keys'])) return $c['keys'];
    }
    if (!function_exists('curl_init')) throw new WaizWebError('UNAVAILABLE', 'Sign-in is temporarily unavailable.', 503);
    $ch = curl_init(WAIZ_WEB_GOOGLE_CERTS);
    $headers = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $h) use (&$headers) { $headers[] = $h; return strlen($h); }]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $set = is_string($body) ? json_decode($body, true) : null;
    if ($status !== 200 || !is_array($set['keys'] ?? null)) throw new WaizWebError('UNAVAILABLE', 'Sign-in is temporarily unavailable.', 503);
    $keys = [];
    foreach ($set['keys'] as $jwk) if (($jwk['kty'] ?? '') === 'RSA' && !empty($jwk['kid'])) $keys[(string) $jwk['kid']] = waizWebJwkToPem($jwk);
    $age = 3600;
    foreach ($headers as $h) if (preg_match('/^cache-control:.*max-age=(\d+)/i', $h, $m)) $age = max(60, min(86400, (int) $m[1]));
    @file_put_contents($cache, json_encode(['until' => time() + $age, 'keys' => $keys]), LOCK_EX);
    return $keys;
}

/** An RSA JWK (n, e) as a PEM public key (SubjectPublicKeyInfo). */
function waizWebJwkToPem(array $jwk): string
{
    $int = static function (string $bytes): string {
        $bytes = ltrim($bytes, "\0");
        if ($bytes === '' || ord($bytes[0]) > 0x7f) $bytes = "\0" . $bytes;
        return "\x02" . waizWebDerLen(strlen($bytes)) . $bytes;
    };
    $n = waizWebB64uDecode((string) ($jwk['n'] ?? ''));
    $e = waizWebB64uDecode((string) ($jwk['e'] ?? ''));
    $rsa = $int($n) . $int($e);
    $rsa = "\x30" . waizWebDerLen(strlen($rsa)) . $rsa;
    $bit = "\x03" . waizWebDerLen(strlen($rsa) + 1) . "\0" . $rsa;
    $alg = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";   // rsaEncryption, NULL
    $spki = "\x30" . waizWebDerLen(strlen($alg . $bit)) . $alg . $bit;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function waizWebDerLen(int $len): string
{
    if ($len < 0x80) return chr($len);
    $out = '';
    while ($len > 0) { $out = chr($len & 0xff) . $out; $len >>= 8; }
    return chr(0x80 | strlen($out)) . $out;
}

/**
 * A verified Google ID token: ['issuer','subject','email','email_verified','name']. $nonce is the raw value this site
 * gave the page for this sign-in; the token must carry exactly it.
 */
function waizWebVerifyGoogleIdToken(string $jwt, string $nonce, ?int $now = null): array
{
    $now ??= waizWebNow();
    $clients = waizWebGoogleClientIds();
    if (!$clients) throw new WaizWebError('NOT_CONFIGURED', 'Google sign-in is not set up for this site yet.', 503);
    $parts = explode('.', trim($jwt));
    if (count($parts) !== 3 || strlen($jwt) > 8192) throw new WaizWebError('TOKEN_INVALID', 'The Google sign-in could not be verified.', 401);
    [$h64, $p64, $s64] = $parts;
    $header = json_decode(waizWebB64uDecode($h64), true);
    $claims = json_decode(waizWebB64uDecode($p64), true);
    $sig = waizWebB64uDecode($s64);
    if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
        throw new WaizWebError('TOKEN_INVALID', 'The Google sign-in could not be verified.', 401);
    }
    $keys = waizWebGoogleKeys();
    if (!isset($keys[$header['kid']]) && !isset($GLOBALS['waiz_web_jwks'])) $keys = waizWebGoogleKeys(true);   // key rotation
    $pem = $keys[(string) $header['kid']] ?? null;
    if ($pem === null || openssl_verify($h64 . '.' . $p64, $sig, $pem, OPENSSL_ALGO_SHA256) !== 1) {
        throw new WaizWebError('TOKEN_INVALID', 'The Google sign-in could not be verified.', 401);
    }
    $aud = $claims['aud'] ?? null;
    $auds = is_array($aud) ? array_map('strval', $aud) : [(string) $aud];
    $ok = static fn(string $id): bool => in_array($id, $clients, true);
    if (!in_array((string) ($claims['iss'] ?? ''), WAIZ_WEB_GOOGLE_ISSUERS, true)) throw new WaizWebError('TOKEN_INVALID', 'The Google sign-in came from an unexpected issuer.', 401);
    if (!array_filter($auds, $ok)) throw new WaizWebError('AUDIENCE', 'This Google sign-in was made for another site.', 401);
    if ((count($auds) > 1 || isset($claims['azp'])) && !$ok((string) ($claims['azp'] ?? ''))) throw new WaizWebError('AUDIENCE', 'This Google sign-in was made for another site.', 401);
    $exp = (int) ($claims['exp'] ?? 0); $iat = (int) ($claims['iat'] ?? 0);
    if ($exp <= 0 || $exp < $now - WAIZ_WEB_CLOCK_SKEW) throw new WaizWebError('TOKEN_EXPIRED', 'The Google sign-in expired. Sign in again.', 401);
    if ($iat <= 0 || $iat > $now + WAIZ_WEB_CLOCK_SKEW || $exp - $iat > 86400) throw new WaizWebError('TOKEN_INVALID', 'The Google sign-in could not be verified.', 401);
    if ($nonce === '' || !hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) throw new WaizWebError('NONCE_INVALID', 'This sign-in was not started on this page. Start again.', 401);
    $sub = (string) ($claims['sub'] ?? '');
    if ($sub === '' || strlen($sub) > 255) throw new WaizWebError('TOKEN_INVALID', 'The Google sign-in could not be verified.', 401);
    $email = strtolower(trim((string) ($claims['email'] ?? '')));
    $verified = ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true';
    return ['issuer' => WAIZ_WEB_GOOGLE_ISSUER, 'subject' => $sub, 'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ? mb_substr($email, 0, 190) : '',
            'email_verified' => $verified, 'name' => mb_substr(trim((string) ($claims['name'] ?? '')), 0, 120)];
}

// ------------------------------------------------------------------------------------------------------------- sessions

/** Starts the browser half of a Google sign-in: a state value for the cookie and the nonce for the Google button. */
function waizWebBeginGoogle(string $app, ?string $state = null): array
{
    $state ??= waizWebRandom();
    return ['state' => $state, 'nonce' => waizWebIssueNonce('google', $app, $state)];
}

/**
 * Finishes a Google sign-in. Consumes the nonce bound to this browser's state cookie, verifies the token, finds or
 * creates the principal by issuer + subject only, and opens a session. Returns the session (with raw token and CSRF
 * secret to hand to the browser once) and the app mapping, if any.
 */
function waizWebSignInGoogle(string $app, string $credential, string $nonce, string $state): array
{
    if (!in_array($app, WAIZ_WEB_APPS, true)) throw new WaizWebError('NOT_FOUND', 'Unknown site.', 404);
    waizWebConsumeNonce($nonce, 'google', $app, $state);
    $id = waizWebVerifyGoogleIdToken($credential, $nonce);
    $db = waizWebDb();
    $principal = waizWebTx($db, static function () use ($db, $id, $app): array {
        $now = waizWebNow();
        // INSERT IGNORE + locking read: two first sign-ins at once converge on one principal.
        $db->prepare('INSERT IGNORE INTO waiz_web_principals (issuer, subject, email, email_verified, name, created_at, last_login_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
           ->execute([$id['issuer'], $id['subject'], $id['email'] ?: null, $id['email_verified'] ? 1 : 0, $id['name'] ?: null, $now, $now]);
        $q = $db->prepare('SELECT * FROM waiz_web_principals WHERE issuer = ? AND subject = ? FOR UPDATE');
        $q->execute([$id['issuer'], $id['subject']]);
        $p = $q->fetch(PDO::FETCH_ASSOC);
        if (($p['status'] ?? '') !== 'active') throw new WaizWebError('ACCOUNT_RESTRICTED', 'This account cannot sign in. Contact support.', 403);
        $db->prepare('UPDATE waiz_web_principals SET email = ?, email_verified = ?, name = COALESCE(?, name), last_login_at = ? WHERE id = ?')
           ->execute([$id['email'] ?: $p['email'], $id['email_verified'] ? 1 : 0, $id['name'] ?: null, $now, (int) $p['id']]);
        waizWebAudit($db, (int) $p['id'], $app, 'sign-in', ['issuer' => $id['issuer']]);
        return $p;
    });
    $session = waizWebCreateSession((int) $principal['id'], $app);
    return ['session' => $session, 'principal_id' => (int) $principal['id'], 'player' => waizWebPlayer((int) $principal['id'], $app)];
}

/** A new session: raw token and CSRF secret are returned once and stored only as hashes. */
function waizWebCreateSession(int $principalId, string $app, ?int $authAt = null, ?array $from = null): array
{
    $token = waizWebRandom();
    $hash = waizWebHash($token);
    $now = waizWebNow();
    // A rotation keeps the sign-in's CSRF secret, absolute expiry, sign-in time and family (one logout ends them all).
    $csrf = $from['csrf'] ?? waizWebRandom();
    $expiresAt = isset($from['expires_at']) ? (int) $from['expires_at'] : $now + WAIZ_WEB_SESSION_TTL;
    $family = $from['family'] ?? $hash;
    waizWebDb()->prepare('INSERT INTO waiz_web_sessions (token_hash, principal_id, app, csrf, created_at, expires_at, last_seen_at, auth_at, rotated_from, family) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$hash, $principalId, $app, $csrf, $now, $expiresAt, $now, $authAt ?? $now, $from['token_hash'] ?? null, $family]);
    return ['token' => $token, 'token_hash' => $hash, 'family' => $family, 'csrf' => $csrf, 'principal_id' => $principalId, 'app' => $app, 'expires_at' => $expiresAt, 'auth_at' => $authAt ?? $now];
}

/**
 * The session a request carries, or null. A session older than an hour is rotated: the caller must send the new
 * cookie ('rotated' => new token) — the old token stops working at once.
 */
function waizWebSession(string $app, string $token): ?array
{
    if ($token === '' || strlen($token) > 100) return null;
    $db = waizWebDb();
    $now = waizWebNow();
    $q = $db->prepare('SELECT s.*, p.status FROM waiz_web_sessions s JOIN waiz_web_principals p ON p.id = s.principal_id WHERE s.token_hash = ? AND s.app = ?');
    $q->execute([waizWebHash($token), $app]);
    $s = $q->fetch(PDO::FETCH_ASSOC);
    if (!$s || $s['status'] !== 'active' || (int) $s['expires_at'] < $now || (int) $s['last_seen_at'] < $now - WAIZ_WEB_SESSION_IDLE) return null;
    if ($s['revoked_at'] !== null) {
        // Two tabs sent the same token as it rotated: the other answer already set the new cookie in this browser.
        // Accept the old token for a few seconds as its successor (no new token), never after a logout or revocation.
        if ((int) $s['revoked_at'] < $now - WAIZ_WEB_ROTATE_GRACE) return null;
        $q = $db->prepare('SELECT * FROM waiz_web_sessions WHERE rotated_from = ? AND revoked_at IS NULL');
        $q->execute([$s['token_hash']]);
        $next = $q->fetch(PDO::FETCH_ASSOC);
        if (!$next) return null;
        return ['token_hash' => $next['token_hash'], 'family' => $next['family'], 'principal_id' => (int) $next['principal_id'], 'app' => $app, 'csrf' => $next['csrf'],
                'auth_at' => (int) $next['auth_at'], 'expires_at' => (int) $next['expires_at'], 'rotated' => null];
    }
    $out = ['token_hash' => $s['token_hash'], 'family' => $s['family'], 'principal_id' => (int) $s['principal_id'], 'app' => $app, 'csrf' => $s['csrf'],
            'auth_at' => (int) $s['auth_at'], 'expires_at' => (int) $s['expires_at'], 'rotated' => null];
    if ((int) $s['created_at'] < $now - WAIZ_WEB_ROTATE_AFTER) {
        // Rotate once: only the request that revokes the old row issues the successor (same CSRF secret and expiry).
        $r = $db->prepare('UPDATE waiz_web_sessions SET revoked_at = ? WHERE token_hash = ? AND revoked_at IS NULL');
        $r->execute([$now, $s['token_hash']]);
        if ($r->rowCount() !== 1) return waizWebSession($app, $token);
        $new = waizWebCreateSession((int) $s['principal_id'], $app, (int) $s['auth_at'], $s);
        return ['token_hash' => $new['token_hash'], 'rotated' => $new['token']] + $out;
    }
    $db->prepare('UPDATE waiz_web_sessions SET last_seen_at = ? WHERE token_hash = ?')->execute([$now, $s['token_hash']]);
    return $out;
}

/** Writes need the session's CSRF secret in a header (never in a cookie the page can be tricked into sending). */
function waizWebCheckCsrf(array $session, string $header): void
{
    if ($header === '' || !hash_equals((string) $session['csrf'], $header)) {
        throw new WaizWebError('CSRF', 'Your session needs a refresh. Reload the page and try again.', 403);
    }
}

function waizWebRequireRecentAuth(array $session): void
{
    if ((int) $session['auth_at'] < waizWebNow() - WAIZ_WEB_RECENT_AUTH) {
        throw new WaizWebError('REAUTH_REQUIRED', 'For your security, sign in with Google again before changing linked accounts.', 401);
    }
}

function waizWebLogout(array $session): void
{
    $now = waizWebNow();
    // The whole family (earlier and later rotations), with expiry in the past so no grace window revives a token.
    waizWebDb()->prepare('UPDATE waiz_web_sessions SET revoked_at = COALESCE(revoked_at, ?), expires_at = LEAST(expires_at, ?) WHERE family = ?')
        ->execute([$now, $now - 1, (string) $session['family']]);
}

/** Ends every session of a person except one family (the browser making the change), on every host. */
function waizWebRevokeOthers(int $principalId, ?string $keepFamily = null): int
{
    $now = waizWebNow();
    $q = waizWebDb()->prepare('UPDATE waiz_web_sessions SET revoked_at = COALESCE(revoked_at, ?), expires_at = LEAST(expires_at, ?) WHERE principal_id = ? AND family <> ? AND expires_at >= ?');
    $q->execute([$now, $now - 1, $principalId, $keepFamily ?? '', $now]);
    return $q->rowCount();
}

/** Cookie attributes for the session: host-only, Secure, HttpOnly, SameSite=Lax. */
function waizWebCookie(string $name, string $value, int $expires): array
{
    return [$name, $value, ['expires' => $expires, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']];
}

// -------------------------------------------------------------------------------------------------------- app players

/** The player this person has in $app: ['player_id','origin','telegram_id'] or null. */
function waizWebPlayer(int $principalId, string $app, bool $lock = false): ?array
{
    $q = waizWebDb()->prepare('SELECT player_id, origin, telegram_id, linked_at FROM waiz_web_players WHERE principal_id = ? AND app = ?' . ($lock ? ' FOR UPDATE' : ''));
    $q->execute([$principalId, $app]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return $r ? ['player_id' => (int) $r['player_id'], 'origin' => (string) $r['origin'], 'telegram_id' => $r['telegram_id'] !== null ? (int) $r['telegram_id'] : null] : null;
}

/** Locks the person's row: every change of their mappings runs under it, so retries and two tabs converge. */
function waizWebLockPrincipal(PDO $db, int $principalId): array
{
    $q = $db->prepare('SELECT * FROM waiz_web_principals WHERE id = ? FOR UPDATE');
    $q->execute([$principalId]);
    $p = $q->fetch(PDO::FETCH_ASSOC);
    if (!$p || $p['status'] !== 'active') throw new WaizWebError('ACCOUNT_RESTRICTED', 'This account cannot continue. Contact support.', 403);
    return $p;
}

/**
 * "Start in browser": the person's own new player in $app, created once. $adapter->createBrowserPlayer() must be
 * idempotent per principal (it is keyed by the principal in the app's database), so a crash between the two databases
 * and a retry still end with exactly one player.
 */
function waizWebStartInBrowser(array $session, WaizWebAdapter $adapter): array
{
    $db = waizWebDb();
    $app = $adapter->app();
    return waizWebTx($db, static function () use ($db, $session, $adapter, $app): array {
        $p = waizWebLockPrincipal($db, (int) $session['principal_id']);
        if ($have = waizWebPlayer((int) $p['id'], $app, true)) return $have + ['created' => false];
        $player = $adapter->createBrowserPlayer((int) $p['id'], (string) ($p['name'] ?? ''));
        $db->prepare('INSERT INTO waiz_web_players (principal_id, app, player_id, origin, created_at) VALUES (?, ?, ?, ?, ?)')
           ->execute([(int) $p['id'], $app, $player, 'browser', waizWebNow()]);
        waizWebAudit($db, (int) $p['id'], $app, 'start-in-browser', ['player' => $player]);
        return ['player_id' => $player, 'origin' => 'browser', 'telegram_id' => null, 'created' => true];
    });
}

// ----------------------------------------------------------------------------------------------------- Telegram links

/** "@ab•••yz" or "ID •••123": enough for the owner to recognise, not enough to identify anyone. */
function waizWebMaskTelegram(array $tg): string
{
    $u = (string) ($tg['username'] ?? '');
    if ($u !== '') return '@' . mb_substr($u, 0, 2) . '•••' . (mb_strlen($u) > 4 ? mb_substr($u, -2) : '');
    return 'ID •••' . substr((string) ($tg['telegram_id'] ?? ''), -3);
}

/** "a•••@gmail.com" for the confirmation inside Telegram. */
/** The verified Google email of a principal ('' if none), for masked display only. */
function waizWebPrincipalEmail(int $principalId): string
{
    $st = waizWebDb()->prepare('SELECT email FROM waiz_web_principals WHERE id = ?');
    $st->execute([$principalId]);
    return (string) ($st->fetchColumn() ?: '');
}

function waizWebMaskEmail(string $email): string
{
    if (!str_contains($email, '@')) return 'your Google account';
    [$l, $d] = explode('@', $email, 2);
    return mb_substr($l, 0, 1) . '•••@' . $d;
}

/**
 * Telegram linking — a single-use server challenge through the site's dedicated login bot (never an earning bot):
 *  1. waizWebLinkStart(): this browser session (recently signed in) gets a challenge and a t.me deep link.
 *  2. The person opens it in Telegram. The bot's webhook (waizWebLoginBotUpdate) receives /start with the challenge
 *     from their account and asks, inside Telegram, "Connect this Telegram account to a•••@gmail.com on <site>?".
 *  3. Pressing "Yes, connect" there records their verified Telegram ID on the challenge.
 *  4. The browser (waizWebLinkProve, polling) sees the confirmation, uses the challenge up and shows the masked
 *     account; waizWebLinkConfirm() is the second, explicit confirmation in the browser.
 * The Telegram ID only ever comes from Telegram's own update, never from the browser.
 */
function waizWebLinkStart(array $session, string $app, string $botName): array
{
    waizWebRequireRecentAuth($session);
    $raw = waizWebIssueNonce('tg-link', $app, $session['family'], ['stage' => 'waiting', 'principal' => $session['principal_id']], 600);
    return ['challenge' => $raw, 'url' => 'https://t.me/' . rawurlencode($botName) . '?start=L' . $raw, 'expires_in' => 600];
}

/** The challenge row (locked), or null. */
function waizWebChallenge(PDO $db, string $hash, string $app): ?array
{
    $q = $db->prepare("SELECT * FROM waiz_web_nonces WHERE nonce_hash = ? AND purpose = 'tg-link' AND app = ? FOR UPDATE");
    $q->execute([$hash, $app]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r) return null;
    $r['data'] = json_decode((string) ($r['payload'] ?? '{}'), true) ?: [];
    return $r;
}

/**
 * The login bot's webhook update (already authenticated by its secret header). $send(method, params) calls the Bot API.
 * Returns what happened, for logs and tests. Unknown updates are ignored.
 */
function waizWebLoginBotUpdate(string $app, array $update, callable $send): string
{
    $db = waizWebDb();
    $now = waizWebNow();
    $siteName = ['learnify' => 'Learnify', 'hearnify' => 'Hearnify', 'paldearn' => 'Pald Earn'][$app] ?? $app;
    $msg = $update['message'] ?? null;
    if (is_array($msg)) {
        $from = (array) ($msg['from'] ?? []);
        $chat = (array) ($msg['chat'] ?? []);
        if (($chat['type'] ?? '') !== 'private' || !empty($from['is_bot'])) return 'ignored';
        $tgId = (int) ($from['id'] ?? 0);
        if (!preg_match('/^\/start L([A-Za-z0-9_-]{43})$/D', trim((string) ($msg['text'] ?? '')), $m) || $tgId <= 0) {
            $send('sendMessage', ['chat_id' => $tgId, 'text' => 'This bot only confirms sign-ins started on ' . $siteName . '\'s website. Start from "Connect Telegram" there.']);
            return 'no-challenge';
        }
        $hash = waizWebHash($m[1]);
        $out = waizWebTx($db, static function () use ($db, $hash, $app, $now, $tgId, $from): array {
            $c = waizWebChallenge($db, $hash, $app);
            if (!$c || $c['used_at'] !== null || (int) $c['expires_at'] < $now || !in_array($c['data']['stage'] ?? '', ['waiting', 'asked'], true)) return ['expired'];
            if (($c['data']['stage'] ?? '') === 'asked' && (int) ($c['data']['telegram_id'] ?? 0) !== $tgId) return ['taken'];
            $p = $db->prepare('SELECT email FROM waiz_web_principals WHERE id = ?');
            $p->execute([(int) ($c['data']['principal'] ?? 0)]);
            $data = ['stage' => 'asked', 'principal' => (int) ($c['data']['principal'] ?? 0), 'telegram_id' => $tgId,
                     'username' => mb_substr((string) ($from['username'] ?? ''), 0, 64), 'asked_at' => $now];
            $db->prepare('UPDATE waiz_web_nonces SET payload = ? WHERE nonce_hash = ?')->execute([json_encode($data), $hash]);
            return ['ask', waizWebMaskEmail((string) $p->fetchColumn())];
        });
        if ($out[0] !== 'ask') {
            $send('sendMessage', ['chat_id' => $tgId, 'text' => $out[0] === 'expired' ? 'This link expired. Start again from "Connect Telegram" on ' . $siteName . '\'s website.' : 'This link belongs to another Telegram account.']);
            return $out[0];
        }
        $key = substr($hash, 0, 32);
        $send('sendMessage', ['chat_id' => $tgId, 'text' => 'Connect this Telegram account to ' . $out[1] . ' on ' . $siteName . '\'s website?' . "\n\n" .
            'Only continue if you started this yourself, just now. Your ' . $siteName . ' player will then open with that Google account too.',
            'reply_markup' => ['inline_keyboard' => [[['text' => 'Yes, connect', 'callback_data' => 'wzl:y:' . $key], ['text' => 'No', 'callback_data' => 'wzl:n:' . $key]]]]]);
        return 'asked';
    }
    $cb = $update['callback_query'] ?? null;
    if (is_array($cb) && preg_match('/^wzl:([yn]):([a-f0-9]{32})$/D', (string) ($cb['data'] ?? ''), $m)) {
        $tgId = (int) ($cb['from']['id'] ?? 0);
        $q = $db->prepare("SELECT nonce_hash FROM waiz_web_nonces WHERE purpose = 'tg-link' AND app = ? AND nonce_hash LIKE ? AND used_at IS NULL AND expires_at >= ?");
        $q->execute([$app, $m[2] . '%', $now]);
        $hash = (string) ($q->fetchColumn() ?: '');
        $result = $hash === '' ? 'expired' : waizWebTx($db, static function () use ($db, $hash, $app, $now, $tgId, $m): string {
            $c = waizWebChallenge($db, $hash, $app);
            if (!$c || $c['used_at'] !== null || ($c['data']['stage'] ?? '') !== 'asked') return 'expired';
            if ((int) ($c['data']['telegram_id'] ?? 0) !== $tgId) return 'taken';
            $c['data']['stage'] = $m[1] === 'y' ? 'confirmed' : 'declined';
            $c['data']['answered_at'] = $now;
            $db->prepare('UPDATE waiz_web_nonces SET payload = ? WHERE nonce_hash = ?')->execute([json_encode($c['data']), $hash]);
            return $c['data']['stage'];
        });
        $send('answerCallbackQuery', ['callback_query_id' => (string) ($cb['id'] ?? ''), 'text' => match ($result) {
            'confirmed' => 'Confirmed. Return to your browser to finish.', 'declined' => 'Cancelled. Nothing was connected.',
            'taken' => 'This confirmation belongs to another Telegram account.', default => 'This link expired.'}]);
        if (in_array($result, ['confirmed', 'declined'], true) && isset($cb['message']['chat']['id'], $cb['message']['message_id'])) {
            $send('editMessageText', ['chat_id' => $cb['message']['chat']['id'], 'message_id' => $cb['message']['message_id'],
                'text' => $result === 'confirmed' ? 'Confirmed. Return to your browser to finish connecting.' : 'Cancelled. Nothing was connected.']);
        }
        return $result;
    }
    return 'ignored';
}

/**
 * The browser asks how its challenge is doing. Until Telegram confirmed: its stage. Once confirmed: the challenge is
 * used up, and the browser gets the masked account and a single-use token for the final confirmation (step 3).
 */
function waizWebLinkProve(array $session, WaizWebAdapter $adapter, string $challenge): array
{
    $app = $adapter->app();
    waizWebRequireRecentAuth($session);
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/D', $challenge)) throw new WaizWebError('NONCE_INVALID', 'This step expired. Start again.', 400);
    $db = waizWebDb();
    $now = waizWebNow();
    $hash = waizWebHash($challenge);
    $tg = waizWebTx($db, static function () use ($db, $hash, $app, $session, $now): array {
        $c = waizWebChallenge($db, $hash, $app);
        if (!$c || !hash_equals($c['bind_hash'], waizWebHash($session['family'])) || $c['used_at'] !== null || (int) $c['expires_at'] < $now) {
            throw new WaizWebError('NONCE_INVALID', 'This step expired or was already used. Start again.', 400);
        }
        $stage = (string) ($c['data']['stage'] ?? 'waiting');
        if ($stage !== 'confirmed') return ['stage' => $stage];
        $db->prepare('UPDATE waiz_web_nonces SET used_at = ? WHERE nonce_hash = ? AND used_at IS NULL')->execute([$now, $hash]);
        return ['stage' => 'confirmed', 'telegram_id' => (int) $c['data']['telegram_id'], 'username' => (string) ($c['data']['username'] ?? '')];
    });
    if ($tg['stage'] !== 'confirmed') return ['stage' => $tg['stage']];
    $player = $adapter->findTelegramPlayer($tg['telegram_id']);
    $confirm = waizWebIssueNonce('tg-confirm', $app, $session['family'], ['telegram_id' => $tg['telegram_id']], 300);
    return ['stage' => 'confirmed', 'confirm' => $confirm, 'preview' => ['telegram' => waizWebMaskTelegram($tg), 'has_player' => $player !== null,
            'player' => $player !== null ? $adapter->summary($player) : null]];
}

/**
 * Step 3: the explicit confirmation. Under the person's row lock:
 *   • no mapping yet, Telegram player exists        → link to the existing player (origin 'telegram');
 *   • no mapping yet, no Telegram player            → refused: nothing to connect (start in browser instead);
 *   • browser player, Telegram has no player        → the Telegram account is attached to the browser player;
 *   • browser player empty, Telegram player exists  → use the Telegram player; the empty browser row stays;
 *   • browser player with progress, Telegram player → a reconciliation case for staff; nothing merged or moved;
 *   • already linked to this Telegram account        → same answer again (idempotent);
 *   • linked to another Telegram account, or that account belongs to someone else → refused.
 * Every other session of the person ends afterwards.
 */
function waizWebLinkConfirm(array $session, WaizWebAdapter $adapter, string $confirmNonce): array
{
    $app = $adapter->app();
    waizWebRequireRecentAuth($session);
    $tgId = (int) (waizWebConsumeNonce($confirmNonce, 'tg-confirm', $app, $session['family'])['telegram_id'] ?? 0);
    if ($tgId <= 0) throw new WaizWebError('NONCE_INVALID', 'This step expired. Start again.', 400);
    $db = waizWebDb();
    try {
        $out = waizWebLinkDecide($db, $session, $adapter, $app, $tgId);
    } catch (PDOException $e) {
        // Two people confirming the same Telegram account at the same instant: the unique keys let one through.
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) throw new WaizWebError('TELEGRAM_TAKEN', 'This Telegram account is already connected to another Google account.', 409);
        throw $e;
    }
    if ($out['changed']) waizWebRevokeOthers((int) $session['principal_id'], (string) $session['family']);
    return $out;
}

/** The decision of waizWebLinkConfirm(), under the person's row lock (see there). */
function waizWebLinkDecide(PDO $db, array $session, WaizWebAdapter $adapter, string $app, int $tgId): array
{
    return waizWebTx($db, static function () use ($db, $session, $adapter, $app, $tgId): array {
        $p = waizWebLockPrincipal($db, (int) $session['principal_id']);
        $pid = (int) $p['id'];
        $owner = $db->prepare('SELECT principal_id FROM waiz_web_players WHERE app = ? AND telegram_id = ? FOR UPDATE');
        $owner->execute([$app, $tgId]);
        $ownerId = $owner->fetchColumn();
        $mine = waizWebPlayer($pid, $app, true);
        if ($ownerId !== false && (int) $ownerId !== $pid) throw new WaizWebError('TELEGRAM_TAKEN', 'This Telegram account is already connected to another Google account.', 409);
        if ($mine && $mine['telegram_id'] === $tgId) return ['state' => 'linked', 'player_id' => $mine['player_id'], 'changed' => false];
        if ($mine && $mine['telegram_id'] !== null) throw new WaizWebError('ALREADY_LINKED', 'A different Telegram account is already connected. Contact support to change it.', 409);
        $tgPlayer = $adapter->findTelegramPlayer($tgId);
        if ($tgPlayer !== null) {
            $taken = $db->prepare('SELECT principal_id FROM waiz_web_players WHERE app = ? AND player_id = ? FOR UPDATE');
            $taken->execute([$app, $tgPlayer]);
            $t = $taken->fetchColumn();
            if ($t !== false && (int) $t !== $pid) throw new WaizWebError('TELEGRAM_TAKEN', 'This Telegram account is already connected to another Google account.', 409);
        }
        $now = waizWebNow();
        if (!$mine) {
            if ($tgPlayer === null) throw new WaizWebError('NO_TELEGRAM_PLAYER', 'This Telegram account has not played here yet. Choose "Start in browser" instead.', 409);
            $db->prepare('INSERT INTO waiz_web_players (principal_id, app, player_id, origin, telegram_id, linked_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
               ->execute([$pid, $app, $tgPlayer, 'telegram', $tgId, $now, $now]);
            waizWebAudit($db, $pid, $app, 'link-telegram', ['player' => $tgPlayer]);
            return ['state' => 'linked', 'player_id' => $tgPlayer, 'changed' => true];
        }
        $browser = $mine['player_id'];
        if ($tgPlayer === null) {
            $adapter->attachTelegram($browser, $tgId);   // refuses if the app already has a player for that Telegram ID
            $db->prepare('UPDATE waiz_web_players SET telegram_id = ?, linked_at = ? WHERE principal_id = ? AND app = ?')->execute([$tgId, $now, $pid, $app]);
            waizWebAudit($db, $pid, $app, 'attach-telegram', ['player' => $browser]);
            return ['state' => 'linked', 'player_id' => $browser, 'changed' => true];
        }
        if ($tgPlayer === $browser) {
            // The app already carries this Telegram ID on the browser player (an earlier attempt stopped half-way).
            $db->prepare('UPDATE waiz_web_players SET telegram_id = ?, linked_at = ? WHERE principal_id = ? AND app = ?')->execute([$tgId, $now, $pid, $app]);
            waizWebAudit($db, $pid, $app, 'attach-telegram', ['player' => $browser, 'resumed' => true]);
            return ['state' => 'linked', 'player_id' => $browser, 'changed' => true];
        }
        if ($adapter->hasProgress($browser)) {
            // The Telegram ID already belongs to another player in this app. It is never moved automatically:
            // staff decide (both profiles stay as they are, nothing is summed or merged, no bonus is paid twice).
            $open = $db->prepare("SELECT id FROM waiz_web_reconcile WHERE principal_id = ? AND app = ? AND telegram_id = ? AND status = 'open'");
            $open->execute([$pid, $app, $tgId]);
            if (!$open->fetchColumn()) {
                $note = $adapter->hasProgress($tgPlayer) ? 'Both the browser profile and the Telegram profile have progress. Nothing was merged.'
                                                         : 'The browser profile has progress; the Telegram profile is empty. Moving the Telegram sign-in needs staff review.';
                $db->prepare('INSERT INTO waiz_web_reconcile (principal_id, app, browser_player_id, telegram_player_id, telegram_id, note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
                   ->execute([$pid, $app, $browser, $tgPlayer, $tgId, $note, $now]);
                waizWebAudit($db, $pid, $app, 'link-review', ['browser' => $browser, 'telegram' => $tgPlayer]);
            }
            return ['state' => 'review', 'player_id' => $browser, 'changed' => false];
        }
        // The browser profile is empty (no balance, history, invites or rewards): use the Telegram player. The empty
        // browser row stays in the app untouched; the audit names it.
        $db->prepare('UPDATE waiz_web_players SET player_id = ?, origin = ?, telegram_id = ?, linked_at = ? WHERE principal_id = ? AND app = ?')
           ->execute([$tgPlayer, 'telegram', $tgId, $now, $pid, $app]);
        waizWebAudit($db, $pid, $app, 'link-telegram', ['player' => $tgPlayer, 'unused_browser_player' => $browser]);
        return ['state' => 'linked', 'player_id' => $tgPlayer, 'changed' => true];
    });
}

/**
 * Disconnects the web sign-in from a Telegram player. Only for players that began on Telegram: they keep Telegram as
 * their way in. A player that began in the browser keeps its link (removing it is a support decision).
 */
function waizWebUnlink(array $session, string $app): array
{
    waizWebRequireRecentAuth($session);
    $db = waizWebDb();
    $out = waizWebTx($db, static function () use ($db, $session, $app): array {
        $p = waizWebLockPrincipal($db, (int) $session['principal_id']);
        $mine = waizWebPlayer((int) $p['id'], $app, true);
        if (!$mine) return ['state' => 'none', 'changed' => false];
        if ($mine['origin'] !== 'telegram') throw new WaizWebError('LAST_METHOD', 'This account started in the browser, so its Telegram connection stays. Contact support to change it.', 409);
        $db->prepare('DELETE FROM waiz_web_players WHERE principal_id = ? AND app = ?')->execute([(int) $p['id'], $app]);
        waizWebAudit($db, (int) $p['id'], $app, 'unlink-telegram', ['player' => $mine['player_id']]);
        return ['state' => 'unlinked', 'changed' => true];
    });
    if ($out['changed']) waizWebRevokeOthers((int) $session['principal_id'], (string) $session['family']);
    return $out;
}

/**
 * "Connect Telegram" with the Telegram Login Widget of the app's OWN bot (https://core.telegram.org/widgets/login).
 * Telegram signs the person's account with the bot token: hash = HMAC-SHA256(data-check-string, SHA256(token)). The data
 * is accepted once (its hash is burned as a nonce), only within 10 minutes of Telegram's auth_date, and only for a
 * recently signed-in browser session; the Telegram ID then goes through the same explicit confirmation as the
 * login-bot flow (waizWebLinkConfirm). The browser never chooses an ID: a forged one fails the signature.
 */
function waizWebTelegramWidgetProve(array $session, WaizWebAdapter $adapter, array $auth, string $botToken, ?int $now = null): array
{
    $app = $adapter->app();
    waizWebRequireRecentAuth($session);
    $now ??= waizWebNow();
    if (!preg_match('/^\d+:[A-Za-z0-9_-]{30,100}$/D', $botToken)) throw new WaizWebError('NOT_CONFIGURED', 'Telegram linking is not set up for this site yet.', 503);
    // Every field Telegram sent takes part in the signature (sorted), so none may be dropped or added here.
    $fields = [];
    foreach ($auth as $k => $v) {
        if (!is_string($k) || !preg_match('/^[a-z_]{1,32}$/D', $k) || count($fields) > 12) throw new WaizWebError('TELEGRAM_INVALID', 'The Telegram confirmation could not be verified. Try again.', 401);
        if (is_bool($v)) $v = $v ? 'true' : 'false';
        if (!is_string($v) && !is_int($v)) throw new WaizWebError('TELEGRAM_INVALID', 'The Telegram confirmation could not be verified. Try again.', 401);
        $fields[$k] = (string) $v;
    }
    $hash = strtolower($fields['hash'] ?? '');
    unset($fields['hash']);
    if (!preg_match('/^[a-f0-9]{64}$/D', $hash) || !preg_match('/^[1-9]\d{0,15}$/D', $fields['id'] ?? '') || !preg_match('/^\d{9,11}$/D', $fields['auth_date'] ?? '')) {
        throw new WaizWebError('TELEGRAM_INVALID', 'The Telegram confirmation could not be verified. Try again.', 401);
    }
    ksort($fields);
    $check = implode("\n", array_map(static fn($k, $v) => $k . '=' . $v, array_keys($fields), $fields));
    if (!hash_equals(hash_hmac('sha256', $check, hash('sha256', $botToken, true)), $hash)) throw new WaizWebError('TELEGRAM_INVALID', 'The Telegram confirmation could not be verified. Try again.', 401);
    $age = $now - (int) $fields['auth_date'];
    if ($age > 600 || $age < -60) throw new WaizWebError('TELEGRAM_EXPIRED', 'That Telegram confirmation is too old. Press the Telegram button again.', 401);
    try {
        waizWebDb()->prepare('INSERT INTO waiz_web_nonces (nonce_hash, purpose, app, bind_hash, created_at, expires_at, used_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([waizWebHash('tg-widget:' . $hash), 'tg-widget', $app, waizWebHash($session['family']), $now, $now + 900, $now]);
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) throw new WaizWebError('NONCE_INVALID', 'This Telegram confirmation was already used. Press the Telegram button again.', 400);
        throw $e;
    }
    $tgId = (int) $fields['id'];
    $player = $adapter->findTelegramPlayer($tgId);
    $confirm = waizWebIssueNonce('tg-confirm', $app, $session['family'], ['telegram_id' => $tgId], 300);
    return ['stage' => 'confirmed', 'confirm' => $confirm, 'preview' => ['telegram' => waizWebMaskTelegram(['username' => $fields['username'] ?? '', 'telegram_id' => $tgId]),
            'has_player' => $player !== null, 'player' => $player !== null ? $adapter->summary($player) : null]];
}

/** What each app supplies (its own database, its own rules). */
interface WaizWebAdapter
{
    public function app(): string;
    /** Creates (once per principal) a player with no Telegram account. Returns its ID. */
    public function createBrowserPlayer(int $principalId, string $displayName): int;
    /** The app's player for a verified Telegram ID, or null. */
    public function findTelegramPlayer(int $telegramId): ?int;
    /** Records a verified Telegram ID on a browser player. Must refuse if another player already has it. */
    public function attachTelegram(int $playerId, int $telegramId): void;
    /** Any balance, history, invites or rewards (so a link never discards it). */
    public function hasProgress(int $playerId): bool;
    /** A short, non-sensitive description for the confirmation screen. */
    public function summary(int $playerId): array;
}

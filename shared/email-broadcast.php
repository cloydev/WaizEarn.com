<?php
declare(strict_types=1);
/**
 * Email Broadcast (owner, 2026-11-26) — Announcements › Email sends one message to every WaizEarn account that has an
 * email address ("Send to all email in database").
 *
 * How a campaign travels
 *   1. The admin writes subject, preview text, heading and message (optional image and button), sees it as a phone and
 *      a desktop inbox would, and sends a test to themselves.
 *   2. "Send to everyone" snapshots the audience into waiz_email_queue — one row per address: active accounts only,
 *      de-duplicated (case-insensitive), invalid and unsubscribed addresses left out.
 *   3. The worker (telegram_schedule.php every minute, and the dashboard while its page is open — never both at once:
 *      GET_LOCK) sends a few at a time over ONE authenticated SMTP session, inside the per-minute and per-day limits.
 *   4. Every address ends as sent, failed (with the mail server's own reason) or skipped (unsubscribed / invalid).
 *
 * Accuracy rules
 *   - A row is claimed before it is sent and marked sent only after the server's 250. A send cut off after the message
 *     left is marked failed ("may have arrived"), never retried by itself, so nobody gets it twice.
 *   - Trouble of the whole server (login refused, sender refused, connection down, sending limit reached) never fails
 *     recipients: sending waits or pauses with the reason and continues from where it stopped.
 *   - Only a recipient's own permanent refusal (e.g. 550 unknown mailbox) fails that recipient; temporary refusals are
 *     retried up to WAIZ_EMAIL_MAX_ATTEMPTS times.
 *   - Every email carries a one-click unsubscribe link and the List-Unsubscribe headers (RFC 8058).
 *
 * Mail server: protected/config.local.php WAIZ_SMTP_* (the server the site's verification emails use) when set,
 * otherwise the server saved in the dashboard (its password stored encrypted).
 * A local copy (Windows / localhost) never connects to a real mail server: every message is written as an .eml file to
 * protected/email-outbox-local/. WAIZ_EMAIL_ALLOW_LOCAL_SEND = true overrides; tests use WAIZ_EMAIL_SMTP_OVERRIDE.
 */

if (!function_exists('getDB')) require_once dirname(__DIR__) . '/functions.php';

const WAIZ_EMAIL_SUBJECT_MAX = 150;
const WAIZ_EMAIL_HEADING_MAX = 150;
const WAIZ_EMAIL_PREHEADER_MAX = 150;
const WAIZ_EMAIL_BODY_MAX = 8000;
const WAIZ_EMAIL_BUTTON_MAX = 40;
const WAIZ_EMAIL_MAX_ATTEMPTS = 3;
const WAIZ_EMAIL_STALE_SECONDS = 600;
const WAIZ_EMAIL_TIMEOUT = 15;

function waizEmailEsc(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/* ================================================================== schema */

function waizEmailSchema(?PDO $db = null): void
{
    static $done = [];
    $db = $db ?: getDB();
    if (isset($done[spl_object_id($db)])) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_email_campaigns (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        nonce VARCHAR(40) NULL,
        subject VARCHAR(200) NOT NULL,
        preheader VARCHAR(200) NOT NULL DEFAULT '',
        heading VARCHAR(200) NOT NULL DEFAULT '',
        body MEDIUMTEXT NOT NULL,
        image_url VARCHAR(500) NOT NULL DEFAULT '',
        button_text VARCHAR(80) NOT NULL DEFAULT '',
        button_url VARCHAR(500) NOT NULL DEFAULT '',
        audience VARCHAR(16) NOT NULL DEFAULT 'all',
        status VARCHAR(16) NOT NULL DEFAULT 'sending',
        total INT UNSIGNED NOT NULL DEFAULT 0,
        sent INT UNSIGNED NOT NULL DEFAULT 0,
        failed INT UNSIGNED NOT NULL DEFAULT 0,
        skipped INT UNSIGNED NOT NULL DEFAULT 0,
        note VARCHAR(255) NOT NULL DEFAULT '',
        created_by INT NULL,
        created_at INT UNSIGNED NOT NULL DEFAULT 0,
        started_at INT UNSIGNED NOT NULL DEFAULT 0,
        finished_at INT UNSIGNED NOT NULL DEFAULT 0,
        updated_at INT UNSIGNED NOT NULL DEFAULT 0,
        UNIQUE KEY uq_nonce (nonce),
        KEY idx_status (status, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_email_queue (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        campaign_id INT UNSIGNED NOT NULL,
        user_id INT NULL,
        email VARCHAR(190) NOT NULL,
        email_hash CHAR(64) NOT NULL,
        name VARCHAR(80) NOT NULL DEFAULT '',
        status VARCHAR(12) NOT NULL DEFAULT 'pending',
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
        next_at INT UNSIGNED NOT NULL DEFAULT 0,
        locked_at INT UNSIGNED NOT NULL DEFAULT 0,
        sent_at INT UNSIGNED NOT NULL DEFAULT 0,
        error VARCHAR(255) NOT NULL DEFAULT '',
        UNIQUE KEY uq_campaign_email (campaign_id, email_hash),
        KEY idx_pick (campaign_id, status, next_at, id),
        KEY idx_hash (email_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_email_unsubscribes (
        email_hash CHAR(64) NOT NULL PRIMARY KEY,
        email VARCHAR(190) NOT NULL,
        source VARCHAR(16) NOT NULL DEFAULT 'link',
        created_at INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_email_sendlog (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        sent_at INT UNSIGNED NOT NULL,
        kind VARCHAR(10) NOT NULL DEFAULT 'campaign',
        KEY idx_at (sent_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_email_settings (
        k VARCHAR(64) NOT NULL PRIMARY KEY,
        v TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done[spl_object_id($db)] = true;
}

/* ================================================================ settings */

function waizEmailSettingsDefaults(): array
{
    return ['per_minute' => 20, 'per_day' => 1000, 'site_origin' => 'https://waizearn.com', 'from_name' => 'WaizEarn',
            'from_email' => '', 'reply_to' => '', 'smtp_host' => '', 'smtp_port' => 465, 'smtp_secure' => 'ssl',
            'smtp_user' => '', 'smtp_insecure' => 0, 'last_test_to' => ''];
}

/** Every stored row, secrets included — server side only. */
function waizEmailSettingsRaw(): array
{
    waizEmailSchema();
    $rows = getDB()->query('SELECT k, v FROM waiz_email_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    return is_array($rows) ? $rows : [];
}

/** The editable settings (no secrets) + has_password. */
function waizEmailSettings(): array
{
    $raw = waizEmailSettingsRaw();
    $out = [];
    foreach (waizEmailSettingsDefaults() as $k => $def) {
        $v = $raw[$k] ?? null;
        $out[$k] = $v === null ? $def : (is_int($def) ? (int) $v : (string) $v);
    }
    $out['has_password'] = (string) ($raw['smtp_pass'] ?? '') !== '';
    return $out;
}

function waizEmailSettingPut(string $k, string $v): void
{
    waizEmailSchema();
    getDB()->prepare('INSERT INTO waiz_email_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$k, $v]);
}

/** A random key made once per database: signs unsubscribe links and keeps the SMTP password encrypted. */
function waizEmailKey(): string
{
    static $key = null;
    if ($key !== null) return $key;
    $raw = waizEmailSettingsRaw();
    $k = (string) ($raw['secret_key'] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/D', $k)) {
        getDB()->prepare("INSERT IGNORE INTO waiz_email_settings (k, v) VALUES ('secret_key', ?)")->execute([bin2hex(random_bytes(32))]);
        $k = (string) getDB()->query("SELECT v FROM waiz_email_settings WHERE k = 'secret_key'")->fetchColumn();   // a parallel request may have won
    }
    return $key = $k;
}

function waizEmailCipherKey(): string
{
    $relay = defined('WAIZ_MAIL_RELAY_SECRET') ? (string) WAIZ_MAIL_RELAY_SECRET : '';
    return hash('sha256', 'waiz-email-smtp|' . $relay . '|' . waizEmailKey(), true);
}

function waizEmailEncrypt(string $plain): string
{
    if ($plain === '') return '';
    if (function_exists('openssl_encrypt')) {
        $iv = random_bytes(12);
        $tag = '';
        $c = openssl_encrypt($plain, 'aes-256-gcm', waizEmailCipherKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($c !== false) return 'g1:' . base64_encode($iv . $tag . $c);
    }
    return 'p1:' . base64_encode($plain);
}

function waizEmailDecrypt(string $blob): string
{
    if (str_starts_with($blob, 'g1:') && function_exists('openssl_decrypt')) {
        $raw = base64_decode(substr($blob, 3), true);
        if ($raw === false || strlen($raw) < 29) return '';
        $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', waizEmailCipherKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $p === false ? '' : $p;
    }
    if (str_starts_with($blob, 'p1:')) return (string) base64_decode(substr($blob, 3), true);
    return '';
}

/** Saves the dashboard's settings. The password is written only when a new one is typed (or cleared on purpose). */
function waizEmailSaveSettings(array $in): array
{
    $cur = waizEmailSettings();
    $int = static fn($v, int $min, int $max, int $def): int => is_numeric($v) ? max($min, min($max, (int) $v)) : $def;
    $line = static fn($v, int $max): string => mb_substr(trim((string) preg_replace('/[\r\n\t]+/', ' ', (string) $v)), 0, $max);
    $secure = (string) ($in['smtp_secure'] ?? $cur['smtp_secure']);
    $new = [
        'per_minute' => $int($in['per_minute'] ?? $cur['per_minute'], 1, 120, 20),
        'per_day' => $int($in['per_day'] ?? $cur['per_day'], 1, 100000, 1000),
        'from_name' => $line($in['from_name'] ?? $cur['from_name'], 60),
        'from_email' => strtolower($line($in['from_email'] ?? $cur['from_email'], 190)),
        'reply_to' => strtolower($line($in['reply_to'] ?? $cur['reply_to'], 190)),
        'site_origin' => rtrim($line($in['site_origin'] ?? $cur['site_origin'], 120), '/'),
        'smtp_host' => strtolower($line($in['smtp_host'] ?? $cur['smtp_host'], 190)),
        'smtp_port' => $int($in['smtp_port'] ?? $cur['smtp_port'], 1, 65535, 465),
        'smtp_secure' => in_array($secure, ['ssl', 'tls', 'none'], true) ? $secure : 'ssl',
        'smtp_user' => $line($in['smtp_user'] ?? $cur['smtp_user'], 190),
        'smtp_insecure' => !empty($in['smtp_insecure']) ? 1 : 0,
    ];
    if ($new['from_name'] === '') $new['from_name'] = 'WaizEarn';
    $err = [];
    if ($new['from_email'] !== '' && !filter_var($new['from_email'], FILTER_VALIDATE_EMAIL)) $err['from_email'] = 'Enter a valid sender address, e.g. hello@waizearn.com.';
    if ($new['reply_to'] !== '' && !filter_var($new['reply_to'], FILTER_VALIDATE_EMAIL)) $err['reply_to'] = 'Enter a valid reply address, or leave it empty.';
    $o = parse_url($new['site_origin']);
    if (!is_array($o) || ($o['scheme'] ?? '') !== 'https' || empty($o['host']) || isset($o['path']) || isset($o['query']) || isset($o['fragment']) || isset($o['user']))
        $err['site_origin'] = 'Use the website address only, e.g. https://waizearn.com';
    if ($new['smtp_host'] !== '' && !preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/D', $new['smtp_host']))
        $err['smtp_host'] = 'Enter the server name only, e.g. smtp.hostinger.com';
    if ($err) return ['ok' => false, 'errors' => $err, 'message' => (string) reset($err)];
    foreach ($new as $k => $v) waizEmailSettingPut($k, (string) $v);
    if (!empty($in['clear_password'])) waizEmailSettingPut('smtp_pass', '');
    elseif ((string) ($in['smtp_pass'] ?? '') !== '') waizEmailSettingPut('smtp_pass', waizEmailEncrypt((string) $in['smtp_pass']));
    return ['ok' => true, 'message' => 'Settings saved.'];
}

/* ============================================================= environment */

/** This computer, not the live site: never talk to a real mail server from here. */
function waizEmailIsLocalCopy(): bool
{
    static $local = null;
    if ($local !== null) return $local;
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return $local = PHP_OS_FAMILY === 'Windows' || preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/D', $host) === 1;
}

function waizEmailOutboxDir(): string { return dirname(__DIR__) . '/protected/email-outbox-local'; }

/** The mail server and sender in use — the site's config first, then the dashboard's saved server. */
function waizEmailServer(?array $override = null): array
{
    $s = waizEmailSettings();
    $raw = waizEmailSettingsRaw();
    $c = static fn(string $n): string => defined($n) ? trim((string) constant($n)) : '';
    $srv = ['source' => 'none', 'host' => '', 'port' => 465, 'secure' => 'ssl', 'user' => '', 'pass' => '', 'insecure' => false];
    if ($c('WAIZ_SMTP_HOST') !== '' && $c('WAIZ_SMTP_USER') !== '' && defined('WAIZ_SMTP_PASS') && (string) WAIZ_SMTP_PASS !== '') {
        $sec = strtolower($c('WAIZ_SMTP_SECURE')) ?: 'ssl';
        $srv = ['source' => 'config', 'host' => $c('WAIZ_SMTP_HOST'), 'port' => (int) ($c('WAIZ_SMTP_PORT') ?: 465),
                'secure' => in_array($sec, ['ssl', 'tls', 'none'], true) ? $sec : 'ssl', 'user' => $c('WAIZ_SMTP_USER'),
                'pass' => (string) WAIZ_SMTP_PASS, 'insecure' => false];
    } elseif ($s['smtp_host'] !== '') {
        $srv = ['source' => 'dashboard', 'host' => $s['smtp_host'], 'port' => (int) $s['smtp_port'], 'secure' => $s['smtp_secure'],
                'user' => $s['smtp_user'], 'pass' => waizEmailDecrypt((string) ($raw['smtp_pass'] ?? '')), 'insecure' => (bool) $s['smtp_insecure']];
    }
    // "Test connection" with what is typed in the form (before it is saved).
    if ($override !== null) $srv = array_merge($srv, $override, ['source' => 'form']);
    if (defined('WAIZ_EMAIL_SMTP_OVERRIDE') && is_array(WAIZ_EMAIL_SMTP_OVERRIDE)) $srv = array_merge($srv, WAIZ_EMAIL_SMTP_OVERRIDE, ['source' => 'test']);
    $from = $s['from_email'] !== '' ? $s['from_email'] : ($c('WAIZ_SMTP_FROM') !== '' ? $c('WAIZ_SMTP_FROM') : $srv['user']);
    $srv['from_email'] = filter_var(strtolower(trim($from)), FILTER_VALIDATE_EMAIL) ? strtolower(trim($from)) : '';
    $srv['from_name'] = $s['from_name'] !== '' ? $s['from_name'] : 'WaizEarn';
    $srv['reply_to'] = $s['reply_to'];
    $srv['local'] = waizEmailIsLocalCopy() && $srv['source'] !== 'test' && !(defined('WAIZ_EMAIL_ALLOW_LOCAL_SEND') && WAIZ_EMAIL_ALLOW_LOCAL_SEND === true);
    if ($srv['local'] && $srv['from_email'] === '') $srv['from_email'] = 'noreply@' . (parse_url($s['site_origin'], PHP_URL_HOST) ?: 'waizearn.com');
    $srv['ready'] = $srv['local'] || ($srv['host'] !== '' && $srv['from_email'] !== '');
    return $srv;
}

/** What the dashboard may see about the server (no password; the login masked). */
function waizEmailServerInfo(): array
{
    $s = waizEmailServer();
    $user = (string) $s['user'];
    $mask = $user === '' ? '' : (str_contains($user, '@') ? waizEmailMask($user) : mb_substr($user, 0, 2) . '•••');
    return ['source' => $s['source'], 'host' => $s['host'], 'port' => (int) $s['port'], 'secure' => $s['secure'], 'user' => $mask,
            'from_email' => $s['from_email'], 'from_name' => $s['from_name'], 'local' => $s['local'], 'ready' => $s['ready'],
            'has_password' => $s['pass'] !== '', 'outbox' => $s['local'] ? 'protected/email-outbox-local' : ''];
}

function waizEmailMask(string $email): string
{
    [$a, $d] = array_pad(explode('@', $email, 2), 2, '');
    $a = mb_strlen($a) <= 2 ? mb_substr($a, 0, 1) . '•' : mb_substr($a, 0, 2) . str_repeat('•', min(6, mb_strlen($a) - 2));
    return $a . '@' . $d;
}

/* =============================================================== transport */

interface WaizMailTransport
{
    /** Null when ready; otherwise ['scope' => config|connect|tls|auth, 'code' => int, 'reply' => string]. */
    public function open(): ?array;
    /** ['ok' => bool, 'stage' => mail|rcpt|data|io|done, 'sent' => true|false|null (null: unknown), 'code' => int, 'reply' => string] */
    public function send(string $from, string $to, string $data): array;
    public function close(): void;
}

/** One authenticated SMTP session for many messages (SSL on 465, STARTTLS on 587, plain only for a local test server). */
final class WaizSmtpTransport implements WaizMailTransport
{
    /** @var resource|null */
    private $fp = null;
    private array $ext = [];

    public function __construct(private array $srv, private string $helo) {}

    public function open(): ?array
    {
        $host = (string) $this->srv['host'];
        $port = (int) $this->srv['port'];
        $secure = (string) $this->srv['secure'];
        if ($host === '') return ['scope' => 'config', 'code' => 0, 'reply' => 'No mail server is set up yet.'];
        $insecure = !empty($this->srv['insecure']);
        $ctx = stream_context_create(['ssl' => ['verify_peer' => !$insecure, 'verify_peer_name' => !$insecure, 'allow_self_signed' => $insecure,
                                                 'peer_name' => $host, 'SNI_enabled' => true]]);
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, WAIZ_EMAIL_TIMEOUT, STREAM_CLIENT_CONNECT, $ctx);
        if (!is_resource($fp)) return ['scope' => 'connect', 'code' => 0, 'reply' => trim('Could not connect to ' . $host . ':' . $port . '. ' . $errstr)];
        $this->fp = $fp;
        stream_set_timeout($fp, WAIZ_EMAIL_TIMEOUT);
        [$code, $reply] = $this->read();
        if ($code !== 220) return $this->abort('connect', $code, $reply !== '' ? $reply : 'The mail server did not answer.');
        if (($e = $this->ehlo()) !== null) return $e;
        if ($secure === 'tls') {
            if (!array_key_exists('STARTTLS', $this->ext)) return $this->abort('tls', 0, 'This port does not offer STARTTLS. Use SSL with port 465, or TLS with port 587.');
            [$code, $reply] = $this->cmd('STARTTLS');
            if ($code !== 220) return $this->abort('tls', $code, $reply);
            $m = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) $m |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) $m |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            if (@stream_socket_enable_crypto($fp, true, $m) !== true) return $this->abort('tls', 0, 'The secure connection (TLS) failed. Check the port and security setting, or the server certificate.');
            if (($e = $this->ehlo()) !== null) return $e;
        }
        $user = (string) $this->srv['user'];
        if ($user !== '') {
            $pass = (string) $this->srv['pass'];
            $methods = ' ' . strtoupper((string) ($this->ext['AUTH'] ?? '')) . ' ';
            if (str_contains($methods, ' PLAIN ')) {
                [$code, $reply] = $this->cmd('AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $pass));
            } else {
                [$code, $reply] = $this->cmd('AUTH LOGIN');
                if ($code === 334) [$code, $reply] = $this->cmd(base64_encode($user));
                if ($code === 334) [$code, $reply] = $this->cmd(base64_encode($pass));
            }
            if ($code !== 235) return $this->abort('auth', $code, $reply !== '' ? $reply : 'The mail server refused the username or password.');
        }
        return null;
    }

    public function send(string $from, string $to, string $data): array
    {
        if (!is_resource($this->fp)) return ['ok' => false, 'stage' => 'io', 'sent' => false, 'code' => 0, 'reply' => 'The connection to the mail server was lost.'];
        [$code, $reply] = $this->cmd('MAIL FROM:<' . $from . '>');
        if ($code !== 250) return $this->refused('mail', $code, $reply);
        [$code, $reply] = $this->cmd('RCPT TO:<' . $to . '>');
        if ($code !== 250 && $code !== 251) return $this->refused('rcpt', $code, $reply);
        [$code, $reply] = $this->cmd('DATA');
        if ($code !== 354) return $this->refused('data', $code, $reply);
        $body = (string) preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $data));   // dot-stuffing
        $body = str_replace("\n", "\r\n", rtrim($body, "\n")) . "\r\n.\r\n";
        if (!$this->write($body)) return ['ok' => false, 'stage' => 'io', 'sent' => false, 'code' => 0, 'reply' => 'The connection broke while the email was being sent.'];
        [$code, $reply] = $this->read();
        if ($code === 0) return ['ok' => false, 'stage' => 'io', 'sent' => null, 'code' => 0, 'reply' => 'The mail server did not confirm the email.'];
        if ($code !== 250) return ['ok' => false, 'stage' => 'data', 'sent' => false, 'code' => $code, 'reply' => waizEmailReplyText($reply)];
        return ['ok' => true, 'stage' => 'done', 'sent' => true, 'code' => 250, 'reply' => waizEmailReplyText($reply)];
    }

    public function close(): void
    {
        if (is_resource($this->fp)) $this->cmd('QUIT');
        $this->drop();
    }

    private function ehlo(): ?array
    {
        [$code, $reply] = $this->cmd('EHLO ' . $this->helo);
        $this->ext = [];
        if ($code !== 250) {
            if ($code === 0) return $this->abort('connect', 0, 'The mail server closed the connection.');
            [$code, $reply] = $this->cmd('HELO ' . $this->helo);
            return $code === 250 ? null : $this->abort('connect', $code, $reply);
        }
        foreach (array_slice(preg_split('/\r?\n/', $reply) ?: [], 1) as $line) {
            $l = trim(substr($line, 4));
            if ($l === '') continue;
            if (preg_match('/^AUTH[ =](.*)$/i', $l, $m)) { $this->ext['AUTH'] = trim(($this->ext['AUTH'] ?? '') . ' ' . $m[1]); continue; }
            $parts = preg_split('/\s+/', $l, 2) ?: [$l];
            $this->ext[strtoupper($parts[0])] = $parts[1] ?? '';
        }
        return null;
    }

    private function refused(string $stage, int $code, string $reply): array
    {
        if ($code === 0) return ['ok' => false, 'stage' => 'io', 'sent' => false, 'code' => 0, 'reply' => 'The connection to the mail server was lost.'];
        if (is_resource($this->fp)) { [$c] = $this->cmd('RSET'); if ($c !== 250) $this->drop(); }
        return ['ok' => false, 'stage' => $stage, 'sent' => false, 'code' => $code, 'reply' => waizEmailReplyText($reply)];
    }

    /** [code, raw reply lines] — code 0 when the connection broke or timed out. */
    private function read(): array
    {
        if (!is_resource($this->fp)) return [0, ''];
        $lines = [];
        while (count($lines) < 100) {
            $line = fgets($this->fp, 2048);
            if ($line === false) { $this->drop(); return [0, implode("\n", $lines)]; }
            $lines[] = rtrim($line, "\r\n");
            if (strlen($line) < 4 || $line[3] !== '-') break;
        }
        return [(int) substr((string) end($lines), 0, 3), implode("\n", $lines)];
    }

    private function cmd(string $line): array
    {
        return $this->write($line . "\r\n") ? $this->read() : [0, ''];
    }

    private function write(string $data): bool
    {
        if (!is_resource($this->fp)) return false;
        $len = strlen($data);
        for ($done = 0; $done < $len;) {
            $n = @fwrite($this->fp, substr($data, $done, 32768));
            if ($n === false || $n === 0) { $this->drop(); return false; }
            $done += $n;
        }
        return true;
    }

    private function abort(string $scope, int $code, string $reply): array
    {
        $this->drop();
        return ['scope' => $scope, 'code' => $code, 'reply' => waizEmailReplyText($reply)];
    }

    private function drop(): void
    {
        if (is_resource($this->fp)) @fclose($this->fp);
        $this->fp = null;
    }
}

/** A local copy: messages become .eml files in protected/email-outbox-local/ (the newest 300 are kept). */
final class WaizOutboxTransport implements WaizMailTransport
{
    public function __construct(private string $dir) {}

    public function open(): ?array
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) return ['scope' => 'connect', 'code' => 0, 'reply' => 'Could not create the local outbox folder.'];
        $files = glob($this->dir . '/*.eml') ?: [];
        if (count($files) > 300) { sort($files); foreach (array_slice($files, 0, count($files) - 300) as $f) @unlink($f); }
        return null;
    }

    public function send(string $from, string $to, string $data): array
    {
        $name = date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '-' . preg_replace('/[^A-Za-z0-9@._-]/', '_', $to) . '.eml';
        $ok = @file_put_contents($this->dir . '/' . $name, 'X-Outbox-From: ' . $from . "\r\nX-Outbox-To: " . $to . "\r\n" . $data) !== false;
        return $ok ? ['ok' => true, 'stage' => 'done', 'sent' => true, 'code' => 250, 'reply' => 'Saved to the local outbox']
                   : ['ok' => false, 'stage' => 'io', 'sent' => false, 'code' => 0, 'reply' => 'Could not write to the local outbox.'];
    }

    public function close(): void {}
}

function waizEmailTransport(array $srv): WaizMailTransport
{
    if (isset($GLOBALS['waizEmailTestTransport']) && $GLOBALS['waizEmailTestTransport'] instanceof WaizMailTransport) return $GLOBALS['waizEmailTestTransport'];
    if (!empty($srv['local'])) return new WaizOutboxTransport(waizEmailOutboxDir());
    $domain = (string) substr((string) strrchr((string) $srv['from_email'], '@'), 1);
    return new WaizSmtpTransport($srv, preg_replace('/[^A-Za-z0-9.-]/', '', $domain) ?: 'localhost');
}

/** A server reply without its status codes, one line, short. */
function waizEmailReplyText(string $raw): string
{
    $parts = [];
    foreach (preg_split('/\r?\n/', trim($raw)) ?: [] as $l) {
        $l = trim($l);
        if ($l !== '') $parts[] = preg_match('/^\d{3}[ -]/', $l) ? trim(substr($l, 4)) : $l;
    }
    return mb_substr(trim(implode(' ', $parts)), 0, 240);
}

/**
 * The reply is about the recipient's own address or mailbox — RFC 3463 x.1.y (address) / x.2.y (mailbox, e.g. 5.2.2
 * "over quota"), or words like "mailbox full", "user unknown". Never the sender's limit, never a reason to pause.
 */
function waizEmailRecipientReply(string $reply): bool
{
    return preg_match('/\b[245]\.[12]\.\d{1,3}\b/', $reply) === 1
        || preg_match('/\b(mailbox|recipient|user|account|address)\b[^.]{0,60}\b(full|over quota|unknown|not exist|does not exist|doesn\'t exist|unavailable|disabled|inactive|not found)\b/i', $reply) === 1;
}

/** The mail server says the SENDER's limit is reached or asks to slow down (not one recipient's problem). */
function waizEmailLimitReply(int $code, string $reply): bool
{
    if ($code < 400 || waizEmailRecipientReply($reply)) return false;
    if ($code === 421) return true;
    return preg_match('/\b(rate[- ]?limit\w*|too many (messages|emails|mails|connections)|sending (limit|quota|rate)|(daily|hourly|message) (limit|quota)|throttl\w*|per (hour|day|minute))\b'
        . '|\blimit\b.{0,60}\b(reached|exceeded)\b|\bexceeded\b.{0,40}\b(limit|quota)\b/i', $reply) === 1;
}

/* ================================================================= content */

/** Validates a draft from the dashboard. */
function waizEmailClean(array $in): array
{
    $one = static fn($v): string => trim((string) preg_replace('/\s+/u', ' ', (string) $v));
    $audience = (string) ($in['audience'] ?? 'all');
    $d = [
        'subject' => $one($in['subject'] ?? ''),
        'preheader' => $one($in['preheader'] ?? ''),
        'heading' => $one($in['heading'] ?? ''),
        'body' => trim(str_replace(["\r\n", "\r"], "\n", (string) ($in['body'] ?? ''))),
        'image_url' => trim((string) ($in['image_url'] ?? '')),
        'button_text' => $one($in['button_text'] ?? ''),
        'button_url' => trim((string) ($in['button_url'] ?? '')),
        'audience' => in_array($audience, ['all', 'verified'], true) ? $audience : 'all',
    ];
    $err = [];
    if ($d['subject'] === '') $err['subject'] = 'Write a subject.';
    elseif (mb_strlen($d['subject']) > WAIZ_EMAIL_SUBJECT_MAX) $err['subject'] = 'Keep the subject under ' . WAIZ_EMAIL_SUBJECT_MAX . ' characters.';
    if (mb_strlen($d['preheader']) > WAIZ_EMAIL_PREHEADER_MAX) $err['preheader'] = 'Keep the preview text under ' . WAIZ_EMAIL_PREHEADER_MAX . ' characters.';
    if ($d['heading'] === '') $err['heading'] = 'Write a heading.';
    elseif (mb_strlen($d['heading']) > WAIZ_EMAIL_HEADING_MAX) $err['heading'] = 'Keep the heading under ' . WAIZ_EMAIL_HEADING_MAX . ' characters.';
    if ($d['body'] === '') $err['body'] = 'Write the message.';
    elseif (mb_strlen($d['body']) > WAIZ_EMAIL_BODY_MAX) $err['body'] = 'Keep the message under ' . number_format(WAIZ_EMAIL_BODY_MAX) . ' characters.';
    if ($d['image_url'] !== '' && !waizEmailImageOk($d['image_url'])) $err['image_url'] = 'Upload an image, or use an https:// link to a JPG, PNG or GIF.';
    if (($d['button_text'] === '') !== ($d['button_url'] === '')) $err[$d['button_text'] === '' ? 'button_text' : 'button_url'] = 'A button needs both a label and a link.';
    elseif ($d['button_url'] !== '' && (!preg_match('#^https://[^\s<>"\']+$#iD', $d['button_url']) || !filter_var($d['button_url'], FILTER_VALIDATE_URL))) $err['button_url'] = 'The button link must be a full https:// address.';
    elseif (mb_strlen($d['button_text']) > WAIZ_EMAIL_BUTTON_MAX) $err['button_text'] = 'Keep the button label under ' . WAIZ_EMAIL_BUTTON_MAX . ' characters.';
    return ['ok' => !$err, 'errors' => $err, 'data' => $d];
}

function waizEmailImageOk(string $u): bool
{
    if (preg_match('#^/uploads/email/[A-Za-z0-9._-]+\.(png|jpe?g|gif)$#iD', $u)) return true;
    return preg_match('#^https://[^\s<>"\']+$#iD', $u) === 1 && filter_var($u, FILTER_VALIDATE_URL) !== false;
}

/** **bold**, links and {name} inside one line (already plain text; escaped here). */
function waizEmailInline(string $text, string $name): string
{
    $h = str_replace('{name}', waizEmailEsc($name !== '' ? $name : 'there'), waizEmailEsc($text));
    $h = (string) preg_replace_callback('#https?://[^\s<]+#i', static function (array $m): string {
        $url = $m[0];
        $tail = '';
        while ($url !== '' && str_contains('.,!?;:)', substr($url, -1))) { $tail = substr($url, -1) . $tail; $url = substr($url, 0, -1); }
        return '<a href="' . $url . '" target="_blank" style="color:#5b45e6;text-decoration:underline;word-break:break-word">' . $url . '</a>' . $tail;
    }, $h);
    return (string) preg_replace('/\*\*(.+?)\*\*/u', '<strong style="color:#14112a;font-weight:700">$1</strong>', $h);
}

/** Message → paragraphs (blank line), line breaks, and bullet lists (lines starting with "- ", "* " or "• "). */
function waizEmailBodyHtml(string $body, string $name): string
{
    $font = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:16px;line-height:26px;color:#3b4150";
    $out = '';
    foreach (preg_split('/\n\s*\n/', trim($body)) ?: [] as $block) {
        $lines = array_values(array_filter(array_map('rtrim', explode("\n", $block)), static fn(string $l): bool => trim($l) !== ''));
        if (!$lines) continue;
        $bullet = '/^\s*(?:[-*•])\s+/u';
        $isList = count(array_filter($lines, static fn(string $l): bool => preg_match($bullet, $l) === 1)) === count($lines);
        if ($isList) {
            $items = '';
            foreach ($lines as $l) $items .= '<li style="margin:0 0 8px;padding-left:2px">' . waizEmailInline((string) preg_replace($bullet, '', $l), $name) . '</li>';
            $out .= '<ul style="margin:0 0 18px;padding:0 0 0 22px;' . $font . '">' . $items . '</ul>';
        } else {
            $out .= '<p style="margin:0 0 18px;' . $font . '">' . implode('<br>', array_map(static fn(string $l): string => waizEmailInline(trim($l), $name), $lines)) . '</p>';
        }
    }
    return $out;
}

function waizEmailBodyText(string $body, string $name): string
{
    $t = str_replace('{name}', $name !== '' ? $name : 'there', $body);
    $t = (string) preg_replace('/\*\*(.+?)\*\*/u', '$1', $t);
    return trim((string) preg_replace('/^\s*[-*•]\s+/mu', '• ', $t));
}

/**
 * The email as HTML (tables + inline styles: Gmail, Outlook, Apple Mail, phones) and plain text.
 * $o: name, unsub_url, origin (links), assets (where /images and /uploads load from — the dashboard's own copy in preview).
 */
function waizEmailRender(array $c, array $o = []): array
{
    $name = trim((string) ($o['name'] ?? ''));
    $origin = rtrim((string) ($o['origin'] ?? waizEmailSettings()['site_origin']), '/');
    $assets = rtrim((string) ($o['assets'] ?? $origin), '/');
    $unsub = (string) ($o['unsub_url'] ?? ($origin . '/unsubscribe.php'));
    $tok = static fn(string $s): string => str_replace('{name}', $name !== '' ? $name : 'there', $s);
    $subject = $tok((string) ($c['subject'] ?? ''));
    $heading = $tok((string) ($c['heading'] ?? ''));
    $pre = $tok((string) ($c['preheader'] ?? ''));
    $img = (string) ($c['image_url'] ?? '');
    if ($img !== '' && $img[0] === '/') $img = $assets . $img;
    $label = $tok((string) ($c['button_text'] ?? ''));
    $url = (string) ($c['button_url'] ?? '');
    $host = (string) (parse_url($origin, PHP_URL_HOST) ?: 'waizearn.com');
    $e = 'waizEmailEsc';
    $font = "font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
    $body = waizEmailBodyHtml((string) ($c['body'] ?? ''), $name);

    $imgRow = $img === '' ? '' : '<tr><td class="wz-pad" style="padding:28px 32px 0"><img src="' . $e($img) . '" width="536" alt="" '
        . 'style="display:block;width:100%;max-width:536px;height:auto;border:0;outline:none;text-decoration:none;border-radius:14px"></td></tr>';
    $btnRow = ($label === '' || $url === '') ? '<tr><td style="height:14px;line-height:14px;font-size:0">&nbsp;</td></tr>'
        : '<tr><td class="wz-pad" style="padding:6px 32px 32px"><table role="presentation" class="wz-btn" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate">'
        . '<tr><td align="center" bgcolor="#6247f5" style="border-radius:12px;background-color:#6247f5;background-image:linear-gradient(135deg,#7b5cff 0%,#5a3cf0 100%)">'
        . '<a href="' . $e($url) . '" target="_blank" class="wz-btn-a" style="display:inline-block;padding:15px 30px;' . $font . ';font-size:16px;line-height:20px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:12px">'
        . $e($label) . '</a></td></tr></table></td></tr>';
    $fill = str_repeat('&#847;&zwnj;&nbsp;', 70);

    $html = '<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="x-apple-disable-message-reformatting">
<meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>' . $e($subject) . '</title>
<!--[if mso]><noscript><xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript><![endif]-->
<style>
:root{color-scheme:light;supported-color-schemes:light}
body{margin:0;padding:0;width:100%!important;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%}
table,td{border-collapse:collapse;mso-table-lspace:0pt;mso-table-rspace:0pt}
img{-ms-interpolation-mode:bicubic}
a{color:#5b45e6}
@media only screen and (max-width:620px){
.wz-outer{padding:12px 8px!important}
.wz-card{border-radius:16px!important}
.wz-pad{padding-left:22px!important;padding-right:22px!important}
.wz-h1{font-size:23px!important;line-height:31px!important}
.wz-btn{width:100%!important}
.wz-btn-a{display:block!important;padding:15px 18px!important}
}
</style>
</head>
<body style="margin:0;padding:0;background-color:#eef0f6;' . $font . '">
<div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;color:#eef0f6">' . $e($pre !== '' ? $pre : $heading) . $fill . '</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#eef0f6" style="background-color:#eef0f6">
<tr><td align="center" class="wz-outer" style="padding:28px 16px">
<!--[if mso]><table role="presentation" align="center" width="600" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->
<table role="presentation" class="wz-card" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:#ffffff;border-radius:20px;overflow:hidden">
<tr><td class="wz-pad" bgcolor="#130f27" style="background-color:#130f27;background-image:linear-gradient(135deg,#130f27 0%,#1f1747 55%,#0f2a3a 100%);padding:22px 32px">
<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
<td style="vertical-align:middle"><img src="' . $e($assets . '/images/waiz-logo-128.png') . '" width="40" height="40" alt="WaizEarn" style="display:block;width:40px;height:40px;border:0;border-radius:11px"></td>
<td style="vertical-align:middle;padding-left:12px;' . $font . ';font-size:19px;line-height:24px;font-weight:800;color:#ffffff;letter-spacing:.2px">WaizEarn</td>
</tr></table>
</td></tr>
<tr><td height="4" style="height:4px;line-height:4px;font-size:0;mso-line-height-rule:exactly;background-color:#7b5cff;background-image:linear-gradient(90deg,#22d3ee 0%,#7b5cff 55%,#d946ef 100%)">&nbsp;</td></tr>
' . $imgRow . '
<tr><td class="wz-pad" style="padding:30px 32px 6px;' . $font . '">
<h1 class="wz-h1" style="margin:0 0 18px;' . $font . ';font-size:26px;line-height:34px;font-weight:800;color:#14112a;letter-spacing:-.2px">' . $e($heading) . '</h1>
' . $body . '
</td></tr>
' . $btnRow . '
<tr><td class="wz-pad" style="padding:0 32px"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-top:1px solid #eceef4;height:1px;line-height:1px;font-size:0">&nbsp;</td></tr></table></td></tr>
<tr><td class="wz-pad" style="padding:18px 32px 26px;' . $font . ';font-size:13px;line-height:20px;color:#6b7180">Sent by the WaizEarn team &middot; <a href="' . $e($origin) . '" target="_blank" style="color:#5b45e6;text-decoration:none;font-weight:600">' . $e($host) . '</a></td></tr>
</table>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px">
<tr><td align="center" class="wz-pad" style="padding:20px 24px 8px;' . $font . ';font-size:12px;line-height:19px;color:#8a90a0">You are receiving this email because you have a WaizEarn account.<br>
<a href="' . $e($unsub) . '" target="_blank" style="color:#6b7180;text-decoration:underline">Unsubscribe</a>&nbsp;&nbsp;&middot;&nbsp;&nbsp;<a href="' . $e($origin) . '" target="_blank" style="color:#6b7180;text-decoration:underline">Visit ' . $e($host) . '</a></td></tr>
</table>
<!--[if mso]></td></tr></table><![endif]-->
</td></tr>
</table>
</body>
</html>';

    $text = "WaizEarn\n\n" . $heading . "\n\n" . waizEmailBodyText((string) ($c['body'] ?? ''), $name) . "\n\n"
        . ($label !== '' && $url !== '' ? $label . ': ' . $url . "\n\n" : '')
        . "--\nYou are receiving this email because you have a WaizEarn account.\nUnsubscribe: " . $unsub . "\n" . $origin . "\n";
    return ['subject' => $subject, 'html' => $html, 'text' => $text];
}

/** RFC 2047 encoded words, folded so no header line grows past 76 characters. */
function waizEmailHeaderEncode(string $v): string
{
    $v = trim((string) preg_replace('/[\r\n\t]+/', ' ', $v));
    if (!preg_match('/[^\x20-\x7E]/', $v)) return $v;
    $words = [];
    $chunk = '';
    foreach (mb_str_split($v, 1, 'UTF-8') as $ch) {
        if ($chunk !== '' && strlen($chunk . $ch) > 45) { $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?='; $chunk = ''; }
        $chunk .= $ch;
    }
    if ($chunk !== '') $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
    return implode("\r\n ", $words);
}

function waizEmailFromHeader(string $name, string $email): string
{
    $name = trim((string) preg_replace('/[\r\n\t"\\\\]+/', ' ', $name));
    if ($name === '') return '<' . $email . '>';
    return (preg_match('/[^\x20-\x7E]/', $name) ? waizEmailHeaderEncode($name) : '"' . $name . '"') . ' <' . $email . '>';
}

/** The whole message (headers + text and HTML parts, quoted-printable, CRLF). */
function waizEmailMime(array $srv, string $to, string $subject, string $html, string $text, array $extra = []): string
{
    $from = (string) $srv['from_email'];
    $domain = (string) substr((string) strrchr($from, '@'), 1) ?: 'waizearn.com';
    $b = 'wz-' . bin2hex(random_bytes(12));
    $h = ['Date: ' . date('r'), 'From: ' . waizEmailFromHeader((string) $srv['from_name'], $from), 'To: <' . $to . '>',
          'Subject: ' . waizEmailHeaderEncode($subject), 'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>', 'MIME-Version: 1.0'];
    if (!empty($srv['reply_to']) && filter_var($srv['reply_to'], FILTER_VALIDATE_EMAIL)) $h[] = 'Reply-To: <' . $srv['reply_to'] . '>';
    foreach ($extra as $line) $h[] = (string) preg_replace('/[\r\n]+/', ' ', (string) $line);
    $h[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
    $crlf = static fn(string $s): string => str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $s));
    $body = "This is a multi-part message in MIME format.\r\n\r\n"
        . '--' . $b . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . quoted_printable_encode($crlf($text)) . "\r\n"
        . '--' . $b . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . quoted_printable_encode($crlf($html)) . "\r\n"
        . '--' . $b . "--\r\n";
    return implode("\r\n", $h) . "\r\n\r\n" . $body;
}

/* ============================================================= unsubscribe */

function waizEmailNormalize(string $email): string { return strtolower(trim($email)); }
function waizEmailHash(string $email): string { return hash('sha256', waizEmailNormalize($email)); }
function waizEmailB64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function waizEmailUnb64(string $s): string { $r = base64_decode(strtr($s, '-_', '+/'), true); return $r === false ? '' : $r; }
function waizEmailUnsubToken(string $email): string { return substr(hash_hmac('sha256', 'unsub|' . waizEmailNormalize($email), waizEmailKey()), 0, 32); }

function waizEmailUnsubUrl(string $email, ?string $origin = null): string
{
    $o = rtrim($origin ?? waizEmailSettings()['site_origin'], '/');
    return $o . '/unsubscribe.php?e=' . waizEmailB64(waizEmailNormalize($email)) . '&t=' . waizEmailUnsubToken($email);
}

/** The address an unsubscribe link belongs to, or null when the link was changed or is not ours. */
function waizEmailUnsubVerify(string $e, string $t): ?string
{
    if ($e === '' || strlen($e) > 300 || !preg_match('/^[a-f0-9]{32}$/D', $t)) return null;
    $email = waizEmailNormalize(waizEmailUnb64($e));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return null;
    return hash_equals(waizEmailUnsubToken($email), $t) ? $email : null;
}

/** Records the opt-out and takes the address out of every campaign still waiting to send to it. */
function waizEmailUnsubscribe(string $email, string $source = 'link'): bool
{
    $email = waizEmailNormalize($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    waizEmailSchema();
    $db = getDB();
    $h = waizEmailHash($email);
    $db->prepare('INSERT IGNORE INTO waiz_email_unsubscribes (email_hash, email, source, created_at) VALUES (?, ?, ?, ?)')
       ->execute([$h, $email, mb_substr($source, 0, 16), time()]);
    $q = $db->prepare("SELECT DISTINCT campaign_id FROM waiz_email_queue WHERE email_hash = ? AND status = 'pending'");
    $q->execute([$h]);
    $ids = $q->fetchAll(PDO::FETCH_COLUMN) ?: [];
    if ($ids) {
        $db->prepare("UPDATE waiz_email_queue SET status = 'skipped', error = 'Unsubscribed' WHERE email_hash = ? AND status = 'pending'")->execute([$h]);
        foreach ($ids as $id) waizEmailRefreshCounts($db, (int) $id);
    }
    return true;
}

function waizEmailIsUnsubscribed(string $email): bool
{
    waizEmailSchema();
    $q = getDB()->prepare('SELECT 1 FROM waiz_email_unsubscribes WHERE email_hash = ?');
    $q->execute([waizEmailHash($email)]);
    return (bool) $q->fetchColumn();
}

function waizEmailResubscribe(string $email): bool
{
    waizEmailSchema();
    $q = getDB()->prepare('DELETE FROM waiz_email_unsubscribes WHERE email_hash = ?');
    $q->execute([waizEmailHash($email)]);
    return $q->rowCount() > 0;
}

function waizEmailUnsubList(string $search = '', int $limit = 200): array
{
    waizEmailSchema();
    $db = getDB();
    $search = trim($search);
    if ($search !== '') {
        $q = $db->prepare('SELECT email, source, created_at FROM waiz_email_unsubscribes WHERE email LIKE ? ORDER BY created_at DESC LIMIT ' . max(1, min(500, $limit)));
        $q->execute(['%' . addcslashes(mb_strtolower($search), '%_\\') . '%']);
    } else {
        $q = $db->query('SELECT email, source, created_at FROM waiz_email_unsubscribes ORDER BY created_at DESC LIMIT ' . max(1, min(500, $limit)));
    }
    return array_map(static fn(array $r): array => ['email' => (string) $r['email'], 'source' => (string) $r['source'], 'at' => (int) $r['created_at']], $q->fetchAll(PDO::FETCH_ASSOC) ?: []);
}

/* ================================================================ audience */

/** Active accounts with a valid address, each address once, unsubscribed people left out. */
function waizEmailAudience(string $audience = 'all'): array
{
    waizEmailSchema();
    $db = getDB();
    $has = static fn(string $col): bool => !function_exists('tableHasColumn') || tableHasColumn($db, 'users', $col);
    $where = "email IS NOT NULL AND email <> ''";
    if ($has('status')) $where .= " AND (status IS NULL OR status = 'active')";
    if ($audience === 'verified' && $has('email_verified')) $where .= ' AND email_verified = 1';
    $sel = 'id, email' . ($has('username') ? ', username' : '') . ($has('username_needs_setup') ? ', username_needs_setup' : '');
    $unsub = array_flip($db->query('SELECT email_hash FROM waiz_email_unsubscribes')->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $seen = [];
    $rows = [];
    $unsubscribed = 0;
    $invalid = 0;
    $q = $db->query("SELECT {$sel} FROM users WHERE {$where} ORDER BY id");
    while ($r = $q->fetch(PDO::FETCH_ASSOC)) {
        $email = waizEmailNormalize((string) $r['email']);
        if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) { $invalid++; continue; }
        $h = hash('sha256', $email);
        if (isset($seen[$h])) continue;
        $seen[$h] = true;
        if (isset($unsub[$h])) { $unsubscribed++; continue; }
        $name = !empty($r['username_needs_setup']) ? '' : trim((string) ($r['username'] ?? ''));
        $rows[] = ['user_id' => (int) $r['id'], 'email' => $email, 'hash' => $h, 'name' => mb_substr($name, 0, 80)];
    }
    return ['rows' => $rows, 'unsubscribed' => $unsubscribed, 'invalid' => $invalid];
}

function waizEmailAudienceCounts(): array
{
    $all = waizEmailAudience('all');
    $ver = waizEmailAudience('verified');
    $un = (int) getDB()->query('SELECT COUNT(*) FROM waiz_email_unsubscribes')->fetchColumn();
    return ['all' => count($all['rows']), 'verified' => count($ver['rows']), 'unsubscribed' => $un, 'invalid' => $all['invalid']];
}

/* =============================================================== campaigns */

function waizEmailCampaignRow(array $r): array
{
    $out = ['id' => (int) $r['id'], 'subject' => (string) $r['subject'], 'preheader' => (string) $r['preheader'], 'heading' => (string) $r['heading'],
            'body' => (string) $r['body'], 'image_url' => (string) $r['image_url'], 'button_text' => (string) $r['button_text'],
            'button_url' => (string) $r['button_url'], 'audience' => (string) $r['audience'], 'status' => (string) $r['status'],
            'total' => (int) $r['total'], 'sent' => (int) $r['sent'], 'failed' => (int) $r['failed'], 'skipped' => (int) $r['skipped'],
            'note' => (string) $r['note'], 'created_at' => (int) $r['created_at'], 'started_at' => (int) $r['started_at'],
            'finished_at' => (int) $r['finished_at'], 'updated_at' => (int) $r['updated_at']];
    $out['pending'] = max(0, $out['total'] - $out['sent'] - $out['failed'] - $out['skipped']);
    return $out;
}

function waizEmailCampaign(int $id): ?array
{
    waizEmailSchema();
    $q = getDB()->prepare('SELECT * FROM waiz_email_campaigns WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return $r ? waizEmailCampaignRow($r) : null;
}

function waizEmailCampaigns(int $limit = 30): array
{
    waizEmailSchema();
    $rows = getDB()->query('SELECT * FROM waiz_email_campaigns ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
    return array_map('waizEmailCampaignRow', $rows);
}

/** The counters always come from the queue itself; a campaign with nothing left to send is done. */
function waizEmailRefreshCounts(PDO $db, int $id): void
{
    $q = $db->prepare('SELECT status, COUNT(*) FROM waiz_email_queue WHERE campaign_id = ? GROUP BY status');
    $q->execute([$id]);
    $n = ['pending' => 0, 'sending' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
    foreach ($q->fetchAll(PDO::FETCH_KEY_PAIR) ?: [] as $status => $count) $n[(string) $status] = (int) $count;
    $now = time();
    $db->prepare('UPDATE waiz_email_campaigns SET total = ?, sent = ?, failed = ?, skipped = ?, updated_at = ? WHERE id = ?')
       ->execute([array_sum($n), $n['sent'], $n['failed'], $n['skipped'], $now, $id]);
    if ($n['pending'] + $n['sending'] === 0) {
        $db->prepare("UPDATE waiz_email_campaigns SET status = 'done', finished_at = ?, note = '' WHERE id = ? AND status IN ('sending', 'paused')")->execute([$now, $id]);
    }
}

/** "Send to everyone": the audience is fixed now, so later sign-ups and unsubscribes are counted exactly. */
function waizEmailCreateCampaign(array $in, int $adminId): array
{
    $clean = waizEmailClean($in);
    if (!$clean['ok']) return ['ok' => false, 'errors' => $clean['errors'], 'message' => (string) reset($clean['errors'])];
    $nonce = (string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($in['nonce'] ?? ''));
    if (strlen($nonce) < 12 || strlen($nonce) > 40) return ['ok' => false, 'message' => 'Reload the page and try again.'];
    $srv = waizEmailServer();
    if (!$srv['ready']) return ['ok' => false, 'message' => 'Set up the mail server first (Mail server & speed).'];
    $db = getDB();
    waizEmailSchema($db);
    $find = $db->prepare('SELECT id FROM waiz_email_campaigns WHERE nonce = ?');
    $find->execute([$nonce]);
    if ($id = (int) $find->fetchColumn()) return ['ok' => true, 'duplicate' => true, 'campaign' => waizEmailCampaign($id)];   // the same press twice
    $d = $clean['data'];
    $rows = waizEmailAudience($d['audience'])['rows'];
    if (!$rows) return ['ok' => false, 'message' => 'Nobody to send to: no active account has an email address (unsubscribed people are left out).'];
    $now = time();
    $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO waiz_email_campaigns (nonce, subject, preheader, heading, body, image_url, button_text, button_url, audience, status, total,
                      created_by, created_at, started_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'sending', ?, ?, ?, ?, ?)")
           ->execute([$nonce, $d['subject'], $d['preheader'], $d['heading'], $d['body'], $d['image_url'], $d['button_text'], $d['button_url'],
                      $d['audience'], count($rows), $adminId > 0 ? $adminId : null, $now, $now, $now]);
        $id = (int) $db->lastInsertId();
        foreach (array_chunk($rows, 400) as $chunk) {
            $p = [];
            foreach ($chunk as $r) array_push($p, $id, $r['user_id'] > 0 ? $r['user_id'] : null, $r['email'], $r['hash'], $r['name']);
            $db->prepare('INSERT IGNORE INTO waiz_email_queue (campaign_id, user_id, email, email_hash, name) VALUES '
                         . implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?)')))->execute($p);
        }
        $db->commit();
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if ((string) $e->getCode() === '23000') {   // a parallel press with the same nonce won
            $find->execute([$nonce]);
            if ($id = (int) $find->fetchColumn()) return ['ok' => true, 'duplicate' => true, 'campaign' => waizEmailCampaign($id)];
        }
        throw $e;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    waizEmailRefreshCounts($db, $id);
    return ['ok' => true, 'campaign' => waizEmailCampaign($id)];
}

/** pause · resume · cancel · retry (failed addresses get another try). */
function waizEmailCampaignAction(int $id, string $action): array
{
    $db = getDB();
    $c = waizEmailCampaign($id);
    if (!$c) return ['ok' => false, 'message' => 'That campaign no longer exists.'];
    $now = time();
    switch ($action) {
        case 'pause':
            if ($c['status'] !== 'sending') return ['ok' => false, 'message' => 'Only a campaign that is sending can be paused.'];
            $db->prepare("UPDATE waiz_email_campaigns SET status = 'paused', note = 'Paused by an admin.', updated_at = ? WHERE id = ? AND status = 'sending'")->execute([$now, $id]);
            break;
        case 'resume':
            if ($c['status'] !== 'paused') return ['ok' => false, 'message' => 'Only a paused campaign can be resumed.'];
            $db->prepare("UPDATE waiz_email_campaigns SET status = 'sending', note = '', updated_at = ? WHERE id = ? AND status = 'paused'")->execute([$now, $id]);
            // The admin fixed what stopped it: forget the server wait.
            waizEmailSettingPut('pause_until', '0');
            waizEmailSettingPut('pause_note', '');
            waizEmailSettingPut('conn_fails', '0');
            break;
        case 'cancel':
            if (!in_array($c['status'], ['sending', 'paused'], true)) return ['ok' => false, 'message' => 'This campaign has already finished.'];
            $db->prepare("UPDATE waiz_email_campaigns SET status = 'cancelled', note = 'Cancelled by an admin.', finished_at = ?, updated_at = ? WHERE id = ? AND status IN ('sending', 'paused')")->execute([$now, $now, $id]);
            $db->prepare("UPDATE waiz_email_queue SET status = 'skipped', error = 'Cancelled' WHERE campaign_id = ? AND status = 'pending'")->execute([$id]);
            break;
        case 'retry':
            if ($c['failed'] < 1) return ['ok' => false, 'message' => 'Nothing failed in this campaign.'];
            if ($c['status'] === 'cancelled') return ['ok' => false, 'message' => 'A cancelled campaign cannot be retried.'];
            $db->prepare("UPDATE waiz_email_queue SET status = 'pending', attempts = 0, next_at = 0, locked_at = 0, error = '' WHERE campaign_id = ? AND status = 'failed'")->execute([$id]);
            $db->prepare("UPDATE waiz_email_campaigns SET status = 'sending', note = '', finished_at = 0, updated_at = ? WHERE id = ?")->execute([$now, $id]);
            break;
        default:
            return ['ok' => false, 'message' => 'Unknown action.'];
    }
    waizEmailRefreshCounts($db, $id);
    return ['ok' => true, 'campaign' => waizEmailCampaign($id)];
}

/** Recent problems of one campaign (failed, then waiting to retry). */
function waizEmailProblems(int $id, int $limit = 40): array
{
    $q = getDB()->prepare("SELECT email, status, attempts, error, next_at FROM waiz_email_queue WHERE campaign_id = ? AND (status = 'failed' OR (status = 'pending' AND attempts > 0))
                           ORDER BY status = 'failed' DESC, id DESC LIMIT " . max(1, min(200, $limit)));
    $q->execute([$id]);
    return array_map(static fn(array $r): array => ['email' => (string) $r['email'], 'status' => (string) $r['status'], 'attempts' => (int) $r['attempts'],
                                                     'error' => (string) $r['error'], 'next_at' => (int) $r['next_at']], $q->fetchAll(PDO::FETCH_ASSOC) ?: []);
}

/* ================================================================= sending */

function waizEmailDayStart(int $now): int
{
    return (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone('Asia/Manila'))->setTime(0, 0)->getTimestamp();
}

/** Emails sent in the last minute and today (Manila) — campaigns and tests both count toward the server's limits. */
function waizEmailLimits(?array $s = null): array
{
    $s ??= waizEmailSettings();
    $db = getDB();
    $now = time();
    $q = $db->prepare('SELECT COUNT(*) FROM waiz_email_sendlog WHERE sent_at >= ?');
    $q->execute([$now - 60]);
    $minute = (int) $q->fetchColumn();
    $day = waizEmailDayStart($now);
    $q->execute([$day]);
    $today = (int) $q->fetchColumn();
    return ['per_minute' => (int) $s['per_minute'], 'per_day' => (int) $s['per_day'], 'sent_minute' => $minute, 'sent_today' => $today,
            'left_minute' => max(0, (int) $s['per_minute'] - $minute), 'left_today' => max(0, (int) $s['per_day'] - $today), 'next_day_at' => $day + 86400];
}

function waizEmailLogSent(PDO $db, string $kind): void
{
    $db->prepare('INSERT INTO waiz_email_sendlog (sent_at, kind) VALUES (?, ?)')->execute([time(), $kind]);
}

/** One recipient's personal copy: their name, their unsubscribe link and the one-click headers. */
function waizEmailBuild(array $srv, array $c, array $r, string $origin): string
{
    $unsub = waizEmailUnsubUrl((string) $r['email'], $origin);
    $out = waizEmailRender($c, ['name' => (string) ($r['name'] ?? ''), 'unsub_url' => $unsub, 'origin' => $origin]);
    return waizEmailMime($srv, (string) $r['email'], $out['subject'], $out['html'], $out['text'], [
        'List-Unsubscribe: <' . $unsub . '>',
        'List-Unsubscribe-Post: List-Unsubscribe=One-Click',
        'Feedback-ID: c' . (int) ($c['id'] ?? 0) . ':broadcast:waizearn',
    ]);
}

/** What one send result means for the recipient and for the whole campaign. */
function waizEmailVerdict(array $r): string
{
    if (!empty($r['ok'])) return 'sent';
    $code = (int) ($r['code'] ?? 0);
    $stage = (string) ($r['stage'] ?? 'io');
    // sent = null: the email left but the server never confirmed it ("may have arrived" — never resent).
    if ($stage === 'io') return array_key_exists('sent', $r) && $r['sent'] === null ? 'unknown' : 'conn_lost';
    $reply = (string) ($r['reply'] ?? '');
    if (waizEmailLimitReply($code, $reply)) return 'limit';
    if ($stage === 'mail') return $code >= 500 ? 'sender' : 'server_retry';
    // A mailbox that is full or unknown is that person's problem, even when the server says so after the message.
    if ($stage === 'rcpt' || waizEmailRecipientReply($reply)) return $code >= 500 ? 'recipient_fail' : 'recipient_retry';
    return $code >= 500 ? 'message_reject' : 'recipient_retry';
}

/** Sending waits (server limit, connection trouble); the note tells the dashboard why and until when. */
function waizEmailHold(int $until, string $note): void
{
    waizEmailSettingPut('pause_until', (string) $until);
    waizEmailSettingPut('pause_note', mb_substr($note, 0, 240));
}

function waizEmailPauseAll(PDO $db, string $note): void
{
    $db->prepare("UPDATE waiz_email_campaigns SET status = 'paused', note = ?, updated_at = ? WHERE status = 'sending'")->execute([mb_substr($note, 0, 250), time()]);
}

/** A server's words end with a full stop before our next sentence. */
function waizEmailSentence(string $s): string
{
    $s = trim($s);
    return $s === '' ? '' : rtrim($s, '.') . '.';
}

function waizEmailOpenMessage(array $e): string
{
    $prefix = ['connect' => 'Could not connect to the mail server: ', 'tls' => 'The secure connection failed: ', 'auth' => 'The mail server refused the login: '][$e['scope'] ?? ''] ?? '';
    return $prefix . (string) ($e['reply'] ?? 'unknown error');
}

/** The server could not be used at all: wait and try again, or pause when only the admin can fix it. */
function waizEmailServerTrouble(PDO $db, array $err): array
{
    $msg = waizEmailOpenMessage($err);
    if (in_array($err['scope'] ?? '', ['auth', 'config'], true)) {
        waizEmailPauseAll($db, waizEmailSentence($msg) . ' Fix it in Mail server & speed, then press Resume.');
        return ['state' => 'paused', 'reason' => $msg];
    }
    if (waizEmailLimitReply((int) ($err['code'] ?? 0), (string) ($err['reply'] ?? ''))) {
        waizEmailHold(time() + 1800, 'The mail server asked to slow down: ' . (string) $err['reply'] . ' Sending continues automatically.');
        return ['state' => 'limit', 'reason' => $msg];
    }
    $fails = (int) (waizEmailSettingsRaw()['conn_fails'] ?? 0) + 1;
    if ($fails >= 6) {
        waizEmailSettingPut('conn_fails', '0');
        waizEmailHold(0, '');
        waizEmailPauseAll($db, waizEmailSentence($msg) . ' That happened 6 times in a row. Check Mail server & speed, then press Resume.');
        return ['state' => 'paused', 'reason' => $msg];
    }
    waizEmailSettingPut('conn_fails', (string) $fails);
    $wait = 60 * min(30, 2 ** ($fails - 1));
    waizEmailHold(time() + $wait, waizEmailSentence($msg) . ' Trying again automatically.');
    return ['state' => 'retrying', 'reason' => $msg, 'wait' => $wait];
}

/** One pass of the sender. Safe to call from anywhere at any time: one pass runs at a time. */
function waizEmailWorkerTick(float $budget = 15.0): array
{
    $db = getDB();
    waizEmailSchema($db);
    if ((int) $db->query("SELECT GET_LOCK('waiz_email_worker', 0)")->fetchColumn() !== 1) return ['state' => 'busy'];
    try {
        return waizEmailWorkerRun($db, microtime(true) + max(1.0, min(40.0, $budget)));
    } finally {
        try { $db->query("SELECT RELEASE_LOCK('waiz_email_worker')"); } catch (Throwable $e) {}
    }
}

function waizEmailWorkerRun(PDO $db, float $deadline): array
{
    $now = time();
    // A pass that died while sending: its rows may or may not have arrived — failed, never retried by themselves.
    $stale = $db->prepare("SELECT DISTINCT campaign_id FROM waiz_email_queue WHERE status = 'sending' AND locked_at < ?");
    $stale->execute([$now - WAIZ_EMAIL_STALE_SECONDS]);
    foreach ($stale->fetchAll(PDO::FETCH_COLUMN) ?: [] as $cid) {
        $db->prepare("UPDATE waiz_email_queue SET status = 'failed', error = ? WHERE campaign_id = ? AND status = 'sending' AND locked_at < ?")
           ->execute(['Sending was interrupted; this email may have arrived, so it is not retried automatically. Use Retry failed to send it again.', (int) $cid, $now - WAIZ_EMAIL_STALE_SECONDS]);
        waizEmailRefreshCounts($db, (int) $cid);
    }
    $db->prepare('DELETE FROM waiz_email_sendlog WHERE sent_at < ?')->execute([$now - 3 * 86400]);

    $row = $db->query("SELECT * FROM waiz_email_campaigns WHERE status = 'sending' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if (!$row) return ['state' => 'idle'];
    $c = waizEmailCampaignRow($row);
    $cid = $c['id'];
    $raw = waizEmailSettingsRaw();
    if ((int) ($raw['pause_until'] ?? 0) > $now) return ['state' => 'waiting', 'campaign' => $cid, 'until' => (int) $raw['pause_until'], 'note' => (string) ($raw['pause_note'] ?? '')];
    $s = waizEmailSettings();
    $lim = waizEmailLimits($s);
    $allow = min($lim['left_minute'], $lim['left_today']);
    if ($allow <= 0) return ['state' => $lim['left_today'] <= 0 ? 'daily_limit' : 'minute_limit', 'campaign' => $cid, 'until' => $lim['left_today'] <= 0 ? $lim['next_day_at'] : $now + 60];
    $pick = $db->prepare("SELECT * FROM waiz_email_queue WHERE campaign_id = ? AND status = 'pending' AND next_at <= ? ORDER BY id LIMIT " . (int) $allow);
    $pick->execute([$cid, $now]);
    $rows = $pick->fetchAll(PDO::FETCH_ASSOC) ?: [];
    if (!$rows) { waizEmailRefreshCounts($db, $cid); return ['state' => 'nothing_due', 'campaign' => $cid]; }

    $srv = waizEmailServer();
    if (!$srv['ready']) {
        waizEmailPauseAll($db, 'The mail server is not set up. Open Mail server & speed, then press Resume.');
        return ['state' => 'paused', 'reason' => 'not set up'];
    }
    $t = waizEmailTransport($srv);
    $err = $t->open();
    if ($err !== null) return waizEmailServerTrouble($db, $err) + ['campaign' => $cid];
    if ((int) ($raw['conn_fails'] ?? 0) !== 0) waizEmailSettingPut('conn_fails', '0');
    if ((string) ($raw['pause_note'] ?? '') !== '') waizEmailHold(0, '');

    $origin = (string) $s['site_origin'];
    $hashes = array_values(array_unique(array_map(static fn(array $r): string => (string) $r['email_hash'], $rows)));
    $u = $db->prepare('SELECT email_hash FROM waiz_email_unsubscribes WHERE email_hash IN (' . implode(',', array_fill(0, count($hashes), '?')) . ')');
    $u->execute($hashes);
    $unsub = array_flip($u->fetchAll(PDO::FETCH_COLUMN) ?: []);
    $status = $db->prepare('SELECT status FROM waiz_email_campaigns WHERE id = ?');
    $claim = $db->prepare("UPDATE waiz_email_queue SET status = 'sending', locked_at = ? WHERE id = ? AND status = 'pending'");
    $requeue = $db->prepare("UPDATE waiz_email_queue SET status = 'pending', locked_at = 0 WHERE id = ? AND status = 'sending'");
    $done = $db->prepare("UPDATE waiz_email_queue SET status = ?, attempts = attempts + 1, sent_at = ?, next_at = ?, locked_at = 0, error = ? WHERE id = ?");
    $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'retry' => 0];
    $state = 'sent';
    $rejects = 0;
    foreach ($rows as $i => $r) {
        if (microtime(true) > $deadline) { $state = 'time'; break; }
        if ($i > 0 && $i % 5 === 0) {   // Pause and Cancel take effect within a few emails
            $status->execute([$cid]);
            if ((string) $status->fetchColumn() !== 'sending') { $state = 'stopped'; break; }
        }
        $rid = (int) $r['id'];
        if (isset($unsub[$r['email_hash']]) || !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
            $db->prepare("UPDATE waiz_email_queue SET status = 'skipped', error = ? WHERE id = ? AND status = 'pending'")
               ->execute([isset($unsub[$r['email_hash']]) ? 'Unsubscribed' : 'Invalid address', $rid]);
            $stats['skipped']++;
            continue;
        }
        $claim->execute([time(), $rid]);
        if ($claim->rowCount() !== 1) continue;
        $res = $t->send((string) $srv['from_email'], (string) $r['email'], waizEmailBuild($srv, $c, $r, $origin));
        $verdict = waizEmailVerdict($res);
        $reply = mb_substr(trim((($res['code'] ?? 0) ? $res['code'] . ' ' : '') . (string) ($res['reply'] ?? '')), 0, 250);
        $attempt = (int) $r['attempts'] + 1;
        if ($verdict === 'sent') {
            $done->execute(['sent', time(), 0, '', $rid]);
            waizEmailLogSent($db, 'campaign');
            $stats['sent']++;
            $rejects = 0;
            continue;
        }
        if ($verdict === 'recipient_fail') { $done->execute(['failed', 0, 0, $reply, $rid]); $stats['failed']++; continue; }
        if ($verdict === 'recipient_retry') {
            if ($attempt >= WAIZ_EMAIL_MAX_ATTEMPTS) { $done->execute(['failed', 0, 0, $reply, $rid]); $stats['failed']++; }
            else { $done->execute(['pending', 0, time() + 900 * $attempt, $reply, $rid]); $stats['retry']++; }
            continue;
        }
        if ($verdict === 'message_reject') {
            $done->execute(['failed', 0, 0, $reply, $rid]);
            $stats['failed']++;
            if (++$rejects >= 3) {
                waizEmailPauseAll($db, 'The mail server refused the email 3 times in a row: ' . waizEmailSentence($reply) . ' Change the content or the sender, then press Resume (Retry failed sends those again).');
                $state = 'paused';
                break;
            }
            continue;
        }
        if ($verdict === 'unknown') {
            $done->execute(['failed', 0, 0, 'The connection dropped before the mail server confirmed this email; it may have arrived, so it is not retried automatically.', $rid]);
            $stats['failed']++;
            $state = 'connection';
            break;
        }
        // The whole server, not this person: put the email back untouched and stop this pass.
        $requeue->execute([$rid]);
        if ($verdict === 'limit') {
            $daily = preg_match('/\b(daily|per day|a day|24 ?h(ou)?rs?)\b/i', $reply) === 1;
            $until = $daily ? waizEmailDayStart(time()) + 86400 + 120 : time() + 1800;
            waizEmailHold($until, 'The mail server\'s sending limit was reached (' . $reply . '). Sending continues automatically.');
            $state = 'limit';
        } elseif ($verdict === 'sender') {
            waizEmailPauseAll($db, 'The mail server did not accept the sender address ' . $srv['from_email'] . ': ' . waizEmailSentence($reply) . ' Fix it in Mail server & speed, then press Resume.');
            $state = 'paused';
        } elseif ($verdict === 'server_retry') {
            waizEmailHold(time() + 300, 'The mail server asked to try again later (' . $reply . '). Sending continues automatically.');
            $state = 'retrying';
        } else {   // conn_lost
            waizEmailServerTrouble($db, ['scope' => 'connect', 'code' => 0, 'reply' => (string) ($res['reply'] ?? 'The connection was lost.')]);
            $state = 'connection';
        }
        break;
    }
    $t->close();
    waizEmailRefreshCounts($db, $cid);
    return ['state' => $state, 'campaign' => $cid] + $stats;
}

/** A test copy to the admin (at most 3 addresses) — sent at once, counted toward the limits, never queued. */
function waizEmailSendTest(array $in, string $to, string $sampleName = ''): array
{
    $clean = waizEmailClean($in);
    if (!$clean['ok']) return ['ok' => false, 'errors' => $clean['errors'], 'message' => (string) reset($clean['errors'])];
    $list = array_values(array_unique(array_filter(array_map('waizEmailNormalize', preg_split('/[\s,;]+/', $to) ?: []))));
    if (!$list) return ['ok' => false, 'errors' => ['test_to' => 'Enter your email address.'], 'message' => 'Enter the address to send the test to.'];
    if (count($list) > 3) return ['ok' => false, 'errors' => ['test_to' => 'At most 3 addresses.'], 'message' => 'Send a test to at most 3 addresses.'];
    foreach ($list as $a) if (!filter_var($a, FILTER_VALIDATE_EMAIL)) return ['ok' => false, 'errors' => ['test_to' => 'Check the address.'], 'message' => '"' . $a . '" is not a valid email address.'];
    $srv = waizEmailServer();
    if (!$srv['ready']) return ['ok' => false, 'message' => 'Set up the mail server first (Mail server & speed).'];
    $s = waizEmailSettings();
    if (waizEmailLimits($s)['left_today'] < count($list)) return ['ok' => false, 'message' => 'Today\'s sending limit is used up. Raise it in Mail server & speed, or try tomorrow.'];
    $t = waizEmailTransport($srv);
    $err = $t->open();
    if ($err !== null) return ['ok' => false, 'message' => waizEmailOpenMessage($err)];
    $c = $clean['data'] + ['id' => 0];
    $c['subject'] = '[Test] ' . $c['subject'];
    $db = getDB();
    $results = [];
    foreach ($list as $a) {
        $res = $t->send((string) $srv['from_email'], $a, waizEmailBuild($srv, $c, ['email' => $a, 'name' => $sampleName], (string) $s['site_origin']));
        if ($res['ok']) waizEmailLogSent($db, 'test');
        $results[] = ['to' => $a, 'ok' => (bool) $res['ok'], 'message' => $res['ok'] ? ($srv['local'] ? 'Saved to the local outbox (this computer never sends real email).' : 'Accepted by the mail server.')
                                                                              : trim((($res['code'] ?? 0) ? $res['code'] . ' ' : '') . (string) $res['reply'])];
    }
    $t->close();
    waizEmailSettingPut('last_test_to', implode(', ', $list));
    $ok = !in_array(false, array_column($results, 'ok'), true);
    return ['ok' => $ok, 'local' => $srv['local'], 'results' => $results,
            'message' => $ok ? ($srv['local'] ? 'Test saved to the local outbox.' : 'Test sent — check your inbox (and the spam folder).') : (string) ($results[array_search(false, array_column($results, 'ok'), true)]['message'] ?? 'The test could not be sent.')];
}

/** "Test connection": connects and logs in (sends nothing). Uses what is typed in the form when given. */
function waizEmailTestConnection(array $in = []): array
{
    $override = null;
    if (trim((string) ($in['smtp_host'] ?? '')) !== '') {
        $raw = waizEmailSettingsRaw();
        $secure = (string) ($in['smtp_secure'] ?? 'ssl');
        $override = ['host' => strtolower(trim((string) $in['smtp_host'])), 'port' => max(1, min(65535, (int) ($in['smtp_port'] ?? 465))),
                     'secure' => in_array($secure, ['ssl', 'tls', 'none'], true) ? $secure : 'ssl', 'user' => trim((string) ($in['smtp_user'] ?? '')),
                     'pass' => (string) ($in['smtp_pass'] ?? '') !== '' ? (string) $in['smtp_pass'] : waizEmailDecrypt((string) ($raw['smtp_pass'] ?? '')),
                     'insecure' => !empty($in['smtp_insecure'])];
    }
    $srv = waizEmailServer($override);
    if ($srv['host'] === '') return ['ok' => false, 'message' => 'Enter the mail server first.'];
    $srv['local'] = false;   // a login check sends nothing, so it may reach the real server from here too
    $t = waizEmailTransport($srv);
    $started = microtime(true);
    $err = $t->open();
    if ($err !== null) return ['ok' => false, 'message' => waizEmailOpenMessage($err)];
    $t->close();
    return ['ok' => true, 'message' => 'Connected and signed in to ' . $srv['host'] . ' in ' . number_format(microtime(true) - $started, 1) . ' s. Nothing was sent.'];
}

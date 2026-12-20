<?php
declare(strict_types=1);

namespace Waiz\Promoters\Lib;

/**
 * Runtime configuration: defaults ← WPR_* environment ← protected config file.
 *
 * The config file is protected/promoters.production.php when it exists (the
 * live server's own settings, installed by the deploy installer), otherwise
 * protected/promoters.local.php (a developer machine). A developer's local
 * file uploaded by mistake can therefore never replace the live settings.
 *
 * Secrets never leave this class except to the provider adapters that need
 * them. `publicReadiness()` is what the Dashboard shows: presence, never value.
 */
final class Config
{
    private static ?array $runtime = null;
    private static ?array $defaults = null;
    private static array $override = [];

    public static function defaults(): array
    {
        return self::$defaults ??= require WPR_ROOT . '/config/defaults.php';
    }

    public static function runtime(): array
    {
        if (self::$runtime !== null) return self::$runtime;
        $cfg = self::defaults()['runtime'];

        foreach (array_keys($cfg) as $key) {
            $env = getenv('WPR_' . strtoupper($key));
            if ($env !== false && $env !== '') {
                $cfg[$key] = $key === 'encryption_keys' ? (json_decode($env, true) ?: []) : $env;
            }
        }

        $file = getenv('WPR_CONFIG') ?: '';
        if ($file === '' || !is_file($file)) $file = WAIZ_ROOT . '/protected/promoters.production.php';
        if (!is_file($file)) $file = WAIZ_ROOT . '/protected/promoters.local.php';
        if (is_file($file)) {
            $local = require $file;
            if (is_array($local)) $cfg = array_replace($cfg, $local);
        }

        // A separately uploaded bot credential never replaces database,
        // storage or encryption settings already installed on the host.
        $botFile = WAIZ_ROOT . '/protected/promoters.bot.php';
        if (is_file($botFile)) {
            $bot = require $botFile;
            if (is_array($bot)) {
                foreach (['bot_token', 'bot_username'] as $key) {
                    if (is_string($bot[$key] ?? null) && $bot[$key] !== '') $cfg[$key] = $bot[$key];
                }
            }
        }

        // Test harness override. CLI only, or a loopback harness that defined
        // WPR_TEST_HARNESS itself — a web request can never set this.
        if (self::$override && (PHP_SAPI === 'cli' || defined('WPR_TEST_HARNESS'))) {
            $cfg = array_replace($cfg, self::$override);
        }

        /* A value still written as a guide placeholder ("<from TikTok>",
           "/home/<user>/promoters-media") is not a value: the default applies. */
        $defaults = self::defaults()['runtime'];
        foreach ($cfg as $k => $v) {
            if (is_string($v) && preg_match('/<[^<>]{1,80}>/', $v)) $cfg[$k] = $defaults[$k] ?? '';
            elseif (is_array($v) && $k === 'encryption_keys') $cfg[$k] = array_filter($v, static fn($x) => is_string($x) && !preg_match('/<[^<>]{1,80}>/', $x));
        }
        if (!in_array($cfg['env'], ['development', 'staging', 'production'], true)) $cfg['env'] = 'production';
        /* 2026-10-05: nothing the live site needs may depend on a hand-edited
           file being right. No webhook secret configured → one derived from
           the bot token (private, stable for that token; a new token simply
           re-registers the webhook). No usable encryption key → one generated
           ONCE on this server (protected/promoters.keys.php, never shipped,
           never overwritten). */
        if (strlen((string) $cfg['webhook_secret']) < 24 && (string) $cfg['bot_token'] !== '') {
            $cfg['webhook_secret'] = rtrim(strtr(base64_encode(hash_hmac('sha256', 'wpr-webhook|' . $cfg['bot_token'], 'waiz-promoters', true)), '+/', '-_'), '=');
        }
        if (!self::keysUsable($cfg) && !(self::$override && PHP_SAPI === 'cli')) {
            $own = self::serverKeys();
            if ($own) $cfg = array_replace($cfg, $own);
        }
        /* 2026-10-04: a developer's config uploaded to the live server
           (env development, root@127.0.0.1, base_url localhost, bot_delivery
           log) took Promoters down. Development settings can never apply on
           the public server: it runs as production whatever the file says,
           and the machine-only values fall back to defaults. */
        if ($cfg['env'] !== 'production' && self::onPublicServer() && !(self::$override && PHP_SAPI === 'cli')) $cfg = self::forPublicServer($cfg);
        return self::$runtime = $cfg;
    }

    private static function keysUsable(array $cfg): bool
    {
        $id = (string) ($cfg['encryption_key_id'] ?? '');
        $keys = (array) ($cfg['encryption_keys'] ?? []);
        return $id !== '' && isset($keys[$id]) && strlen((string) base64_decode((string) $keys[$id], true)) === 32;
    }

    /**
     * This server's own encryption key, created the first time it is needed.
     * The file is opened with 'x' (create-only), so two first requests at the
     * same moment cannot each write a different key: the loser reads the
     * winner's. Returns [] when protected/ is not writable (health then says
     * encryption is missing, as before).
     */
    private static function serverKeys(): array
    {
        $file = WAIZ_ROOT . '/protected/promoters.keys.php';
        $read = static function () use ($file): array {
            $k = @include $file;
            return is_array($k) && self::keysUsable($k) ? ['encryption_keys' => $k['encryption_keys'], 'encryption_key_id' => $k['encryption_key_id']] : [];
        };
        if (is_file($file)) return $read();
        if (!is_dir(dirname($file)) || !is_writable(dirname($file))) return [];
        $id = 'k' . gmdate('ymd');
        $body = "<?php\n// Promoters encryption key, generated on this server " . gmdate('Y-m-d H:i') . " UTC.\n"
            . "// Keep it: payout details saved with it cannot be read without it. Never upload another copy over it.\n"
            . 'return ' . var_export(['encryption_key_id' => $id, 'encryption_keys' => [$id => base64_encode(random_bytes(32))]], true) . ";\n";
        $fh = @fopen($file, 'x');
        if ($fh) { fwrite($fh, $body); fclose($fh); @chmod($file, 0640); }
        clearstatcache(true, $file);
        return is_file($file) ? $read() : [];
    }

    /** A development/staging config as the public server must run it. */
    public static function forPublicServer(array $cfg): array
    {
        if (($cfg['env'] ?? '') === 'production') return $cfg;
        $cfg['coerced_from'] = (string) ($cfg['env'] ?? '');
        $cfg['env'] = 'production';
        if (preg_match('~//(localhost|127\.0\.0\.1|\[::1\])([:/]|$)~i', (string) ($cfg['base_url'] ?? ''))) $cfg['base_url'] = '';
        if (preg_match('/host=(localhost|127\.0\.0\.1)/i', (string) ($cfg['db_dsn'] ?? '')) && in_array((string) ($cfg['db_user'] ?? ''), ['root', ''], true)) {
            $cfg['db_dsn'] = ''; $cfg['db_user'] = ''; $cfg['db_password'] = '';
        }
        if (($cfg['bot_delivery'] ?? '') === 'log') $cfg['bot_delivery'] = 'live';
        if (preg_match('~^[A-Za-z]:[\\\\/]~', (string) ($cfg['storage_local_path'] ?? ''))) $cfg['storage_local_path'] = '';   // C:\… or C:/…
        return $cfg;
    }

    /**
     * True on the real website: a web request for a non-loopback host, or a
     * CLI run (the cron worker) from a project that lives under /home/ (the
     * hosting account). A developer machine is neither.
     */
    public static function onPublicServer(): bool
    {
        if (PHP_SAPI === 'cli') return str_starts_with(str_replace('\\', '/', (string) WAIZ_ROOT), '/home/');
        $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true)) return false;
        return !preg_match('/\.(test|local|localhost)$/', $host);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::runtime()[$key] ?? $default;
    }

    public static function env(): string { return (string) self::get('env', 'production'); }
    public static function isDevelopment(): bool { return self::env() === 'development'; }

    /** CLI tests pin the database and providers here before first use. */
    public static function override(array $values): void
    {
        self::$override = $values;
        self::$runtime = null;
    }

    public static function botUsername(): string
    {
        return ltrim((string) self::get('bot_username', 'waizearnpromoters_bot'), '@');
    }

    /** Absolute site base without a trailing slash, e.g. https://waizearn.com */
    public static function baseUrl(): string
    {
        $base = rtrim((string) self::get('base_url', ''), '/');
        if ($base !== '') return $base;
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'waizearn.com');
        return 'https://' . $host;
    }

    public static function promotersUrl(string $path = ''): string
    {
        return self::baseUrl() . '/promoters/' . ltrim($path, '/');
    }

    public static function miniAppLink(string $startapp = 'home'): string
    {
        return 'https://t.me/' . self::botUsername() . '?startapp=' . rawurlencode($startapp);
    }


    /** Presence of every integration secret, for readiness panels. Never values. */
    public static function publicReadiness(): array
    {
        $c = self::runtime();
        return [
            'env'               => $c['env'],
            'database'          => Db::candidates() !== [],
            'database_source'   => Db::source() ?: (Db::candidates()[0]['label'] ?? 'unconfigured'),
            'bot_token'         => $c['bot_token'] !== '',
            'webhook_secret'    => strlen((string) $c['webhook_secret']) >= 24,
            'encryption_key'    => Crypto::ready(),
            'config_file'       => is_file(WAIZ_ROOT . '/protected/promoters.production.php') ? 'promoters.production.php' : 'promoters.local.php',
            'storage_driver'    => $c['storage_driver'],
            's3_configured'     => $c['s3_bucket'] !== '' && $c['s3_access_key'] !== '' && $c['s3_secret_key'] !== '',
            'paypal_mode'       => $c['paypal_mode'],
            'paypal_configured' => $c['paypal_client_id'] !== '' && $c['paypal_client_secret'] !== '',
            'paypal_webhook'    => $c['paypal_webhook_id'] !== '',
            'trusted_country_header' => $c['trusted_country_header'] !== '',
            'social_proxy'      => trim((string) ($c['social_proxy'] ?? '')) !== '',
        ];
    }
}

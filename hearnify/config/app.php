<?php
declare(strict_types=1);

$localPath = dirname(__DIR__, 2) . '/protected/hearnify.local.php';
$local = is_file($localPath) ? (array) require $localPath : [];
require_once dirname(__DIR__, 2) . '/shared/local-demo.php';
// Keep the hosted credentials intact. This separate connection is used only
// when both the browser address and TCP peer are on the local computer.
$demoDbPath = dirname(__DIR__, 2) . '/protected/hearnify.demo-db.php';
$demoDb = waizLocalDemoRequest() && is_file($demoDbPath) ? (array) require $demoDbPath : [];
$managed = (array) ($GLOBALS['WAIZ_HEARNIFY_DB_OVERRIDE'] ?? []);
// The database the dashboard verified (Database & Storage). Without this the
// mini app never saw a Hostinger database connected there.
if (!$managed) {
    $managedPath = dirname(__DIR__, 2) . '/protected/hearnify.db.php';
    if (is_file($managedPath)) { $m = require $managedPath; if (is_array($m) && !empty($m['db_host']) && !empty($m['db_name'])) $managed = $m; }
}
if ($demoDb) $managed = $demoDb;
// The Audius developer app (key + bearer token). Server-only, like the file
// above: protected/ is refused over the web, and neither value is ever sent to
// the browser — the stream proxy and the catalogue calls use them in PHP.
$audiusPath = dirname(__DIR__, 2) . '/protected/audius.local.php';
$audius = is_file($audiusPath) ? (array) require $audiusPath : [];

return [
    'env' => getenv('APP_ENV') ?: 'production',
    'app_name' => 'Hearnify',
    /*
     * Where this app is mounted on the web, with NO trailing slash.
     *
     * This used to be the constant '/waiz/hearnify', which is only true on the
     * XAMPP box. On the live host the app is served from waizearn.com/hearnify/,
     * so every absolute URL built from it — the stylesheet, the manifest, the
     * icon, the avatar paths — pointed at /waiz/hearnify/… and 404'd. The page
     * still rendered, because the HTML is fine; it simply arrived with no CSS.
     * That is exactly the "no design in Telegram" report, and nothing anywhere
     * says so, because a 404 on a stylesheet is not an error the app can see.
     *
     * So it is DERIVED, and the constant is only the last resort:
     *   1. HEARNIFY_BASE_PATH, when an operator sets one explicitly;
     *   2. this folder's position under DOCUMENT_ROOT — exact, and right at
     *      /waiz/hearnify and /hearnify alike with no configuration at all;
     *   3. the app folder's name inside the request's own script path, for
     *      hosts that report a DOCUMENT_ROOT the app does not sit under;
     *   4. the historical value, so CLI keeps working.
     */
    'base_path' => (static function (): string {
        $norm    = static fn (string $v): string => rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $v), '/');
        $appDir  = $norm((string) (realpath(dirname(__DIR__)) ?: dirname(__DIR__)));
        $docRoot = $norm((string) (realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: ''));
        $script  = str_replace(DIRECTORY_SEPARATOR, '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $folder  = basename($appDir);

        // Accept an environment override only when it actually matches this
        // HTTP request. A production server inherited `/waiz/hearnify` from the
        // XAMPP machine; trusting it made every live asset and API URL a 404.
        $env = rtrim(trim((string) (getenv('HEARNIFY_BASE_PATH') ?: '')), '/');
        if ($env !== '' && ($script === '' || $script === $env || str_starts_with($script, $env . '/'))) return $env;

        // Windows reports these with different capitalisation (C:/ vs c:/),
        // which would make the comparison fail on the machine it is tested on.
        $fold = static fn (string $v): string => DIRECTORY_SEPARATOR !== '/' ? strtolower($v) : $v;

        if ($docRoot !== '' && str_starts_with($fold($appDir) . '/', $fold($docRoot) . '/')) {
            $rel = substr($appDir, strlen($docRoot));
            if ($rel !== '') return rtrim($rel, '/');
        }

        if ($folder !== '' && ($cut = strpos($script, '/' . $folder . '/')) !== false) {
            return substr($script, 0, $cut + strlen($folder) + 1);
        }

        return '/waiz/hearnify';
    })(),
    // Environment values always win in production. The local file makes the
    // dedicated Hearnify schema usable in XAMPP without touching app code.
    'db_host' => getenv('HEARNIFY_DB_HOST') ?: (string) ($managed['db_host'] ?? $local['db_host'] ?? ''),
    // A blank port in the dashboard form used to become (int)'' = 0, then port 1:
    // the test passed on 3306 while every real connection timed out.
    'db_port' => (int) (getenv('HEARNIFY_DB_PORT') ?: (($managed['db_port'] ?? '') ?: (($local['db_port'] ?? '') ?: 3306))),
    'db_name' => getenv('HEARNIFY_DB_NAME') ?: (string) ($managed['db_name'] ?? $local['db_name'] ?? ''),
    'db_user' => getenv('HEARNIFY_DB_USER') ?: (string) ($managed['db_user'] ?? $local['db_user'] ?? ''),
    'db_pass' => getenv('HEARNIFY_DB_PASS') ?: (string) ($managed['db_pass'] ?? $local['db_pass'] ?? ''),
    'db_charset' => getenv('HEARNIFY_DB_CHARSET') ?: (string) ($local['db_charset'] ?? 'utf8mb4'),
    'learnify_db_host' => getenv('LEARNIFY_DB_HOST') ?: ($local['learnify_db_host'] ?? null),
    'learnify_db_name' => getenv('LEARNIFY_DB_NAME') ?: ($local['learnify_db_name'] ?? 'demo_db'),
    'learnify_db_user' => getenv('LEARNIFY_DB_USER') ?: ($local['learnify_db_user'] ?? null),
    'learnify_db_pass' => getenv('LEARNIFY_DB_PASS') !== false ? getenv('LEARNIFY_DB_PASS') : ($local['learnify_db_pass'] ?? null),
    // The protected app-local pair is authoritative when present. A stale host
    // environment value from another bot otherwise makes every legitimate
    // @hearnify_bot signature fail while the Telegram profile still paints.
    'telegram_bot_token' => (string) (($local['telegram_bot_token'] ?? '') ?: (getenv('HEARNIFY_TELEGRAM_BOT_TOKEN') ?: '')),
    'telegram_bot_username' => ltrim((string) (($local['telegram_bot_username'] ?? '') ?: (getenv('HEARNIFY_TELEGRAM_BOT_USERNAME') ?: 'HearnifyBot')), '@'),
    'telegram_auth_max_age' => (int) (getenv('HEARNIFY_TELEGRAM_AUTH_MAX_AGE') ?: 86400),
    'audius_api_key' => getenv('HEARNIFY_AUDIUS_API_KEY') ?: (string) (($local['audius_api_key'] ?? '') ?: ($audius['api_key'] ?? '')),
    'audius_bearer_token' => getenv('HEARNIFY_AUDIUS_BEARER_TOKEN') ?: (string) (($local['audius_bearer_token'] ?? '') ?: ($audius['bearer_token'] ?? '')),
    'audius_app_name' => (string) (($audius['app_name'] ?? '') ?: 'Hearnify'),
    'audius_api_base' => getenv('HEARNIFY_AUDIUS_API_BASE') ?: 'https://api.audius.co/v1',
    // Audius IS the catalogue now (listener uploads were removed 2026-09-11).
    // On unless HEARNIFY_MUSIC_PROVIDER_ENABLED=0; the dashboard switch
    // (hf_reward_settings.audius_enabled) can also pause it — see hfAudiusEnabled().
    'music_provider_enabled' => getenv('HEARNIFY_MUSIC_PROVIDER_ENABLED') !== false
        ? filter_var(getenv('HEARNIFY_MUSIC_PROVIDER_ENABLED'), FILTER_VALIDATE_BOOL) : true,
    'reward_only_approved_tracks' => filter_var(getenv('HEARNIFY_REWARD_ONLY_APPROVED_TRACKS') ?: '0', FILTER_VALIDATE_BOOL),
    'audius_reward_eligible_default' => filter_var(getenv('HEARNIFY_AUDIUS_REWARD_ELIGIBLE') ?: '1', FILTER_VALIDATE_BOOL),
    'ads_enabled' => filter_var(getenv('HEARNIFY_ADS_ENABLED') ?: '1', FILTER_VALIDATE_BOOL),
    'ad_provider' => getenv('HEARNIFY_AD_PROVIDER') ?: 'monetag',
    // Monetag's SDK and zone; RichAds comes from shared Ad Management.
    'monetag_zone' => getenv('HEARNIFY_MONETAG_ZONE') ?: (string) ($local['monetag_zone'] ?? '11623093'),
    'monetag_sdk_url' => getenv('HEARNIFY_MONETAG_SDK_URL') ?: 'https://libtl.com/sdk.js',
    // NOTE: the In-App Interstitial settings were removed on purpose. Hearnify
    // shows REWARDED ads only — user-initiated, and paid for. An automatic
    // interstitial on open costs the same impression, pays the listener
    // nothing, and is the fastest way to lose them. Do not reinstate it.

    // The server-to-server Reward URL is SHARED by all three apps and lives at
    // a Hearnify-local key. Only the block id is per-app.
];

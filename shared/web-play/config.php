<?php
declare(strict_types=1);
// A library: requested directly over HTTP it answers 404 and runs nothing.
if (PHP_SAPI !== 'cli' && realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) { http_response_code(404); exit; }
/**
 * Browser play settings (2026-12-16): one row per site in the main database (waiz_web_settings), edited on the dashboard
 * (Company › Browser Play). Nothing here is read by the Telegram Mini Apps.
 *
 *   mode            off: /play is an ordinary missing page · preview: only the listed testers can sign in · on: everyone
 *   google_client_id  the OAuth web client whose authorised JavaScript origins include https://<app>.waizearn.com
 *   telegram_bot    the app's own bot username for "Connect Telegram" (BotFather › /setdomain → <app>.waizearn.com)
 *   multitag        the MultiTag snippet Monetag gave for THIS subdomain (the site whose /sw.js it verified)
 *   direct_links    Monetag Direct Link URLs: every reward button opens one, then "Claim reward" pays
 *   dwell_seconds   how long a sponsor page must have been open before its reward can be claimed
 *   reward_percent  what every claim pays, as a % of one ad's reward in the Telegram Mini App (owner 2026-12-17: 200 = 2×)
 *   funding_percent what one claim is booked as, as a % of the app's Watch Value (+10 % = 110). Kept apart from the
 *                   rewards on purpose: Pald Earn books it as money Monetag owes, so it must never grow with a reward.
 *                   Round and mission bonuses (browser-only amounts) grow with it, so they stay paid for by their claims.
 *   (Before 2026-12-17 one bonus_percent did both at +10 %; a saved bonus_percent is now ignored.)
 *
 * The environment can switch a site on (WAIZ_WEB_PLAY="paldearn,learnify") and add accepted Google client IDs
 * (WAIZ_GOOGLE_CLIENT_IDS); it never switches a site off that the dashboard turned on, and never holds a secret here.
 */

require_once dirname(__DIR__) . '/app-dbs.php';

const WAIZ_WEB_MODES = ['off', 'preview', 'on'];
/** Never valid for these sites: Lorcove's own MultiTag zone (kit: "Never copy Lorcove zone 323783"). */
const WAIZ_WEB_FOREIGN_ZONES = ['323783'];

function waizWebDefaults(): array
{
    return [
        'mode' => 'off', 'testers' => [], 'google_client_id' => '', 'telegram_bot' => '',
        'multitag' => '', 'direct_links' => [],
        'dwell_seconds' => 15, 'cooldown_seconds' => 8, 'daily_claims' => 100, 'reward_percent' => 200, 'funding_percent' => 110,
        'guard_brave' => true, 'guard_adblock' => true,
        'missions' => [], 'activity' => [], 'support_url' => '',
    ];
}

/** The settings table (DDL: never inside a transaction). */
function waizWebSettingsDb(): ?PDO
{
    static $ready = [];
    $db = waizMainPdo();
    if (!$db instanceof PDO) return null;
    $k = spl_object_id($db);
    if (!isset($ready[$k]) && !$db->inTransaction()) {
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_web_settings (
            app VARCHAR(16) NOT NULL PRIMARY KEY, settings_json MEDIUMTEXT NOT NULL, updated_at INT NOT NULL, updated_by VARCHAR(80) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $ready[$k] = true;
    }
    return $db;
}

/** One site's settings: defaults ← saved row ← environment. An unreadable database means "off" (fail closed). */
function waizWebSettings(string $app, bool $fresh = false): array
{
    static $memo = [];
    if (isset($GLOBALS['waiz_web_settings_override'][$app])) return waizWebNormalizeSettings((array) $GLOBALS['waiz_web_settings_override'][$app] + waizWebDefaults());
    if (!$fresh && isset($memo[$app])) return $memo[$app];
    $saved = [];
    try {
        $db = waizWebSettingsDb();
        if ($db) {
            $q = $db->prepare('SELECT settings_json FROM waiz_web_settings WHERE app = ?');
            $q->execute([$app]);
            $saved = json_decode((string) ($q->fetchColumn() ?: '{}'), true) ?: [];
        }
    } catch (Throwable $e) {
        error_log('waizWebSettings: ' . $e->getMessage());
        $saved = ['mode' => 'off'];
    }
    $s = waizWebNormalizeSettings($saved + waizWebDefaults());
    $env = array_filter(array_map('trim', explode(',', strtolower((string) getenv('WAIZ_WEB_PLAY')))));
    if (in_array($app, $env, true)) $s['mode'] = 'on';
    return $memo[$app] = $s;
}

function waizWebMode(string $app): string
{
    return in_array($app, ['learnify', 'hearnify', 'paldearn'], true) ? waizWebSettings($app)['mode'] : 'off';
}

/** May this Google email use the site now? (preview: testers only) */
function waizWebAllowedEmail(string $app, string $email): bool
{
    $s = waizWebSettings($app);
    if ($s['mode'] === 'on') return true;
    if ($s['mode'] !== 'preview') return false;
    return $email !== '' && in_array(strtolower($email), $s['testers'], true);
}

/** A MultiTag snippet → ['src' => ..., 'zone' => ...] or null. Only the shape Monetag hands out is accepted. */
function waizWebParseMultitag(string $snippet): ?array
{
    $snippet = trim($snippet);
    if ($snippet === '' || strlen($snippet) > 400) return null;
    if (!preg_match('~^<script\s+([^<>]*?)\s*>\s*</script>$~i', $snippet, $m)) return null;
    // Walk the attributes in order; only spaces may sit between them. (2026-12-17: the old check removed each attribute
    // with str_replace, which also cut "async" out of "data-cfasync", and its src pattern used ~ inside a ~-delimited
    // regex: no snippet could ever pass. shared/web-play/tests/earn-test.php now feeds it Monetag's exact shape.)
    preg_match_all('~([a-z][a-z0-9-]*)(?:\s*=\s*"([^"<>]*)")?~i', $m[1], $attrs, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $a = [];
    $pos = 0;
    foreach ($attrs as $at) {
        if (trim(substr($m[1], $pos, $at[0][1] - $pos)) !== '') return null;
        $pos = $at[0][1] + strlen($at[0][0]);
        $name = strtolower($at[1][0]);
        if (!in_array($name, ['src', 'data-zone', 'async', 'data-cfasync'], true) || isset($a[$name])) return null;
        $a[$name] = isset($at[2]) && $at[2][1] >= 0 ? $at[2][0] : '';
    }
    if (trim(substr($m[1], $pos)) !== '') return null;
    $src = (string) ($a['src'] ?? '');
    $zone = (string) ($a['data-zone'] ?? '');
    if (!preg_match('#^https://([a-z0-9-]+(?:\.[a-z0-9-]+)+)(/[A-Za-z0-9._~/-]{1,200})$#D', $src) || !preg_match('/^\d{3,12}$/D', $zone)) return null;
    if (in_array($zone, WAIZ_WEB_FOREIGN_ZONES, true)) return null;
    return ['src' => $src, 'zone' => $zone, 'host' => (string) parse_url($src, PHP_URL_HOST)];
}

/** A Direct Link URL as stored, or null. */
function waizWebCleanLink(string $url): ?string
{
    $url = trim($url);
    if ($url === '' || strlen($url) > 500 || preg_match('~[\s"\'<>\\\\`]~', $url)) return null;
    if (!preg_match('~^https://([a-z0-9-]+(?:\.[a-z0-9-]+)+)(?::\d{2,5})?(/[^#]*)?$~i', $url, $m)) return null;
    if (preg_match('~(^|\.)waizearn\.com$~i', $m[1])) return null;   // a sponsor link, never one of our own pages
    return $url;
}

function waizWebNormalizeSettings(array $in): array
{
    $d = waizWebDefaults();
    $int = static fn(string $k, int $lo, int $hi): int => is_numeric($in[$k] ?? null) ? max($lo, min($hi, (int) $in[$k])) : $d[$k];
    $testers = [];
    foreach ((array) ($in['testers'] ?? []) as $e) {
        $e = strtolower(trim((string) $e));
        if (filter_var($e, FILTER_VALIDATE_EMAIL) && count($testers) < 50) $testers[] = $e;
    }
    $links = [];
    foreach ((array) ($in['direct_links'] ?? []) as $u) {
        $u = waizWebCleanLink((string) $u);
        if ($u !== null && !in_array($u, $links, true) && count($links) < 10) $links[] = $u;
    }
    $client = trim((string) ($in['google_client_id'] ?? ''));
    $bot = ltrim(trim((string) ($in['telegram_bot'] ?? '')), '@');
    $support = trim((string) ($in['support_url'] ?? ''));
    $tag = trim((string) ($in['multitag'] ?? ''));
    return [
        'mode' => in_array($in['mode'] ?? '', WAIZ_WEB_MODES, true) ? (string) $in['mode'] : 'off',
        'testers' => array_values(array_unique($testers)),
        'google_client_id' => preg_match('/^\d{6,30}-[a-z0-9]{10,64}\.apps\.googleusercontent\.com$/D', $client) ? $client : '',
        'telegram_bot' => preg_match('/^[A-Za-z][A-Za-z0-9_]{4,31}$/D', $bot) ? $bot : '',
        'multitag' => waizWebParseMultitag($tag) ? $tag : '',
        'direct_links' => $links,
        'dwell_seconds' => $int('dwell_seconds', 5, 120),
        'cooldown_seconds' => $int('cooldown_seconds', 0, 600),
        'daily_claims' => $int('daily_claims', 1, 1000),
        'reward_percent' => $int('reward_percent', 100, 200),
        'funding_percent' => $int('funding_percent', 50, 200),
        'guard_brave' => array_key_exists('guard_brave', $in) ? (bool) $in['guard_brave'] : $d['guard_brave'],
        'guard_adblock' => array_key_exists('guard_adblock', $in) ? (bool) $in['guard_adblock'] : $d['guard_adblock'],
        'missions' => is_array($in['missions'] ?? null) ? array_slice($in['missions'], 0, 20, true) : [],
        'activity' => is_array($in['activity'] ?? null) ? array_slice($in['activity'], 0, 10, true) : [],
        'support_url' => (preg_match('~^https://[^\s"\'<>]{4,300}$~', $support)) ? $support : '',
    ];
}

/**
 * Saves a site's settings from the dashboard. Fields that do not validate are refused with the reason (never silently
 * dropped), so the operator sees exactly what is live.
 */
function waizWebSaveSettings(string $app, array $in, string $actor): array
{
    if (!in_array($app, ['learnify', 'hearnify', 'paldearn'], true)) throw new DomainException('Unknown site.');
    $cur = waizWebSettings($app, true);
    $next = $cur;
    $errors = [];
    foreach (['mode', 'google_client_id', 'telegram_bot', 'multitag', 'support_url', 'dwell_seconds', 'cooldown_seconds', 'daily_claims', 'reward_percent', 'funding_percent', 'guard_brave', 'guard_adblock'] as $k) {
        if (array_key_exists($k, $in)) $next[$k] = $in[$k];
    }
    if (array_key_exists('testers', $in)) $next['testers'] = is_array($in['testers']) ? $in['testers'] : preg_split('/[\s,;]+/', (string) $in['testers'], -1, PREG_SPLIT_NO_EMPTY);
    if (array_key_exists('direct_links', $in)) $next['direct_links'] = is_array($in['direct_links']) ? $in['direct_links'] : preg_split('/\s+/', (string) $in['direct_links'], -1, PREG_SPLIT_NO_EMPTY);
    if (array_key_exists('missions', $in) && is_array($in['missions'])) $next['missions'] = $in['missions'];
    if (array_key_exists('activity', $in) && is_array($in['activity'])) $next['activity'] = $in['activity'];
    $norm = waizWebNormalizeSettings($next);
    if (trim((string) ($next['multitag'] ?? '')) !== '' && $norm['multitag'] === '') $errors[] = 'MultiTag: paste the exact <script src="https://…" data-zone="…" async data-cfasync="false"></script> snippet Monetag gave for this subdomain.';
    if (trim((string) ($next['google_client_id'] ?? '')) !== '' && $norm['google_client_id'] === '') $errors[] = 'Google client ID: it ends with .apps.googleusercontent.com.';
    if (trim((string) ($next['telegram_bot'] ?? '')) !== '' && $norm['telegram_bot'] === '') $errors[] = 'Telegram bot: the username only, e.g. learnify_bot.';
    $given = array_filter(array_map('trim', (array) $next['direct_links']));
    if (count($given) !== count($norm['direct_links'])) $errors[] = 'Direct links: each must be an https:// sponsor URL (not a waizearn.com page), one per line, up to 10.';
    if (!in_array((string) ($next['mode'] ?? ''), WAIZ_WEB_MODES, true)) $errors[] = 'Mode: choose off, preview or on.';
    if ($errors) throw new DomainException(implode(' ', $errors));
    $db = waizWebSettingsDb();
    if (!$db) throw new DomainException('The database is not available.');
    $db->prepare('INSERT INTO waiz_web_settings (app, settings_json, updated_at, updated_by) VALUES (?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE settings_json = VALUES(settings_json), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)')
       ->execute([$app, json_encode($norm, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), time(), mb_substr($actor, 0, 80)]);
    return waizWebSettings($app, true);
}

<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — core (2026-11-15).
 *
 * The link-in-bio system behind apps.waizearn.com and waizearn.com/<path>. Public pages render from an immutable
 * published snapshot; admins edit a separate draft in Dashboard › Company › Link Pages. Everything lives in additive
 * wl_* tables in the main database (getDB()). Nothing here touches balances, rewards, ads or payouts.
 *
 *   core.php     tables, install markers, ids, URLs, signing           doc.php      document schema v2 (authoritative)
 *   catalog.php  app registry, destinations, brand art               seeds.php    the three starter templates
 *   store.php    pages, drafts, versions, templates, routes, stats   render.php   the one renderer (public + preview)
 */
if (defined('WL_CORE')) return;
define('WL_CORE', 1);

const WL_SCHEMA_VERSION = 2;          // document schema
const WL_DB_VERSION     = '2026-11-15.2';
const WL_APPS_HOST      = 'apps.waizearn.com';
const WL_MAIN_HOST      = 'waizearn.com';
const WL_MAX_BLOCKS     = 200;        // public blocks per page, collection children included
const WL_MAX_ITEMS      = 50;         // items per picker / reveal set
const WL_MAX_REVEAL     = 12;         // items shown behind a card (the rest: "Show all")
const WL_MAX_DOC_BYTES  = 2097152;    // 2 MB of document JSON
define('WL_DIR', dirname(__DIR__));                 // public_html/apps
define('WL_SITE_DIR', dirname(__DIR__, 2));         // public_html

require_once WL_SITE_DIR . '/functions.php';

function wlDb(): PDO { return getDB(); }

function wlNow(): string { return gmdate('Y-m-d H:i:s'); }

/** A short random id: [a-z0-9]{n}, first character a letter (usable as an HTML id). */
function wlId(int $n = 10): string
{
    $abc = 'abcdefghijklmnopqrstuvwxyz0123456789';
    $s = $abc[random_int(0, 25)];
    for ($i = 1; $i < $n; $i++) $s .= $abc[random_int(0, 35)];
    return $s;
}

function wlJson(mixed $v): string
{
    return (string) json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

function wlIsLocal(): bool
{
    if (PHP_SAPI === 'cli') return true;
    $h = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return (bool) preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/', $h);
}

/** Who is acting (dashboard admin) — for audit lines only. */
function wlActor(): string
{
    // The scheduled-publication runner acts for the admin who scheduled it.
    if (!empty($GLOBALS['wl_actor'])) return mb_substr((string) $GLOBALS['wl_actor'], 0, 80);
    $name = (string) ($_SESSION['dashboard_user'] ?? $_SESSION['dashboard_username'] ?? '');
    return mb_substr($name !== '' ? $name : 'admin', 0, 80);
}

/* ───────────────────────────── schema ───────────────────────────── */

/**
 * Creates the wl_* tables once (a marker row skips the DDL afterwards). DDL commits an open transaction in MariaDB,
 * so this is never called inside one.
 */
function wlSchema(): void
{
    static $done = false;
    if ($done) return;
    $db = wlDb();
    try {
        $v = $db->query("SELECT v FROM wl_meta WHERE k = 'db_version'")->fetchColumn();
        if ($v === WL_DB_VERSION) { $done = true; return; }
    } catch (Throwable $e) { /* first run: no table yet */ }
    if ($db->inTransaction()) throw new LogicException('Link Studio tables cannot be created inside a transaction.');
    $t = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $db->exec("CREATE TABLE IF NOT EXISTS wl_meta (k VARCHAR(64) NOT NULL PRIMARY KEY, v MEDIUMTEXT NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)$t");
    $db->exec("CREATE TABLE IF NOT EXISTS wl_pages (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        template_key VARCHAR(40) NOT NULL DEFAULT '', template_name VARCHAR(120) NOT NULL DEFAULT '',
        state VARCHAR(12) NOT NULL DEFAULT 'draft',
        revision INT NOT NULL DEFAULT 1,
        document MEDIUMTEXT NOT NULL,
        active_version_id INT NULL, published_revision INT NOT NULL DEFAULT 0,
        created_by VARCHAR(80) NOT NULL DEFAULT '', updated_by VARCHAR(80) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, published_at DATETIME NULL, trashed_at DATETIME NULL,
        KEY idx_state (state))$t");
    $db->exec("CREATE TABLE IF NOT EXISTS wl_versions (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        page_id INT NOT NULL, version_no INT NOT NULL,
        document MEDIUMTEXT NOT NULL, draft_revision INT NOT NULL DEFAULT 0, hash CHAR(40) NOT NULL,
        summary VARCHAR(255) NOT NULL DEFAULT '', author VARCHAR(80) NOT NULL DEFAULT '', idem VARCHAR(64) NOT NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_idem (idem), UNIQUE KEY uq_page_ver (page_id, version_no))$t");
    $db->exec("CREATE TABLE IF NOT EXISTS wl_templates (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        seed_key VARCHAR(40) NULL, name VARCHAR(120) NOT NULL, description VARCHAR(255) NOT NULL DEFAULT '',
        document MEDIUMTEXT NOT NULL, revision INT NOT NULL DEFAULT 1, state VARCHAR(12) NOT NULL DEFAULT 'active',
        created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, trashed_at DATETIME NULL,
        UNIQUE KEY uq_seed (seed_key))$t");
    $db->exec("CREATE TABLE IF NOT EXISTS wl_routes (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        kind VARCHAR(8) NOT NULL, slug VARCHAR(64) NOT NULL DEFAULT '', page_id INT NOT NULL,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_route (kind, slug), KEY idx_page (page_id))$t");
    $db->exec("CREATE TABLE IF NOT EXISTS wl_assets (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        path VARCHAR(200) NOT NULL, name VARCHAR(160) NOT NULL DEFAULT '', mime VARCHAR(60) NOT NULL,
        bytes INT NOT NULL DEFAULT 0, width INT NOT NULL DEFAULT 0, height INT NOT NULL DEFAULT 0,
        alt VARCHAR(200) NOT NULL DEFAULT '', kind VARCHAR(12) NOT NULL DEFAULT 'image', state VARCHAR(12) NOT NULL DEFAULT 'active',
        created_at DATETIME NOT NULL, UNIQUE KEY uq_path (path))$t");
    $db->exec("CREATE TABLE IF NOT EXISTS wl_stats (
        page_id INT NOT NULL, day DATE NOT NULL, kind VARCHAR(12) NOT NULL,
        block VARCHAR(24) NOT NULL DEFAULT '', item VARCHAR(40) NOT NULL DEFAULT '', n INT NOT NULL DEFAULT 0,
        PRIMARY KEY (page_id, day, kind, block, item))$t");
    $db->exec("CREATE TABLE IF NOT EXISTS wl_styles (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        kind VARCHAR(8) NOT NULL, name VARCHAR(120) NOT NULL, tokens MEDIUMTEXT NOT NULL,
        state VARCHAR(12) NOT NULL DEFAULT 'active', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, KEY idx_kind (kind, state))$t");
    // Sign-up form submissions (the admin inbox). One row per page + form + email; the IP is never stored, only a
    // keyed hash that changes every day (enough to slow down floods, useless for tracking anyone).
    $db->exec("CREATE TABLE IF NOT EXISTS wl_leads (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        page_id INT NOT NULL, version_id INT NOT NULL DEFAULT 0, block VARCHAR(24) NOT NULL,
        email VARCHAR(160) NOT NULL, name VARCHAR(80) NOT NULL DEFAULT '', consent_text VARCHAR(240) NOT NULL DEFAULT '',
        locale VARCHAR(8) NOT NULL DEFAULT '', day_key CHAR(40) NOT NULL DEFAULT '', created_at DATETIME NOT NULL,
        UNIQUE KEY uq_lead (page_id, block, email), KEY idx_page (page_id, created_at), KEY idx_day (day_key, created_at))$t");
    // Scheduled publications: a frozen candidate document, run once by the minute cron (or the dashboard fallback).
    $db->exec("CREATE TABLE IF NOT EXISTS wl_jobs (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        page_id INT NOT NULL, kind VARCHAR(8) NOT NULL, slug VARCHAR(64) NOT NULL DEFAULT '',
        draft_revision INT NOT NULL DEFAULT 0, document MEDIUMTEXT NOT NULL, summary VARCHAR(255) NOT NULL DEFAULT '',
        run_at DATETIME NOT NULL, state VARCHAR(12) NOT NULL DEFAULT 'pending', attempts INT NOT NULL DEFAULT 0,
        lease_until DATETIME NULL, last_error VARCHAR(255) NOT NULL DEFAULT '', idem VARCHAR(64) NOT NULL,
        version_id INT NULL, author VARCHAR(80) NOT NULL DEFAULT '', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_idem (idem), KEY idx_due (state, run_at), KEY idx_page (page_id))$t");
    $db->exec("CREATE TABLE IF NOT EXISTS wl_audit (
        id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
        page_id INT NULL, action VARCHAR(40) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '', actor VARCHAR(80) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL, KEY idx_page (page_id))$t");
    $db->prepare("INSERT INTO wl_meta (k, v) VALUES ('db_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)")->execute([WL_DB_VERSION]);
    $done = true;
}

function wlMeta(string $k): ?string
{
    wlSchema();
    $q = wlDb()->prepare('SELECT v FROM wl_meta WHERE k = ?');
    $q->execute([$k]);
    $v = $q->fetchColumn();
    return $v === false ? null : (string) $v;
}

function wlMetaSet(string $k, string $v): void
{
    wlSchema();
    wlDb()->prepare('INSERT INTO wl_meta (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$k, $v]);
}

/** Secret for preview tokens (random, stored once; never shown). */
function wlSecret(): string
{
    $s = wlMeta('secret');
    if ($s === null || strlen($s) < 32) { $s = bin2hex(random_bytes(32)); wlMetaSet('secret', $s); }
    return $s;
}

/** A signed, expiring token: "<payload>.<expiry>.<mac>". */
function wlSign(string $payload, int $ttl): string
{
    $exp = time() + $ttl;
    $mac = substr(hash_hmac('sha256', $payload . '|' . $exp, wlSecret()), 0, 32);
    return $payload . '.' . $exp . '.' . $mac;
}

function wlVerify(string $token): ?string
{
    if (!preg_match('/^([a-z0-9-]{1,40})\.(\d{9,11})\.([a-f0-9]{32})$/', $token, $m)) return null;
    if ((int) $m[2] < time()) return null;
    $mac = substr(hash_hmac('sha256', $m[1] . '|' . $m[2], wlSecret()), 0, 32);
    return hash_equals($mac, $m[3]) ? $m[1] : null;
}

function wlAudit(?int $pageId, string $action, string $detail = ''): void
{
    try {
        wlDb()->prepare('INSERT INTO wl_audit (page_id, action, detail, actor, created_at) VALUES (?,?,?,?,?)')
            ->execute([$pageId, mb_substr($action, 0, 40), mb_substr($detail, 0, 255), wlActor(), wlNow()]);
    } catch (Throwable $e) { error_log('Link Studio audit: ' . $e->getMessage()); }
}

/* ───────────────────────────── URLs ───────────────────────────── */

/** Web path of public_html: "/" live, "/_public_html/" on a local copy — from the running script's own address. */
function wlSiteBase(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    foreach (['/apps/', '/dashboard/', '/linktree.php'] as $marker) {
        $at = strpos($script, $marker);
        if ($at !== false) return substr($script, 0, $at) . '/';
    }
    // apps.waizearn.com serves public_html/apps as its document root: the site itself is a different host.
    return '/';
}

/** Is this request the apps subdomain, whose document root is public_html/apps? */
function wlOnAppsHost(): bool
{
    $h = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    return $h === WL_APPS_HOST || $h === 'www.' . WL_APPS_HOST;
}

/** URL prefix of apps/assets/ for this request. */
function wlAssetBase(): string
{
    if (wlOnAppsHost()) {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        // Document root = apps/ (the recommended setup) or = public_html with the host rule in .htaccess.
        return str_starts_with($script, '/apps/') ? '/apps/assets/' : '/assets/';
    }
    return wlSiteBase() . 'apps/assets/';
}

/** Absolute origin of the main site's files (uploads/...). Uploads live on waizearn.com, not on the apps host. */
function wlMediaBase(): string
{
    if (wlIsLocal()) return wlSiteBase();
    if (wlOnAppsHost()) return 'https://' . WL_MAIN_HOST . '/';
    return wlSiteBase();
}

/** The public address of a route: kind "apps" (apps.waizearn.com/) or "path" (waizearn.com/<slug>). */
function wlRouteUrl(string $kind, string $slug, bool $forceLive = false): string
{
    if (!$forceLive && wlIsLocal()) {
        $scheme = (($_SERVER['HTTPS'] ?? '') === 'on') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        return $kind === 'apps' ? "$scheme://$host" . wlSiteBase() . 'apps/' : "$scheme://$host" . wlSiteBase() . rawurlencode($slug);
    }
    return $kind === 'apps' ? 'https://' . WL_APPS_HOST . '/' : 'https://' . WL_MAIN_HOST . '/' . rawurlencode($slug);
}

function wlRouteLabel(string $kind, string $slug): string
{
    return $kind === 'apps' ? WL_APPS_HOST : WL_MAIN_HOST . '/' . $slug;
}

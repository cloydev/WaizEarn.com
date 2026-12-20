<?php
declare(strict_types=1);
/**
 * App websites (2026-11-14) — learnify., hearnify. and paldearn.waizearn.com.
 *
 * Each site is a folder of static files in subdomain/<app>/. The best setup points the subdomain straight at that
 * folder (Hostinger › Domains › Subdomains › custom folder public_html/subdomain/<app>), and this file never runs.
 *
 * It runs when the subdomain points somewhere else:
 *   • at public_html/<app> — Hostinger's default folder for a new subdomain, which is the Telegram Mini App itself.
 *     That folder's .htaccess sends every request for the subdomain host to <app>/public-site.php, which calls
 *     waizSiteServe('<app>') below;
 *   • at public_html itself — the root .htaccess sends the request here, and the host names the site.
 * Either way the visitor gets exactly what Apache would serve from subdomain/<app>/ (same files, types, caching,
 * security headers and 404 page) and never anything of the app, so the subdomain always shows the website while
 * waizearn.com/<app>/ keeps opening the Mini App inside Telegram.
 */

// The last three are the upcoming games' "coming soon" sites (2026-12-19, built by waiz-data/subdomain-src/soon/).
// Browser play never runs for them: shared/web-play only knows the apps in WAIZ_WEB_APPS.
const WAIZ_SITES = ['learnify', 'hearnify', 'paldearn', 'tracearn', 'slumberloot', 'fusearn'];

/** The site a request is for: the subdomain in the Host header ('' for any other host). */
function waizSiteFromHost(): string
{
    $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
    return preg_match('/^(?:www\.)?(learnify|hearnify|paldearn|tracearn|slumberloot|fusearn)\.waizearn\.com$/', $host, $m) ? $m[1] : '';
}

/** The requested path inside the site, without the folder this script is reached through on a local copy. */
function waizSitePath(): string
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = '/' . ltrim(rawurldecode($path), '/');
    // Live, the script sits at the subdomain's root ("/public-site.php") or at "/subdomain/serve.php" and REQUEST_URI
    // is the site path already. A local copy reaches it under "/_public_html/<app>/…": strip that prefix.
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    foreach ([dirname($script), dirname($script, 2)] as $base) {
        $base = rtrim($base, '/');
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) return '/' . ltrim(substr($path, strlen($base)), '/');
    }
    return $path;
}

function waizSiteSecurityHeaders(): void
{
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Frame-Options: SAMEORIGIN');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; font-src 'self'; connect-src 'self'; manifest-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'; upgrade-insecure-requests");
}

/** A redirect nobody may cache (it can depend on how the file was requested). */
function waizSiteRedirect(string $to, int $code): void
{
    waizSiteSecurityHeaders();
    header('Cache-Control: ' . ($code === 301 ? 'public, max-age=86400' : 'no-store, max-age=0'));
    header('Vary: Sec-Fetch-Dest');
    header('Location: ' . $to, true, $code);
    exit;
}

/**
 * Monetag's service worker for this subdomain (subdomain/<app>/sw.js, the file Monetag issued, byte for byte). Always
 * 200 with a JavaScript type, never redirected (a direct visit included), revalidated on every fetch, and sent without
 * the site's Content-Security-Policy: a worker runs under its own response's policy, and it must load Monetag's script.
 * Nothing on these sites registers it; Monetag's verification and its MultiTag use it.
 */
function waizSiteWorker(string $app): void
{
    $file = __DIR__ . '/' . $app . '/sw.js';
    if (!in_array($app, WAIZ_SITES, true) || !is_file($file)) return;   // no file: the ordinary 404 below
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') return;
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/javascript; charset=utf-8');
    header('Cache-Control: no-cache');
    header('Content-Length: ' . filesize($file));
    if ($method === 'GET') readfile($file);
    exit;
}

function waizSiteServe(string $app): void
{
    if (!in_array($app, WAIZ_SITES, true)) { http_response_code(404); exit; }
    $home = 'https://' . $app . '.waizearn.com/';
    $host = waizSiteFromHost();
    $local = in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true);
    // Opened through the main domain (waizearn.com/<app>/public-site.php …): the site's address is its subdomain.
    if ($host !== $app && !$local) waizSiteRedirect($home, 301);

    // Monetag's site check (2026-12-16): /sw.js is always the exact file Monetag issued for this subdomain.
    if (waizSitePath() === '/sw.js') waizSiteWorker($app);

    // Browser play (2026-12-16): a short list of exact dynamic paths (shared/web-play/router.php WAIZ_WEB_ROUTES), answered
    // only when switched on for this site (dashboard › Browser Play). Switched off, these paths stay ordinary static-site
    // paths (404 / 405), so nothing else changes.
    $wzPath = waizSitePath();
    if ($wzPath === '/play' || str_starts_with($wzPath, '/play/core.') || str_starts_with($wzPath, '/auth/') || str_starts_with($wzPath, '/web-api/')) {
        require_once dirname(__DIR__) . '/shared/web-play/router.php';
        if (waizWebOwns($wzPath) && waizWebEnabled($app) && waizWebBuilt($app)) waizWebDispatch($app, $wzPath);
        // Switched off, the website's door check still gets a plain "closed" (2026-12-19) instead of a 404, so the page's
        // console stays clean; the browser door simply stays hidden.
        $wzMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($wzPath === '/web-api/status' && ($wzMethod === 'GET' || $wzMethod === 'HEAD')) {
            waizSiteSecurityHeaders();
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('X-Robots-Tag: noindex');
            if ($wzMethod === 'GET') echo '{"ok":true,"data":{"open":false}}';
            exit;
        }
    }

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($method !== 'GET' && $method !== 'HEAD') {
        waizSiteSecurityHeaders();
        header('Allow: GET, HEAD');
        http_response_code(405);
        exit;
    }

    $root = realpath(__DIR__ . '/' . $app);
    if ($root === false) { http_response_code(404); exit; }
    $root = str_replace('\\', '/', $root);
    $path = waizSitePath();
    // One address for the home page: /index.html → /
    if ($path === '/index.html') waizSiteRedirect($host === $app ? $home : './', 301);
    $rel = $path === '/' ? 'index.html' : ltrim($path, '/');

    $types = [
        'html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
        'txt' => 'text/plain; charset=utf-8', 'xml' => 'application/xml; charset=utf-8', 'webmanifest' => 'application/manifest+json; charset=utf-8',
        'svg' => 'image/svg+xml', 'webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'ico' => 'image/x-icon', 'gif' => 'image/gif', 'woff2' => 'font/woff2', 'woff' => 'font/woff',
    ];
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    // Styles, scripts and fonts opened directly as a page go to the home page (same rule as the .htaccess files).
    if (in_array($ext, ['css', 'js', 'woff2', 'woff'], true) && strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '')) === 'document') {
        waizSiteRedirect($host === $app ? $home : './', 302);
    }

    $file = false;
    $hidden = (bool) preg_match('~(^|/)\.|\\\\|\x00~', $rel);       // dotfiles (.htaccess), backslashes, NUL
    if (!$hidden && isset($types[$ext]) && $rel !== '404.html') {
        $file = realpath($root . '/' . $rel);
        if ($file !== false) $file = str_replace('\\', '/', $file);
        if ($file === false || !str_starts_with($file, $root . '/') || !is_file($file)) $file = false;
    }

    waizSiteSecurityHeaders();
    if ($file === false) {
        // Not a page of this site: the site's own 404 page, never indexed.
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-cache');
        header('X-Robots-Tag: noindex');
        $lost = $root . '/404.html';
        if ($method === 'GET' && is_file($lost)) readfile($lost);
        exit;
    }

    $size = (int) filesize($file);
    $mtime = (int) filemtime($file);
    $etag = '"' . dechex($mtime) . '-' . dechex($size) . '"';
    $ttl = match (true) {
        $ext === 'html' => 900,
        in_array($ext, ['xml', 'txt', 'webmanifest'], true) => 3600,
        default => 31536000,
    };
    header('Content-Type: ' . $types[$ext]);
    header('Cache-Control: ' . match (true) {
        $ext === 'html' => 'public, max-age=900, must-revalidate',
        $ttl === 3600 => 'public, max-age=3600',
        default => 'public, max-age=31536000, immutable',
    });
    // An explicit Expires keeps mod_expires rules of the folder this runs from out of these answers.
    header('Expires: ' . gmdate('D, d M Y H:i:s', time() + $ttl) . ' GMT');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('ETag: ' . $etag);
    if (in_array($ext, ['css', 'js', 'woff2', 'woff'], true)) header('Vary: Sec-Fetch-Dest');
    if ($ext === 'html') header('X-Robots-Tag: index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1');

    $inm = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
    $ims = (string) ($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '');
    if (($inm !== '' && in_array($etag, array_map('trim', explode(',', $inm)), true))
        || ($inm === '' && $ims !== '' && strtotime($ims) >= $mtime)) {
        http_response_code(304);
        exit;
    }
    header('Content-Length: ' . $size);
    if ($method === 'GET') readfile($file);
    exit;
}

// Reached directly (the root .htaccess, for a subdomain pointed at public_html): the host names the site.
if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $site = waizSiteFromHost();
    $local = in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true);
    if ($site === '' && $local && in_array((string) ($_GET['site'] ?? ''), WAIZ_SITES, true)) $site = (string) $_GET['site'];
    if ($site === '') {
        header('Location: https://waizearn.com/', true, 302);
        header('Cache-Control: no-store');
        exit;
    }
    waizSiteServe($site);
}

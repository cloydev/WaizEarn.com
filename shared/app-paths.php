<?php
declare(strict_types=1);

/**
 * Where each Waiz app's code lives.
 *
 * Today all five folders are siblings under one web root, and every cross-app
 * `require` in the dashboard says so literally: `dirname(__DIR__, 2) . '/tracearn'`.
 * That is correct right up until somebody points learnify.com at its own
 * document root, at which point the dashboard stops being able to find any app
 * but itself — and the failure is a fatal require, not a warning.
 *
 * This resolver makes the layout a CONFIGURATION rather than an assumption:
 *
 *   1. an explicit path in protected/config.local.php  (waiz_app_paths)
 *   2. an environment variable, WAIZ_APP_PATH_<SLUG>
 *   3. the sibling folder — what it has always been
 *
 * Nothing changes for the current deployment: with no override configured the
 * third rule fires and the answer is identical. It simply stops being the ONLY
 * possible answer.
 *
 * IMPORTANT, and this is the part that a config file cannot fix: this resolves
 * a FILESYSTEM path. It works when the apps are separate DOMAINS on one hosting
 * account, because the folders are still on the same disk. It cannot work when
 * an app moves to a different SERVER — there is no filesystem to reach. That
 * case needs an HTTP API per app, which is a different piece of work, and
 * pretending otherwise here would only move the failure somewhere less obvious.
 */

if (!function_exists('waizAppPath')) {

/** @return string absolute path to the app folder, with no trailing slash */
function waizAppPath(string $slug): string
{
    static $cache = [];
    $slug = strtolower(preg_replace('/[^a-z0-9_-]/i', '', $slug));
    if ($slug === '') return '';
    if (isset($cache[$slug])) return $cache[$slug];

    $root = dirname(__DIR__);          // the folder holding shared/, dashboard/, tracearn/…

    // 1. configured
    $configured = '';
    $config = $root . '/protected/config.local.php';
    if (is_file($config)) {
        $values = require $config;
        if (is_array($values) && is_array($values['waiz_app_paths'] ?? null)) {
            $configured = (string) ($values['waiz_app_paths'][$slug] ?? '');
        }
    }

    // 2. environment
    if ($configured === '') {
        $configured = (string) (getenv('WAIZ_APP_PATH_' . strtoupper($slug)) ?: '');
    }

    // 3. sibling — the historical layout
    $path = $configured !== '' ? rtrim($configured, '/\\') : $root . '/' . $slug;

    return $cache[$slug] = $path;
}

/**
 * Load an app's entry file, or explain clearly why it could not be loaded.
 *
 * Returns false rather than fataling: the dashboard must still open when one of
 * five apps is unreachable, and "Tracearn is not connected" on one page is a far
 * better outcome than a white screen on all of them.
 */
function waizRequireApp(string $slug, string $file): bool
{
    $path = waizAppPath($slug) . '/' . ltrim($file, '/');
    if (!is_file($path)) {
        error_log('Waiz: ' . $slug . ' not found at ' . $path
            . ' — set waiz_app_paths[' . $slug . '] in protected/config.local.php'
            . ' if this app has moved to its own domain folder.');
        return false;
    }
    require_once $path;
    return true;
}

}

if (!function_exists('waizSiteUrlBase')) {
/**
 * The URL path of the web root (the folder holding uploads/, shared/ and the
 * apps): '' on the live site, '/waiz' on this computer. Stored media paths
 * such as "/uploads/announcements/x.png" are root-absolute, which is right on
 * live and 404s under a sub-folder; prefix them with this.
 */
function waizSiteUrlBase(): string
{
    static $base = null;
    if ($base !== null) return $base;
    $root = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
    $file = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $name = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $base = '';
    if ($file !== '' && $name !== '' && strncasecmp($file, $root . '/', strlen($root) + 1) === 0) {
        $rel = substr($file, strlen($root));                        // "/learnify/index.php"
        if ($rel !== '' && str_ends_with($name, $rel)) $base = rtrim(substr($name, 0, -strlen($rel)), '/');
    }
    return $base;
}
}

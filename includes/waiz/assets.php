<?php
declare(strict_types=1);
/** Public-site assets: content versions survive uploads that preserve file dates. */

function waizPublicBase(): string
{
    $root = str_replace('\\', '/', dirname(__DIR__, 2));
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $name = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    // Map the executed PHP file, rather than REQUEST_URI (which may be a referral URL).
    if (str_starts_with($script, $root . '/')) {
        $suffix = substr($script, strlen($root));
        if ($name !== '' && str_ends_with($name, $suffix)) {
            return rtrim(substr($name, 0, -strlen($suffix)), '/') . '/';
        }
    }
    $doc = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    if ($doc !== '' && ($root === $doc || str_starts_with($root, $doc . '/'))) {
        return rtrim(substr($root, strlen($doc)), '/') . '/';
    }
    return '/';
}

function waizAssetVersion(string $rel): string
{
    static $versions = [];
    $rel = ltrim($rel, '/');
    if (!isset($versions[$rel])) {
        $path = dirname(__DIR__, 2) . '/' . $rel;
        $hash = is_file($path) ? hash_file('sha256', $path) : false;
        // Never give a missing file an immutable version: it may still be uploading.
        $versions[$rel] = $hash === false ? 'missing' : substr($hash, 0, 16);
    }
    return $versions[$rel];
}

/** Raw URL; HTML callers must escape it. */
function waizAssetUrl(string $rel): string
{
    return waizPublicBase() . ltrim($rel, '/') . '?v=' . waizAssetVersion($rel);
}

/** Escaped URL for existing HTML callers. */
function waizAsset(string $rel): string
{
    return htmlspecialchars(waizAssetUrl($rel), ENT_QUOTES, 'UTF-8');
}

/** All dynamic imports share a version that changes when ANY module changes. */
function waizJsVersion(): string
{
    static $version = null;
    if ($version === null) {
        $files = glob(dirname(__DIR__, 2) . '/assets/waiz/js/*.js') ?: [];
        sort($files, SORT_STRING);
        $hash = hash_init('sha256');
        foreach ($files as $file) {
            hash_update($hash, basename($file) . ':' . waizAssetVersion('assets/waiz/js/' . basename($file)) . "\n");
        }
        $version = substr(hash_final($hash), 0, 16);
    }
    return $version;
}

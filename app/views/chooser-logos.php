<?php
/* The app logos of the hub's choosers — Choose App Tutorial (views/tutorials-chooser.php) and Choose App Ranking
   (views/rankings-chooser.php). Each comes from the app's hub card (wh_apps.logo_url) when this server has that file;
   otherwise from the hub's own picture of the app, assets/img/apps/<slug>.png.
     · Live, 2026-11-29: Pald Earn's card logo pointed at assets/img/apps/paldearn_2e1a9deb10.png, a file the server does
       not have, so both choosers showed a broken picture for Pald Earn (owner: "place the paldearn logo in the modal of
       Choose app tutorial and Open Rank modal").
     · A logo SVG that wraps a WebP picture does not show in some phone browsers (Pald Earn's, 2026-11-26): the PNG beside
       it is used instead. */
if (!function_exists('whChooserLogos')) {
    function whChooserLogos(array $apps, array $slugs): array
    {
        $appDir = dirname(__DIR__);
        $base = rtrim(defined('WH_BASE_PATH') ? (string) WH_BASE_PATH : '', '/');
        // Is the picture at this address one of our files on disk? null = an outside address (cannot tell).
        $onDisk = static function (string $url) use ($appDir, $base): ?bool {
            if ($url === '') return false;
            if (preg_match('#^(https?:)?//#i', $url)) return null;
            $path = (string) strtok($url, '?#');
            if ($base !== '' && str_starts_with($path, $base . '/')) return is_file($appDir . substr($path, strlen($base)));
            if (str_starts_with($path, '/')) return is_file(dirname($appDir) . $path);
            return is_file($appDir . '/' . ltrim($path, './'));
        };
        $out = [];
        foreach ($apps as $a) {
            $slug = (string) ($a['slug'] ?? '');
            if (in_array($slug, $slugs, true) && !isset($out[$slug])) $out[$slug] = (string) ($a['logo'] ?? '');
        }
        foreach ($slugs as $slug) {
            $logo = $out[$slug] ?? '';
            if (preg_match('#^(.*/assets/img/apps/[a-z0-9_-]+)\.svg(\?.*)?$#i', $logo, $m)
                && is_file($appDir . '/assets/img/apps/' . basename($m[1]) . '.png')) $logo = $m[1] . '.png' . ($m[2] ?? '');
            if ($onDisk($logo) === false && is_file($appDir . '/assets/img/apps/' . $slug . '.png')) $logo = whAssetUrl('assets/img/apps/' . $slug . '.png');
            $out[$slug] = $logo;
        }
        return $out;
    }
}

<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — the app catalog, named destinations and the brand art library.
 *
 * Apps come from the authoritative registry (includes/waiz/apps.php → wh_apps, edited in Mini App Hub › Applications):
 * name, tagline, status and the official Telegram launch link. Link pages store an app by its slug; publishing copies
 * the approved public fields into the immutable version, so a later registry edit never rewrites a live page by itself
 * (the editor shows "Catalog updates available" instead). An app can also be switched off here in an emergency.
 */
require_once __DIR__ . '/core.php';

/** Official public destinations already used across the site (footer, bots, apps). Facebook has none yet. */
function wlDestinations(): array
{
    // The hub link follows the hub to its own bot (2026-12-19, shared/hub-bot.php); the key stays "waizearn_bot" for saved pages.
    require_once dirname(__DIR__, 2) . '/shared/hub-bot.php';
    return [
        'waiz_home'        => ['label' => 'Waiz Earn website', 'url' => 'https://waizearn.com'],
        'telegram_channel' => ['label' => 'Waiz Earn on Telegram', 'url' => 'https://t.me/waizearn'],
        'telegram_group'   => ['label' => 'Earn Pera Online group', 'url' => 'https://t.me/earnperaonline2026'],
        'waizearn_bot'     => ['label' => '@' . waizHubUsername(), 'url' => waizHubLink()],
        'facebook'         => ['label' => 'Facebook community', 'url' => ''],
        'paldo'            => ['label' => 'Paldo', 'url' => ''],
    ];
}

/** Short display copy for the catalog apps (permitted overrides; the registry tagline is the fallback). */
function wlAppShortCopy(): array
{
    return [
        'paldearn' => 'Play, rank and earn.',
        'learnify' => 'Quizzes & lessons.',
        'hearnify' => 'Music & discovery.',
        'tracearn' => 'Trace, race and earn.',
        'promoters' => 'Create and promote.',
    ];
}

/** Apps switched off in an emergency (Link Studio › Routes): hidden at runtime everywhere, never rerouted. */
function wlDisabledApps(): array
{
    static $list = null;
    if ($list !== null) return $list;
    try { $raw = wlMeta('disabled_apps'); } catch (Throwable $e) { $raw = null; }
    $list = array_values(array_filter(array_map('strval', (array) json_decode((string) $raw, true)), static fn($s) => preg_match('/^[a-z0-9_-]{2,32}$/', $s)));
    return $list;
}

/**
 * slug => [slug, name, tagline, short, url, openable, status, logo, portal, portalTall, accent].
 * Live registry read: for the editor and at publication, never per public page view.
 */
function wlCatalog(): array
{
    static $cache = null;
    if ($cache !== null) return $cache;
    $out = [];
    try {
        require_once WL_SITE_DIR . '/includes/waiz/apps.php';
        $apps = function_exists('waizPublicApps') ? waizPublicApps() : [];
    } catch (Throwable $e) { error_log('Link Studio catalog: ' . $e->getMessage()); $apps = []; }
    $short = wlAppShortCopy();
    foreach ($apps as $a) {
        $slug = (string) ($a['slug'] ?? '');
        if (!preg_match('/^[a-z0-9_-]{2,32}$/', $slug)) continue;
        $out[$slug] = [
            'slug' => $slug,
            'name' => (string) ($a['name'] ?? $slug),
            'tagline' => (string) ($a['tagline'] ?? ''),
            'short' => $short[$slug] ?? (string) ($a['tagline'] ?? ''),
            'url' => (string) ($a['url'] ?? ''),
            'openable' => !empty($a['openable']),
            'status' => (string) ($a['status'] ?? 'active'),
            'logo' => is_file(WL_DIR . "/assets/img/app-$slug.webp") ? "app:$slug" : (string) ($a['logo'] ?? ''),
            'portal' => is_file(WL_DIR . "/assets/img/portal-$slug-wide.webp") ? "art:$slug-wide" : '',
            'portalTall' => is_file(WL_DIR . "/assets/img/portal-$slug-tall.webp") ? "art:$slug-tall" : '',
            'accent' => (string) ($a['accent'] ?? '#7c6cff'),
            'disabled' => in_array($slug, wlDisabledApps(), true),
        ];
    }
    return $cache = $out;
}

/**
 * The built-in art library (keys stored in documents; files in apps/assets/img). Width/height are the real pixel sizes,
 * used for <img width/height> so nothing shifts while loading.
 */
function wlArtLibrary(): array
{
    return [
        'brand:earnify'      => ['file' => 'earnify-320.webp', 'big' => 'earnify-512.webp', 'w' => 320, 'h' => 320, 'label' => 'Earnify Games emblem'],
        'brand:waiz'         => ['file' => 'waiz-tile.webp', 'w' => 128, 'h' => 128, 'label' => 'Waiz W tile'],
        'brand:og'           => ['file' => 'og-waiz-earnify.jpg', 'w' => 1200, 'h' => 630, 'label' => 'Waiz Earnify share card'],
        'app:paldearn'       => ['file' => 'app-paldearn.webp', 'w' => 160, 'h' => 160, 'label' => 'Pald Earn logo'],
        'app:learnify'       => ['file' => 'app-learnify.webp', 'w' => 160, 'h' => 160, 'label' => 'Learnify logo'],
        'app:hearnify'       => ['file' => 'app-hearnify.webp', 'w' => 160, 'h' => 160, 'label' => 'Hearnify logo'],
        'art:paldearn-wide'  => ['file' => 'portal-paldearn-wide.webp', 'w' => 640, 'h' => 304, 'label' => 'Pald Earn portal (wide)', 'logo' => 'app:paldearn'],
        'art:learnify-wide'  => ['file' => 'portal-learnify-wide.webp', 'w' => 640, 'h' => 304, 'label' => 'Learnify portal (wide)', 'logo' => 'app:learnify'],
        'art:hearnify-wide'  => ['file' => 'portal-hearnify-wide.webp', 'w' => 640, 'h' => 304, 'label' => 'Hearnify portal (wide)', 'logo' => 'app:hearnify'],
        'art:paldearn-tall'  => ['file' => 'portal-paldearn-tall.webp', 'w' => 240, 'h' => 303, 'label' => 'Pald Earn portal (tall)', 'logo' => 'app:paldearn'],
        'art:learnify-tall'  => ['file' => 'portal-learnify-tall.webp', 'w' => 240, 'h' => 303, 'label' => 'Learnify portal (tall)', 'logo' => 'app:learnify'],
        'art:hearnify-tall'  => ['file' => 'portal-hearnify-tall.webp', 'w' => 240, 'h' => 303, 'label' => 'Hearnify portal (tall)', 'logo' => 'app:hearnify'],
        'art:hearnify-scene' => ['file' => 'scene-hearnify.webp', 'w' => 720, 'h' => 405, 'label' => 'Hearnify scene'],
    ];
}

/** Platform icons drawn inline (no image request, crisp at any size). */
function wlPlatformIcon(string $p): string
{
    $paths = [
        'telegram'  => '<path d="M21.5 4.2 2.9 11.4c-1.3.5-1.2 1.2-.2 1.5l4.7 1.5 1.8 5.6c.2.7.4.9.9.9.4 0 .6-.2.9-.4l2.3-2.2 4.7 3.5c.9.5 1.5.2 1.7-.8L22.9 5.4c.3-1.3-.5-1.8-1.4-1.2zM8.6 14.1l9.7-6.1c.5-.3.9-.1.5.2l-8.1 7.4-.3 3.4z" fill="currentColor"/>',
        'facebook'  => '<path d="M14 8.5V6.7c0-.8.5-1.2 1.3-1.2H17V2.2L14.6 2.1C11.9 2.1 10.8 3.7 10.8 6.3v2.2H8v3.4h2.8V22H14V11.9h2.7l.4-3.4z" fill="currentColor"/>',
        'website'   => '<circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z" fill="none" stroke="currentColor" stroke-width="1.8"/>',
        'youtube'   => '<path d="M22 8.2a3 3 0 0 0-2.1-2.1C18 5.6 12 5.6 12 5.6s-6 0-7.9.5A3 3 0 0 0 2 8.2 31 31 0 0 0 1.6 12 31 31 0 0 0 2 15.8a3 3 0 0 0 2.1 2.1c1.9.5 7.9.5 7.9.5s6 0 7.9-.5a3 3 0 0 0 2.1-2.1c.3-1.2.4-2.5.4-3.8s-.1-2.6-.4-3.8zM10 15.2V8.8l5.2 3.2z" fill="currentColor"/>',
        'tiktok'    => '<path d="M16.6 2h-3.3v13.2a2.9 2.9 0 1 1-2-2.8V9a6.2 6.2 0 1 0 5.3 6.2V8.6a7.7 7.7 0 0 0 4.4 1.4V6.7A4.4 4.4 0 0 1 16.6 2z" fill="currentColor"/>',
        'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="17.3" cy="6.7" r="1.2" fill="currentColor"/>',
        'x'         => '<path d="M17.8 3h3.1l-6.8 7.8 8 10.2h-6.3l-4.9-6.4L5.3 21H2.2l7.3-8.3L1.8 3h6.4l4.4 5.9zm-1.1 16.2h1.7L7.4 4.7H5.6z" fill="currentColor"/>',
        'email'     => '<rect x="3" y="5" width="18" height="14" rx="2.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m4 7 8 6 8-6" fill="none" stroke="currentColor" stroke-width="1.8"/>',
        'discord'   => '<path d="M19.6 5.3A16.6 16.6 0 0 0 15.5 4l-.5 1a15.3 15.3 0 0 0-6 0l-.5-1a16.6 16.6 0 0 0-4.1 1.3C1.8 9.2 1.1 13 1.4 16.8a16.8 16.8 0 0 0 5 2.5l1-1.6a11 11 0 0 1-1.6-.8l.4-.3a11.9 11.9 0 0 0 10.2 0l.4.3-1.6.8 1 1.6a16.7 16.7 0 0 0 5-2.5c.4-4.4-.7-8.2-2.6-11.5zM8.7 14.5c-1 0-1.8-.9-1.8-2s.8-2 1.8-2 1.8.9 1.8 2-.8 2-1.8 2zm6.6 0c-1 0-1.8-.9-1.8-2s.8-2 1.8-2 1.8.9 1.8 2-.8 2-1.8 2z" fill="currentColor"/>',
    ];
    return '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . ($paths[$p] ?? $paths['website']) . '</svg>';
}

function wlPlatforms(): array
{
    return ['telegram' => 'Telegram', 'facebook' => 'Facebook', 'website' => 'Website', 'youtube' => 'YouTube', 'tiktok' => 'TikTok',
        'instagram' => 'Instagram', 'x' => 'X', 'discord' => 'Discord', 'email' => 'Email'];
}

/** A stored image reference → its public URL ('' when unknown). Refs: brand:/app:/art: keys, upload:<file>, https://… */
function wlRefUrl(string $ref, bool $big = false): string
{
    $ref = trim($ref);
    if ($ref === '') return '';
    $lib = wlArtLibrary();
    if (isset($lib[$ref])) return wlAssetBase() . 'img/' . ($big && !empty($lib[$ref]['big']) ? $lib[$ref]['big'] : $lib[$ref]['file']);
    if (str_starts_with($ref, 'upload:')) {
        $file = substr($ref, 7);
        return preg_match('~^[a-z0-9][a-z0-9_-]{2,80}\.(webp|jpe?g|png|gif|pdf|mp4|webm|mp3)$~i', $file) ? wlMediaBase() . 'uploads/link-studio/' . $file : '';
    }
    if (preg_match('~^https://[^\s"<>]+$~i', $ref)) return $ref;
    // Registry logos and legacy Linktree images stay where they already are on the main site.
    if (preg_match('~^(app/assets|assets/waiz|images|uploads/linktree)/[A-Za-z0-9/_.-]+\.(png|webp|jpe?g|svg)(\?v=\d+)?$~', $ref) && !str_contains($ref, '..')) return wlMediaBase() . $ref;
    return '';
}

/** Pixel size of a reference when known (for width/height attributes). */
function wlRefSize(string $ref): array
{
    $lib = wlArtLibrary();
    if (isset($lib[$ref])) return [$lib[$ref]['w'], $lib[$ref]['h']];
    if (str_starts_with($ref, 'upload:')) {
        static $sizes = [];
        $file = substr($ref, 7);
        if (!array_key_exists($file, $sizes)) {
            $sizes[$file] = [0, 0];
            try {
                $q = wlDb()->prepare('SELECT width, height FROM wl_assets WHERE path = ?');
                $q->execute([$file]);
                if ($r = $q->fetch(PDO::FETCH_ASSOC)) $sizes[$file] = [(int) $r['width'], (int) $r['height']];
            } catch (Throwable $e) {}
        }
        return $sizes[$file];
    }
    return [0, 0];
}

/** The app logo that belongs on a portal art reference ("art:learnify-wide" → "app:learnify"). */
function wlArtLogo(string $ref): string
{
    return (string) (wlArtLibrary()[$ref]['logo'] ?? '');
}

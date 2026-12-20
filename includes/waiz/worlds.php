<?php
declare(strict_types=1);
/**
 * Waiz Earn — how each app LOOKS on the public site.
 *
 * includes/waiz/apps.php (wh_apps) stays the only source of WHICH apps exist,
 * their names, status and official launch links. This file only maps a slug to
 * its artwork and lights: the Crystal Odyssey scenes, the blank card art, the
 * brand mark and the decorative icons supplied for that app. An app the
 * registry lists without a world here still renders, on the neutral world.
 *
 * Icon labels describe what the item IS in that app (read from each app's own
 * client and rules), never what it is worth.
 */

require_once __DIR__ . '/assets.php';

if (!function_exists('waizImg')) {
    /** Raw content-versioned image URL, also used by the chooser's JSON data. */
    function waizImg(string $rel): string
    {
        return waizAssetUrl('assets/waiz/img/' . ltrim($rel, '/'));
    }
}

if (!function_exists('waizWorlds')) {
    function waizWorlds(): array
    {
        return [
            'learnify' => [
                'base' => '#120B27', 'acc' => '#D7A5FF', 'acc2' => '#8B6DFF',
                'logo' => [['brand/learnify.webp', 179, 170]],
                'sub_key' => 'app.learnify.sub',
                'icons' => [
                    ['point',    'world.learnify.points',  'world.learnify.points_sub'],
                    ['ranking',  'world.learnify.ranking', 'world.learnify.ranking_sub'],
                    ['waizcash', 'world.learnify.wc',      'world.learnify.wc_sub'],
                    ['1v1',      'world.learnify.1v1',     'world.learnify.1v1_sub'],
                    ['chest',    'world.learnify.chest',   'world.learnify.chest_sub'],
                ],
            ],
            'hearnify' => [
                'base' => '#061F24', 'acc' => '#8AF2D7', 'acc2' => '#6DD8FF',
                'logo' => [['brand/hearnify-192.webp', 187, 192], ['brand/hearnify-384.webp', 374, 384], ['brand/hearnify-512.webp', 498, 512]],
                'sub_key' => 'app.hearnify.sub',
                'icons' => [
                    ['points',    'world.hearnify.coin', 'world.hearnify.coin_sub'],
                    ['hearncash', 'world.hearnify.cash', 'world.hearnify.cash_sub'],
                ],
            ],
            'paldearn' => [
                'base' => '#08132D', 'acc' => '#9CC4FF', 'acc2' => '#FFD18A',
                'logo' => [['brand/paldearn-192.webp', 141, 192], ['brand/paldearn-384.webp', 282, 384], ['brand/paldearn-512.webp', 377, 512]],
                'sub_key' => 'app.paldearn.sub',
                'icons' => [
                    ['stone',       'world.paldearn.points', 'world.paldearn.points_sub'],
                    ['golddiamond', 'world.paldearn.gold',   'world.paldearn.gold_sub'],
                    ['iron',        'world.paldearn.iron',   'world.paldearn.iron_sub'],
                    ['bluediamond', 'world.paldearn.blue',   'world.paldearn.blue_sub'],
                    ['wallet',      'world.paldearn.wallet', 'world.paldearn.wallet_sub'],
                    ['piggy-boink', 'world.paldearn.piggy',  'world.paldearn.piggy_sub'],
                    ['rewarded-ad', 'world.paldearn.ads',    'world.paldearn.ads_sub'],
                ],
            ],
            'tracearn' => [
                'base' => '#100D26', 'acc' => '#DCB8FF', 'acc2' => '#FFB47C',
                'logo' => [['brand/tracearn-192.webp', 192, 192], ['brand/tracearn-384.webp', 384, 384]],
                'sub_key' => 'app.tracearn.sub', 'icons' => [],
            ],
            'slumberloot' => [
                'base' => '#1E113B', 'acc' => '#F3CCFF', 'acc2' => '#FFDA85',
                'logo' => [['brand/slumberloot-192.webp', 192, 192], ['brand/slumberloot-384.webp', 384, 384]],
                'sub_key' => 'app.slumberloot.sub', 'icons' => [],
            ],
            'fusearn' => [
                'base' => '#220E0B', 'acc' => '#FFB375', 'acc2' => '#FFDA76',
                'logo' => [['brand/fusearn.svg', 128, 128]],
                'sub_key' => 'app.fusearn.sub', 'icons' => [],
            ],
        ];
    }
}

if (!function_exists('waizWorld')) {
    /** The world for a slug, or null when the app has no supplied artwork. */
    function waizWorld(string $slug): ?array
    {
        return waizWorlds()[strtolower($slug)] ?? null;
    }
}

if (!function_exists('waizLogoTag')) {
    /**
     * The app's brand mark as a DOM image. $alt is '' when the name is printed
     * beside it, so a screen reader never hears the name twice.
     */
    function waizLogoTag(array $app, string $class, string $sizes, string $alt = '', string $loading = 'lazy'): string
    {
        $world = waizWorld((string) $app['slug']);
        $e = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        if ($world) {
            $set = $world['logo'];
            $largest = end($set);
            $srcset = count($set) > 1 ? implode(', ', array_map(static fn($l) => waizImg($l[0]) . ' ' . $l[1] . 'w', $set)) : '';
            $first = $set[count($set) > 1 ? 1 : 0];
            return '<img class="' . $e($class) . '" src="' . $e(waizImg($first[0])) . '"'
                . ($srcset !== '' ? ' srcset="' . $e($srcset) . '" sizes="' . $e($sizes) . '"' : '')
                . ' width="' . (int) $largest[1] . '" height="' . (int) $largest[2] . '" alt="' . $e($alt) . '" decoding="async" loading="' . $e($loading) . '">';
        }
        // Registry logo for an app without supplied artwork.
        return '<img class="' . $e($class) . '" src="' . $e((string) ($app['logo'] ?? '')) . '" width="160" height="160" alt="' . $e($alt) . '" decoding="async" loading="' . $e($loading) . '">';
    }
}

if (!function_exists('waizAppSub')) {
    /** Short card subtitle: the translated line for known apps, the registry tagline otherwise. */
    function waizAppSub(array $app): string
    {
        $world = waizWorld((string) $app['slug']);
        if ($world && function_exists('t')) {
            $s = t($world['sub_key']);
            if ($s !== $world['sub_key']) return $s;
        }
        return (string) ($app['tagline'] ?? '');
    }
}

if (!function_exists('waizAppStatusLabel')) {
    /** [badge class, label] for an app's availability, from the registry status. */
    function waizAppStatusLabel(array $app): array
    {
        return match ((string) ($app['status'] ?? 'active')) {
            'maintenance' => ['is-warn', t('status.app.maintenance')],
            'coming_soon' => ['is-soon', t('status.app.soon')],
            default       => ['is-ok', t('status.app.open')],
        };
    }
}

if (!function_exists('waizAppUntil')) {
    /** When a locked app is expected back (maintenance end or scheduled release), 0 when unknown. */
    function waizAppUntil(array $app): int
    {
        $u = (int) ($app['status_until'] ?? 0);
        if ($u <= 0) $u = (int) ($app['maintenance']['until'] ?? 0);
        return $u > time() ? $u : 0;
    }
}

if (!function_exists('waizHexRgb')) {
    /** "#8AF2D7" -> "138 242 215", for rgb(var(--acc-rgb) / a) tokens. */
    function waizHexRgb(string $hex): string
    {
        $h = ltrim(trim($hex), '#');
        if (strlen($h) === 3) $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        if (!preg_match('/^[0-9a-f]{6}$/i', $h)) return '143 227 242';
        return hexdec(substr($h, 0, 2)) . ' ' . hexdec(substr($h, 2, 2)) . ' ' . hexdec(substr($h, 4, 2));
    }
}

if (!function_exists('waizRuleShort')) {
    /**
     * A long rule, cut at a sentence boundary for an "at a glance" list. The full
     * text is always one link away (payments.php), so nothing is hidden for good.
     */
    function waizRuleShort(string $s, int $max = 240): string
    {
        $s = trim($s);
        if (mb_strlen($s) <= $max) return $s;
        $cut = mb_substr($s, 0, $max);
        $dot = mb_strrpos($cut, '. ');
        return ($dot !== false && $dot > 60 ? mb_substr($cut, 0, $dot + 1) : rtrim($cut) . '…');
    }
}

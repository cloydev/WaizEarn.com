<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — the three starter templates (installed once, by seed key; see wlInstall()).
 *
 * Built from waiz-link-studio-handoff/template-seeds.json (revision 3), resolved against this repository: the real
 * Earnify Games emblem, the Waiz W tile, the app logos and portal art, the registry's apps and the site's official
 * Telegram destinations. Destinations nobody has supplied (Paldo, Facebook) stay unresolved on purpose: the editor
 * shows "Set destination" and publishing is blocked until they are set or hidden. Nothing here invents a URL.
 */
require_once __DIR__ . '/doc.php';

function wlLauncherCard(string $action, array $extra = []): array
{
    return array_replace_recursive([
        'type' => 'card', 'preset' => 'launcher',
        'content' => ['title' => 'Waiz Earn', 'subtitle' => 'Explore our apps', 'image' => 'brand:waiz', 'imageAlt' => 'Waiz'],
        'appearance' => ['layout' => 'compact', 'previewStack' => true],
        'action' => ['type' => $action],
        // Kept for a later switch to "Open link" (draft only — never published while inactive).
        'actionConfigs' => ['link' => ['type' => 'link', 'dest' => 'waiz_home']],
        'items' => ['source' => 'catalog', 'list' => [['app' => 'paldearn', 'tags' => ['play']], ['app' => 'learnify', 'tags' => ['learn']], ['app' => 'hearnify', 'tags' => ['listen']]]],
        'picker' => ['title' => 'Choose your app', 'subtitle' => 'Learn, play or listen on Telegram.', 'allowCarousel' => true, 'search' => 'auto'],
        'reveal' => ['layout' => 'auto'],
        'secondary' => ['enabled' => $action === 'reveal', 'label' => 'Show all apps'],
    ], $extra);
}

function wlAppCard(string $slug, string $title, string $sub, string $layout = 'compact', array $extra = []): array
{
    $img = $layout === 'compact' ? "app:$slug" : "art:$slug-wide";
    return array_replace_recursive([
        'type' => 'card', 'preset' => $layout === 'compact' ? 'app' : 'featured',
        'content' => ['title' => $title, 'subtitle' => $sub, 'image' => $img, 'imageAlt' => $title],
        'appearance' => ['layout' => $layout],
        'action' => ['type' => 'link', 'app' => $slug],
    ], $extra);
}

function wlCommunity(bool $withFacebook = true): array
{
    $kids = [
        ['type' => 'card', 'preset' => 'link', 'content' => ['title' => 'Waiz Earn on Telegram', 'subtitle' => 'News, updates and the community.', 'icon' => 'telegram'],
            'appearance' => ['layout' => 'compact'], 'action' => ['type' => 'link', 'dest' => 'telegram_channel']],
        ['type' => 'card', 'preset' => 'link', 'content' => ['title' => 'Earn Pera Online group', 'subtitle' => 'Ask and share with other members.', 'icon' => 'telegram'],
            'appearance' => ['layout' => 'compact'], 'action' => ['type' => 'link', 'dest' => 'telegram_group']],
    ];
    if ($withFacebook) $kids[] = ['type' => 'card', 'preset' => 'link', 'content' => ['title' => 'Facebook community', 'subtitle' => 'Updates and conversations.', 'icon' => 'facebook'],
        'appearance' => ['layout' => 'compact'], 'action' => ['type' => 'link', 'dest' => 'facebook']];
    return ['type' => 'collection', 'title' => 'Community', 'layout' => 'list', 'children' => $kids];
}

function wlPaldoCard(string $layout = 'compact'): array
{
    return ['type' => 'card', 'preset' => 'link', 'content' => ['title' => 'Paldo', 'subtitle' => "This week's pick."],
        'appearance' => ['layout' => $layout], 'action' => ['type' => 'link', 'dest' => 'paldo']];
}

/** [seedKey => [name, description, document]] */
function wlSeedTemplates(): array
{
    $socials = [['platform' => 'telegram', 'dest' => 'telegram_channel'], ['platform' => 'facebook', 'dest' => 'facebook'], ['platform' => 'website', 'dest' => 'waiz_home']];
    $profile = ['title' => 'Waiz Earnify', 'bio' => 'Play, discover, and stay connected.', 'socials' => $socials];
    $seo = ['title' => 'Waiz Earnify', 'description' => 'Explore the Waiz apps — Pald Earn, Learnify and Hearnify — and join the community.', 'image' => 'brand:og'];

    $cinematic = [
        'profile' => $profile,
        'theme' => ['preset' => 'cinematic', 'titleSize' => 34, 'radius' => 16, 'cardStyle' => 'glass', 'shadow' => 'glow'],
        'wallpaper' => ['type' => 'mesh', 'c1' => '#8A46FF', 'c2' => '#42D8FF', 'c3' => '#080D22', 'pattern' => 'stars', 'animate' => true],
        'header' => ['layout' => 'hero', 'logo' => 'brand:earnify', 'logoAlt' => 'Earnify Games', 'arcs' => true, 'logoSize' => 184],
        'motion' => ['level' => 'subtle'],
        'blocks' => [
            ['type' => 'collection', 'title' => 'Recommended', 'layout' => 'list', 'children' => [wlPaldoCard(), wlLauncherCard('reveal')]],
            ['type' => 'collection', 'title' => 'Explore', 'layout' => 'list', 'children' => [
                wlAppCard('paldearn', 'Pald Earn', 'Play, rank and earn.', 'cover', ['appearance' => ['emphasis' => 'shimmer']]),
                wlAppCard('learnify', 'Learnify', 'Quizzes & lessons.'),
                wlAppCard('hearnify', 'Hearnify', 'Music & discovery.'),
            ]],
            wlCommunity(),
        ],
        'seo' => $seo,
    ];

    $cutout = [
        'profile' => $profile,
        'theme' => ['preset' => 'cutout', 'titleSize' => 40, 'radius' => 18, 'cardStyle' => 'soft', 'shadow' => 'soft', 'titleSpacing' => -2],
        'wallpaper' => ['type' => 'pattern', 'pattern' => 'paper', 'c1' => '#D7C5EF', 'c2' => '#F3D9C9', 'c3' => '#F5F1EA', 'animate' => false],
        'header' => ['layout' => 'cutout', 'logo' => 'brand:earnify', 'logoAlt' => 'Earnify Games', 'decorText' => 'WAIZ', 'logoSize' => 200, 'arcs' => false],
        'motion' => ['level' => 'subtle'],
        'blocks' => [
            ['type' => 'collection', 'title' => 'Recommended', 'layout' => 'list', 'children' => [
                wlAppCard('learnify', 'Learnify', 'About this app', 'cover', [
                    'action' => ['type' => 'details', 'presentation' => 'inline', 'body' => 'Quizzes and lessons, at your pace — right inside Telegram.',
                        'steps' => ['Choose a topic', 'Open in Telegram', 'Start exploring'], 'cta' => ['label' => 'Open Learnify', 'app' => 'learnify']],
                    'actionConfigs' => ['link' => ['type' => 'link', 'app' => 'learnify']],
                ]),
                wlLauncherCard('picker', ['secondary' => ['enabled' => false]]),
            ]],
            ['type' => 'collection', 'title' => 'Explore', 'layout' => 'list', 'children' => [
                wlAppCard('paldearn', 'Pald Earn', 'Play, rank and earn.'),
                wlAppCard('hearnify', 'Hearnify', 'Music & discovery.'),
                wlPaldoCard(),
            ]],
            wlCommunity(),
        ],
        'seo' => $seo,
    ];

    $shape = [
        'profile' => $profile,
        'theme' => ['preset' => 'shape', 'titleSize' => 34, 'radius' => 18, 'cardStyle' => 'outline', 'shadow' => 'soft'],
        'wallpaper' => ['type' => 'gradient', 'c1' => '#D99ABE', 'c2' => '#7C4DA8', 'c3' => '#24182F', 'pattern' => 'waves', 'animate' => false],
        'header' => ['layout' => 'shape', 'logo' => 'brand:earnify', 'logoAlt' => 'Earnify Games', 'shape' => 'diamond', 'titlePos' => 'above', 'logoSize' => 168],
        'motion' => ['level' => 'subtle'],
        'blocks' => [
            ['type' => 'collection', 'title' => 'Recommended', 'layout' => 'list', 'children' => [wlPaldoCard(), wlLauncherCard('picker', ['secondary' => ['enabled' => false]])]],
            ['type' => 'collection', 'title' => 'Discover', 'layout' => 'list', 'children' => [
                ['type' => 'media', 'title' => 'Inside Hearnify', 'kind' => 'video', 'url' => '', 'poster' => 'art:hearnify-scene', 'caption' => 'A quick introduction', 'link' => '', 'linkLabel' => 'Open Hearnify'],
                wlAppCard('paldearn', 'Pald Earn', 'Play, rank and earn.', 'split', ['appearance' => ['emphasis' => 'shimmer']]),
                wlAppCard('learnify', 'Learnify', 'Quizzes & lessons.', 'split'),
            ]],
            ['type' => 'collection', 'title' => 'Community', 'layout' => 'list', 'children' => [
                // A custom (non-Waiz) card using the same picker as the app launcher: any card can open a chooser.
                ['type' => 'card', 'preset' => 'card', 'content' => ['title' => 'Join the community', 'subtitle' => 'Telegram channel and group', 'icon' => 'telegram'],
                    'appearance' => ['layout' => 'compact'], 'action' => ['type' => 'picker'],
                    'items' => ['source' => 'manual', 'list' => [
                        ['title' => 'Waiz Earn channel', 'subtitle' => 'News and updates', 'action' => ['type' => 'link', 'dest' => 'telegram_channel']],
                        ['title' => 'Earn Pera Online group', 'subtitle' => 'Ask and share', 'action' => ['type' => 'link', 'dest' => 'telegram_group']],
                    ]],
                    'picker' => ['title' => 'Join the community', 'subtitle' => 'Choose where to connect.', 'allowCarousel' => false]],
                ['type' => 'card', 'preset' => 'link', 'content' => ['title' => 'Facebook community', 'subtitle' => 'Updates and conversations.', 'icon' => 'facebook'],
                    'appearance' => ['layout' => 'compact'], 'action' => ['type' => 'link', 'dest' => 'facebook']],
            ]],
        ],
        'seo' => $seo,
    ];

    return [
        'cinematic-hero' => ['Cinematic Hero', 'Navy, violet and cyan hero; the Waiz Earn card reveals the apps from behind it.', wlNormalizeDoc($cinematic)],
        'cutout-edition' => ['Cutout Edition', 'Warm ivory and lilac editorial page with a cutout emblem and inline app details.', wlNormalizeDoc($cutout)],
        'shape-media' => ['Shape + Media', 'Plum and rose page with a shaped emblem, a media spotlight and an app picker.', wlNormalizeDoc($shape)],
    ];
}

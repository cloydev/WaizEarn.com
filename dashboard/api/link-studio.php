<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — dashboard API (Company › Link Pages). 2026-11-15.
 *
 *   POST {operation, csrf_token, …}           → JSON {success, …}   (multipart for "upload")
 *   GET  ?view=frame&id=<page>                → that page's draft, rendered for the editor's preview iframe
 *   GET  ?view=template&id=<template>         → a template, rendered for its gallery thumbnail
 *   GET  ?view=version&id=<page>&v=<version>  → one published version (history preview)
 *
 * Drafts save with compare-and-swap (409 + the newer document on a conflict); publishing is idempotent per key and
 * atomic (version + address + live pointer in one transaction). Nothing here touches balances, rewards, ads or payouts.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/apps/lib/public.php';

/* ───────────── iframe views (same origin, admin session only, never cached or indexed) ───────────── */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    try {
        wlInstall();
        $view = (string) ($_GET['view'] ?? '');
        $id = (int) ($_GET['id'] ?? 0);
        $doc = null;
        $ctx = ['mode' => 'editor'];
        if ($view === 'frame' && ($p = wlPage($id))) {
            $doc = wlSnapshot($p['doc']);
            $route = wlRouteOf($id);
            $ctx['canonical'] = $route ? wlRouteUrl($route['kind'], $route['slug']) : '';
        } elseif ($view === 'template' && ($t = wlTemplate($id))) {
            $doc = wlSnapshot($t['doc']);
            $ctx = ['mode' => 'preview', 'flags' => false];
        } elseif ($view === 'tframe' && ($t = wlTemplate($id))) {
            // The template workspace's editable preview (same protocol as a page draft).
            $doc = wlSnapshot($t['doc']);
        } elseif ($view === 'thumb' && ($p = wlPage($id))) {
            // Manager thumbnails: the draft as visitors would see it, without editor flags.
            $doc = wlSnapshot($p['doc']);
            $ctx = ['mode' => 'preview', 'flags' => false];
        } elseif ($view === 'version' && ($d = wlVersionDoc($id, (int) ($_GET['v'] ?? 0)))) {
            $doc = $d;
            $ctx = ['mode' => 'preview', 'banner' => 'Published version · preview'];
        }
        if (!$doc) { wlNotFound(404, 'Nothing to show here.'); exit; }
        wlHeaders(true);
        echo wlRenderPage($doc, $ctx);
    } catch (Throwable $e) {
        error_log('Link Studio view: ' . $e->getMessage());
        wlNotFound(503);
    }
    exit;
}

/* ───────────── JSON operations ───────────── */
$input = !empty($_FILES['file']) ? $_POST : dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');
$ok = static function (array $payload = []): never { dashJson(['success' => true] + $payload); };
$num = static fn(string $k): int => (int) ($input[$k] ?? 0);
$txt = static fn(string $k, int $max = 255): string => mb_substr(trim((string) ($input[$k] ?? '')), 0, $max);

/** A page as the editor needs it. */
function wlsPageOut(array $p): array
{
    $route = wlRouteOf((int) $p['id']);
    $ver = null;
    if (!empty($p['active_version_id'])) {
        $q = wlDb()->prepare('SELECT version_no, created_at FROM wl_versions WHERE id = ?');
        $q->execute([(int) $p['active_version_id']]);
        $ver = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    return [
        'id' => (int) $p['id'], 'name' => (string) $p['name'], 'state' => (string) $p['state'], 'revision' => (int) $p['revision'],
        'publishedRevision' => (int) $p['published_revision'], 'activeVersionId' => (int) ($p['active_version_id'] ?? 0),
        'versionNo' => $ver ? (int) $ver['version_no'] : 0, 'templateName' => (string) $p['template_name'],
        'updatedAt' => (string) $p['updated_at'], 'publishedAt' => (string) ($p['published_at'] ?? ''), 'updatedBy' => (string) $p['updated_by'],
        'route' => $route ? ['kind' => $route['kind'], 'slug' => $route['slug'], 'label' => wlRouteLabel($route['kind'], $route['slug']),
            'url' => wlRouteUrl($route['kind'], $route['slug']), 'liveUrl' => wlRouteUrl($route['kind'], $route['slug'], true)] : null,
        'scheduled' => wlScheduled((int) $p['id']),
        'routePref' => json_decode((string) (wlMeta('route_pref:' . (int) $p['id']) ?? 'null'), true),
        'doc' => $p['doc'],
    ];
}

/** A template as the editor's template workspace needs it. */
function wlsTemplateOut(array $t): array
{
    return ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'description' => (string) $t['description'], 'revision' => (int) $t['revision'],
        'seedKey' => (string) ($t['seed_key'] ?? ''), 'state' => (string) $t['state'], 'updatedAt' => (string) $t['updated_at'], 'doc' => $t['doc']];
}

/** All the template lists the manager keeps. */
function wlsTemplateLists(): array
{
    return ['templates' => wlTemplates(), 'templatesTrash' => wlTemplates(true), 'starters' => wlStarterStatus()];
}

/** "Copy of X", "Copy of X (2)", … unique among active templates. */
function wlsCopyName(string $name, array $taken): string
{
    $base = 'Copy of ' . preg_replace('/^Copy of /', '', $name);
    $n = $base; $i = 2;
    while (in_array(mb_strtolower($n), $taken, true)) $n = $base . ' (' . $i++ . ')';
    return mb_substr($n, 0, 120);
}

function wlsInboxCounts(): array
{
    try {
        $rows = wlDb()->query('SELECT page_id, COUNT(*) n, MAX(created_at) last FROM wl_leads GROUP BY page_id')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $out = ['total' => 0, 'pages' => []];
        foreach ($rows as $r) { $out['total'] += (int) $r['n']; $out['pages'][(int) $r['page_id']] = ['n' => (int) $r['n'], 'last' => (string) $r['last']]; }
        return $out;
    } catch (Throwable $e) { return ['total' => 0, 'pages' => []]; }
}

/** Where signed previews open: the local copy, or waizearn.com/apps/ live (works before the subdomain exists). */
function wlsPreviewUrl(string $payload): string
{
    $base = wlIsLocal() ? wlRouteUrl('apps', '') : 'https://' . WL_MAIN_HOST . '/apps/';
    return $base . '?wl_preview=' . rawurlencode(wlSign($payload, 1800));
}

/** A new, normalized block of a kind the block library offers. */
function wlsBlueprint(string $kind): array
{
    $cat = wlCatalog();
    $first = (string) (array_key_first($cat) ?? 'paldearn');
    foreach (['paldearn', 'learnify', 'hearnify'] as $pref) if (isset($cat[$pref])) { $first = $pref; break; }
    $app = $cat[$first] ?? ['name' => 'App', 'short' => ''];
    $bp = match ($kind) {
        'collection' => ['type' => 'collection', 'title' => 'New section', 'layout' => 'list', 'children' => []],
        'app' => wlAppCard($first, $app['name'], $app['short']),
        'featured' => wlAppCard($first, $app['name'], $app['short'], 'cover', ['appearance' => ['emphasis' => 'shimmer']]),
        'launcher' => wlLauncherCard('picker', ['secondary' => ['enabled' => false]]),
        'reveal' => wlLauncherCard('reveal'),
        'chooser' => ['type' => 'card', 'preset' => 'card', 'content' => ['title' => 'Choose one', 'subtitle' => 'Opens a list of choices', 'icon' => 'website'],
            'action' => ['type' => 'picker'], 'items' => ['source' => 'manual', 'list' => [
                ['title' => 'First choice', 'subtitle' => '', 'action' => ['type' => 'link', 'url' => '']],
                ['title' => 'Second choice', 'subtitle' => '', 'action' => ['type' => 'link', 'url' => '']]]],
            'picker' => ['title' => 'Choose one', 'allowCarousel' => false]],
        'details' => ['type' => 'card', 'preset' => 'card', 'content' => ['title' => 'About this', 'subtitle' => 'Tap to read more', 'icon' => 'website'],
            'action' => ['type' => 'details', 'presentation' => 'inline', 'body' => 'Write a short explanation here.', 'steps' => ['First step', 'Second step']]],
        'media-card' => ['type' => 'card', 'preset' => 'card', 'content' => ['title' => 'Watch the video', 'subtitle' => 'Plays right here'], 'action' => ['type' => 'media', 'kind' => 'video']],
        'copy' => ['type' => 'card', 'preset' => 'copy', 'content' => ['title' => 'Copy the code', 'subtitle' => 'Tap to copy'], 'action' => ['type' => 'copy', 'text' => '', 'label' => 'Copy']],
        'download' => ['type' => 'card', 'preset' => 'download', 'content' => ['title' => 'Download the guide', 'subtitle' => 'PDF'], 'action' => ['type' => 'download']],
        'jump' => ['type' => 'card', 'preset' => 'card', 'content' => ['title' => 'Jump to a section', 'subtitle' => 'Scrolls down the page'], 'action' => ['type' => 'jump']],
        'text' => ['type' => 'text', 'title' => 'A short note', 'body' => 'Write something helpful for visitors.', 'style' => 'note'],
        'divider' => ['type' => 'divider', 'style' => 'line'],
        'faq' => ['type' => 'faq', 'title' => 'Questions', 'items' => [['q' => 'How do I start?', 'a' => 'Open the app in Telegram and follow the steps.']]],
        'countdown' => ['type' => 'countdown', 'title' => 'Starts in', 'until' => (new DateTimeImmutable('+7 days', new DateTimeZone('Asia/Manila')))->format('Y-m-d\T18:00'), 'doneText' => 'It has started.'],
        'media', 'video' => ['type' => 'media', 'title' => 'Watch', 'kind' => 'video', 'caption' => ''],
        'audio' => ['type' => 'media', 'title' => 'Listen', 'kind' => 'audio', 'caption' => ''],
        'gallery' => ['type' => 'gallery', 'title' => 'Gallery', 'layout' => 'strip', 'images' => []],
        'socials' => ['type' => 'socials', 'title' => '', 'style' => 'pills', 'items' => [['platform' => 'telegram', 'dest' => 'telegram_channel'], ['platform' => 'website', 'dest' => 'waiz_home']]],
        'signup' => ['type' => 'signup', 'title' => 'Get updates', 'text' => 'New apps and events, now and then. No spam.', 'askName' => false],
        'announcement' => ['type' => 'text', 'title' => 'Announcement', 'body' => 'Share a short, timely message.', 'style' => 'announcement'],
        default => ['type' => 'card', 'preset' => 'link', 'content' => ['title' => 'New link', 'subtitle' => ''], 'action' => ['type' => 'link', 'url' => '']],
    };
    $doc = wlNormalizeDoc(['blocks' => [$bp]]);
    $b = $doc['blocks'][0];
    $b['id'] = wlId(10);
    if (($b['type'] ?? '') === 'card') foreach ($b['items']['list'] as $i => $it) $b['items']['list'][$i]['id'] = wlId(8);
    return $b;
}

/** Legacy Linktree pages (import source). */
function wlsLegacyList(): array
{
    try {
        return wlDb()->query('SELECT id, slug, title, active FROM linktree_pages ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) { return []; }
}

/** Block-level change summary between the draft and the live version (what the publish review shows). */
function wlsDiff(array $draft, ?array $live): array
{
    if (!$live) return ['first' => true];
    $index = static function (array $doc): array {
        $out = [];
        foreach (wlWalk($doc) as [$b]) {
            $c = $b; unset($c['children'], $c['actionConfigs']);
            foreach ($c['items']['list'] ?? [] as $i => $it) unset($c['items']['list'][$i]['snap']);
            unset($c['action']['href'], $c['action']['cta']['href']);
            $out[$b['id']] = sha1(wlJson($c));
        }
        return $out;
    };
    $a = $index(wlSnapshot($draft)); $b = $index($live);
    $added = count(array_diff_key($a, $b)); $removed = count(array_diff_key($b, $a)); $changed = 0;
    foreach ($a as $id => $h) if (isset($b[$id]) && $b[$id] !== $h) $changed++;
    // Same blocks in a different order (moved cards or sections).
    $common = array_values(array_intersect(array_keys($a), array_keys($b)));
    $liveOrder = array_values(array_intersect(array_keys($b), $common));
    $reordered = $common !== $liveOrder;
    $styleKeys = ['theme', 'wallpaper', 'header', 'motion', 'footer', 'seo', 'profile', 'settings'];
    $style = [];
    foreach ($styleKeys as $k) {
        $x = $draft[$k] ?? null; $y = $live[$k] ?? null;
        if ($k === 'profile') { foreach (($x['socials'] ?? []) as $i => $s) unset($x['socials'][$i]['href']); foreach (($y['socials'] ?? []) as $i => $s) unset($y['socials'][$i]['href']); }
        if (wlJson($x) !== wlJson($y)) $style[] = $k;
    }
    return ['first' => false, 'added' => $added, 'removed' => $removed, 'changed' => $changed, 'reordered' => $reordered, 'sections' => $style];
}

try {
    wlInstall();
    switch ($op) {
        case 'bootstrap':
            // Admin fallback for hosts without the minute cron: publish anything that is due before listing pages.
            wlMaybeRunScheduled();
            $cat = [];
            foreach (wlCatalog() as $slug => $a) $cat[] = ['slug' => $slug, 'name' => $a['name'], 'short' => $a['short'], 'status' => $a['status'], 'openable' => $a['openable'],
                'disabled' => $a['disabled'], 'url' => $a['url'], 'logo' => wlRefUrl($a['logo']), 'logoRef' => $a['logo'], 'portal' => $a['portal'], 'portalTall' => $a['portalTall']];
            $art = [];
            foreach (wlArtLibrary() as $k => $a) $art[] = ['ref' => $k, 'label' => $a['label'], 'url' => wlRefUrl($k), 'w' => $a['w'], 'h' => $a['h']];
            $dest = [];
            foreach (wlDestinations() as $k => $d) $dest[] = ['key' => $k, 'label' => $d['label'], 'url' => $d['url']];
            $ok(['pages' => wlPageList(), 'templates' => wlTemplates(), 'templatesTrash' => wlTemplates(true), 'starters' => wlStarterStatus(),
                'catalog' => $cat, 'art' => $art, 'destinations' => $dest, 'platforms' => wlPlatforms(), 'fonts' => WL_FONTS, 'presets' => wlThemePresets(),
                'disabledApps' => wlDisabledApps(), 'legacy' => wlsLegacyList(), 'appsHost' => WL_APPS_HOST, 'mainHost' => WL_MAIN_HOST,
                'appsUrl' => wlRouteUrl('apps', ''), 'pathPrefix' => wlIsLocal() ? preg_replace('~^https?://~', '', wlRouteUrl('path', '')) : WL_MAIN_HOST . '/',
                'local' => wlIsLocal(), 'mainPage' => (int) wlMeta('main_page'), 'limits' => ['blocks' => WL_MAX_BLOCKS, 'items' => WL_MAX_ITEMS, 'reveal' => WL_MAX_REVEAL],
                'inbox' => wlsInboxCounts(), 'hostCheck' => json_decode((string) (wlMeta('host_check') ?? 'null'), true), 'tz' => WL_TZ,
                'assetBase' => wlAssetBase()]);

        case 'pages':
            $ok(['pages' => wlPageList()]);

        case 'create':
            $source = (string) ($input['source'] ?? 'template');
            $name = $txt('name', 120);
            if ($source === 'template') {
                $t = wlTemplate($num('templateId'));
                if (!$t || $t['state'] !== 'active') throw new DomainException('That template is not available.');
                $id = wlPageCreate($name !== '' ? $name : $t['name'] . ' page', wlFreshIds($t['doc']), (string) ($t['seed_key'] ?? ''), (string) $t['name']);
            } elseif ($source === 'legacy') {
                $q = wlDb()->prepare('SELECT * FROM linktree_pages WHERE id = ?');
                $q->execute([$num('legacyId')]);
                $lp = $q->fetch(PDO::FETCH_ASSOC);
                if (!$lp) throw new DomainException('That Linktree page was not found.');
                $links = function_exists('getLinktreePageLinks') ? getLinktreePageLinks((int) $lp['id']) : [];
                $id = wlPageCreate($name !== '' ? $name : 'Imported · ' . ($lp['title'] ?: $lp['slug']), wlFromLegacy($lp, $links), '', 'Imported from Linktree');
            } else {
                $id = wlPageCreate($name !== '' ? $name : 'Untitled page', ['profile' => ['title' => $name !== '' ? $name : 'My page', 'bio' => ''], 'theme' => ['preset' => 'cinematic'],
                    'header' => ['layout' => 'classic', 'logo' => 'brand:waiz'], 'blocks' => [['type' => 'collection', 'title' => 'Links', 'children' => [
                        ['type' => 'card', 'preset' => 'link', 'content' => ['title' => 'My first link'], 'action' => ['type' => 'link', 'url' => '']]]]]], '', 'Blank');
            }
            // New page flow (prompt §5): public title and language straight into the draft; the preferred address is only
            // remembered for the publish review (nothing is reserved).
            $title = $txt('title', 120);
            $locale = in_array($txt('locale', 3), ['en', 'fil'], true) ? $txt('locale', 3) : '';
            if ($title !== '' || $locale !== '') {
                $p = wlPage($id);
                $d = $p['doc'];
                if ($title !== '') $d['profile']['title'] = $title;
                if ($locale !== '') $d['settings']['locale'] = $locale;
                wlPageSave($id, $d, (int) $p['revision']);
            }
            $pref = $txt('routeKind', 8);
            if (in_array($pref, ['apps', 'path'], true)) wlMetaSet('route_pref:' . $id, wlJson(['kind' => $pref, 'slug' => $pref === 'path' ? strtolower($txt('routeSlug', 64)) : '']));
            $ok(['id' => $id, 'pages' => wlPageList()]);

        case 'get':
            $p = wlPage($num('id'));
            if (!$p) throw new DomainException('This page no longer exists.');
            $ok(['page' => wlsPageOut($p), 'issues' => wlCheckDoc($p['doc'])]);

        case 'save':
            $r = wlPageSave($num('id'), $input['doc'] ?? null, $num('revision'), isset($input['name']) ? (string) $input['name'] : null);
            $ok($r + ['issues' => wlCheckDoc($r['document'])]);

        case 'render':
            $doc = wlNormalizeDoc($input['doc'] ?? null);
            $route = $num('id') ? wlRouteOf($num('id')) : null;
            $rctx = ['mode' => 'editor', 'canonical' => $route ? wlRouteUrl($route['kind'], $route['slug']) : ''];
            // Rules › "Preview at": render the draft as it would look at another (Manila) time.
            $at = wlManilaToUtc($txt('at', 16));
            if ($at !== '') $rctx['now'] = (int) strtotime($at . ' UTC');
            $ok(['html' => wlRenderPage(wlSnapshot($doc), $rctx)]);

        case 'new_block':
            $ok(['block' => wlsBlueprint($txt('kind', 24))]);

        case 'rename':
            $name = $txt('name', 120);
            if ($name === '') throw new DomainException('Give the page a name.');
            wlDb()->prepare('UPDATE wl_pages SET name = ?, updated_at = ? WHERE id = ?')->execute([$name, wlNow(), $num('id')]);
            wlAudit($num('id'), 'page.rename', $name);
            $ok(['pages' => wlPageList()]);

        case 'duplicate':
            $ok(['id' => wlPageDuplicate($num('id')), 'pages' => wlPageList()]);

        case 'state':
            wlPageState($num('id'), $txt('state', 12));
            $ok(['pages' => wlPageList()]);

        case 'delete':
            wlPageDelete($num('id'));
            $ok(['pages' => wlPageList()]);

        case 'route_check':
            [$avail, $slug, $why] = wlRouteCheck($txt('kind', 8), $txt('slug', 64), $num('id'));
            $ok(['available' => $avail, 'slug' => $slug, 'message' => $why, 'url' => $avail ? wlRouteUrl($txt('kind', 8), $slug, true) : '']);

        case 'publish_check':
            $p = wlPage($num('id'));
            if (!$p) throw new DomainException('This page no longer exists.');
            [$avail, $slug, $why] = wlRouteCheck($txt('kind', 8), $txt('slug', 64), (int) $p['id']);
            $live = !empty($p['active_version_id']) ? wlVersionDoc((int) $p['id'], (int) $p['active_version_id']) : null;
            $ok(['route' => ['available' => $avail, 'slug' => $slug, 'message' => $why, 'url' => $avail ? wlRouteUrl($txt('kind', 8), $slug, true) : ''],
                'issues' => wlCheckDoc($p['doc']), 'diff' => wlsDiff($p['doc'], $live), 'revision' => (int) $p['revision'],
                'host' => $txt('kind', 8) === 'apps' ? wlHostCheck(false) : null, 'scheduled' => wlScheduled((int) $p['id']), 'versions' => wlVersions((int) $p['id']),
                'activeVersionId' => (int) ($p['active_version_id'] ?? 0)]);

        case 'host_check':
            $ok(['host' => wlHostCheck((bool) ($input['force'] ?? false))]);

        case 'schedule':
            $job = wlScheduleCreate($num('id'), $num('revision'), $txt('kind', 8), $txt('slug', 64), $txt('summary', 255), $txt('runAt', 16));
            $p = wlPage($num('id'));
            $ok(['scheduled' => $job, 'page' => $p ? wlsPageOut($p) : null, 'pages' => wlPageList()]);

        case 'schedule_update':
            $job = wlScheduleUpdate($num('id'), $num('revision'));
            $ok(['scheduled' => $job, 'pages' => wlPageList()]);

        case 'schedule_cancel':
            wlScheduleCancel($num('id'));
            $ok(['scheduled' => null, 'pages' => wlPageList()]);

        case 'publish':
            $r = wlPublish($num('id'), $num('revision'), $txt('kind', 8), $txt('slug', 64), $txt('summary', 255), $txt('idem', 64));
            $p = wlPage($num('id'));
            // A same-site address of the new version, so the review screen can confirm the live marker (data-version).
            $route = wlRouteOf($num('id'));
            $r['verifyUrl'] = $route ? wlSiteBase() . ($route['kind'] === 'apps' ? 'apps/' : rawurlencode((string) $route['slug'])) : '';
            $ok(['result' => $r, 'page' => $p ? wlsPageOut($p) : null, 'pages' => wlPageList()]);

        case 'unpublish':
            wlUnpublish($num('id'));
            $p = wlPage($num('id'));
            $ok(['page' => $p ? wlsPageOut($p) : null, 'pages' => wlPageList()]);

        case 'versions':
            $ok(['versions' => wlVersions($num('id'))]);

        case 'restore_version':
            $r = wlRestoreVersion($num('id'), $num('versionId'), $num('revision'));
            $ok($r + ['issues' => wlCheckDoc($r['document'])]);

        case 'preview_link':
            $id = $num('id');
            if (!wlPage($id)) throw new DomainException('This page no longer exists.');
            $ok(['url' => wlsPreviewUrl($num('versionId') ? 'v' . $id . '-' . $num('versionId') : 'd' . $id), 'minutes' => 30]);

        case 'templates':
            $ok(['templates' => wlTemplates(), 'templatesTrash' => wlTemplates(true), 'starters' => wlStarterStatus()]);

        case 'template_from_page':
            $p = wlPage($num('id'));
            if (!$p) throw new DomainException('This page no longer exists.');
            $r = wlTemplateSave(null, $txt('name', 120) ?: $p['name'], $txt('description', 255), wlFreshIds($p['doc']));
            $ok(['templateId' => $r['id'], 'templates' => wlTemplates()]);

        case 'template_rename':
            $name = $txt('name', 120);
            if ($name === '') throw new DomainException('Give the template a name.');
            wlDb()->prepare('UPDATE wl_templates SET name = ?, description = ?, updated_at = ? WHERE id = ?')->execute([$name, $txt('description', 255), wlNow(), $num('templateId')]);
            $ok(['templates' => wlTemplates()]);

        case 'template_state':
            wlTemplateState($num('templateId'), $txt('state', 12));
            $ok(['templates' => wlTemplates(), 'templatesTrash' => wlTemplates(true), 'starters' => wlStarterStatus()]);

        case 'restore_starters':
            $n = wlRestoreStarters();
            $ok(['restored' => $n, 'templates' => wlTemplates(), 'templatesTrash' => wlTemplates(true), 'starters' => wlStarterStatus()]);

        case 'assets':
            $rows = wlAssets();
            foreach ($rows as &$a) $a['url'] = wlRefUrl('upload:' . $a['path']);
            unset($a);
            $ok(['assets' => $rows]);

        case 'upload':
            if (empty($_FILES['file'])) throw new DomainException('Choose a file first.');
            $r = wlAssetUpload($_FILES['file'], $txt('alt', 200));
            $r['url'] = wlRefUrl($r['ref']);
            $ok(['asset' => $r]);

        case 'asset_usage':
            $q = wlDb()->prepare('SELECT path FROM wl_assets WHERE id = ?');
            $q->execute([$num('assetId')]);
            $file = (string) $q->fetchColumn();
            $ok(['usage' => $file !== '' ? wlAssetUsage($file) : []]);

        case 'asset_archive':
            wlAssetArchive($num('assetId'));
            $ok();

        case 'styles':
            $ok(['themes' => wlStyles('theme'), 'cards' => wlStyles('card')]);

        case 'style_save':
            $kind = $txt('kind', 8);
            $tokens = is_array($input['tokens'] ?? null) ? $input['tokens'] : [];
            wlStyleSave($kind, $txt('name', 120), $tokens, $num('styleId') ?: null);
            $ok(['themes' => wlStyles('theme'), 'cards' => wlStyles('card')]);

        case 'style_delete':
            wlDb()->prepare("UPDATE wl_styles SET state = 'archived', updated_at = ? WHERE id = ?")->execute([wlNow(), $num('styleId')]);
            $ok(['themes' => wlStyles('theme'), 'cards' => wlStyles('card')]);

        case 'stats':
            $p = wlPage($num('id'));
            if (!$p) throw new DomainException('This page no longer exists.');
            $names = [];
            foreach (wlWalk($p['doc']) as [$b]) {
                $names[$b['id']] = (string) ($b['content']['title'] ?? $b['title'] ?? ucfirst((string) $b['type']));
                foreach ($b['items']['list'] ?? [] as $it) $names[$b['id'] . ':' . $it['id']] = (string) ($it['title'] !== '' ? $it['title'] : ($it['app'] ?? 'Item'));
            }
            $ok(['stats' => wlStats((int) $p['id'], max(1, min(90, $num('days') ?: 7))), 'names' => $names]);

        /* ── template workspace ── */
        case 'template_get':
            $t = wlTemplate($num('templateId'));
            if (!$t) throw new DomainException('That template no longer exists.');
            $ok(['template' => wlsTemplateOut($t), 'issues' => wlCheckDoc($t['doc'])]);

        case 'template_save':
            $t = wlTemplate($num('templateId'));
            if (!$t) throw new DomainException('That template no longer exists.');
            if ($t['state'] !== 'active') throw new DomainException('This template is in the trash. Restore it to edit.');
            $name = isset($input['name']) ? $txt('name', 120) : (string) $t['name'];
            $desc = isset($input['description']) ? $txt('description', 255) : (string) $t['description'];
            $r = wlTemplateSave((int) $t['id'], $name, $desc, is_array($input['doc'] ?? null) ? $input['doc'] : $t['doc'], $num('revision'));
            if (isset($input['name']) || isset($input['description'])) wlAudit(null, 'template.rename', $name);
            $ok($r + ['issues' => wlCheckDoc($r['document'])]);

        case 'template_blank':
            $name = $txt('name', 120) ?: 'New template';
            $r = wlTemplateSave(null, $name, $txt('description', 255) ?: 'A blank starting point.', ['profile' => ['title' => 'Your title', 'bio' => 'A short line about this page.'],
                'theme' => ['preset' => 'cinematic'], 'header' => ['layout' => 'classic', 'logo' => 'brand:waiz'],
                'blocks' => [['type' => 'collection', 'title' => 'Links', 'children' => [['type' => 'card', 'preset' => 'link', 'content' => ['title' => 'Your first link'], 'action' => ['type' => 'link', 'url' => '']]]]]]);
            $ok(['templateId' => $r['id']] + wlsTemplateLists());

        case 'template_duplicate':
            $t = wlTemplate($num('templateId'));
            if (!$t) throw new DomainException('That template no longer exists.');
            $taken = array_map(static fn($x) => mb_strtolower((string) $x['name']), wlTemplates());
            $r = wlTemplateSave(null, wlsCopyName((string) $t['name'], $taken), (string) $t['description'], wlFreshIds($t['doc']));
            $ok(['templateId' => $r['id']] + wlsTemplateLists());

        case 'template_export':
            $t = wlTemplate($num('templateId'));
            if (!$t) throw new DomainException('That template no longer exists.');
            wlAudit(null, 'template.export', (string) $t['name']);
            $ok(['file' => wlExportPayload('template', (string) $t['name'], (string) $t['description'], $t['doc'])]);

        case 'template_import':
            [$name, $desc, $doc, $report] = wlImportPayload($input['file'] ?? null);
            $r = wlTemplateSave(null, ($name ?: 'Imported template'), $desc, $doc);
            wlAudit(null, 'template.import', $name);
            $ok(['templateId' => $r['id'], 'report' => $report] + wlsTemplateLists());

        case 'page_export':
            $p = wlPage($num('id'));
            if (!$p) throw new DomainException('This page no longer exists.');
            wlAudit((int) $p['id'], 'page.export');
            $ok(['file' => wlExportPayload('page', (string) $p['name'], '', $p['doc'])]);

        case 'page_import':
            [$name, , $doc, $report] = wlImportPayload($input['file'] ?? null);
            $id = wlPageCreate($txt('name', 120) ?: ($name !== '' ? 'Imported · ' . $name : 'Imported page'), $doc, '', 'Imported');
            $ok(['id' => $id, 'report' => $report, 'pages' => wlPageList()]);

        case 'links_import':
            $rows = is_array($input['rows'] ?? null) ? array_slice($input['rows'], 0, 300) : [];
            [$doc, $bad] = wlDocFromLinks($rows, $txt('title', 120));
            $id = wlPageCreate($txt('name', 120) ?: 'Imported links', $doc, '', 'Imported links');
            $report = [count(wlWalk(wlPage($id)['doc'])) . ' block(s) created.'];
            if ($bad) $report[] = $bad . ' address(es) were not valid web addresses — those cards show “Set destination”.';
            $ok(['id' => $id, 'report' => $report, 'pages' => wlPageList()]);

        /* ── reusable sections ── */
        case 'sections':
            $ok(['sections' => wlStyles('section')]);

        case 'section_save':
            wlStyleSave('section', $txt('name', 120), ['block' => is_array($input['block'] ?? null) ? $input['block'] : []], $num('styleId') ?: null);
            wlAudit(null, 'section.save', $txt('name', 120));
            $ok(['sections' => wlStyles('section')]);

        case 'section_delete':
            wlDb()->prepare("UPDATE wl_styles SET state = 'archived', updated_at = ? WHERE id = ? AND kind = 'section'")->execute([wlNow(), $num('styleId')]);
            $ok(['sections' => wlStyles('section')]);

        /* ── sign-up inbox ── */
        case 'inbox':
            $purged = wlInboxPurge();
            $ok(['rows' => wlInbox($num('pageId')), 'counts' => wlsInboxCounts(), 'retention' => wlInboxRetention(), 'purged' => $purged]);

        case 'inbox_csv':
            $rows = wlInbox($num('pageId'), 5000);
            wlAudit($num('pageId') ?: null, 'inbox.export', count($rows) . ' rows');
            $ok(['csv' => wlInboxCsv($rows), 'filename' => 'link-pages-signups-' . gmdate('Y-m-d') . '.csv', 'count' => count($rows)]);

        case 'inbox_delete':
            $d = wlDb()->prepare('DELETE FROM wl_leads WHERE id = ?');
            $d->execute([$num('leadId')]);
            wlAudit(null, 'inbox.delete', (string) $num('leadId'));
            $ok(['deleted' => $d->rowCount(), 'counts' => wlsInboxCounts()]);

        case 'inbox_clear':
            $pid = $num('pageId');
            $d = wlDb()->prepare('DELETE FROM wl_leads' . ($pid ? ' WHERE page_id = ?' : ''));
            $d->execute($pid ? [$pid] : []);
            wlAudit($pid ?: null, 'inbox.clear', $d->rowCount() . ' rows');
            $ok(['deleted' => $d->rowCount(), 'counts' => wlsInboxCounts()]);

        case 'inbox_retention':
            $days = max(7, min(1095, $num('days')));
            wlMetaSet('inbox_retention', (string) $days);
            wlAudit(null, 'inbox.retention', $days . ' days');
            $ok(['retention' => $days, 'purged' => wlInboxPurge()]);

        case 'audit':
            $q = wlDb()->prepare('SELECT action, detail, actor, created_at FROM wl_audit WHERE page_id = ? ORDER BY id DESC LIMIT 40');
            $q->execute([$num('id')]);
            $ok(['audit' => $q->fetchAll(PDO::FETCH_ASSOC) ?: []]);

        case 'disabled_apps':
            $apps = array_values(array_unique(array_filter(array_map('strval', (array) ($input['apps'] ?? [])), static fn($s) => preg_match('/^[a-z0-9_-]{2,32}$/', $s))));
            wlMetaSet('disabled_apps', wlJson($apps));
            wlAudit(null, 'apps.disabled', implode(',', $apps) ?: 'none');
            $ok(['disabledApps' => $apps]);

        case 'retry_install':
            if (wlMeta('main_page') === '') {
                wlDb()->exec("DELETE FROM wl_meta WHERE k = 'main_page'");
                wlInstall(true);
            }
            $ok(['mainPage' => (int) wlMeta('main_page'), 'pages' => wlPageList()]);
    }
    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (WlConflict $e) {
    dashJson(['success' => false, 'conflict' => true, 'message' => $e->getMessage(), 'revision' => $e->revision, 'document' => $e->document], 409);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Link Studio API ' . $op . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    dashJson(['success' => false, 'message' => 'The server could not finish that. Please try again.'], 500);
}

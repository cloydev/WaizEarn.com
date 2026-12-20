<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — document schema v2 (the server is the authority).
 *
 * Every save, import, template and publication passes through wlNormalizeDoc(): unknown keys are dropped, every value
 * is typed and bounded, colours are #RRGGBB, links are https/mailto/tel only, images are library keys / own uploads /
 * https, ids are stable and unique. No raw CSS, HTML or script can enter a page.
 *
 * A card's look (appearance) and what a tap does (action) are independent. action.type is exactly one of
 * link, picker, reveal, details, media, copy, download, jump. Settings of actions the admin switched away from stay in
 * actionConfigs (draft only — stripped from every publication). picker/reveal and the optional secondary "Show all"
 * button share one item set, so they can never drift apart.
 */
require_once __DIR__ . '/catalog.php';

const WL_ACTIONS      = ['link', 'picker', 'reveal', 'details', 'media', 'copy', 'download', 'jump'];
const WL_LEAF_ACTIONS = ['link', 'details', 'media', 'copy', 'download', 'jump'];
const WL_FONTS        = ['sora' => 'Sora', 'dmserif' => 'DM Serif Display', 'dmsans' => 'DM Sans', 'manrope' => 'Manrope', 'grotesk' => 'Space Grotesk', 'system' => 'System'];

/* ───────────────────────────── primitives ───────────────────────────── */

function wlStr(mixed $v, int $max, bool $multi = false): string
{
    if (!is_scalar($v)) return '';
    $s = (string) $v;
    if (!mb_check_encoding($s, 'UTF-8')) $s = mb_convert_encoding($s, 'UTF-8', 'UTF-8');
    $s = $multi ? (string) preg_replace('/[^\P{C}\n]+/u', '', str_replace(["\r\n", "\r"], "\n", $s)) : (string) preg_replace('/\p{C}+/u', ' ', $s);
    $s = $multi ? (string) preg_replace("/\n{3,}/", "\n\n", $s) : (string) preg_replace('/\s+/u', ' ', $s);
    return mb_substr(trim($s), 0, $max);
}

function wlEnum(mixed $v, array $allowed, string $default): string
{
    return is_string($v) && in_array($v, $allowed, true) ? $v : $default;
}

function wlInt(mixed $v, int $min, int $max, int $default): int
{
    if (!is_numeric($v)) return $default;
    return max($min, min($max, (int) round((float) $v)));
}

function wlBool(mixed $v, bool $default = false): bool
{
    if (is_bool($v)) return $v;
    if ($v === null || $v === '') return $default;
    return in_array($v, [1, '1', 'true', 'on', 'yes'], true);
}

function wlColor(mixed $v, string $default): string
{
    return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtoupper($v) : $default;
}

/**
 * A destination a visitor may be sent to: https (http upgraded), mailto: and tel:. Rejects credentials in URLs,
 * whitespace/control characters and every other scheme. Query strings (startapp, referral codes) are kept exactly.
 */
function wlUrl(mixed $v): string
{
    if (!is_string($v)) return '';
    $u = trim($v);
    if ($u === '' || strlen($u) > 800 || preg_match('/[\s\x00-\x1F\x7F<>"\\\\^`{|}]/', $u)) return '';
    if (preg_match('/^mailto:([^@\s]+@[^@\s]+\.[a-z]{2,})(\?[^\s]*)?$/i', $u)) return $u;
    if (preg_match('/^tel:\+?[0-9() .-]{4,24}$/', $u)) return $u;
    if (preg_match('~^(t\.me|telegram\.me|www\.)~i', $u)) $u = 'https://' . $u;
    if (preg_match('~^http://~i', $u)) $u = 'https://' . substr($u, 7);
    if (!preg_match('~^https://~i', $u)) return '';
    $p = parse_url($u);
    if (!is_array($p) || empty($p['host']) || isset($p['user']) || isset($p['pass'])) return '';
    if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', (string) $p['host']) || str_contains((string) $p['host'], '..')) return '';
    return $u;
}

/** An image/file reference: library key, own upload, a site file under an allowed folder, or https. */
function wlRef(mixed $v): string
{
    if (!is_string($v)) return '';
    $r = trim($v);
    if ($r === '') return '';
    if (isset(wlArtLibrary()[$r])) return $r;
    if (preg_match('~^upload:[a-z0-9][a-z0-9_-]{2,80}\.(webp|jpe?g|png|gif|pdf|mp4|webm|mp3)$~i', $r)) return $r;
    if (preg_match('~^(app/assets|assets/waiz|images|uploads/linktree)/[A-Za-z0-9/_.-]+\.(png|webp|jpe?g)(\?v=\d+)?$~', $r) && !str_contains($r, '..')) return $r;
    $u = wlUrl($r);
    return str_starts_with($u, 'https://') && preg_match('~\.(png|webp|jpe?g|gif|avif)(\?|$)~i', $u) ? $u : '';
}

function wlSlug(mixed $v, int $max = 40): string
{
    $s = strtolower(trim((string) (is_scalar($v) ? $v : '')));
    $s = (string) preg_replace('/[^a-z0-9]+/', '-', $s);
    return mb_substr(trim($s, '-'), 0, $max);
}

/** Manila-time "YYYY-MM-DDTHH:MM" or ''. */
/** A focal point "x% y%" (0–100 each); '' = centred. */
function wlPos(mixed $v): string
{
    return is_string($v) && preg_match('/^(\d{1,3})% (\d{1,3})%$/', trim($v), $m) && (int) $m[1] <= 100 && (int) $m[2] <= 100 ? (int) $m[1] . '% ' . (int) $m[2] . '%' : '';
}

function wlDateTime(mixed $v): string
{
    return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $v) ? $v : '';
}

function wlIdOk(mixed $v): bool
{
    return is_string($v) && preg_match('/^[a-z][a-z0-9_-]{2,31}$/', $v) === 1;
}

/** Keep a valid id once; anything missing, malformed or repeated gets a fresh one. */
function wlTakeId(mixed $v, array &$seen): string
{
    $id = wlIdOk($v) && !isset($seen[$v]) ? (string) $v : wlId(10);
    while (isset($seen[$id])) $id = wlId(10);
    $seen[$id] = true;
    return $id;
}

/* ───────────────────────────── defaults ───────────────────────────── */

function wlThemePresets(): array
{
    return [
        'cinematic' => ['colors' => ['page' => '#080D22', 'surface' => '#111B35', 'text' => '#F5F7FF', 'muted' => '#B9C5E4', 'accent' => '#8A46FF', 'accent2' => '#42D8FF', 'border' => '#62749C'],
            'fonts' => ['title' => 'sora', 'body' => 'dmsans'], 'cardStyle' => 'glass', 'radius' => 16, 'shadow' => 'glow'],
        'cutout' => ['colors' => ['page' => '#F5F1EA', 'surface' => '#FFFFFF', 'text' => '#252037', 'muted' => '#62566E', 'accent' => '#6C3BB0', 'accent2' => '#D7C5EF', 'border' => '#D9CDE6'],
            'fonts' => ['title' => 'dmserif', 'body' => 'dmsans'], 'cardStyle' => 'soft', 'radius' => 18, 'shadow' => 'soft'],
        'shape' => ['colors' => ['page' => '#24182F', 'surface' => '#34223F', 'text' => '#FFF7FC', 'muted' => '#D6BFD5', 'accent' => '#D99ABE', 'accent2' => '#C7B7F3', 'border' => '#997394'],
            'fonts' => ['title' => 'sora', 'body' => 'dmsans'], 'cardStyle' => 'outline', 'radius' => 18, 'shadow' => 'soft'],
    ];
}

/* ───────────────────────────── normalizer ───────────────────────────── */

function wlNormalizeDoc(mixed $in): array
{
    $in = is_array($in) ? $in : [];
    $seen = [];
    $p = is_array($in['profile'] ?? null) ? $in['profile'] : [];
    $socials = [];
    foreach (array_slice(is_array($p['socials'] ?? null) ? $p['socials'] : [], 0, 8) as $s) {
        if (!is_array($s)) continue;
        $platform = wlEnum($s['platform'] ?? '', array_keys(wlPlatforms()), 'website');
        $socials[] = ['platform' => $platform, 'url' => wlUrl($s['url'] ?? ''), 'dest' => wlSlug($s['dest'] ?? '', 32)];
    }
    $themeIn = is_array($in['theme'] ?? null) ? $in['theme'] : [];
    $preset = wlEnum($themeIn['preset'] ?? '', ['cinematic', 'cutout', 'shape', 'custom'], 'cinematic');
    $base = wlThemePresets()[$preset] ?? wlThemePresets()['cinematic'];
    $c = is_array($themeIn['colors'] ?? null) ? $themeIn['colors'] : [];
    $colors = [];
    foreach ($base['colors'] as $k => $def) $colors[$k] = wlColor($c[$k] ?? null, $def);
    $f = is_array($themeIn['fonts'] ?? null) ? $themeIn['fonts'] : [];
    $theme = [
        'preset' => $preset,
        'colors' => $colors,
        'fonts' => ['title' => wlEnum($f['title'] ?? '', array_keys(WL_FONTS), $base['fonts']['title']), 'body' => wlEnum($f['body'] ?? '', array_keys(WL_FONTS), $base['fonts']['body'])],
        'titleSize' => wlInt($themeIn['titleSize'] ?? null, 24, 46, 33),
        'bodySize' => wlInt($themeIn['bodySize'] ?? null, 14, 18, 15),
        'lineHeight' => wlInt($themeIn['lineHeight'] ?? null, 125, 170, 145),
        'titleSpacing' => wlInt($themeIn['titleSpacing'] ?? null, -4, 8, -1),
        'radius' => wlInt($themeIn['radius'] ?? null, 0, 99, $base['radius']),
        'cardStyle' => wlEnum($themeIn['cardStyle'] ?? '', ['glass', 'solid', 'outline', 'soft', 'gradient', 'offset'], $base['cardStyle']),
        'shadow' => wlEnum($themeIn['shadow'] ?? '', ['none', 'soft', 'offset', 'glow'], $base['shadow']),
        'column' => wlInt($themeIn['column'] ?? null, 360, 680, 560),
        'gap' => wlInt($themeIn['gap'] ?? null, 6, 20, 10),
        'sectionGap' => wlInt($themeIn['sectionGap'] ?? null, 14, 48, 26),
        'pad' => wlInt($themeIn['pad'] ?? null, 12, 24, 16),
        'textAlign' => wlEnum($themeIn['textAlign'] ?? '', ['left', 'center'], 'left'),
    ];
    $w = is_array($in['wallpaper'] ?? null) ? $in['wallpaper'] : [];
    $wallpaper = [
        'type' => wlEnum($w['type'] ?? '', ['fill', 'gradient', 'mesh', 'pattern', 'image', 'video'], $preset === 'cutout' ? 'pattern' : ($preset === 'shape' ? 'gradient' : 'mesh')),
        // Optional muted, looping background video (https .mp4/.webm); the image is its poster and the low-end fallback.
        'video' => preg_match('~^https://\S+\.(mp4|webm)(\?\S*)?$~i', (string) ($w['video'] ?? '')) ? wlUrl($w['video']) : '',
        'position' => wlPos($w['position'] ?? ''),
        'c1' => wlColor($w['c1'] ?? null, $colors['accent']),
        'c2' => wlColor($w['c2'] ?? null, $colors['accent2']),
        'c3' => wlColor($w['c3'] ?? null, $colors['page']),
        'image' => wlRef($w['image'] ?? ''),
        'overlay' => wlInt($w['overlay'] ?? null, 0, 90, 45),
        'pattern' => wlEnum($w['pattern'] ?? '', ['none', 'grid', 'dots', 'waves', 'stars', 'paper'], $preset === 'cutout' ? 'paper' : 'stars'),
        'animate' => wlBool($w['animate'] ?? null, $preset === 'cinematic'),
    ];
    $h = is_array($in['header'] ?? null) ? $in['header'] : [];
    $header = [
        'layout' => wlEnum($h['layout'] ?? '', ['classic', 'hero', 'banner', 'cutout', 'shape'], $preset === 'cutout' ? 'cutout' : ($preset === 'shape' ? 'shape' : 'hero')),
        'logo' => wlRef($h['logo'] ?? ($p['logo'] ?? '')),
        'logoAlt' => wlStr($h['logoAlt'] ?? '', 120),
        'cover' => wlRef($h['cover'] ?? ''),
        'decorText' => wlStr($h['decorText'] ?? 'WAIZ', 12),
        'shape' => wlEnum($h['shape'] ?? '', ['diamond', 'circle', 'squircle', 'hex'], 'diamond'),
        'titlePos' => wlEnum($h['titlePos'] ?? '', ['below', 'above'], $preset === 'shape' ? 'above' : 'below'),
        'align' => wlEnum($h['align'] ?? '', ['center', 'left'], 'center'),
        'logoSize' => wlInt($h['logoSize'] ?? null, 64, 240, $preset === 'cutout' ? 196 : 176),
        'height' => wlInt($h['height'] ?? null, 120, 360, 236),
        'arcs' => wlBool($h['arcs'] ?? null, $preset !== 'cutout'),
    ];
    $m = is_array($in['motion'] ?? null) ? $in['motion'] : [];
    $motion = ['level' => wlEnum($m['level'] ?? '', ['none', 'subtle', 'expressive'], 'subtle'), 'entrance' => wlBool($m['entrance'] ?? null, true), 'hover' => wlBool($m['hover'] ?? null, true)];
    $ft = is_array($in['footer'] ?? null) ? $in['footer'] : [];
    $footer = ['attribution' => wlBool($ft['attribution'] ?? null, true), 'share' => wlBool($ft['share'] ?? null, true), 'qr' => wlBool($ft['qr'] ?? null, true), 'note' => wlStr($ft['note'] ?? '', 160)];
    $so = is_array($in['seo'] ?? null) ? $in['seo'] : [];
    $seo = ['title' => wlStr($so['title'] ?? '', 70), 'description' => wlStr($so['description'] ?? '', 170), 'image' => wlRef($so['image'] ?? ''), 'indexing' => wlEnum($so['indexing'] ?? '', ['index', 'noindex'], 'index')];

    $blocks = [];
    $count = 0;
    foreach (is_array($in['blocks'] ?? null) ? $in['blocks'] : [] as $b) {
        if ($count >= WL_MAX_BLOCKS || !is_array($b)) break;
        if (($b['type'] ?? '') === 'collection') {
            $kids = [];
            foreach (is_array($b['children'] ?? null) ? $b['children'] : [] as $k) {
                if ($count + 1 >= WL_MAX_BLOCKS || !is_array($k) || ($k['type'] ?? '') === 'collection') continue;   // one level deep
                $n = wlNormalizeBlock($k, $seen);
                if ($n) { $kids[] = $n; $count++; }
            }
            $blocks[] = [
                'id' => wlTakeId($b['id'] ?? null, $seen), 'type' => 'collection',
                'title' => wlStr($b['title'] ?? '', 60), 'showHeading' => wlBool($b['showHeading'] ?? null, true),
                'layout' => wlEnum($b['layout'] ?? '', ['list', 'grid', 'carousel', 'showcase'], 'list'),
                'columns' => wlInt($b['columns'] ?? null, 1, 2, 2), 'hidden' => wlBool($b['hidden'] ?? null),
                'children' => $kids,
            ];
            $count++;
            continue;
        }
        $n = wlNormalizeBlock($b, $seen);
        if ($n) { $blocks[] = $n; $count++; }
    }
    return [
        'schemaVersion' => WL_SCHEMA_VERSION,
        'profile' => ['title' => wlStr($p['title'] ?? '', 120), 'bio' => wlStr($p['bio'] ?? '', 240), 'socials' => $socials],
        'theme' => $theme, 'wallpaper' => $wallpaper, 'header' => $header, 'motion' => $motion,
        'blocks' => $blocks, 'footer' => $footer, 'seo' => $seo,
        'settings' => ['locale' => wlEnum($in['settings']['locale'] ?? '', ['en', 'fil'], 'en')],
    ];
}

/** One non-collection block, or null for an unknown type. */
function wlNormalizeBlock(array $b, array &$seen): ?array
{
    $type = (string) ($b['type'] ?? '');
    $id = wlTakeId($b['id'] ?? null, $seen);
    $hidden = wlBool($b['hidden'] ?? null);
    $sch = is_array($b['schedule'] ?? null) ? $b['schedule'] : [];
    $schedule = ['start' => wlDateTime($sch['start'] ?? ''), 'end' => wlDateTime($sch['end'] ?? '')];
    switch ($type) {
        case 'card': return wlNormalizeCard($b, $id, $hidden, $schedule, $seen);
        case 'text':
            return ['id' => $id, 'type' => 'text', 'hidden' => $hidden, 'schedule' => $schedule, 'title' => wlStr($b['title'] ?? '', 120),
                'body' => wlStr($b['body'] ?? '', 2000, true), 'style' => wlEnum($b['style'] ?? '', ['plain', 'note', 'announcement'], 'plain'),
                'align' => wlEnum($b['align'] ?? '', ['left', 'center'], 'center'),
                // An announcement may carry one ordinary link (2026-11-15).
                'link' => wlUrl($b['link'] ?? ''), 'linkLabel' => wlStr($b['linkLabel'] ?? '', 40)];
        case 'media':
            return ['id' => $id, 'type' => 'media', 'hidden' => $hidden, 'schedule' => $schedule, 'title' => wlStr($b['title'] ?? '', 120),
                'kind' => wlEnum($b['kind'] ?? '', ['video', 'image', 'audio'], 'video'), 'url' => wlUrl($b['url'] ?? ''), 'poster' => wlRef($b['poster'] ?? ''),
                'caption' => wlStr($b['caption'] ?? '', 160), 'link' => wlUrl($b['link'] ?? ''), 'linkLabel' => wlStr($b['linkLabel'] ?? '', 40)];
        case 'gallery':
            // Owned images with alt text, captions and optional safe links; a swipeable strip or a two-column grid.
            $imgs = [];
            foreach (array_slice(is_array($b['images'] ?? null) ? $b['images'] : [], 0, 12) as $im) {
                if (!is_array($im)) continue;
                $ref = wlRef($im['ref'] ?? '');
                if ($ref === '') continue;
                $imgs[] = ['ref' => $ref, 'alt' => wlStr($im['alt'] ?? '', 160), 'caption' => wlStr($im['caption'] ?? '', 160), 'link' => wlUrl($im['link'] ?? '')];
            }
            return ['id' => $id, 'type' => 'gallery', 'hidden' => $hidden, 'schedule' => $schedule, 'title' => wlStr($b['title'] ?? '', 120),
                'layout' => wlEnum($b['layout'] ?? '', ['strip', 'grid'], 'strip'), 'images' => $imgs];
        case 'socials':
            $items = [];
            foreach (array_slice(is_array($b['items'] ?? null) ? $b['items'] : [], 0, 10) as $s) {
                if (!is_array($s)) continue;
                $items[] = ['platform' => wlEnum($s['platform'] ?? '', array_keys(wlPlatforms()), 'website'), 'url' => wlUrl($s['url'] ?? ''), 'dest' => wlSlug($s['dest'] ?? '', 32)];
            }
            return ['id' => $id, 'type' => 'socials', 'hidden' => $hidden, 'schedule' => $schedule, 'title' => wlStr($b['title'] ?? '', 60),
                'style' => wlEnum($b['style'] ?? '', ['icons', 'pills'], 'pills'), 'items' => $items];
        case 'signup':
            // Email signup (2026-11-15): email + optional name, explicit consent, a real inbox in Link Pages › Insights.
            return ['id' => $id, 'type' => 'signup', 'hidden' => $hidden, 'schedule' => $schedule, 'title' => wlStr($b['title'] ?? '', 120),
                'text' => wlStr($b['text'] ?? '', 400, true), 'askName' => wlBool($b['askName'] ?? null),
                'button' => wlStr($b['button'] ?? '', 40) ?: 'Subscribe',
                'success' => wlStr($b['success'] ?? '', 200) ?: 'Thank you — you are on the list.',
                'consent' => wlStr($b['consent'] ?? 'I agree to receive updates from Waiz by email. I can unsubscribe at any time.', 240)];
        case 'divider':
            return ['id' => $id, 'type' => 'divider', 'hidden' => $hidden, 'schedule' => $schedule, 'style' => wlEnum($b['style'] ?? '', ['line', 'space', 'dots'], 'line')];
        case 'faq':
            $items = [];
            foreach (array_slice(is_array($b['items'] ?? null) ? $b['items'] : [], 0, 20) as $it) {
                if (!is_array($it)) continue;
                $q = wlStr($it['q'] ?? '', 160); $a = wlStr($it['a'] ?? '', 1000, true);
                if ($q !== '' || $a !== '') $items[] = ['q' => $q, 'a' => $a];
            }
            return ['id' => $id, 'type' => 'faq', 'hidden' => $hidden, 'schedule' => $schedule, 'title' => wlStr($b['title'] ?? '', 120), 'items' => $items];
        case 'countdown':
            return ['id' => $id, 'type' => 'countdown', 'hidden' => $hidden, 'schedule' => $schedule, 'title' => wlStr($b['title'] ?? '', 120),
                'until' => wlDateTime($b['until'] ?? ''), 'doneText' => wlStr($b['doneText'] ?? '', 120)];
    }
    return null;
}

/** The payload a given action type keeps (everything else is dropped). */
function wlNormalizeAction(array $a, string $type, bool $leaf = false): array
{
    switch ($type) {
        case 'link':
            return ['type' => 'link', 'url' => wlUrl($a['url'] ?? ''), 'app' => wlSlug($a['app'] ?? '', 32), 'dest' => wlSlug($a['dest'] ?? '', 32), 'newTab' => wlBool($a['newTab'] ?? null)];
        case 'picker':
        case 'reveal':
            return ['type' => $type];
        case 'details':
            $steps = [];
            foreach (array_slice(is_array($a['steps'] ?? null) ? $a['steps'] : [], 0, 8) as $s) { $s = wlStr($s, 120); if ($s !== '') $steps[] = $s; }
            $imgs = [];
            foreach (array_slice(is_array($a['images'] ?? null) ? $a['images'] : [], 0, 3) as $r) { $r = wlRef($r); if ($r !== '') $imgs[] = $r; }
            $cta = is_array($a['cta'] ?? null) ? $a['cta'] : [];
            return ['type' => 'details', 'title' => wlStr($a['title'] ?? '', 120), 'body' => wlStr($a['body'] ?? '', 5000, true), 'steps' => $steps, 'images' => $imgs,
                'cta' => ['label' => wlStr($cta['label'] ?? '', 40), 'url' => wlUrl($cta['url'] ?? ''), 'app' => wlSlug($cta['app'] ?? '', 32)],
                'presentation' => $leaf ? 'dialog' : wlEnum($a['presentation'] ?? '', ['inline', 'dialog'], 'inline')];
        case 'media':
            return ['type' => 'media', 'kind' => wlEnum($a['kind'] ?? '', ['video', 'image', 'audio'], 'video'), 'url' => wlUrl($a['url'] ?? ''),
                'poster' => wlRef($a['poster'] ?? ''), 'caption' => wlStr($a['caption'] ?? '', 160),
                'cta' => ['label' => wlStr($a['cta']['label'] ?? '', 40), 'url' => wlUrl($a['cta']['url'] ?? ''), 'app' => wlSlug($a['cta']['app'] ?? '', 32)]];
        case 'copy':
            return ['type' => 'copy', 'text' => wlStr($a['text'] ?? '', 2000, true), 'label' => wlStr($a['label'] ?? '', 40)];
        case 'download':
            $file = wlRef($a['file'] ?? '');
            return ['type' => 'download', 'file' => str_starts_with($file, 'upload:') ? $file : '', 'name' => wlStr($a['name'] ?? '', 120)];
        case 'jump':
            return ['type' => 'jump', 'target' => wlIdOk($a['target'] ?? null) ? (string) $a['target'] : ''];
    }
    return ['type' => 'link', 'url' => '', 'app' => '', 'dest' => '', 'newTab' => false];
}

function wlNormalizeCard(array $b, string $id, bool $hidden, array $schedule, array &$seen): array
{
    $c = is_array($b['content'] ?? null) ? $b['content'] : [];
    $ap = is_array($b['appearance'] ?? null) ? $b['appearance'] : [];
    $act = is_array($b['action'] ?? null) ? $b['action'] : [];
    $type = wlEnum($act['type'] ?? '', WL_ACTIONS, 'link');
    $configs = [];
    foreach (is_array($b['actionConfigs'] ?? null) ? $b['actionConfigs'] : [] as $t => $cfg) {
        if (in_array($t, WL_ACTIONS, true) && $t !== $type && is_array($cfg)) $configs[$t] = wlNormalizeAction($cfg, $t);
    }
    $itemsIn = is_array($b['items'] ?? null) ? $b['items'] : [];
    $source = wlEnum($itemsIn['source'] ?? '', ['catalog', 'manual'], 'catalog');
    $list = [];
    $itemSeen = [];
    foreach (array_slice(is_array($itemsIn['list'] ?? null) ? $itemsIn['list'] : [], 0, WL_MAX_ITEMS) as $it) {
        if (!is_array($it)) continue;
        $iid = wlTakeId($it['id'] ?? null, $itemSeen);
        $tags = [];
        foreach (array_slice(is_array($it['tags'] ?? null) ? $it['tags'] : [], 0, 6) as $tg) { $tg = wlSlug($tg, 24); if ($tg !== '') $tags[] = $tg; }
        if ($source === 'catalog') {
            $app = wlSlug($it['app'] ?? '', 32);
            if ($app === '') continue;
            $list[] = ['id' => $iid, 'app' => $app, 'title' => wlStr($it['title'] ?? '', 60), 'subtitle' => wlStr($it['subtitle'] ?? '', 120),
                'image' => wlRef($it['image'] ?? ''), 'tags' => $tags, 'hidden' => wlBool($it['hidden'] ?? null)];
        } else {
            $la = is_array($it['action'] ?? null) ? $it['action'] : [];
            $lt = wlEnum($la['type'] ?? '', WL_LEAF_ACTIONS, 'link');
            $list[] = ['id' => $iid, 'title' => wlStr($it['title'] ?? '', 60), 'subtitle' => wlStr($it['subtitle'] ?? '', 120), 'image' => wlRef($it['image'] ?? ''),
                'tags' => $tags, 'hidden' => wlBool($it['hidden'] ?? null), 'action' => wlNormalizeAction($la, $lt, true)];
        }
    }
    $pk = is_array($b['picker'] ?? null) ? $b['picker'] : [];
    $filters = [];
    foreach (array_slice(is_array($pk['filters'] ?? null) ? $pk['filters'] : [], 0, 8) as $fl) {
        if (!is_array($fl)) continue;
        $k = wlSlug($fl['key'] ?? ($fl['label'] ?? ''), 24); $l = wlStr($fl['label'] ?? '', 24);
        if ($k !== '' && $l !== '') $filters[] = ['key' => $k, 'label' => $l];
    }
    $rv = is_array($b['reveal'] ?? null) ? $b['reveal'] : [];
    $sec = is_array($b['secondary'] ?? null) ? $b['secondary'] : [];
    return [
        'id' => $id, 'type' => 'card', 'preset' => wlEnum($b['preset'] ?? '', ['card', 'link', 'featured', 'app', 'launcher', 'copy', 'download'], 'card'),
        'hidden' => $hidden, 'schedule' => $schedule,
        'content' => ['title' => wlStr($c['title'] ?? '', 120), 'subtitle' => wlStr($c['subtitle'] ?? '', 240), 'image' => wlRef($c['image'] ?? ''),
            'imageAlt' => wlStr($c['imageAlt'] ?? '', 120), 'badge' => wlStr($c['badge'] ?? '', 24), 'actionLabel' => wlStr($c['actionLabel'] ?? '', 32),
            // Focal point of the image ("x% y%") — the crop the cover/poster/split art keeps in view.
            'imagePos' => wlPos($c['imagePos'] ?? ''),
            // A platform icon drawn inline when the card has no image (Telegram, Facebook …).
            'icon' => is_string($c['icon'] ?? null) && isset(wlPlatforms()[$c['icon']]) ? $c['icon'] : ''],
        'appearance' => ['layout' => wlEnum($ap['layout'] ?? '', ['compact', 'split', 'cover', 'poster'], 'compact'),
            'surface' => wlEnum($ap['surface'] ?? '', ['inherit', 'glass', 'solid', 'outline', 'soft', 'gradient', 'offset'], 'inherit'),
            'emphasis' => wlEnum($ap['emphasis'] ?? '', ['none', 'shimmer', 'glow', 'pulse'], 'none'),
            'accent' => is_string($ap['accent'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $ap['accent']) ? strtoupper($ap['accent']) : '',
            'ratio' => wlEnum($ap['ratio'] ?? '', ['2:1', '16:9', '4:3', '1:1'], '2:1'),
            'previewStack' => wlBool($ap['previewStack'] ?? null, true)],
        'action' => wlNormalizeAction($act, $type),
        'actionConfigs' => $configs,
        'items' => ['source' => $source, 'list' => $list],
        'picker' => ['title' => wlStr($pk['title'] ?? '', 80), 'subtitle' => wlStr($pk['subtitle'] ?? '', 160), 'allowCarousel' => wlBool($pk['allowCarousel'] ?? null, true),
            'search' => wlEnum($pk['search'] ?? '', ['auto', 'always', 'off'], 'auto'), 'filters' => $filters,
            // The view the sheet opens in. All items stays the default; the visitor can still switch (prompt §6).
            'defaultView' => wlEnum($pk['defaultView'] ?? '', ['list', 'carousel'], 'list')],
        'reveal' => ['layout' => wlEnum($rv['layout'] ?? '', ['auto', 'fan', 'grid'], 'auto'), 'defaultExpanded' => wlBool($rv['defaultExpanded'] ?? null)],
        'secondary' => ['enabled' => wlBool($sec['enabled'] ?? null), 'label' => wlStr($sec['label'] ?? '', 40)],
    ];
}

/* ───────────────────────────── helpers over a document ───────────────────────────── */

/** Every block, collection children included, in page order: [block, parentId|null]. */
function wlWalk(array $doc): array
{
    $out = [];
    foreach ($doc['blocks'] ?? [] as $b) {
        $out[] = [$b, null];
        if (($b['type'] ?? '') === 'collection') foreach ($b['children'] ?? [] as $k) $out[] = [$k, $b['id']];
    }
    return $out;
}

/** Is the block (and its collection) visible right now (Manila time schedule)? */
function wlVisibleNow(array $block, ?array $parent = null, ?int $now = null): bool
{
    if (!empty($block['hidden']) || ($parent && !empty($parent['hidden']))) return false;
    $now ??= time();
    $tz = new DateTimeZone('Asia/Manila');
    foreach ([$parent['schedule'] ?? null, $block['schedule'] ?? null] as $s) {
        if (!$s) continue;
        if (($s['start'] ?? '') !== '' && (new DateTimeImmutable($s['start'], $tz))->getTimestamp() > $now) return false;
        if (($s['end'] ?? '') !== '' && (new DateTimeImmutable($s['end'], $tz))->getTimestamp() <= $now) return false;
    }
    return true;
}

/** A copy with every block / item id replaced and jump targets remapped (template → page, duplicate). */
function wlFreshIds(array $doc): array
{
    $map = [];
    $re = static function (array $blk) use (&$map, &$re): array {
        $old = $blk['id'] ?? ''; $new = wlId(10); if ($old !== '') $map[$old] = $new; $blk['id'] = $new;
        if (($blk['type'] ?? '') === 'collection') $blk['children'] = array_map($re, $blk['children'] ?? []);
        if (($blk['type'] ?? '') === 'card') foreach ($blk['items']['list'] ?? [] as $i => $it) $blk['items']['list'][$i]['id'] = wlId(8);
        return $blk;
    };
    $doc['blocks'] = array_map($re, $doc['blocks'] ?? []);
    $fix = static function (array $blk) use (&$map, &$fix): array {
        if (($blk['action']['type'] ?? '') === 'jump') $blk['action']['target'] = $map[$blk['action']['target'] ?? ''] ?? '';
        if (isset($blk['actionConfigs']['jump'])) $blk['actionConfigs']['jump']['target'] = $map[$blk['actionConfigs']['jump']['target'] ?? ''] ?? '';
        foreach ($blk['items']['list'] ?? [] as $i => $it) if (($it['action']['type'] ?? '') === 'jump') $blk['items']['list'][$i]['action']['target'] = $map[$it['action']['target'] ?? ''] ?? '';
        if (($blk['type'] ?? '') === 'collection') $blk['children'] = array_map($fix, $blk['children'] ?? []);
        return $blk;
    };
    $doc['blocks'] = array_map($fix, $doc['blocks']);
    return $doc;
}

/** The destination a link-like payload resolves to (catalog app, named destination or URL). */
function wlResolveUrl(array $a, ?array $catalog = null): string
{
    if (($a['app'] ?? '') !== '') {
        $catalog ??= wlCatalog();
        $app = $catalog[$a['app']] ?? null;
        return $app && !$app['disabled'] && $app['openable'] ? (string) $app['url'] : '';
    }
    if (($a['dest'] ?? '') !== '') return wlUrl(wlDestinations()[str_replace('-', '_', $a['dest'])]['url'] ?? '');
    return (string) ($a['url'] ?? '');
}

/**
 * Publication checks: blockers stop publishing, warnings do not. Each issue: [level, path, block id, message].
 * Hidden blocks are skipped — an unfinished hidden card never blocks a release.
 */
function wlCheckDoc(array $doc, ?array $catalog = null): array
{
    $catalog ??= wlCatalog();
    $issues = [];
    $add = static function (string $lvl, string $path, string $bid, string $msg) use (&$issues): void { $issues[] = ['level' => $lvl, 'path' => $path, 'block' => $bid, 'message' => $msg]; };
    if (trim((string) ($doc['profile']['title'] ?? '')) === '') $add('blocker', 'profile.title', '', 'Add the page title (Content › Header).');
    $visible = [];
    foreach (wlWalk($doc) as [$b, $pid]) {
        $parent = null;
        if ($pid) foreach ($doc['blocks'] as $x) if ($x['id'] === $pid) $parent = $x;
        if (!empty($b['hidden']) || ($parent && !empty($parent['hidden']))) continue;
        $visible[$b['id']] = true;
    }
    foreach ($doc['profile']['socials'] ?? [] as $i => $s) {
        if (wlResolveUrl($s) === '') $add('warning', "profile.socials[$i]", '', ucfirst($s['platform']) . ' icon has no address yet, so it is not shown.');
    }
    if (($doc['wallpaper']['type'] ?? '') === 'video' && ($doc['wallpaper']['video'] ?? '') === '') $add('warning', 'wallpaper.video', '', 'The background video has no .mp4/.webm address yet — the page shows its image or colour instead.');
    foreach (wlWalk($doc) as [$b, $pid]) {
        if (!isset($visible[$b['id']])) continue;
        $label = trim((string) ($b['content']['title'] ?? $b['title'] ?? '')) ?: ucfirst((string) $b['type']);
        $path = 'block:' . $b['id'];
        if ($b['type'] === 'media' && wlMediaEmbed($b['kind'], $b['url']) === null) $add('blocker', $path, $b['id'], "“{$label}”: " . match ($b['kind']) { 'audio' => 'add an .mp3, .m4a or .ogg file address', 'image' => 'add an https:// image address', default => 'add a YouTube/Vimeo link or an .mp4 file address' } . ', or hide the block.');
        if ($b['type'] === 'countdown' && $b['until'] === '') $add('blocker', $path, $b['id'], "“{$label}”: choose when the countdown ends.");
        if ($b['type'] === 'gallery' && !$b['images']) $add('blocker', $path, $b['id'], "“{$label}”: add at least one image, or hide the gallery.");
        if ($b['type'] === 'socials' && !array_filter($b['items'], static fn(array $s): bool => wlResolveUrl($s, $catalog) !== '')) $add('warning', $path, $b['id'], "“{$label}”: no icon has an address yet, so the row is not shown.");
        if ($b['type'] !== 'card') continue;
        if (trim($b['content']['title']) === '') $add('blocker', $path, $b['id'], 'A visible card needs a title.');
        $a = $b['action'];
        foreach (wlActionIssues($a, $b, $doc, $visible, $catalog) as $msg) $add('blocker', "$path.action", $b['id'], "“{$label}”: $msg");
        // The optional "Show all" button opens a picker over the card's own item set (a reveal already validated it).
        if ($b['secondary']['enabled'] && !in_array($a['type'], ['picker', 'reveal'], true) && wlItemsAvailable($b, $catalog) === 0) $add('blocker', "$path.secondary", $b['id'], "“{$label}”: the Show all button needs at least one available item.");
        if ($b['appearance']['layout'] !== 'compact' && $b['content']['image'] === '' && $a['type'] !== 'media') $add('warning', "$path.content.image", $b['id'], "“{$label}” uses a large layout without an image; it shows a styled placeholder.");
    }
    return $issues;
}

/** Problems with one action (empty list = fine). */
function wlActionIssues(array $a, array $card, array $doc, array $visible, array $catalog): array
{
    $out = [];
    switch ($a['type']) {
        case 'link':
            if (wlResolveUrl($a, $catalog) === '') $out[] = ($a['app'] ?? '') !== '' ? 'that app cannot be opened right now (check Mini App Hub).' : 'set where this link goes (https://…).';
            break;
        case 'picker':
        case 'reveal':
            if (wlItemsAvailable($card, $catalog) === 0) $out[] = 'add at least one available app or item.';
            foreach ($card['items']['list'] as $i => $it) {
                if (!empty($it['hidden'])) continue;
                if ($card['items']['source'] === 'catalog' && !isset($catalog[$it['app']])) $out[] = "app “{$it['app']}” is not in the catalog any more — remove it.";
                if ($card['items']['source'] === 'manual') {
                    if (trim($it['title']) === '') $out[] = 'item ' . ($i + 1) . ' needs a title.';
                    foreach (wlActionIssues($it['action'], $card, $doc, $visible, $catalog) as $m) $out[] = 'item “' . ($it['title'] ?: $i + 1) . "”: $m";
                }
            }
            break;
        case 'details':
            if (trim($a['body']) === '' && !$a['steps']) $out[] = 'write the details text or steps.';
            if ($a['cta']['label'] !== '' && wlResolveUrl($a['cta'], $catalog) === '') $out[] = 'the details button has no address.';
            break;
        case 'media':
            if (wlMediaEmbed($a['kind'], $a['url']) === null) $out[] = 'add a YouTube/Vimeo link, an .mp4/.mp3 file or an image address.';
            break;
        case 'copy':
            if (trim($a['text']) === '') $out[] = 'write the text visitors copy.';
            break;
        case 'download':
            if ($a['file'] === '' || !wlAssetExists(substr($a['file'], 7))) $out[] = 'choose an uploaded file to download.';
            break;
        case 'jump':
            if ($a['target'] === '' || !isset($visible[$a['target']])) $out[] = 'choose a visible section to jump to.';
            break;
    }
    return array_values(array_unique($out));
}

/** How many items of a card can actually be shown to a visitor. */
function wlItemsAvailable(array $card, ?array $catalog = null): int
{
    $catalog ??= wlCatalog();
    $n = 0;
    foreach ($card['items']['list'] ?? [] as $it) {
        if (!empty($it['hidden'])) continue;
        if (($card['items']['source'] ?? '') === 'catalog') { $app = $catalog[$it['app']] ?? null; if ($app && !$app['disabled'] && $app['openable']) $n++; }
        else $n++;
    }
    return $n;
}

function wlAssetExists(string $file): bool
{
    try {
        $q = wlDb()->prepare("SELECT 1 FROM wl_assets WHERE path = ? AND state = 'active'");
        $q->execute([$file]);
        return (bool) $q->fetchColumn() && is_file(WL_SITE_DIR . '/uploads/link-studio/' . $file);
    } catch (Throwable $e) { return false; }
}

/**
 * A playable media source → ['provider' => youtube|vimeo|file|image, 'src' => embed/file URL], or null.
 * Only these reviewed forms are accepted; nothing else is ever put in an iframe.
 */
function wlMediaEmbed(string $kind, string $url): ?array
{
    if ($url === '') return null;
    if ($kind === 'image') return preg_match('~^https://\S+\.(png|webp|jpe?g|gif|avif)(\?\S*)?$~i', $url) ? ['provider' => 'image', 'src' => $url] : null;
    if (preg_match('~^https://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?v=|shorts/|embed/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $m)) {
        return ['provider' => 'youtube', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1] . '?autoplay=1&rel=0&modestbranding=1&playsinline=1', 'thumb' => 'https://i.ytimg.com/vi/' . $m[1] . '/hqdefault.jpg'];
    }
    if (preg_match('~^https://(?:www\.)?vimeo\.com/(\d{6,12})~', $url, $m)) return ['provider' => 'vimeo', 'src' => 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&dnt=1'];
    if ($kind === 'audio' && preg_match('~^https://\S+\.(mp3|m4a|ogg|wav)(\?\S*)?$~i', $url)) return ['provider' => 'audio', 'src' => $url];
    if (preg_match('~^https://\S+\.(mp4|webm|mov)(\?\S*)?$~i', $url)) return ['provider' => 'file', 'src' => $url];
    return null;
}

/**
 * The public snapshot: catalog apps and named destinations resolved to the approved fields of THIS moment, inactive
 * action configurations removed, hidden blocks dropped. Rendering a publication never reads the registry again.
 */
function wlSnapshot(array $doc, ?array $catalog = null): array
{
    $catalog ??= wlCatalog();
    $snapAction = static function (array $a) use ($catalog): array {
        if (in_array($a['type'], ['link'], true)) $a['href'] = wlResolveUrl($a, $catalog);
        if (in_array($a['type'], ['details', 'media'], true) && ($a['cta']['label'] ?? '') !== '') $a['cta']['href'] = wlResolveUrl($a['cta'], $catalog);
        return $a;
    };
    $snapBlock = static function (array $b) use (&$snapBlock, $snapAction, $catalog) {
        if (!empty($b['hidden'])) return null;
        if ($b['type'] === 'collection') {
            $b['children'] = array_values(array_filter(array_map($snapBlock, $b['children']), static fn($x) => $x !== null));
            return $b;
        }
        if ($b['type'] === 'socials') {
            foreach ($b['items'] as $i => $s) $b['items'][$i]['href'] = wlResolveUrl($s, $catalog);
            return $b;
        }
        if ($b['type'] !== 'card') return $b;
        unset($b['actionConfigs']);
        $b['action'] = $snapAction($b['action']);
        $list = [];
        foreach ($b['items']['list'] as $it) {
            if (!empty($it['hidden'])) continue;
            if ($b['items']['source'] === 'catalog') {
                $app = $catalog[$it['app']] ?? null;
                if (!$app || $app['disabled']) continue;
                $it['snap'] = ['name' => $it['title'] !== '' ? $it['title'] : $app['name'], 'sub' => $it['subtitle'] !== '' ? $it['subtitle'] : $app['short'],
                    'logo' => $it['image'] !== '' ? $it['image'] : $app['logo'], 'portal' => $app['portal'], 'portalTall' => $app['portalTall'],
                    'href' => $app['openable'] ? $app['url'] : '', 'status' => $app['status'], 'telegram' => str_starts_with($app['url'], 'https://t.me/')];
            } else $it['action'] = $snapAction($it['action']);
            $list[] = $it;
        }
        $b['items']['list'] = $list;
        return $b;
    };
    $doc['blocks'] = array_values(array_filter(array_map($snapBlock, $doc['blocks']), static fn($x) => $x !== null));
    foreach ($doc['profile']['socials'] as $i => $s) $doc['profile']['socials'][$i]['href'] = wlResolveUrl($s);
    $doc['snapshotAt'] = gmdate('c');
    return $doc;
}

/** Legacy Linktree page (linktree_pages + linktree_links) → a v2 document (one-way import into a new draft). */
function wlFromLegacy(array $page, array $links): array
{
    $cards = [];
    foreach ($links as $l) {
        if (trim((string) ($l['url'] ?? '')) === '') continue;
        $cards[] = ['type' => 'card', 'preset' => 'link', 'hidden' => isset($l['active']) && (int) $l['active'] !== 1,
            'content' => ['title' => (string) ($l['title'] ?? $l['label'] ?? 'Link'), 'subtitle' => (string) ($l['description'] ?? '')],
            'appearance' => ['layout' => 'compact'], 'action' => ['type' => 'link', 'url' => (string) $l['url']]];
    }
    $img = trim((string) ($page['image_path'] ?? ''));
    return wlNormalizeDoc([
        'profile' => ['title' => (string) ($page['title'] ?? ''), 'bio' => (string) ($page['hero_text'] ?? '')],
        'theme' => ['preset' => 'cinematic'],
        'header' => ['layout' => 'classic', 'logo' => $img !== '' ? $img : 'brand:earnify'],
        'blocks' => [['type' => 'collection', 'title' => 'Links', 'layout' => 'list', 'children' => $cards]],
        'seo' => ['title' => (string) ($page['title'] ?? ''), 'description' => (string) ($page['effect_text'] ?? '')],
    ]);
}

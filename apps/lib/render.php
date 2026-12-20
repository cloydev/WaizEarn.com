<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — the renderer. One implementation for the live pages, the editor preview and template thumbnails.
 *
 * Input is a SNAPSHOT document (wlSnapshot: apps/destinations resolved, hidden blocks dropped). Output is complete,
 * server-rendered HTML: every link works without JavaScript (the picker's choices are real links in the page; without
 * JS they show as a plain list), images carry their sizes, and only the two fonts a page uses are declared. Colours
 * are computed here (no color-mix in CSS) so older Android WebViews draw exactly the same page.
 */
require_once __DIR__ . '/doc.php';

function wlH(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function wlRgb(string $hex): array
{
    $h = ltrim($hex, '#');
    return strlen($h) === 6 ? [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))] : [0, 0, 0];
}

function wlRgba(string $hex, float $a): string
{
    [$r, $g, $b] = wlRgb($hex);
    return "rgba($r,$g,$b," . rtrim(rtrim(number_format(max(0, min(1, $a)), 3, '.', ''), '0'), '.') . ')';
}

function wlMix(string $a, string $b, float $t): string
{
    [$r1, $g1, $b1] = wlRgb($a); [$r2, $g2, $b2] = wlRgb($b);
    return sprintf('#%02X%02X%02X', (int) round($r1 + ($r2 - $r1) * $t), (int) round($g1 + ($g2 - $g1) * $t), (int) round($b1 + ($b2 - $b1) * $t));
}

function wlLuma(string $hex): float
{
    $f = static fn(int $c): float => ($v = $c / 255) <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    [$r, $g, $b] = wlRgb($hex);
    return 0.2126 * $f($r) + 0.7152 * $f($g) + 0.0722 * $f($b);
}

/** Ink that reads on a colour (black or white by contrast). */
function wlOn(string $hex): string { return wlLuma($hex) > 0.42 ? '#120E1F' : '#FFFFFF'; }

/** The page language for the few words the renderer writes itself (everything else is the admin's own text). */
function wlLocale(?string $set = null): string
{
    static $l = 'en';
    if ($set !== null) $l = $set === 'fil' ? 'fil' : 'en';
    return $l;
}

function wlT(string $k): string
{
    static $fil = ['More options' => 'Iba pang opsyon', 'Share this page' => 'Ibahagi ang page na ito', 'Social links' => 'Mga social link', 'Previous' => 'Nakaraan',
        'Next' => 'Susunod', 'Not available right now' => 'Hindi available ngayon', 'Play' => 'I-play', 'apps' => 'app', 'items' => 'item', 'Show all apps' => 'Ipakita lahat ng app',
        'Show all' => 'Ipakita lahat', 'Copy' => 'Kopyahin', 'Text' => 'Text', 'Choose your app' => 'Piliin ang app mo', 'Links' => 'Mga link',
        'Learn, play or listen on Telegram.' => 'Matuto, maglaro o makinig sa Telegram.', 'It has started.' => 'Nagsimula na.', 'Your name' => 'Pangalan mo', 'Email address' => 'Email address', 'Untitled page' => 'Page na walang pamagat'];
    return wlLocale() === 'fil' ? ($fil[$k] ?? $k) : $k;
}

/** Inline icons used by the public page. */
function wlIcon(string $name): string
{
    $p = [
        'arrow' => '<path d="M5 12h13M13 6l6 6-6 6"/>',
        'out' => '<path d="M14 5h5v5M19 5l-8.5 8.5M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"/>',
        'chev' => '<path d="m7 10 5 5 5-5"/>',
        'stack' => '<rect x="4" y="8" width="13" height="12" rx="2.5"/><path d="M8 8V6.5A2.5 2.5 0 0 1 10.5 4H18a2 2 0 0 1 2 2v7.5a2.5 2.5 0 0 1-2.5 2.5H17"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>',
        'play' => '<path d="M8 5.5v13l11-6.5z" fill="currentColor" stroke="none"/>',
        'copy' => '<rect x="8.5" y="8.5" width="12" height="12" rx="2.5"/><path d="M15.5 8.5V6A2.5 2.5 0 0 0 13 3.5H6A2.5 2.5 0 0 0 3.5 6v7A2.5 2.5 0 0 0 6 15.5h2.5"/>',
        'down' => '<path d="M12 4v11M7 10.5l5 5 5-5M5 20h14"/>',
        'jump' => '<path d="M12 5v14M6 13l6 6 6-6"/>',
        'share' => '<path d="M12 15V4M7.5 8.5 12 4l4.5 4.5"/><path d="M5 12v6.5A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5V12"/>',
        'more' => '<circle cx="5.5" cy="12" r="1.6" fill="currentColor" stroke="none"/><circle cx="12" cy="12" r="1.6" fill="currentColor" stroke="none"/><circle cx="18.5" cy="12" r="1.6" fill="currentColor" stroke="none"/>',
        'grid' => '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'warn' => '<path d="M12 4 21 20H3z"/><path d="M12 10v4M12 17h.01"/>',
    ];
    return '<svg class="wl-i" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . ($p[$name] ?? '') . '</svg>';
}

/** Keep an image's focal point in view ("x% y%") when it is cropped by object-fit. */
function wlFocus(string $img, string $pos): string
{
    return $pos !== '' && $img !== '' ? (string) preg_replace('/^<img /', '<img style="object-position:' . $pos . '" ', $img, 1) : $img;
}

/** An <img> for a stored reference ('' when there is nothing to show). */
function wlImg(string $ref, string $class, string $alt = '', int $w = 0, int $h = 0, bool $eager = false, string $sizes = ''): string
{
    $url = wlRefUrl($ref);
    if ($url === '') return '';
    [$iw, $ih] = wlRefSize($ref);
    $w = $w ?: $iw; $h = $h ?: $ih;
    $lib = wlArtLibrary()[$ref] ?? null;
    $srcset = $lib && !empty($lib['big']) ? ' srcset="' . wlH($url) . ' ' . $lib['w'] . 'w, ' . wlH(wlRefUrl($ref, true)) . ' 512w" sizes="' . wlH($sizes ?: '200px') . '"' : '';
    return '<img class="' . $class . '" src="' . wlH($url) . '"' . $srcset . ' alt="' . wlH($alt) . '"' . ($w ? " width=\"$w\"" : '') . ($h ? " height=\"$h\"" : '')
        . ($eager ? ' fetchpriority="high"' : ' loading="lazy"') . ' decoding="async">';
}

/* ───────────────────────────── the page ───────────────────────────── */

/**
 * ctx: mode live|preview|editor, pageId, versionId, canonical, title fallback, noindex, assetBase.
 * live: real public page. preview: signed draft preview (noindex, no stats). editor: inside the dashboard iframe.
 */
function wlRenderPage(array $doc, array $ctx): string
{
    $mode = $ctx['mode'] ?? 'live';
    wlLocale($doc['settings']['locale']);
    $t = $doc['theme']; $c = $t['colors']; $wp = $doc['wallpaper']; $hd = $doc['header'];
    $asset = wlAssetBase();
    $title = $doc['profile']['title'] !== '' ? $doc['profile']['title'] : 'Waiz';
    $seoTitle = $doc['seo']['title'] !== '' ? $doc['seo']['title'] : $title;
    $desc = $doc['seo']['description'] !== '' ? $doc['seo']['description'] : $doc['profile']['bio'];
    $canonical = (string) ($ctx['canonical'] ?? '');
    $ogImg = $doc['seo']['image'] !== '' ? wlRefUrl($doc['seo']['image']) : wlRefUrl('brand:og');
    if ($ogImg !== '' && !preg_match('~^https?://~', $ogImg)) {
        $scheme = (($_SERVER['HTTPS'] ?? '') === 'on') ? 'https' : 'http';
        $ogImg = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? WL_APPS_HOST) . $ogImg;
    }
    $noindex = $mode !== 'live' || !empty($ctx['noindex']) || $doc['seo']['indexing'] === 'noindex';
    $fonts = array_unique([$t['fonts']['title'], $t['fonts']['body']]);
    $fontFiles = ['sora' => 'sora-latin.v1.woff2', 'dmsans' => 'dmsans-latin.v1.woff2', 'dmserif' => 'dmserif-latin.v1.woff2'];
    $siteFonts = ['manrope' => 'manrope-var.woff2', 'grotesk' => 'space-grotesk-var.woff2'];
    $face = '';
    $preload = '';
    foreach ($fonts as $f) {
        $fam = WL_FONTS[$f] ?? 'System';
        if (isset($fontFiles[$f])) $src = $asset . 'fonts/' . $fontFiles[$f];
        elseif (isset($siteFonts[$f])) $src = wlMediaBase() . 'assets/waiz/fonts/' . $siteFonts[$f];
        else continue;
        $weight = $f === 'dmserif' ? '400' : '400 800';
        $face .= "@font-face{font-family:\"$fam\";font-style:normal;font-weight:$weight;font-display:swap;src:url(\"" . wlH($src) . "\") format(\"woff2\")}";
        if ($f === $t['fonts']['title']) $preload = '<link rel="preload" as="font" type="font/woff2" href="' . wlH($src) . '" crossorigin>';
    }
    $stack = static fn(string $f): string => $f === 'system' ? 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif'
        : '"' . (WL_FONTS[$f] ?? 'System') . '",' . ($f === 'dmserif' ? 'Georgia,"Times New Roman",serif' : 'system-ui,-apple-system,"Segoe UI",Roboto,sans-serif');
    $dark = wlLuma($c['page']) < 0.25;
    $surfaceA = $t['cardStyle'] === 'glass' ? wlRgba($c['surface'], $dark ? 0.62 : 0.78) : ($t['cardStyle'] === 'outline' ? wlRgba($c['surface'], 0.34) : $c['surface']);
    $vars = [
        '--wl-page' => $c['page'], '--wl-surface' => $c['surface'], '--wl-surface-a' => $surfaceA, '--wl-surface-2' => wlMix($c['surface'], $c['text'], 0.06),
        '--wl-text' => $c['text'], '--wl-muted' => $c['muted'], '--wl-accent' => $c['accent'], '--wl-accent2' => $c['accent2'],
        '--wl-on-accent' => wlOn($c['accent']), '--wl-border' => $c['border'], '--wl-border-a' => wlRgba($c['border'], $dark ? 0.42 : 0.7),
        '--wl-accent-a' => wlRgba($c['accent'], 0.5), '--wl-accent-s' => wlRgba($c['accent'], 0.16), '--wl-accent2-s' => wlRgba($c['accent2'], 0.18),
        '--wl-glow' => wlRgba($c['accent'], 0.28), '--wl-glow2' => wlRgba($c['accent2'], 0.22), '--wl-glow3' => wlRgba($c['accent'], 0.55), '--wl-shade' => $dark ? 'rgba(0,0,0,.38)' : 'rgba(50,30,80,.12)',
        '--wl-scrim' => wlRgba($dark ? '#000000' : $c['text'], $dark ? 0.62 : 0.42), '--wl-sheet' => $dark ? wlMix($c['page'], $c['surface'], 0.55) : wlMix($c['page'], '#FFFFFF', 0.6),
        '--wl-radius' => $t['radius'] >= 99 ? '999px' : $t['radius'] . 'px', '--wl-r-in' => max(6, min(22, $t['radius'] - 4)) . 'px',
        '--wl-gap' => $t['gap'] . 'px', '--wl-sgap' => $t['sectionGap'] . 'px', '--wl-col' => $t['column'] . 'px', '--wl-pad' => $t['pad'] . 'px',
        '--wl-ft' => $stack($t['fonts']['title']), '--wl-fb' => $stack($t['fonts']['body']),
        '--wl-tsize' => $t['titleSize'] . 'px', '--wl-bsize' => $t['bodySize'] . 'px', '--wl-lh' => number_format($t['lineHeight'] / 100, 2, '.', ''), '--wl-tls' => number_format($t['titleSpacing'] / 100, 2, '.', '') . 'em',
        '--wp-c1' => wlRgba($wp['c1'], 0.62), '--wp-c2' => wlRgba($wp['c2'], 0.46), '--wp-c3' => $wp['c3'], '--wp-c1s' => wlRgba($wp['c1'], 0.26),
        '--wp-ov' => number_format($wp['overlay'] / 100, 2, '.', ''), '--wl-logo' => 'min(' . $hd['logoSize'] . 'px, 34vw)', '--wl-hero-h' => $hd['height'] . 'px',
    ];
    $css = '';
    foreach ($vars as $k => $v) $css .= "$k:$v;";
    // An image wallpaper — or the poster/fallback of a video wallpaper — with its focal point.
    $wallImg = in_array($wp['type'], ['image', 'video'], true) ? wlRefUrl($wp['image']) : '';
    if ($wallImg !== '') $css .= '--wp-img:url("' . wlH($wallImg) . '");';
    if (($wp['position'] ?? '') !== '') $css .= '--wp-pos:' . $wp['position'] . ';';
    $wallVideo = $wp['type'] === 'video' ? (string) ($wp['video'] ?? '') : '';
    $classes = ['wl', 't-' . $t['preset'], 'h-' . $hd['layout'], 'cs-' . $t['cardStyle'], 'sh-' . $t['shadow'], 'wp-' . $wp['type'], 'pat-' . $wp['pattern'],
        $dark ? 'is-dark' : 'is-light', 'mo-' . $doc['motion']['level'], 'ta-' . $t['textAlign']];
    if ($wp['animate']) $classes[] = 'wp-anim';
    if (!$doc['motion']['entrance']) $classes[] = 'no-enter';
    if (!$doc['motion']['hover']) $classes[] = 'no-hover';

    $head = '<!doctype html><html lang="' . wlH($doc['settings']['locale']) . '" class="wl-html' . ($mode !== 'live' ? ' wl-' . $mode : '') . '">'
        . '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<title>' . wlH($seoTitle) . '</title>'
        . ($desc !== '' ? '<meta name="description" content="' . wlH($desc) . '">' : '')
        . ($noindex ? '<meta name="robots" content="noindex,nofollow">' : '')
        . ($canonical !== '' && $mode === 'live' ? '<link rel="canonical" href="' . wlH($canonical) . '">' : '')
        . '<meta name="theme-color" content="' . wlH($c['page']) . '"><meta name="color-scheme" content="' . ($dark ? 'dark' : 'light') . '">'
        . '<meta property="og:type" content="website"><meta property="og:title" content="' . wlH($seoTitle) . '">'
        . ($desc !== '' ? '<meta property="og:description" content="' . wlH($desc) . '">' : '')
        . ($canonical !== '' ? '<meta property="og:url" content="' . wlH($canonical) . '">' : '')
        . ($ogImg !== '' ? '<meta property="og:image" content="' . wlH($ogImg) . '"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta name="twitter:card" content="summary_large_image">' : '')
        . '<link rel="icon" href="' . wlH($asset . 'img/waiz-tile.webp') . '" type="image/webp"><link rel="apple-touch-icon" href="' . wlH($asset . 'img/waiz-tile.webp') . '">'
        . $preload
        . '<link rel="stylesheet" href="' . wlH($asset . 'wl.css?v=' . (int) @filemtime(WL_DIR . '/assets/wl.css')) . '">'
        . '<style>' . $face . ':root{' . $css . '}</style>'
        // Low-end phones, data saver and reduced motion get the same design without the moving and blurred layers.
        . '<script>(function(d,n){var c=d.documentElement.classList,m=window.matchMedia;c.add("wl-js");try{if((m&&m("(prefers-reduced-motion: reduce)").matches)||(n.connection&&n.connection.saveData)||(n.deviceMemory&&n.deviceMemory<=2)||(n.hardwareConcurrency&&n.hardwareConcurrency<=2))c.add("wl-lite")}catch(e){}})(document,navigator)</script>'
        . '</head>';

    $body = '<body class="' . wlH(implode(' ', $classes)) . '">'
        . '<div class="wl-bg" aria-hidden="true"><i class="wl-bg-a"></i><i class="wl-bg-b"></i><i class="wl-bg-c"></i><span class="wl-bg-pat"></span>'
        . ($wallImg !== '' || $wallVideo !== '' ? '<span class="wl-bg-img"></span>' : '')
        // Muted, looping, never preloaded: wl.js starts it only on capable devices (never on low-end / data saver / reduced motion).
        . ($wallVideo !== '' ? '<video class="wl-bg-video" data-src="' . wlH($wallVideo) . '" muted loop playsinline preload="none"' . ($wallImg !== '' ? ' poster="' . wlH($wallImg) . '"' : '') . ' tabindex="-1"></video>' : '')
        . '</div>';
    if (($ctx['banner'] ?? '') !== '') $body .= '<div class="wl-prevbar" role="note">' . wlH((string) $ctx['banner']) . '</div>';
    $share = $doc['footer']['share'] && ($mode !== 'live' || $canonical !== '');
    $body .= '<div class="wl-top"><button type="button" class="wl-ib" data-wl-menu aria-haspopup="menu" aria-expanded="false" aria-label="' . wlT('More options') . '">' . wlIcon('more') . '</button>'
        . ($share ? '<button type="button" class="wl-ib" data-wl-share aria-haspopup="dialog" aria-label="' . wlT('Share this page') . '">' . wlIcon('share') . '</button>' : '') . '</div>';
    $body .= '<main class="wl-col" id="wl-app" data-page="' . (int) ($ctx['pageId'] ?? 0) . '" data-version="' . (int) ($ctx['versionId'] ?? 0) . '"'
        . ' data-url="' . wlH($canonical) . '" data-title="' . wlH($title) . '" data-qr="' . ($doc['footer']['qr'] ? 1 : 0) . '" data-mode="' . wlH($mode) . '"'
        . ' data-e="' . wlH($ctx['eventUrl'] ?? '') . '">';
    $body .= wlRenderInner($doc, $ctx);
    $body .= '</main>';
    $body .= '<script src="' . wlH($asset . 'wl.js?v=' . (int) @filemtime(WL_DIR . '/assets/wl.js')) . '" defer></script>';
    if ($mode === 'editor') $body .= '<script>window.WL_EDITOR=1</script>';
    return $head . $body . '</body></html>';
}

/** Header + blocks + footer: the part the editor swaps on every change. */
function wlRenderInner(array $doc, array $ctx): string
{
    wlLocale($doc['settings']['locale']);
    $html = wlRenderHeader($doc, $ctx);
    // The editor's rule preview may render the page "as of" another time; public pages always use the real clock.
    $now = ($ctx['mode'] ?? '') === 'editor' && isset($ctx['now']) ? (int) $ctx['now'] : time();
    $sectionN = 0;
    $looseOpen = false;
    foreach ($doc['blocks'] as $b) {
        if (!wlVisibleNow($b, null, $now)) continue;
        if ($b['type'] === 'collection') {
            if ($looseOpen) { $html .= '</div></section>'; $looseOpen = false; }
            $kids = array_values(array_filter($b['children'], static fn($k) => wlVisibleNow($k, $b, $now)));
            if (!$kids) continue;
            $sectionN++;
            $html .= '<section class="wl-sec lay-' . $b['layout'] . ' cols-' . $b['columns'] . '" id="wl-' . wlH($b['id']) . '" data-wl-block="' . wlH($b['id']) . '"'
                . ($b['showHeading'] && $b['title'] !== '' ? ' aria-labelledby="wl-h-' . wlH($b['id']) . '"' : ' aria-label="' . wlH($b['title'] ?: wlT('Links')) . '"') . ' style="--wl-i:' . $sectionN . '">';
            if ($b['showHeading'] && $b['title'] !== '') $html .= '<h2 class="wl-sh" id="wl-h-' . wlH($b['id']) . '"><span>' . wlH($b['title']) . '</span></h2>';
            $html .= wlRenderCollectionBody($b, $kids, $doc, $ctx);
            $html .= '</section>';
            continue;
        }
        if (!$looseOpen) { $sectionN++; $html .= '<section class="wl-sec lay-list" style="--wl-i:' . $sectionN . '"><div class="wl-list">'; $looseOpen = true; }
        $html .= wlRenderBlock($b, $doc, $ctx);
    }
    if ($looseOpen) $html .= '</div></section>';
    return $html . wlRenderFooter($doc, $ctx);
}

function wlRenderCollectionBody(array $col, array $kids, array $doc, array $ctx): string
{
    $inner = '';
    foreach ($kids as $i => $k) $inner .= wlRenderBlock($k, $doc, $ctx, $col['layout'] === 'showcase' && $i === 0 ? 'feature' : '');
    switch ($col['layout']) {
        case 'carousel':
            $n = count($kids);
            return '<div class="wl-car" data-wl-carousel><div class="wl-car-track" tabindex="0" role="group" aria-label="' . wlH($col['title'] ?: wlT('Links')) . ', ' . $n . ' ' . wlT('items') . '">' . $inner . '</div>'
                . ($n > 1 ? '<div class="wl-car-nav"><button type="button" class="wl-ib sm" data-wl-car="-1" aria-label="' . wlT('Previous') . '">' . str_replace('M5 12h13M13 6l6 6-6 6', 'M19 12H6M11 6l-6 6 6 6', wlIcon('arrow')) . '</button>'
                    . '<span class="wl-car-pos" aria-live="polite">1 / ' . $n . '</span><button type="button" class="wl-ib sm" data-wl-car="1" aria-label="' . wlT('Next') . '">' . wlIcon('arrow') . '</button></div>' : '') . '</div>';
        case 'grid':
            return '<div class="wl-grid">' . $inner . '</div>';
        case 'showcase':
            return '<div class="wl-show">' . $inner . '</div>';
    }
    return '<div class="wl-list">' . $inner . '</div>';
}

function wlRenderHeader(array $doc, array $ctx): string
{
    $hd = $doc['header']; $p = $doc['profile'];
    $logoAlt = $hd['logoAlt'] !== '' ? $hd['logoAlt'] : $p['title'];
    $logo = $hd['logo'] !== '' ? wlImg($hd['logo'], 'wl-logo', $logoAlt, $hd['logoSize'], $hd['logoSize'], true, $hd['logoSize'] . 'px') : '';
    $title = '<h1 class="wl-title">' . wlH($p['title'] !== '' ? $p['title'] : wlT('Untitled page')) . '</h1>';
    $bio = $p['bio'] !== '' ? '<p class="wl-bio">' . wlH($p['bio']) . '</p>' : '';
    $soc = '';
    foreach ($p['socials'] as $s) {
        $href = (string) ($s['href'] ?? wlResolveUrl($s));
        if ($href === '') continue;
        $soc .= '<a class="wl-soc" href="' . wlH($href) . '" rel="noopener" data-wl-out="social-' . wlH($s['platform']) . '" aria-label="' . wlH(wlPlatforms()[$s['platform']] ?? 'Link') . '">' . wlPlatformIcon($s['platform']) . '</a>';
    }
    $soc = $soc !== '' ? '<nav class="wl-socials" aria-label="' . wlT('Social links') . '">' . $soc . '</nav>' : '';
    $arcs = $hd['arcs'] ? '<svg class="wl-arcs" viewBox="0 0 400 240" preserveAspectRatio="none" aria-hidden="true" focusable="false"><defs>'
        . '<linearGradient id="wlg1" x1="0" x2="1"><stop offset="0" stop-color="var(--wl-accent2)" stop-opacity="0"/><stop offset=".35" stop-color="var(--wl-accent2)"/><stop offset=".7" stop-color="var(--wl-accent)"/><stop offset="1" stop-color="var(--wl-accent)" stop-opacity="0"/></linearGradient>'
        . '<linearGradient id="wlg2" x1="1" x2="0"><stop offset="0" stop-color="var(--wl-accent)" stop-opacity="0"/><stop offset=".4" stop-color="var(--wl-accent)"/><stop offset=".8" stop-color="var(--wl-accent2)"/><stop offset="1" stop-color="var(--wl-accent2)" stop-opacity="0"/></linearGradient></defs>'
        . '<path class="wl-arc a1" d="M-20 182C70 70 190 34 420 78" stroke="url(#wlg1)"/><path class="wl-arc a1g" d="M-20 182C70 70 190 34 420 78" stroke="url(#wlg1)"/>'
        . '<path class="wl-arc a2" d="M-10 64C120 120 260 150 410 140" stroke="url(#wlg2)"/><path class="wl-arc a2g" d="M-10 64C120 120 260 150 410 140" stroke="url(#wlg2)"/></svg>' : '';
    $edit = ($ctx['mode'] ?? '') === 'editor' ? ' data-wl-block="header"' : '';
    switch ($hd['layout']) {
        case 'hero':
            $cover = $hd['cover'] !== '' ? '<span class="wl-hero-cover">' . wlImg($hd['cover'], 'wl-cover-img', '', 0, 0, true) . '</span>' : '';
            return '<header class="wl-hdr wl-hdr--hero"' . $edit . '><div class="wl-hero">' . $cover . '<span class="wl-hero-glow" aria-hidden="true"></span>' . $arcs . $logo . '</div>' . $title . $bio . $soc . '</header>';
        case 'banner':
            $cover = $hd['cover'] !== '' ? wlImg($hd['cover'], 'wl-cover-img', '', 0, 0, true) : '';
            return '<header class="wl-hdr wl-hdr--banner"' . $edit . '><div class="wl-banner">' . $cover . $arcs . '</div><div class="wl-banner-logo">' . $logo . '</div>' . $title . $bio . $soc . '</header>';
        case 'cutout':
            $word = $hd['decorText'] !== '' ? '<span class="wl-cut-word" aria-hidden="true">' . wlH($hd['decorText']) . '</span>' : '';
            return '<header class="wl-hdr wl-hdr--cutout"' . $edit . '><div class="wl-cut">' . $word . $logo . '</div>' . $title . $bio . $soc . '</header>';
        case 'shape':
            $frame = '<div class="wl-shape s-' . $hd['shape'] . '"><span class="wl-shape-frame" aria-hidden="true"></span>' . $logo . '</div>';
            return '<header class="wl-hdr wl-hdr--shape"' . $edit . '>' . ($hd['titlePos'] === 'above' ? $title . $frame : $frame . $title) . $bio . $soc . '</header>';
    }
    return '<header class="wl-hdr wl-hdr--classic"' . $edit . '><div class="wl-avatar">' . $logo . '</div>' . $title . $bio . $soc . '</header>';
}

function wlRenderFooter(array $doc, array $ctx): string
{
    $f = $doc['footer'];
    $url = (string) ($ctx['canonical'] ?? '');
    $host = $url !== '' ? (string) preg_replace('~^https?://~', '', rtrim($url, '/')) : '';
    $out = '<footer class="wl-foot">';
    if ($f['note'] !== '') $out .= '<p class="wl-foot-note">' . wlH($f['note']) . '</p>';
    if ($f['share'] && ($url !== '' || ($ctx['mode'] ?? '') !== 'live')) $out .= '<button type="button" class="wl-foot-share" data-wl-share aria-haspopup="dialog">' . wlIcon('share') . '<span>' . wlT('Share this page') . '</span></button>';
    if ($f['attribution']) $out .= '<a class="wl-made" href="https://waizearn.com" rel="noopener" data-wl-out="attribution"><img src="' . wlH(wlAssetBase() . 'img/waiz-tile.webp') . '" alt="" width="18" height="18" loading="lazy"><span>' . wlH($host !== '' ? $host : 'Waiz') . '</span></a>';
    return $out . '</footer>';
}

/* ───────────────────────────── blocks ───────────────────────────── */

function wlRenderBlock(array $b, array $doc, array $ctx, string $role = ''): string
{
    $id = wlH($b['id']);
    switch ($b['type']) {
        case 'card': return wlRenderCard($b, $doc, $ctx, $role);
        case 'text':
            $paras = '';
            foreach (preg_split("/\n{2,}/", $b['body']) ?: [] as $p) if (trim($p) !== '') $paras .= '<p>' . nl2br(wlH($p), false) . '</p>';
            $link = ($b['link'] ?? '') !== '' ? '<a class="wl-text-link" href="' . wlH($b['link']) . '" rel="noopener" data-wl-out="' . $id . '">' . wlH(($b['linkLabel'] ?? '') !== '' ? $b['linkLabel'] : 'Learn more') . wlIcon('arrow') . '</a>' : '';
            return '<div class="wl-text st-' . $b['style'] . ' al-' . $b['align'] . '" id="wl-' . $id . '" data-wl-block="' . $id . '">' . ($b['title'] !== '' ? '<h3>' . wlH($b['title']) . '</h3>' : '') . $paras . $link . '</div>';
        case 'divider':
            return '<div class="wl-div d-' . $b['style'] . '" id="wl-' . $id . '" data-wl-block="' . $id . '" role="separator"></div>';
        case 'faq':
            $q = '';
            foreach ($b['items'] as $it) $q .= '<details class="wl-faq-i"><summary><span>' . wlH($it['q']) . '</span>' . wlIcon('chev') . '</summary><div class="wl-faq-a">' . nl2br(wlH($it['a']), false) . '</div></details>';
            return '<div class="wl-faq" id="wl-' . $id . '" data-wl-block="' . $id . '">' . ($b['title'] !== '' ? '<h3>' . wlH($b['title']) . '</h3>' : '') . $q . '</div>';
        case 'countdown':
            if ($b['until'] === '') return wlAdminNote($b, $ctx, 'Choose when the countdown ends.');
            $ts = (new DateTimeImmutable($b['until'], new DateTimeZone('Asia/Manila')))->getTimestamp();
            $done = $ts <= time();
            return '<div class="wl-count' . ($done ? ' is-done' : '') . '" id="wl-' . $id . '" data-wl-block="' . $id . '" data-wl-until="' . $ts . '">'
                . ($b['title'] !== '' ? '<h3>' . wlH($b['title']) . '</h3>' : '')
                . '<p class="wl-count-v" aria-live="off">' . ($done ? wlH($b['doneText'] !== '' ? $b['doneText'] : wlT('It has started.')) : '<time datetime="' . gmdate('c', $ts) . '">' . wlH((new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('Asia/Manila'))->format('M j, g:i A')) . ' (Manila)</time>') . '</p>'
                . '<p class="wl-count-done" hidden>' . wlH($b['doneText'] !== '' ? $b['doneText'] : wlT('It has started.')) . '</p></div>';
        case 'media':
            return wlRenderMediaBlock($b, $ctx);
        case 'gallery':
            if (!$b['images']) return wlAdminNote($b, $ctx, 'Add images to this gallery.');
            $figs = '';
            foreach ($b['images'] as $i => $im) {
                $img = wlImg($im['ref'], 'wl-gal-img', $im['alt'], 0, 0);
                $url = wlRefUrl($im['ref']);
                // A linked image is a link; otherwise it opens the viewer (a real link to the file without JS).
                $inner = $im['link'] !== '' ? '<a class="wl-gal-a" href="' . wlH($im['link']) . '" rel="noopener" data-wl-out="' . $id . ':img' . ($i + 1) . '">' . $img . '</a>'
                    : '<a class="wl-gal-a" href="' . wlH($url) . '" data-wl-gal="' . $i . '" data-src="' . wlH($url) . '" data-caption="' . wlH($im['caption']) . '" aria-label="' . wlH(($im['alt'] ?: 'Image') . ' — open') . '">' . $img . '</a>';
                $figs .= '<figure class="wl-gal-i">' . $inner . ($im['caption'] !== '' ? '<figcaption>' . wlH($im['caption']) . '</figcaption>' : '') . '</figure>';
            }
            return '<div class="wl-gal l-' . $b['layout'] . '" id="wl-' . $id . '" data-wl-block="' . $id . '">' . ($b['title'] !== '' ? '<h3>' . wlH($b['title']) . '</h3>' : '')
                . '<div class="wl-gal-track"' . ($b['layout'] === 'strip' ? ' tabindex="0" role="group" aria-label="' . wlH($b['title'] ?: 'Gallery') . '"' : '') . '>' . $figs . '</div></div>';
        case 'socials':
            $links = '';
            foreach ($b['items'] as $s) {
                $href = (string) ($s['href'] ?? wlResolveUrl($s));
                if ($href === '') continue;
                $name = wlPlatforms()[$s['platform']] ?? 'Link';
                $links .= '<a class="wl-sr p-' . wlH($s['platform']) . '" href="' . wlH($href) . '" rel="noopener" data-wl-out="social-' . wlH($s['platform']) . '"' . ($b['style'] === 'icons' ? ' aria-label="' . wlH($name) . '"' : '') . '>'
                    . wlPlatformIcon($s['platform']) . ($b['style'] === 'pills' ? '<span>' . wlH($name) . '</span>' : '') . '</a>';
            }
            if ($links === '') return wlAdminNote($b, $ctx, 'Add at least one social link with an address.');
            return '<nav class="wl-socrow st-' . $b['style'] . '" id="wl-' . $id . '" data-wl-block="' . $id . '" aria-label="' . wlH($b['title'] ?: wlT('Social links')) . '">'
                . ($b['title'] !== '' ? '<h3>' . wlH($b['title']) . '</h3>' : '') . '<div>' . $links . '</div></nav>';
        case 'signup':
            $action = substr(wlAssetBase(), 0, -strlen('assets/')) . 'f.php';
            $uid = 'wl-f-' . $id;
            return '<form class="wl-signup" id="wl-' . $id . '" data-wl-block="' . $id . '" method="post" action="' . wlH($action) . '" data-wl-signup novalidate>'
                . ($b['title'] !== '' ? '<h3>' . wlH($b['title']) . '</h3>' : '') . ($b['text'] !== '' ? '<p>' . nl2br(wlH($b['text']), false) . '</p>' : '')
                . '<input type="hidden" name="p" value="' . (int) ($ctx['pageId'] ?? 0) . '"><input type="hidden" name="v" value="' . (int) ($ctx['versionId'] ?? 0) . '"><input type="hidden" name="b" value="' . $id . '">'
                // Signed on live pages only (12 h): the endpoint accepts forms that came from a page we served.
                . (($ctx['mode'] ?? '') === 'live' && (int) ($ctx['pageId'] ?? 0) > 0 ? '<input type="hidden" name="t" value="' . wlH(wlFormToken((int) $ctx['pageId'], $id)) . '">' : '')
                // Honeypot: people never see or fill it; bots usually do.
                . '<div class="wl-hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>'
                . ($b['askName'] ? '<label class="wl-fld"><span>' . wlH(wlT('Your name')) . '</span><input type="text" name="name" maxlength="80" autocomplete="name" id="' . $uid . '-n"></label>' : '')
                . '<label class="wl-fld"><span>' . wlH(wlT('Email address')) . '</span><input type="email" name="email" required maxlength="160" autocomplete="email" inputmode="email" id="' . $uid . '-e"></label>'
                . ($b['consent'] !== '' ? '<label class="wl-consent"><input type="checkbox" name="consent" value="1" required><span>' . wlH($b['consent']) . '</span></label>' : '')
                . '<button class="wl-btn" type="submit">' . wlH($b['button']) . '</button>'
                . '<p class="wl-signup-msg" role="status" aria-live="polite" data-ok="' . wlH($b['success']) . '"></p></form>';
    }
    return '';
}

function wlAdminNote(array $b, array $ctx, string $msg): string
{
    if (($ctx['mode'] ?? '') === 'live' || ($ctx['flags'] ?? true) === false) return '';
    return '<div class="wl-admin-note" data-wl-block="' . wlH($b['id']) . '">' . wlIcon('warn') . '<span>' . wlH($msg) . '</span></div>';
}

function wlRenderMediaBlock(array $b, array $ctx): string
{
    $id = wlH($b['id']);
    $emb = wlMediaEmbed($b['kind'], $b['url']);
    $poster = $b['poster'] !== '' ? wlImg($b['poster'], 'wl-media-img', '', 0, 0) : (($emb['thumb'] ?? '') !== '' ? '<img class="wl-media-img" src="' . wlH($emb['thumb']) . '" alt="" loading="lazy" decoding="async">' : '');
    $missing = $emb === null && ($ctx['mode'] ?? '') !== 'live' && ($ctx['flags'] ?? true) !== false ? '<span class="wl-flag">' . wlIcon('warn') . 'Add a video link to publish</span>' : '';
    $label = $b['title'] !== '' ? $b['title'] : 'Watch';
    $attrs = $emb ? ' data-wl-media="' . wlH($emb['provider']) . '" data-src="' . wlH($emb['src']) . '"' : '';
    $tag = $emb ? 'a href="' . wlH($b['url']) . '" rel="noopener"' : 'div';
    $close = $emb ? 'a' : 'div';
    return '<figure class="wl-media" id="wl-' . $id . '" data-wl-block="' . $id . '">'
        . '<' . $tag . ' class="wl-media-poster"' . $attrs . ' data-title="' . wlH($label) . '" data-link="' . wlH($b['link']) . '" data-link-label="' . wlH($b['linkLabel']) . '"' . ($emb ? ' aria-label="' . wlT('Play') . ': ' . wlH($label) . '" aria-haspopup="dialog"' : '') . '>'
        . $poster . '<span class="wl-media-shade" aria-hidden="true"></span><span class="wl-play" aria-hidden="true">' . wlIcon('play') . '</span>' . $missing . '</' . $close . '>'
        . '<figcaption><b>' . wlH($label) . '</b>' . ($b['caption'] !== '' ? '<span>' . wlH($b['caption']) . '</span>' : '') . '</figcaption></figure>';
}

/* ───────────────────────────── cards ───────────────────────────── */

/** Visible items of a card's set as normalized view rows. */
function wlCardItems(array $card): array
{
    $rows = [];
    foreach ($card['items']['list'] ?? [] as $it) {
        if (!empty($it['hidden'])) continue;
        if (($card['items']['source'] ?? '') === 'catalog') {
            $s = $it['snap'] ?? null;
            if (!$s || in_array($it['app'], wlDisabledApps(), true)) continue;
            $rows[] = ['id' => $it['id'], 'name' => $s['name'], 'sub' => $s['sub'], 'logo' => $s['logo'], 'portal' => $s['portal'], 'tall' => $s['portalTall'],
                'href' => $s['href'], 'kind' => 'link', 'telegram' => !empty($s['telegram']), 'tags' => $it['tags'], 'app' => $it['app'], 'status' => $s['status'] ?? 'active'];
        } else {
            $a = $it['action'];
            $rows[] = ['id' => $it['id'], 'name' => $it['title'], 'sub' => $it['subtitle'], 'logo' => $it['image'], 'portal' => '', 'tall' => '',
                'href' => $a['type'] === 'link' ? (string) ($a['href'] ?? wlResolveUrl($a)) : '', 'kind' => $a['type'], 'telegram' => str_starts_with((string) ($a['href'] ?? ''), 'https://t.me/'),
                'tags' => $it['tags'], 'action' => $a, 'app' => '', 'status' => 'active'];
        }
    }
    return $rows;
}

function wlRenderCard(array $card, array $doc, array $ctx, string $role = ''): string
{
    $id = $card['id'];
    $eid = wlH($id);
    $c = $card['content']; $ap = $card['appearance']; $a = $card['action'];
    $type = $a['type'];
    $items = in_array($type, ['picker', 'reveal'], true) || $card['secondary']['enabled'] ? wlCardItems($card) : [];
    $count = count($items);
    $layout = $role === 'feature' && $ap['layout'] === 'compact' ? 'cover' : $ap['layout'];
    $surface = $ap['surface'] === 'inherit' ? '' : ' s-' . $ap['surface'];
    $cls = 'wl-card l-' . $layout . $surface . ($ap['emphasis'] !== 'none' ? ' e-' . $ap['emphasis'] : '') . ' a-' . $type;
    $style = $ap['accent'] !== '' ? ' style="--wl-card-accent:' . wlH($ap['accent']) . ';--wl-card-glow:' . wlRgba($ap['accent'], 0.35) . '"' : '';
    $editor = ($ctx['mode'] ?? '') !== 'live' && ($ctx['flags'] ?? true) !== false;

    // Media slot (image, platform icon, or a portal composition with its app logo).
    $art = '';
    $img = $c['image'];
    if ($layout === 'compact') {
        if ($img !== '') $art = '<span class="wl-card-logo">' . wlImg($img, 'wl-logo-img', '', 48, 48) . '</span>';
        elseif ($c['icon'] !== '') $art = '<span class="wl-card-logo is-icon p-' . wlH($c['icon']) . '">' . wlPlatformIcon($c['icon']) . '</span>';
    } else {
        $logo = wlArtLogo($img);
        $art = '<span class="wl-card-art r-' . str_replace(':', '-', $ap['ratio']) . '">' . ($img !== '' ? wlFocus(wlImg($img, 'wl-art-img', $c['imageAlt'], 0, 0), (string) ($c['imagePos'] ?? '')) : '<span class="wl-art-ph" aria-hidden="true"></span>')
            . ($logo !== '' ? '<span class="wl-portal-logo">' . wlImg($logo, 'wl-portal-img', '', 96, 96) . '</span>' : '') . '</span>';
        if ($c['icon'] !== '' && $img === '') $art = '<span class="wl-card-art r-' . str_replace(':', '-', $ap['ratio']) . ' is-icon">' . wlPlatformIcon($c['icon']) . '</span>';
    }
    if ($art !== '') $cls .= ' has-art';

    // Trailing cue: honest about what a tap does.
    $stack = '';
    if ($ap['previewStack'] && $count > 0 && in_array($type, ['picker', 'reveal'], true)) {
        foreach (array_slice($items, 0, 3) as $it) if ($it['logo'] !== '') $stack .= '<i>' . wlImg($it['logo'], 'wl-stack-img', '', 28, 28) . '</i>';
        $stack = $stack !== '' ? '<span class="wl-stack" aria-hidden="true">' . $stack . '</span>' : '';
    }
    $noun = ($card['items']['source'] ?? '') === 'catalog' ? ($count === 1 ? 'app' : wlT('apps')) : ($count === 1 ? 'item' : wlT('items'));
    $cueLabel = $c['actionLabel'];
    switch ($type) {
        case 'picker': $cue = $stack . '<span class="wl-cue-n">' . $count . ' ' . $noun . '</span>' . wlIcon('stack'); break;
        case 'reveal': $cue = $stack . '<span class="wl-cue-n">' . $count . ' ' . $noun . '</span><span class="wl-chev">' . wlIcon('chev') . '</span>'; break;
        case 'details': $cue = ($cueLabel !== '' ? '<span class="wl-cue-l">' . wlH($cueLabel) . '</span>' : '') . '<span class="wl-chev">' . wlIcon('chev') . '</span>'; break;
        case 'media': $cue = '<span class="wl-cue-play">' . wlIcon('play') . '</span>'; break;
        case 'copy': $cue = '<span class="wl-cue-l">' . wlH($cueLabel !== '' ? $cueLabel : ($a['label'] !== '' ? $a['label'] : wlT('Copy'))) . '</span>' . wlIcon('copy'); break;
        case 'download': $cue = wlIcon('down'); break;
        case 'jump': $cue = wlIcon('jump'); break;
        default: $cue = ($cueLabel !== '' ? '<span class="wl-cue-l">' . wlH($cueLabel) . '</span>' : '') . wlIcon(($a['newTab'] ?? false) ? 'out' : 'arrow');
    }
    $badge = $c['badge'] !== '' ? '<span class="wl-badge">' . wlH($c['badge']) . '</span>' : '';
    $text = '<span class="wl-card-text"><span class="wl-card-title"><span class="wl-card-title-text">' . wlH($c['title']) . '</span>' . $badge . '</span>' . ($c['subtitle'] !== '' ? '<span class="wl-card-sub">' . wlH($c['subtitle']) . '</span>' : '') . '</span>';
    $inner = $layout === 'compact' ? $art . $text . '<span class="wl-cue">' . $cue . '</span>'
        : $art . '<span class="wl-card-cap">' . $text . '<span class="wl-cue">' . $cue . '</span></span>';
    $flag = '';
    if ($editor) {
        $issues = wlActionIssues($a, $card, $doc, [], wlCatalogForRender());
        if ($type === 'jump') $issues = $a['target'] === '' ? ['choose a section'] : [];
        if ($issues) $flag = '<span class="wl-flag">' . wlIcon('warn') . wlH(($type === 'link' ? 'Set destination' : ucfirst($issues[0]))) . '</span>';
    }

    $wrapAttrs = ' class="wl-cw' . ($role === 'feature' ? ' is-feature' : '') . '" id="wl-' . $eid . '" data-wl-block="' . $eid . '" data-wl-card="' . $eid . '" data-act="' . $type . '"';
    $out = '';
    switch ($type) {
        case 'link':
            $href = (string) ($a['href'] ?? wlResolveUrl($a));
            $tag = $href !== '' ? '<a class="' . $cls . '"' . $style . ' href="' . wlH($href) . '" rel="noopener"' . (($a['newTab'] ?? false) ? ' target="_blank"' : '') . ' data-wl-out="' . $eid . '">' . $inner . '</a>'
                : '<div class="' . $cls . ' is-unset"' . $style . '>' . $inner . '</div>';
            $out = '<div' . $wrapAttrs . '>' . $tag;
            break;
        case 'picker':
        case 'reveal':
            $exp = $type === 'reveal' ? ' aria-expanded="' . ($card['reveal']['defaultExpanded'] ? 'true' : 'false') . '" aria-controls="wl-fan-' . $eid . '"' : ' aria-haspopup="dialog"';
            // The fan follows the button in the DOM (Tab reaches the apps next) and CSS draws it above the card.
            $out = '<div' . $wrapAttrs . ($type === 'reveal' && $card['reveal']['defaultExpanded'] ? ' data-open="1"' : '') . '>'
                . '<button type="button" class="' . $cls . '"' . $style . ' data-wl-act="' . $type . '"' . $exp . '>' . $inner . '</button>'
                . ($type === 'reveal' ? '<div class="wl-fan" id="wl-fan-' . $eid . '" data-n="' . min($count, WL_MAX_REVEAL) . '"' . ($card['reveal']['defaultExpanded'] ? '' : ' hidden') . '></div>' : '');
            break;
        case 'details':
            if ($a['presentation'] === 'inline') {
                $out = '<details class="wl-cw wl-det-wrap' . ($role === 'feature' ? ' is-feature' : '') . '" id="wl-' . $eid . '" data-wl-block="' . $eid . '" data-wl-card="' . $eid . '" data-act="details"><summary class="' . $cls . '"' . $style . '>' . $inner . '</summary>'
                    . '<div class="wl-det">' . wlRenderDetails($a, $c['title']) . '</div>' . $flag . '</details>';
                return $out;
            }
            $out = '<div' . $wrapAttrs . '><button type="button" class="' . $cls . '"' . $style . ' data-wl-act="details" aria-haspopup="dialog">' . $inner . '</button>'
                . '<template class="wl-tpl-det">' . wlRenderDetails($a, $c['title']) . '</template>';
            break;
        case 'media':
            $emb = wlMediaEmbed($a['kind'], $a['url']);
            $out = '<div' . $wrapAttrs . '>' . ($emb ? '<a class="' . $cls . '"' . $style . ' href="' . wlH($a['url']) . '" rel="noopener" data-wl-act="media" data-provider="' . wlH($emb['provider']) . '" data-src="' . wlH($emb['src']) . '"'
                . ' data-poster="' . wlH(wlRefUrl($a['poster'])) . '" data-caption="' . wlH($a['caption']) . '" data-cta="' . wlH((string) ($a['cta']['href'] ?? '')) . '" data-cta-label="' . wlH($a['cta']['label'] ?? '') . '" aria-haspopup="dialog">' . $inner . '</a>'
                : '<div class="' . $cls . ' is-unset"' . $style . '>' . $inner . '</div>');
            break;
        case 'copy':
            $out = '<div' . $wrapAttrs . '><button type="button" class="' . $cls . '"' . $style . ' data-wl-act="copy" data-text="' . wlH($a['text']) . '">' . $inner . '</button>'
                . '<p class="wl-copy-fallback"><span>' . wlH($a['label'] !== '' ? $a['label'] : wlT('Text')) . ':</span> <code>' . wlH($a['text']) . '</code></p>';
            break;
        case 'download':
            $url = $a['file'] !== '' ? wlRefUrl($a['file']) : '';
            $out = '<div' . $wrapAttrs . '>' . ($url !== '' ? '<a class="' . $cls . '"' . $style . ' href="' . wlH($url) . '" download="' . wlH(($a['name'] !== '' ? $a['name'] : 'file') . '.' . pathinfo($url, PATHINFO_EXTENSION)) . '" data-wl-act="download" data-wl-dl="' . $eid . '">' . $inner . '</a>'
                : '<div class="' . $cls . ' is-unset"' . $style . '>' . $inner . '</div>');
            break;
        case 'jump':
            $out = '<div' . $wrapAttrs . '><a class="' . $cls . '"' . $style . ' href="#wl-' . wlH($a['target']) . '" data-wl-act="jump">' . $inner . '</a>';
            break;
    }
    // One clearly named secondary control, a sibling (never nested): "Show all apps" opens the same set as the reveal.
    if ($card['secondary']['enabled'] && $count > 0 && $type !== 'picker') {
        $label = $card['secondary']['label'] !== '' ? $card['secondary']['label'] : wlT(($card['items']['source'] ?? '') === 'catalog' ? 'Show all apps' : 'Show all');
        $out .= '<button type="button" class="wl-secondary" data-wl-act="picker"' . ($type === 'reveal' ? ' data-when="open"' : '') . ' aria-haspopup="dialog">' . wlIcon('grid') . '<span>' . wlH($label) . '</span></button>';
    }
    if ($items) $out .= wlRenderChoices($card, $items, $ctx);
    return $out . $flag . '</div>';
}

/** Cached catalog for editor-mode flags (one registry read per render). */
function wlCatalogForRender(): array
{
    static $c = null;
    return $c ??= wlCatalog();
}

function wlRenderDetails(array $a, string $fallbackTitle): string
{
    $html = '';
    if ($a['title'] !== '') $html .= '<h4 class="wl-det-t">' . wlH($a['title']) . '</h4>';
    foreach (preg_split("/\n{2,}/", $a['body']) ?: [] as $p) if (trim($p) !== '') $html .= '<p>' . nl2br(wlH($p), false) . '</p>';
    if ($a['images']) { $html .= '<div class="wl-det-imgs">'; foreach ($a['images'] as $r) $html .= wlImg($r, 'wl-det-img', '', 0, 0); $html .= '</div>'; }
    if ($a['steps']) { $html .= '<ol class="wl-steps">'; foreach ($a['steps'] as $s) $html .= '<li><span>' . wlH($s) . '</span></li>'; $html .= '</ol>'; }
    $href = (string) ($a['cta']['href'] ?? wlResolveUrl($a['cta'] ?? []));
    if (($a['cta']['label'] ?? '') !== '' && $href !== '') {
        $tg = str_starts_with($href, 'https://t.me/');
        $html .= '<a class="wl-btn" href="' . wlH($href) . '" rel="noopener" data-wl-out="cta">' . ($tg ? wlPlatformIcon('telegram') : '') . '<span>' . wlH($a['cta']['label']) . '</span></a>';
    }
    return $html;
}

/**
 * The card's choices as real links: the no-JS list, the data the picker/reveal are built from, and what search filters.
 * Hidden by CSS once the script runs; never duplicated as focusable content (the picker builds its own copy on open).
 */
function wlRenderChoices(array $card, array $items, array $ctx): string
{
    $p = $card['picker'];
    $isApps = ($card['items']['source'] ?? '') === 'catalog';
    $title = $p['title'] !== '' ? $p['title'] : ($isApps ? wlT('Choose your app') : $card['content']['title']);
    $allTelegram = $items && !array_filter($items, static fn($i) => !$i['telegram']);
    $sub = $p['subtitle'] !== '' ? $p['subtitle'] : ($allTelegram && $isApps ? wlT('Learn, play or listen on Telegram.') : '');
    $filters = wlJson($p['filters']);
    $out = '<div class="wl-choices" id="wl-ch-' . wlH($card['id']) . '" data-title="' . wlH($title) . '" data-sub="' . wlH($sub) . '" data-carousel="' . ($p['allowCarousel'] ? 1 : 0) . '"'
        . ' data-view="' . wlH((string) ($p['defaultView'] ?? 'list')) . '" data-search="' . wlH($p['search']) . '" data-filters="' . wlH($filters) . '" data-noun="' . ($isApps ? 'apps' : 'items') . '"><p class="wl-ch-t">' . wlH($title) . '</p><ul>';
    foreach ($items as $it) {
        $a = $it['action'] ?? null;
        $attrs = ' data-id="' . wlH($it['id']) . '" data-name="' . wlH($it['name']) . '" data-sub="' . wlH($it['sub']) . '" data-tags="' . wlH(implode(' ', $it['tags'])) . '"'
            . ' data-logo="' . wlH(wlRefUrl($it['logo'])) . '" data-portal="' . wlH(wlRefUrl($it['portal'])) . '" data-tall="' . wlH(wlRefUrl($it['tall'])) . '" data-kind="' . wlH($it['kind']) . '"'
            . ($it['telegram'] ? ' data-tg="1"' : '') . ' data-status="' . wlH($it['status']) . '"';
        $logo = $it['logo'] !== '' ? wlImg($it['logo'], 'wl-ch-logo', '', 40, 40) : '';
        $label = '<span class="wl-ch-n">' . wlH($it['name']) . '</span>' . ($it['sub'] !== '' ? '<span class="wl-ch-s">' . wlH($it['sub']) . '</span>' : '');
        switch ($it['kind']) {
            case 'link':
                $out .= $it['href'] !== '' ? '<li' . $attrs . '><a href="' . wlH($it['href']) . '" rel="noopener" data-wl-out="' . wlH($card['id'] . ':' . $it['id']) . '">' . $logo . $label . '</a></li>'
                    : '<li' . $attrs . ' data-off="1"><span>' . $logo . $label . '<small>' . wlT('Not available right now') . '</small></span></li>';
                break;
            case 'details':
                $out .= '<li' . $attrs . '><details><summary>' . $logo . $label . '</summary><div class="wl-det">' . wlRenderDetails($a, $it['name']) . '</div></details></li>';
                break;
            case 'media':
                $emb = wlMediaEmbed($a['kind'], $a['url']);
                $out .= '<li' . $attrs . ($emb ? ' data-provider="' . wlH($emb['provider']) . '" data-src="' . wlH($emb['src']) . '" data-poster="' . wlH(wlRefUrl($a['poster'])) . '" data-caption="' . wlH($a['caption']) . '"' : '') . '><a href="' . wlH($a['url']) . '" rel="noopener">' . $logo . $label . '</a></li>';
                break;
            case 'copy':
                $out .= '<li' . $attrs . ' data-text="' . wlH($a['text']) . '"><span>' . $logo . $label . '</span><code>' . wlH($a['text']) . '</code></li>';
                break;
            case 'download':
                $u = $a['file'] !== '' ? wlRefUrl($a['file']) : '';
                $out .= '<li' . $attrs . '><a href="' . wlH($u) . '" download>' . $logo . $label . '</a></li>';
                break;
            case 'jump':
                $out .= '<li' . $attrs . '><a href="#wl-' . wlH($a['target']) . '">' . $logo . $label . '</a></li>';
                break;
        }
    }
    return $out . '</ul></div>';
}

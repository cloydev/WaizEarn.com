<?php
declare(strict_types=1);
/**
 * Waiz Earn — the homepage app chooser (server side).
 *
 * Every card arrives in the HTML with its own title, status and official link,
 * so selection can never pair a label with another app's link, and the links
 * work with JavaScript off. assets/waiz/js/chooser.js only moves cards, swaps
 * scenes and manages focus.
 *
 * Each card carries two compositions of the same card: a landscape one (the
 * active card on wide screens) and a portrait one (phones, and the neighbours
 * on wide screens). Only one of them is ever exposed to assistive technology.
 */

/** 1×1 transparent GIF: the "nothing to load here" source for a viewport that never shows the image. */
const WAIZ_BLANK_IMG = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

if (!function_exists('waizChooserAssets')) {
    /** Image URLs per app for the scene controller (JSON for chooser.js). */
    function waizChooserAssets(array $app): array
    {
        $s = (string) $app['slug'];
        if (!waizWorld($s)) return ['slug' => $s, 'art' => false];
        return [
            'slug' => $s,
            'art' => true,
            'scene' => [
                'landscape' => [[waizImg("scenes/$s-1280.webp"), 1280], [waizImg("scenes/$s-1920.webp"), 1920]],
                'portrait'  => [[waizImg("scenes/$s-m600.webp"), 600], [waizImg("scenes/$s-m900.webp"), 900]],
            ],
            'wide' => [[waizImg("cards/$s-wide-768.webp"), 768], [waizImg("cards/$s-wide-1280.webp"), 1280]],
            'tall' => [[waizImg("cards/$s-tall-320.webp"), 320], [waizImg("cards/$s-tall-448.webp"), 448], [waizImg("cards/$s-tall-672.webp"), 672]],
        ];
    }
}

if (!function_exists('waizChooserPos')) {
    /** Position of card $i when $active is selected among $n cards. */
    function waizChooserPos(int $i, int $active, int $n): string
    {
        if ($i === $active) return 'active';
        if ($n > 1 && $i === ($active - 1 + $n) % $n) return 'prev';
        if ($n > 2 && $i === ($active + 1) % $n) return 'next';
        return 'far';
    }
}

if (!function_exists('waizChooserScene')) {
    /** The initial scene as a responsive picture: one orientation-appropriate file, never both. */
    function waizChooserScene(array $app): string
    {
        $s = (string) $app['slug'];
        if (!waizWorld($s)) return '';
        $p = static fn(string $f): string => e(waizImg($f));
        return '<picture class="scene-layer is-current" data-scene="' . e($s) . '">'
            . '<source media="(orientation: portrait) and (max-width: 480px)" srcset="' . $p("scenes/$s-m600.webp") . '" width="600" height="1067">'
            . '<source media="(orientation: portrait)" srcset="' . $p("scenes/$s-m600.webp") . ' 600w, ' . $p("scenes/$s-m900.webp") . ' 900w" sizes="100vw" width="900" height="1600">'
            . '<img src="' . $p("scenes/$s-1280.webp") . '" srcset="' . $p("scenes/$s-1280.webp") . ' 1280w, ' . $p("scenes/$s-1920.webp") . ' 1920w" sizes="(min-width: 1500px) 100vw, 88vw" width="1920" height="1080" alt="" decoding="async" fetchpriority="high">'
            . '</picture>';
    }
}

if (!function_exists('waizChooserCard')) {
    function waizChooserCard(array $app, int $i, int $active, int $n): string
    {
        $s = (string) $app['slug'];
        $world = waizWorld($s);
        $pos = waizChooserPos($i, $active, $n);
        $isActive = $pos === 'active';
        $name = (string) $app['name'];
        $sub = waizAppSub($app);
        $p = static fn(string $f): string => e(waizImg($f));

        // Landscape art: only the first active card loads it up front, and only on wide screens.
        $wide = '';
        if ($world) {
            $wide = $isActive
                ? '<picture><source media="(max-width: 1023.98px)" srcset="' . WAIZ_BLANK_IMG . '">'
                  . '<img src="' . $p("cards/$s-wide-1280.webp") . '" srcset="' . $p("cards/$s-wide-768.webp") . ' 768w, ' . $p("cards/$s-wide-1280.webp") . ' 1280w"'
                  . ' sizes="(min-width: 1024px) min(50vw, 760px), 1px" width="1280" height="608" alt="" decoding="async" fetchpriority="high"></picture>'
                : '<img data-art="wide" width="1280" height="608" alt="" decoding="async">';
        }
        // Portrait art: the active card at full size on phones; neighbours get the small file.
        $tall = '';
        if ($world) {
            $tall = $isActive
                ? '<picture><source media="(max-width: 480px)" srcset="' . $p("cards/$s-tall-448.webp") . '">'
                  . '<source media="(min-width: 1024px)" srcset="' . WAIZ_BLANK_IMG . '" data-desk-srcset="' . $p("cards/$s-tall-320.webp") . ' 320w, ' . $p("cards/$s-tall-448.webp") . ' 448w" data-desk-sizes="clamp(170px, 17vw, 250px)">'
                  . '<img src="' . $p("cards/$s-tall-672.webp") . '" srcset="' . $p("cards/$s-tall-448.webp") . ' 448w, ' . $p("cards/$s-tall-672.webp") . ' 672w"'
                  . ' sizes="min(78vw, 340px)" width="672" height="848" alt="" decoding="async" fetchpriority="high"></picture>'
                : '<picture><source media="(max-width: 1023.98px)" srcset="' . $p("cards/$s-tall-320.webp") . '" data-mob>'
                  . '<img src="' . $p("cards/$s-tall-448.webp") . '" srcset="' . $p("cards/$s-tall-320.webp") . ' 320w, ' . $p("cards/$s-tall-448.webp") . ' 448w"'
                  . ' sizes="clamp(170px, 17vw, 250px)" width="672" height="848" alt="" decoding="async" loading="lazy" fetchpriority="low"></picture>';
        }

        $openLabel = te('chooser.open');
        $tg = ' <span class="sr-only">' . te('a11y.opens_telegram') . '</span>';
        $until = waizAppUntil($app);
        if ($app['openable']) {
            $actions = '<div class="card-actions"><a class="btn btn-cta btn-tg" href="' . e((string) $app['url']) . '" target="_blank" rel="noopener" data-app-link>'
                . '<span class="tg-ring" aria-hidden="true"></span>' . waizIcon('send') . '<span>' . $openLabel . '</span>' . $tg . '</a>%EXPLORE%</div>';
        } else {
            [$cls, $label] = waizAppStatusLabel($app);
            // 2026-11-12: one short line, never two. The badge already names the state, so the line carries only the
            // expected return (or the short "not open yet") — a closed card stays exactly as tall as an open one.
            $line = $until
                ? '<span data-waiz-countdown="' . $until . '" data-waiz-countdown-prefix="' . te('chooser.back_in') . '">' . te('chooser.back_in') . '</span>'
                : ($app['status'] === 'coming_soon' ? te('chooser.soon') : te('chooser.maint'));
            $actions = '<div class="card-status"><a class="badge ' . e($cls) . '" href="status"><span class="dot"></span>' . e($label) . '</a>'
                . '<p class="card-status-line">' . $line . '</p>'
                . '<a class="link-arrow" href="status">' . te('chooser.status_link') . waizIcon('chevron') . '</a></div>';
        }
        $explore = '<a class="link-arrow" href="' . e(waizSearchAppPath($s)) . '">' . te('chooser.explore') . waizIcon('chevron') . '</a>';
        // The operator's Badge label (Mini App Hub › Applications), e.g. "New". Text only, never a value claim.
        $badgeText = trim((string) ($app['badge'] ?? ''));
        $badge = $badgeText !== '' ? '<span class="card-badge">' . e(mb_substr($badgeText, 0, 24)) . '</span>' : '';
        $body = static fn(bool $wideBody): string =>
            '<div class="card-body">' . $badge . '<h2 class="card-title">' . e($name) . '</h2><p class="card-sub">' . e($sub) . '</p>'
            . str_replace('%EXPLORE%', $wideBody ? $explore : '', $actions) . '</div>';

        $logoSizes = '(min-width: 1024px) 180px, 120px';
        $logo = waizLogoTag($app, 'logo', $logoSizes, '', $isActive ? 'eager' : 'lazy');
        $label = t('chooser.slide', ['n' => (string) ($i + 1), 'total' => (string) $n, 'name' => $name]);

        return '<article class="app-card" id="card-' . e($s) . '" data-app="' . e($s) . '" data-index="' . $i . '" data-pos="' . $pos . '"'
            . ($pos === 'far' ? ' data-side="right"' : '') . ' data-status="' . e((string) $app['status']) . '"'
            . ' role="group" aria-roledescription="slide" aria-label="' . e($label) . '">'
            . '<div class="cw"><div class="shell"><div class="shell-3d"><div class="ring"></div><div class="frame-in">'
            . '<div class="art">' . $wide . '</div><div class="panel-fade"></div>' . $logo . '<div class="shine"></div></div></div>'
            . $body(true) . '</div></div>'
            . '<div class="ct"><div class="shell"><div class="ring"></div><div class="frame-in">'
            . '<div class="art">' . $tall . '</div><div class="panel-fade"></div>' . $logo . '<div class="shine"></div><div class="dim"></div></div>'
            . $body(false) . '</div></div>'
            . '</article>';
    }
}

if (!function_exists('waizRenderChooser')) {
    function waizRenderChooser(array $apps, int $active): void
    {
        $n = count($apps);
        ?>
<div class="chooser" id="chooser" data-chooser role="region" aria-roledescription="carousel" aria-label="<?= te('chooser.label') ?>">
  <div class="stage" data-stage>
    <p class="ch-prep" data-ch-prep aria-hidden="true" hidden></p>
    <button type="button" class="ch-arrow is-prev needs-js" data-ch-prev aria-controls="chooserTrack" aria-label="<?= te('chooser.prev') ?>"><?= waizIcon('chevron-l') ?></button>
    <div class="ch-track" id="chooserTrack" data-ch-track>
      <?php foreach ($apps as $i => $app) echo waizChooserCard($app, $i, $active, $n); ?>
    </div>
    <button type="button" class="ch-arrow is-next needs-js" data-ch-next aria-controls="chooserTrack" aria-label="<?= te('chooser.next') ?>"><?= waizIcon('chevron') ?></button>
  </div>
  <?php if ($n > 1): ?>
  <div class="ch-controls needs-js">
    <div class="ch-dots" role="group" aria-label="<?= te('chooser.dots') ?>">
      <?php foreach ($apps as $i => $app): ?>
        <button type="button" class="ch-dot" data-ch-go="<?= (int) $i ?>" aria-controls="chooserTrack" aria-label="<?= e(t('chooser.show', ['name' => (string) $app['name']])) ?>" aria-current="<?= $i === $active ? 'true' : 'false' ?>"><span></span></button>
      <?php endforeach; ?>
    </div>
    <button type="button" class="icon-btn ch-play" data-ch-play data-state="playing" aria-label="<?= te('chooser.pause') ?>"><?= waizIcon('pause', 'i-pause') ?><?= waizIcon('play', 'i-play') ?></button>
  </div>
  <?php endif; ?>
  <p class="sr-only" aria-live="polite" aria-atomic="true" data-ch-status></p>
  <script type="application/json" id="chooserData"><?= json_encode([
      'active' => $active,
      'apps' => array_map('waizChooserAssets', $apps),
      'names' => array_map(static fn($a) => (string) $a['name'], $apps),
      'i18n' => [
          'selected' => t('chooser.selected'), 'preparing' => t('chooser.preparing'), 'loading' => t('chooser.loading'),
          'ready' => t('chooser.ready'), 'fallback' => t('chooser.fallback'), 'pause' => t('chooser.pause'), 'play' => t('chooser.play'),
          'prev' => t('chooser.prev'), 'next' => t('chooser.next'),
      ],
  ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
</div>
<?php
    }
}

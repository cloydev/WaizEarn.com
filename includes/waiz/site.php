<?php
declare(strict_types=1);
/**
 * Waiz Earn — the shared public shell (Crystal Odyssey, 2026-11-04).
 *
 * Every public page renders through waizPageOpen() / waizPageClose(): one
 * head, one header, one footer, one preferences dialog, one mobile menu. The
 * pages themselves only print their own <main> content.
 *
 * Server-rendered by design: navigation, official app links, policies and the
 * empty/error states arrive in HTML. JavaScript (assets/waiz/js/site.js and the
 * modules it imports) only enhances.
 *
 * Needs t()/te() (bootstrap.php or ui.php) and the language globals.
 */

require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/worlds.php';

if (!function_exists('e')) {
    function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('waizHomeHref')) {
    /** The brand link: the official address on the live site, the local root anywhere else. */
    function waizHomeHref(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        return in_array($host, ['waizearn.com', 'www.waizearn.com'], true) ? 'https://waizearn.com/' : waizPublicBase();
    }
}

if (!function_exists('waizOfficialLinks')) {
    /** Community destinations from the footer mapping. One place, so a dead link is fixed once. */
    function waizOfficialLinks(): array
    {
        return [
            'channel' => 'https://t.me/waizearn',
            'support' => 'https://t.me/learnifyapp_bot',
            'email'   => 'contact@waizearn.com',
        ];
    }
}

if (!function_exists('waizPageOpen')) {
    /**
     * Open a page.
     *
     * @param array{
     *   title:string, description:string, canonical?:?string, robots?:string, world?:string,
     *   nav?:string, overlay?:bool, css?:array<int,string>, modules?:array<int,string>,
     *   graph?:array<int,array>, preload?:array<int,string>, head?:string, alternates?:array<string,string>,
     *   og_image?:string, og_type?:string
     * } $o
     */
    function waizPageOpen(array $o): void
    {
        global $waizHtmlLang;
        // Always obtain current HTML and its asset versions after a deployment.
        // This also covers the lightweight information pages without a session.
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');
        }
        $title = (string) $o['title'];
        $desc = (string) $o['description'];
        $canonical = $o['canonical'] ?? null;
        $robots = (string) ($o['robots'] ?? 'index, follow, max-image-preview:large');
        $world = (string) ($o['world'] ?? 'waiz');
        $og = (string) ($o['og_image'] ?? 'https://waizearn.com/images/waiz-logo-256.png');
        $modules = array_values(array_unique(array_merge(['prefs'], (array) ($o['modules'] ?? []))));
        $GLOBALS['waizPageOpts'] = $o;
        ?><!DOCTYPE html>
<html lang="<?= e((string) ($waizHtmlLang ?? 'en')) ?>" data-theme="dark" data-effects="full" data-world="<?= e($world) ?>" data-modules="<?= e(implode(' ', $modules)) ?>">
<head>
<meta charset="UTF-8">
<script>
/* Before first paint: mark JS, then apply saved preferences so nothing flashes.
   Keys and values are the ones the site has always used (see cookies.php).
   Effects default to full again (2026-12-08; they were off from 2026-11-05 while the motes were drawn by the page): the
   attribute above is already "full", so only a saved Reduced or Off changes it. */
(function(r){r.className+=' js';try{var s=localStorage,q=new URLSearchParams(location.search).get('theme');
var m=(q==='light'||q==='dark')?q:(s.getItem('waiz_theme_mode')||s.getItem('waiz_theme')||'dark');
r.setAttribute('data-theme',m==='system'?(matchMedia('(prefers-color-scheme: light)').matches?'light':'dark'):(m==='light'?'light':'dark'));
var p=[['waiz_textsize','data-textsize','default'],['waiz_contrast','data-contrast','normal'],['waiz_motion','data-motion','normal'],['waiz_underline','data-underline','off'],['waiz_effects','data-effects','full']];
for(var i=0;i<p.length;i++){var v=s.getItem(p[i][0]);if(v&&v!==p[i][2])r.setAttribute(p[i][1],v);}
/* A phone that could not keep up with the full scene (shared/waiz-motion.js, kept for a week) starts with the still one. */
if(!s.getItem('waiz_effects')){var w=+s.getItem('wm-weak');if(w&&Date.now()-w<6048e5){if(r.dataset.modules.split(' ').includes('chooser'))r.classList.add('wm-weak');else r.setAttribute('data-effects','off');}}}catch(e){}})(document.documentElement);
</script>
<?= $o['head'] ?? '' ?>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="dark light">
<meta name="theme-color" content="#050914" id="themeColorMeta">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<meta name="robots" content="<?= e($robots) ?>">
<?php if ($canonical): ?><link rel="canonical" href="<?= e((string) $canonical) ?>">
<?php endif; foreach ((array) ($o['alternates'] ?? []) as $hl => $href): ?><link rel="alternate" hreflang="<?= e((string) $hl) ?>" href="<?= e((string) $href) ?>">
<?php endforeach; ?>
<meta property="og:type" content="<?= e((string) ($o['og_type'] ?? 'website')) ?>">
<meta property="og:site_name" content="Waiz Earn">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<?php if ($canonical): ?><meta property="og:url" content="<?= e((string) $canonical) ?>">
<?php endif; ?>
<meta property="og:image" content="<?= e($og) ?>">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="<?= e($title) ?>">
<meta name="twitter:description" content="<?= e($desc) ?>">
<link rel="icon" href="<?= waizAsset('favicon.ico') ?>" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="<?= waizAsset('favicon_io/icon-192.png') ?>">
<link rel="apple-touch-icon" href="<?= waizAsset('apple-touch-icon.png') ?>">
<link rel="manifest" href="<?= waizAsset('manifest.webmanifest') ?>">
<link rel="preload" as="font" type="font/woff2" crossorigin href="<?= e(waizPublicBase()) ?>assets/waiz/fonts/manrope-latin.v1.woff2">
<?php foreach ((array) ($o['preload'] ?? []) as $pl) echo $pl, "\n"; ?>
<link rel="stylesheet" href="<?= waizAsset('assets/waiz/css/site.css') ?>">
<?php foreach ((array) ($o['css'] ?? []) as $css): ?><link rel="stylesheet" href="<?= waizAsset('assets/waiz/css/' . $css . '.css') ?>">
<?php endforeach; ?>
<?php if (!empty($o['graph'])): ?><script type="application/ld+json"><?= waizSearchJson(['@context' => 'https://schema.org', '@graph' => array_values($o['graph'])]) ?></script>
<?php endif; ?>
<?php require_once dirname(__DIR__, 2) . '/shared/waiz-motion.php'; waizMotionHead('waiz', waizPublicBase()); ?>
</head>
<body>
<?php waizMotionIntro('waiz', waizPublicBase(), in_array('chooser', $modules, true)); ?>
<a class="skip-link" href="#main"><?= te('skip') ?></a>
<?php waizHeader((string) ($o['nav'] ?? ''), !empty($o['overlay'])); ?>
<main id="main" tabindex="-1">
<?php
    }
}

if (!function_exists('waizHeader')) {
    function waizHeader(string $nav, bool $overlay): void
    {
        $isHome = basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'index.php';
        $links = waizOfficialLinks();
        $items = [
            'choose' => [$isHome ? '#choose' : './#choose', t('nav.choose')],
            'how'    => ['how-it-works', t('nav.how')],
            'help'   => ['help', t('nav.help')],
        ];
        ?>
<header class="site-header<?= $overlay ? ' is-overlay' : '' ?>" id="siteHeader">
  <div class="hdr-inner">
    <span class="hdr-fx" aria-hidden="true"><span class="hdr-sweep"></span><svg class="hdr-edge" focusable="false" data-hdr-edge><path class="e-glow" pathLength="1000"/><path class="e-core" pathLength="1000"/></svg></span>
    <a class="brand" href="<?= e(waizHomeHref()) ?>">
      <img src="<?= e(waizImg('brand/waiz-128.webp')) ?>" srcset="<?= e(waizImg('brand/waiz-128.webp')) ?> 128w, <?= e(waizImg('brand/waiz-256.webp')) ?> 256w" sizes="52px" width="128" height="79" alt="" decoding="async">
      <span class="brand-name">Waiz Earn</span>
    </a>
    <nav class="hdr-nav" aria-label="<?= te('nav.main') ?>">
      <?php foreach ($items as $key => [$href, $label]): ?>
        <a href="<?= e($href) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="hdr-actions">
      <a class="btn btn-outline hdr-community" href="<?= e($links['channel']) ?>" target="_blank" rel="noopener">
        <?= waizIcon('users') ?><span><?= te('nav.community') ?></span><span class="sr-only"> <?= te('a11y.opens_telegram') ?></span>
      </a>
      <button type="button" class="icon-btn needs-js" data-open-dialog="prefsDialog" aria-haspopup="dialog" aria-label="<?= te('prefs.title') ?>"><?= waizIcon('sliders') ?></button>
      <button type="button" class="icon-btn hdr-menu needs-js" data-open-dialog="menuDialog" aria-haspopup="dialog" aria-expanded="false" aria-controls="menuDialog" aria-label="<?= te('nav.menu') ?>"><?= waizIcon('menu') ?></button>
      <noscript><a class="icon-btn hdr-menu" href="#siteFooter" aria-label="<?= te('nav.menu') ?>"><?= waizIcon('menu') ?></a></noscript>
    </div>
  </div>
</header>
<?php
    }
}

if (!function_exists('waizPageClose')) {
    function waizPageClose(): void
    {
        $o = (array) ($GLOBALS['waizPageOpts'] ?? []);
        ?>
</main>
<?php waizFooter(); waizMenuDialog((string) ($o['nav'] ?? '')); waizPrefsDialog(); ?>
<script type="application/json" id="waizI18n"><?= json_encode([
    'theme_chip' => t('prefs.theme_chip'), 'theme_system' => t('prefs.theme.system'), 'theme_dark' => t('prefs.theme.dark'), 'theme_light' => t('prefs.theme.light'),
    'effects_chip' => t('prefs.effects_chip'), 'effects_full' => t('prefs.effects.full'), 'effects_reduced' => t('prefs.effects.reduced'), 'effects_off' => t('prefs.effects.off'),
    'sound_on' => t('prefs.sound_on'), 'sound_off' => t('prefs.sound_off'), 'reset_done' => t('prefs.reset_done'),
    'effects_forced' => t('prefs.effects_forced'), 'effects_note' => t('prefs.effects_note'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script type="module" src="<?= e(waizPublicBase()) ?>assets/waiz/js/site.js?v=<?= e(waizJsVersion()) ?>"></script>
<?php waizMotionScript(waizPublicBase()); ?>
</body>
</html>
<?php
    }
}

if (!function_exists('waizFooter')) {
    function waizFooter(): void
    {
        global $waizLang, $waizLangs;
        $l = waizOfficialLinks();
        $groups = [
            'foot.product' => [
                ['apps', t('foot.apps')],
                ['how-it-works', t('nav.how')],
                ['promoters/', t('foot.promoters')],
            ],
            'foot.trust' => [
                ['help', t('nav.help')],
                ['payments', t('foot.payments')],
                ['status', t('foot.status')],
                ['about', t('foot.about')],
                ['reviews', t('foot.reviews')],
                ['accessibility', t('foot.accessibility')],
            ],
            'foot.legal' => [
                ['privacy', t('foot.privacy')],
                ['terms', t('foot.terms')],
                ['cookies', t('foot.cookies')],
            ],
            'foot.community' => [
                [$l['channel'], t('help.telegram'), true],
                [$l['support'], t('help.support'), true],
                ['mailto:' . $l['email'], $l['email']],
                ['account-tools', t('foot.account_tools')],
            ],
        ];
        $langs = (array) ($waizLangs ?? []);
        ?>
<footer class="site-footer" id="siteFooter">
  <div class="ft-inner">
    <div class="ft-top">
      <div class="ft-brand">
        <a class="brand" href="<?= e(waizHomeHref()) ?>">
          <img src="<?= e(waizImg('brand/waiz-128.webp')) ?>" width="128" height="79" alt="" loading="lazy" decoding="async">
          <span class="brand-name">Waiz Earn</span>
        </a>
        <p class="ft-tag"><?= te('foot.tagline') ?></p>
        <p class="ft-note"><?= te('foot.separate') ?></p>
      </div>
      <div class="ft-groups">
        <?php foreach ($groups as $key => $links): ?>
          <details class="ft-group" open>
            <summary><?= te($key) ?><?= waizIcon('chevron') ?></summary>
            <ul>
              <?php foreach ($links as $lnk): $ext = !empty($lnk[2]); ?>
                <li><a href="<?= e($lnk[0]) ?>"<?= $ext ? ' target="_blank" rel="noopener"' : '' ?>><?= e($lnk[1]) ?><?php if ($ext): ?><span class="sr-only"> <?= te('a11y.opens_telegram') ?></span><?php endif; ?></a></li>
              <?php endforeach; ?>
            </ul>
          </details>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="ft-dock" aria-label="<?= te('foot.prefs') ?>" role="group">
      <span class="ft-dock-label"><?= te('foot.prefs') ?></span>
      <details class="lang-menu">
        <summary><?= waizIcon('globe') ?><span><?= e((string) ($langs[$waizLang]['label'] ?? 'English')) ?></span><span class="sr-only"> — <?= te('prefs.change_language') ?></span><?= waizIcon('chevron-d') ?></summary>
        <div class="lang-menu-list">
          <?php foreach ($langs as $code => $meta): $qs = $_GET; $qs['lang'] = $code; ?>
            <a href="?<?= e(http_build_query($qs)) ?>" hreflang="<?= e(waizHtmlLang((string) $code)) ?>" lang="<?= e(waizHtmlLang((string) $code)) ?>"<?= $code === $waizLang ? ' aria-current="true"' : '' ?>><?= e((string) $meta['label']) ?><?= $code === $waizLang ? waizIcon('check') : '' ?></a>
          <?php endforeach; ?>
        </div>
      </details>
      <button type="button" class="dock-chip needs-js" data-open-dialog="prefsDialog" data-prefs-focus="theme" data-chip="theme"><?= waizIcon('moon') ?><span><?= te('prefs.theme') ?></span></button>
      <button type="button" class="dock-chip needs-js" data-open-dialog="prefsDialog" data-prefs-focus="access" data-chip="access"><?= waizIcon('access') ?><span><?= te('prefs.access') ?></span></button>
      <a class="dock-chip" href="cookies#choices"><?= waizIcon('lock') ?><span><?= te('foot.choices') ?></span></a>
      <button type="button" class="dock-chip needs-js" data-open-dialog="prefsDialog" data-prefs-focus="effects" data-chip="effects"><?= waizIcon('sparkles') ?><span><?= te('prefs.effects') ?></span></button>
      <button type="button" class="dock-chip needs-js" data-open-dialog="prefsDialog" data-prefs-focus="sound" data-chip="sound"><?= waizIcon('volume-x', 'i-off') ?><?= waizIcon('volume', 'i-on') ?><span><?= te('prefs.sound_off') ?></span></button>
    </div>

    <div class="ft-bottom">
      <span>&copy; <?= e(date('Y')) ?> Waiz Earn. <?= te('foot.rights') ?></span>
      <span><?= te('foot.built') ?></span>
    </div>
  </div>
</footer>
<?php
    }
}

if (!function_exists('waizMenuDialog')) {
    function waizMenuDialog(string $nav): void
    {
        $isHome = basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'index.php';
        $l = waizOfficialLinks();
        $items = [
            'choose'   => [$isHome ? '#choose' : './#choose', t('nav.choose')],
            'apps'     => ['apps', t('foot.apps')],
            'how'      => ['how-it-works', t('nav.how')],
            'help'     => ['help', t('nav.help')],
            'payments' => ['payments', t('foot.payments')],
            'status'   => ['status', t('foot.status')],
            'reviews'  => ['reviews', t('foot.reviews')],
            'about'    => ['about', t('foot.about')],
        ];
        ?>
<dialog class="sheet" id="menuDialog" aria-labelledby="menuTitle">
  <div class="sheet-panel">
    <div class="sheet-head">
      <h2 id="menuTitle"><?= te('nav.menu_title') ?></h2>
      <button type="button" class="icon-btn" data-close-dialog aria-label="<?= te('nav.close_menu') ?>"><?= waizIcon('x') ?></button>
    </div>
    <nav class="menu-nav" aria-label="<?= te('nav.main') ?>">
      <?php foreach ($items as $key => [$href, $label]): ?>
        <a href="<?= e($href) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?> data-menu-link><?= e($label) ?><?= waizIcon('chevron') ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="menu-actions">
      <a class="btn btn-glass btn-block" href="<?= e($l['channel']) ?>" target="_blank" rel="noopener"><?= waizIcon('users') ?><?= te('nav.community') ?><span class="sr-only"> <?= te('a11y.opens_telegram') ?></span></a>
      <button type="button" class="btn btn-outline btn-block" data-open-dialog="prefsDialog"><?= waizIcon('sliders') ?><?= te('prefs.title') ?></button>
    </div>
  </div>
</dialog>
<?php
    }
}

if (!function_exists('waizPrefsDialog')) {
    function waizPrefsDialog(): void
    {
        global $waizLang, $waizLangs;
        $radio = static function (string $name, array $opts): void {
            foreach ($opts as [$value, $label, $icon]) {
                echo '<label><input type="radio" name="' . e($name) . '" value="' . e($value) . '"><span>'
                    . ($icon ? waizIcon($icon) : '') . e($label) . '</span></label>';
            }
        };
        ?>
<dialog class="sheet" id="prefsDialog" aria-labelledby="prefsTitle">
  <div class="sheet-panel">
    <div class="sheet-head">
      <h2 id="prefsTitle"><?= te('prefs.title') ?></h2>
      <button type="button" class="icon-btn" data-close-dialog aria-label="<?= te('prefs.close') ?>"><?= waizIcon('x') ?></button>
    </div>
    <form class="prefs-form" data-prefs-form>
      <section class="prefs-section" id="prefs-theme">
        <fieldset>
          <legend><?= te('prefs.theme') ?></legend>
          <div class="seg"><?php $radio('theme', [['system', t('prefs.theme.system'), 'monitor'], ['dark', t('prefs.theme.dark'), 'moon'], ['light', t('prefs.theme.light'), 'sun']]); ?></div>
        </fieldset>
      </section>
      <section class="prefs-section" id="prefs-language" aria-labelledby="prefsLangH">
        <h3 id="prefsLangH"><?= te('prefs.language') ?></h3>
        <div class="lang-list">
          <?php foreach ((array) $waizLangs as $code => $meta): $qs = $_GET; $qs['lang'] = $code; ?>
            <a href="?<?= e(http_build_query($qs)) ?>" hreflang="<?= e(waizHtmlLang((string) $code)) ?>" lang="<?= e(waizHtmlLang((string) $code)) ?>"<?= $code === $waizLang ? ' aria-current="true"' : '' ?>><?= e((string) $meta['label']) ?><?= $code === $waizLang ? waizIcon('check') : '' ?></a>
          <?php endforeach; ?>
        </div>
        <p class="pref-hint"><?= te('prefs.language_note') ?></p>
      </section>
      <section class="prefs-section" id="prefs-access">
        <fieldset>
          <legend><?= te('prefs.text_size') ?></legend>
          <div class="seg"><?php $radio('textsize', [['default', t('prefs.text.default'), ''], ['large', t('prefs.text.large'), ''], ['larger', t('prefs.text.larger'), '']]); ?></div>
        </fieldset>
        <div style="margin-top:12px">
          <label class="switch"><span><?= te('prefs.contrast') ?></span><input type="checkbox" role="switch" name="contrast"></label>
          <label class="switch"><span><?= te('prefs.motion') ?></span><input type="checkbox" role="switch" name="motion"></label>
          <label class="switch"><span><?= te('prefs.underline') ?></span><input type="checkbox" role="switch" name="underline"></label>
        </div>
      </section>
      <section class="prefs-section" id="prefs-effects">
        <fieldset>
          <legend><?= te('prefs.effects') ?></legend>
          <div class="seg"><?php $radio('effects', [['full', t('prefs.effects.full'), 'sparkles'], ['reduced', t('prefs.effects.reduced'), ''], ['off', t('prefs.effects.off'), '']]); ?></div>
        </fieldset>
        <p class="pref-hint" data-effects-note><?= te('prefs.effects_note') ?></p>
      </section>
      <section class="prefs-section" id="prefs-sound">
        <label class="switch"><span><?= te('prefs.sound') ?></span><input type="checkbox" role="switch" name="sound"></label>
        <p class="pref-hint"><?= te('prefs.sound_note') ?></p>
      </section>
      <section class="prefs-section">
        <button type="button" class="btn btn-outline btn-sm" data-prefs-reset><?= waizIcon('refresh') ?><?= te('prefs.reset') ?></button>
        <p class="pref-hint"><?= te('prefs.stored') ?> <a href="cookies#choices"><?= te('foot.choices') ?></a></p>
        <p class="pref-hint" role="status" aria-live="polite" data-prefs-status></p>
      </section>
    </form>
  </div>
</dialog>
<?php
    }
}

if (!function_exists('waizBreadcrumb')) {
    /** Breadcrumb with a Back control first: a real link home, upgraded to a history step when there is one. */
    function waizBreadcrumb(array $items): void
    {
        ?>
<div class="crumbs">
  <a class="back-link" href="./" data-back><?= waizIcon('chevron-l') ?><?= te('nav.back') ?></a>
  <nav aria-label="<?= te('nav.breadcrumb') ?>">
    <ol>
      <?php foreach ($items as $i => $it): $last = $i === count($items) - 1; ?>
        <li><?php if (!$last && !empty($it[1])): ?><a href="<?= e((string) $it[1]) ?>"><?= e((string) $it[0]) ?></a><?php else: ?><span aria-current="page"><?= e((string) $it[0]) ?></span><?php endif; ?></li>
      <?php endforeach; ?>
    </ol>
  </nav>
</div>
<?php
    }
}

if (!function_exists('waizBreadcrumbGraph')) {
    /** BreadcrumbList matching the visible breadcrumb. */
    function waizBreadcrumbGraph(string $id, array $items): array
    {
        $list = [];
        foreach ($items as $i => $it) {
            $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => (string) $it[0], 'item' => waizSearchUrl((string) ($it[2] ?? ''))];
        }
        return ['@type' => 'BreadcrumbList', '@id' => $id . '#breadcrumb', 'itemListElement' => $list];
    }
}

if (!function_exists('waizPageHero')) {
    /**
     * Subpage hero: breadcrumb, eyebrow, the page's one h1, lede, meta line and actions.
     *
     * @param array{crumbs:array, title:string, eyebrow?:string, lede?:string, lede_html?:string, meta?:array, actions?:string} $o
     */
    function waizPageHero(array $o): void
    {
        ?>
<section class="page-hero" aria-labelledby="pageTitle">
  <div class="aurora-line" aria-hidden="true"></div>
  <div class="container page-hero-in">
    <?php waizBreadcrumb($o['crumbs']); ?>
    <?php if (!empty($o['eyebrow'])): ?><p class="eyebrow"><?= e((string) $o['eyebrow']) ?></p><?php endif; ?>
    <h1 id="pageTitle"><?= e((string) $o['title']) ?></h1>
    <?php if (!empty($o['lede_html'])): ?><p class="lede"><?= $o['lede_html'] ?></p><?php elseif (!empty($o['lede'])): ?><p class="lede"><?= e((string) $o['lede']) ?></p><?php endif; ?>
    <?php if (!empty($o['meta'])): ?>
      <p class="page-meta"><?php foreach ($o['meta'] as [$icon, $text]): ?><span><?= waizIcon((string) $icon) ?><?= e((string) $text) ?></span><?php endforeach; ?></p>
    <?php endif; ?>
    <?php if (!empty($o['actions'])): ?><div class="actions"><?= $o['actions'] ?></div><?php endif; ?>
  </div>
</section>
<?php
    }
}

if (!function_exists('waizDocToc')) {
    /** Table of contents for a long page: a disclosure on phones, a sticky list on desktop. */
    function waizDocToc(array $sections): void
    {
        ?>
<aside class="doc-toc">
  <details open data-toc>
    <summary><?= te('doc.toc') ?><?= waizIcon('chevron') ?></summary>
    <nav aria-label="<?= te('doc.toc') ?>">
      <ol>
        <?php foreach ($sections as $id => $label): ?><li><a href="#<?= e((string) $id) ?>"><?= e((string) $label) ?></a></li><?php endforeach; ?>
      </ol>
    </nav>
  </details>
</aside>
<?php
    }
}

if (!function_exists('waizSecHead')) {
    /** Numbered document section heading. */
    function waizSecHead(int $n, string $title): string
    {
        return '<h2><span class="n">' . sprintf('%02d', $n) . '</span>' . e($title) . '</h2>';
    }
}

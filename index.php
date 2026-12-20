<?php
/**
 * Waiz Earn — public homepage (Crystal Odyssey, 2026-11-04).
 *
 * The principal action is choosing one of the Telegram apps. Order on the page:
 * header → heading → app chooser → controls → community → resource links →
 * how it works → reviews preview → footer.
 *
 *   includes/waiz/backend.php   the unchanged POST contract (sign-in, merge, reviews)
 *   includes/waiz/apps.php      the ONLY app list (wh_apps) and the official links
 *   includes/waiz/worlds.php    artwork and lights per app
 *   includes/waiz/chooser.php   the chooser markup
 *   includes/waiz/site.php      the shared shell
 *
 * No income claims, payout tickers, activity counters or invented reviews: the
 * review preview shows real published reviews, an honest empty state, or an
 * honest error.
 */

require_once __DIR__ . '/includes/waiz/seo.php';
waizSearchHeaders(false); // Early exits (actions/errors) are never search documents.
require __DIR__ . '/includes/waiz/bootstrap.php';
require_once __DIR__ . '/includes/waiz/chooser.php';
require_once __DIR__ . '/shared/reviews.php';

/**
 * Set by includes/waiz/bootstrap.php.
 * @var array<int,array<string,mixed>> $waizApps
 * @var string $waizLang
 * @var array<string,array<string,mixed>> $waizLangs
 */
global $waizApps, $waizLang, $waizLangs;

/* The chooser: every app the registry shows, in registry order; start on the first one that can open. */
$chooserApps = array_values($waizApps);
$activeIdx = 0;
foreach ($chooserApps as $i => $a) { if (!empty($a['openable'])) { $activeIdx = $i; break; } }
// Preview a specific world without changing its launch status.
if (is_string($_GET['app'] ?? null)) {
    $requestedIndex = array_search(strtolower(trim($_GET['app'])), array_column($chooserApps, 'slug'), true);
    if ($requestedIndex !== false) $activeIdx = $requestedIndex;
}
$activeApp = $chooserApps[$activeIdx] ?? null;
$world = $activeApp && waizWorld((string) $activeApp['slug']) ? (string) $activeApp['slug'] : 'waiz';

/* Reviews preview: real records, an honest empty state, or an honest error — never a fallback. */
$rv = ['ok' => false, 'count' => 0, 'average' => null];
$rvList = [];
try {
    $rvDb = getDB();
    $rv = waizReviewsSummary($rvDb);
    // The slideshow: recent 5-star reviews, labelled as a selection, next to the true average and a link to every review.
    if (!empty($rv['ok']) && (int) $rv['count'] > 0) $rvList = waizReviewsList($rvDb, '5', 12);
} catch (Throwable $e) {
    error_log('home reviews: ' . $e->getMessage());
}

/* Search metadata: facts only, matching the visible page. No review stars on our own reviews. */
$home = waizSearchUrl();
$canonical = $home . ($waizLang !== 'english' && isset($_GET['lang']) ? '?lang=' . rawurlencode($waizLang) : '');
$alternates = [];
foreach ($waizLangs as $code => $meta) $alternates[waizHtmlLang((string) $code)] = $home . ($code === 'english' ? '' : '?lang=' . rawurlencode((string) $code));
$alternates['x-default'] = $home;
$catalog = waizSearchCatalog();
$listItems = [];
foreach (waizSearchApps($waizApps) as $a) {
    $slug = (string) $a['slug'];
    $listItems[] = ['@type' => 'ListItem', 'position' => count($listItems) + 1, 'item' => [
        '@type' => 'SoftwareApplication', '@id' => waizSearchUrl(waizSearchAppPath($slug)) . '#app', 'name' => (string) $a['name'],
        'applicationCategory' => $catalog[$slug]['category'], 'operatingSystem' => 'Telegram',
        'description' => $catalog[$slug]['summary'], 'url' => waizSearchUrl(waizSearchAppPath($slug)),
    ]];
}
$title = t('home.title');
$description = t('home.description');
waizSearchHeaders();

waizPageOpen([
    'title' => $title,
    'description' => $description,
    'canonical' => $canonical,
    'robots' => 'index, follow, max-image-preview:large, max-snippet:-1',
    'world' => $world,
    'nav' => 'choose',
    'overlay' => true,
    'css' => ['home', 'worlds'],
    'preload' => [
        '<link rel="preload" as="font" type="font/woff2" crossorigin href="' . e(waizPublicBase()) . 'assets/waiz/fonts/inter-latin.v1.woff2">',
        ...($world !== 'waiz' ? [
            '<link rel="preload" as="image" media="(orientation: portrait) and (max-width: 480px)" href="' . e(waizImg("scenes/$world-m600.webp")) . '" fetchpriority="high">',
            '<link rel="preload" as="image" media="(orientation: portrait) and (min-width: 480.01px)" imagesrcset="' . e(waizImg("scenes/$world-m600.webp")) . ' 600w, ' . e(waizImg("scenes/$world-m900.webp")) . ' 900w" imagesizes="100vw" fetchpriority="high">',
            '<link rel="preload" as="image" media="(orientation: landscape)" imagesrcset="' . e(waizImg("scenes/$world-1280.webp")) . ' 1280w, ' . e(waizImg("scenes/$world-1920.webp")) . ' 1920w" imagesizes="(min-width: 1500px) 100vw, 88vw" fetchpriority="high">',
            '<link rel="preload" as="image" media="(max-width: 480px)" href="' . e(waizImg("cards/$world-tall-448.webp")) . '" fetchpriority="high">',
            '<link rel="preload" as="image" media="(min-width: 480.01px) and (max-width: 1023.98px)" imagesrcset="' . e(waizImg("cards/$world-tall-448.webp")) . ' 448w, ' . e(waizImg("cards/$world-tall-672.webp")) . ' 672w" imagesizes="min(78vw, 340px)" fetchpriority="high">',
            '<link rel="preload" as="image" media="(min-width: 1024px)" imagesrcset="' . e(waizImg("cards/$world-wide-768.webp")) . ' 768w, ' . e(waizImg("cards/$world-wide-1280.webp")) . ' 1280w" imagesizes="(min-width: 1024px) min(50vw, 760px), 1px" fetchpriority="high">',
        ] : []),
        '<link rel="modulepreload" href="' . e(waizPublicBase()) . 'assets/waiz/js/site.js?v=' . e(waizJsVersion()) . '">',
        '<link rel="modulepreload" href="' . e(waizPublicBase()) . 'assets/waiz/js/chooser.js?v=' . e(waizJsVersion()) . '">',
        '<script defer src="' . waizAsset('assets/waiz/js/worlds.js') . '"></script>',
    ],
    'modules' => ['chooser', 'effects', 'sound', 'rvslides'],
    'alternates' => $alternates,
    /* Telegram Mini App users must never land on the marketing site: launch params
       (tgWebApp*) arrive in the hash or query — bounce straight into the hub. */
    'head' => "<script>(function(){try{if(/(^|[#&?])tgWebApp/.test((location.hash||'')+(location.search||'')))location.replace('app/'+(location.search||'')+(location.hash||''));}catch(e){}})();</script>",
    'graph' => [
        ['@type' => 'Organization', '@id' => $home . '#organization', 'name' => 'Waiz Earn', 'alternateName' => 'WaizEarn', 'url' => $home,
         'logo' => waizSearchUrl('images/waiz-logo-256.png'), 'email' => 'contact@waizearn.com', 'sameAs' => ['https://t.me/waizearn']],
        ['@type' => 'WebSite', '@id' => $home . '#website', 'name' => 'Waiz Earn', 'alternateName' => 'WaizEarn', 'url' => $home,
         'publisher' => ['@id' => $home . '#organization'], 'inLanguage' => waizHtmlLang($waizLang)],
        ['@type' => 'WebPage', '@id' => $canonical . '#webpage', 'url' => $canonical, 'name' => $title, 'description' => $description,
         'inLanguage' => waizHtmlLang($waizLang), 'isPartOf' => ['@id' => $home . '#website'], 'about' => ['@id' => $home . '#organization']],
        ['@type' => 'ItemList', '@id' => $canonical . '#apps', 'name' => 'Waiz Earn apps', 'itemListElement' => $listItems],
    ],
]);
?>
<section class="hero scope-dark" id="choose" aria-labelledby="heroTitle" tabindex="-1">
  <div class="scene" aria-hidden="true" data-scene data-world="<?= e($world) ?>">
    <div class="scene-base"></div>
    <div class="scene-layers" data-scene-layers><?= $activeApp ? waizChooserScene($activeApp) : '' ?></div>
    <div class="scene-shade"></div>
  </div>

  <div class="hero-inner">
    <div class="hero-copy">
      <h1 id="heroTitle"><span class="h-l1"><?= te('hero.title_1') ?></span> <span class="h-l2" data-world="<?= e($world) ?>"><?= te('hero.title_2') ?></span></h1>
      <p class="hero-sub"><?= te('hero.sub') ?></p>
    </div>

    <?php if ($chooserApps): waizRenderChooser($chooserApps, $activeIdx); else: ?>
      <div class="status-msg is-warn" style="max-width:560px;margin:32px auto 0"><?= waizIcon('alert') ?><p><?= te('apps.missing_lede') ?></p></div>
    <?php endif; ?>

    <div class="hero-actions">
      <a class="pill-community" data-world="<?= e($world) ?>" href="<?= e(waizOfficialLinks()['channel']) ?>" target="_blank" rel="noopener">
        <?= waizIcon('users') ?><span><?= te('nav.community') ?></span><?= waizIcon('chevron', 'go') ?><span class="sr-only"> <?= te('a11y.opens_telegram') ?></span>
      </a>
      <p class="hero-note"><?= te('hero.note') ?> <a href="payments#s3"><?= te('hero.note_link') ?></a></p>
    </div>

    <nav class="resources" aria-label="<?= te('res.label') ?>">
      <ul>
        <li><a class="res-link" href="payments#transparency"><span class="res-ic"><?= waizIcon('file-text') ?></span><span class="res-tx"><b><?= te('res.payments') ?></b><small><?= te('res.payments_sub') ?></small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
        <li><a class="res-link" href="payments#s3"><span class="res-ic"><?= waizIcon('shield') ?></span><span class="res-tx"><b><?= te('res.rules') ?></b><small><?= te('res.rules_sub') ?></small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
        <li><a class="res-link" href="help"><span class="res-ic"><?= waizIcon('life-buoy') ?></span><span class="res-tx"><b><?= te('res.help') ?></b><small><?= te('res.help_sub') ?></small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
      </ul>
    </nav>
  </div>
</section>

<section class="home-section container" id="how" aria-labelledby="howTitle">
  <div class="section-head reveal">
    <p class="eyebrow"><?= te('home.how.eyebrow') ?></p>
    <h2 id="howTitle"><?= te('home.how.title') ?></h2>
    <p class="lede"><?= te('home.how.lede') ?></p>
  </div>
  <ol class="steps is-row reveal-steps">
    <li class="reveal" style="--i:0"><h3><?= te('home.how.1') ?></h3><p><?= te('home.how.1_sub') ?></p></li>
    <li class="reveal" style="--i:1"><h3><?= te('home.how.2') ?></h3><p><?= te('home.how.2_sub') ?></p></li>
    <li class="reveal" style="--i:2"><h3><?= te('home.how.3') ?></h3><p><?= te('home.how.3_sub') ?></p></li>
  </ol>
  <p class="reveal"><a class="link-arrow" href="how-it-works"><?= te('home.how.more') ?><?= waizIcon('chevron') ?></a></p>
</section>

<section class="home-section container" id="reviews" aria-labelledby="rvTitle">
  <div class="section-head reveal">
    <p class="eyebrow"><?= te('home.rv.eyebrow') ?></p>
    <h2 id="rvTitle"><?= te('home.rv.title') ?></h2>
  </div>
  <div class="panel rv-preview reveal">
    <div>
      <?php if (empty($rv['ok'])): ?>
        <h3><?= te('home.rv.error') ?></h3>
        <p><?= te('home.rv.error_body') ?></p>
      <?php elseif ((int) $rv['count'] === 0): ?>
        <h3><?= te('home.rv.none') ?></h3>
        <p><?= te('home.rv.none_body') ?></p>
      <?php else: ?>
        <h3><span class="stars" aria-hidden="true"><?= str_repeat('★', (int) round((float) $rv['average'])) . str_repeat('☆', 5 - (int) round((float) $rv['average'])) ?></span> <?= e(number_format((float) $rv['average'], 1)) ?></h3>
        <p><?= e(t('home.rv.summary', ['avg' => number_format((float) $rv['average'], 1), 'count' => number_format((int) $rv['count'])])) ?></p>
      <?php endif; ?>
    </div>
    <div class="form-actions">
      <a class="btn btn-accent" href="reviews"><?= te('home.rv.read') ?></a>
      <a class="btn btn-outline" href="reviews#write"><?= te('home.rv.write') ?></a>
    </div>
  </div>
  <?php if ($rvList): $rvN = count($rvList); ?>
    <div class="rv-show reveal" data-rv-show role="region" aria-roledescription="carousel" aria-label="<?= te('home.rv.five') ?>">
      <div class="rv-show-head">
        <h3 class="rv-show-title"><span class="stars" aria-hidden="true">★★★★★</span> <?= te('home.rv.five') ?></h3>
        <?php if ($rvN > 1): ?>
        <div class="rv-show-ctl needs-js">
          <button type="button" class="icon-btn" data-rv-prev aria-controls="rvTrack" aria-label="<?= te('home.rv.prev') ?>"><?= waizIcon('chevron-l') ?></button>
          <button type="button" class="icon-btn" data-rv-play data-state="playing" aria-label="<?= te('home.rv.pause') ?>" data-label-pause="<?= te('home.rv.pause') ?>" data-label-play="<?= te('home.rv.play') ?>"><?= waizIcon('pause', 'i-pause') ?><?= waizIcon('play', 'i-play') ?></button>
          <button type="button" class="icon-btn" data-rv-next aria-controls="rvTrack" aria-label="<?= te('home.rv.next') ?>"><?= waizIcon('chevron') ?></button>
        </div>
        <?php endif; ?>
      </div>
      <ul class="rv-track" id="rvTrack" role="list" tabindex="0" aria-label="<?= te('home.rv.five') ?>">
        <?php foreach ($rvList as $i => $r): ?>
          <li class="rv-slide" role="group" aria-roledescription="slide" aria-label="<?= e(t('home.rv.slide', ['n' => (string) ($i + 1), 'total' => (string) $rvN])) ?>">
            <span class="rv-slide-glow" aria-hidden="true"></span>
            <span class="stars" role="img" aria-label="<?= (int) $r['stars'] ?> / 5"><?= str_repeat('★', (int) $r['stars']) . str_repeat('☆', 5 - (int) $r['stars']) ?></span>
            <?php if ($r['title'] !== ''): ?><h4><?= e($r['title']) ?></h4><?php endif; ?>
            <?php if ($r['body'] !== ''): ?><p class="rv-slide-body"><?= e(mb_strimwidth($r['body'], 0, 240, '…')) ?></p><?php endif; ?>
            <p class="rv-meta">
              <span class="rv-who"><span class="rv-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($r['name'], 0, 1))) ?></span><?= e($r['name']) ?></span>
              <?php if (!empty($r['app'])): ?><span class="rv-app"><?= e($r['app']) ?></span><?php endif; ?>
              <?php if (in_array('Points back', $r['labels'], true)): ?><span class="rv-label" title="<?= e(waizReviewLabelsLegend()['Points back'] ?? '') ?>"><?= te('home.rv.points_back') ?></span><?php endif; ?>
              <span><?= e($r['date']) ?></span>
            </p>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($rvN > 1): ?><div class="rv-dots needs-js" aria-hidden="true"><?php for ($d = 0; $d < $rvN; $d++): ?><i<?= $d === 0 ? ' class="on"' : '' ?>></i><?php endfor; ?></div><?php endif; ?>
      <p class="rv-show-note"><?= te('home.rv.five_note') ?> <a href="reviews"><?= te('home.rv.read') ?></a></p>
    </div>
  <?php endif; ?>
</section>
<?php waizPageClose();

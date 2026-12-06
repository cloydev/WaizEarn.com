<?php
/**
 * Waiz Earn — app directory and app pages (apps.php, apps.php?app=<slug>).
 *
 * Availability and official launch links come from the registry (wh_apps via
 * waizPublicApps); descriptions from the vetted catalog in seo.php; rules at a
 * glance from shared/payout-rules.php, which reads what each app enforces.
 * Gameplay stays inside the Telegram apps. The ?app= spelling is preserved.
 */
require_once __DIR__ . '/includes/waiz/seo.php';
waizSearchHeaders(false);
require __DIR__ . '/includes/waiz/bootstrap.php';

/** @var array<int,array<string,mixed>> $waizApps */
global $waizApps;

$catalog = waizSearchCatalog();
$publicApps = waizSearchApps($waizApps);
$slug = is_string($_GET['app'] ?? null) ? strtolower(trim((string) $_GET['app'])) : '';
$app = null;
foreach ($publicApps as $candidate) if ($candidate['slug'] === $slug) $app = $candidate;
$missing = isset($_GET['app']) && !$app;
if ($missing) http_response_code(404);
waizSearchHeaders(!$missing);

$canonical = waizSearchUrl($app ? waizSearchAppPath($slug) : 'apps.php');
$crumbs = [['Waiz Earn', './', ''], [t('foot.apps'), 'apps', 'apps.php']];
if ($app) $crumbs[] = [(string) $app['name'], null, waizSearchAppPath($slug)];

$graph = [];
if (!$missing) {
    $graph[] = ['@type' => $app ? 'WebPage' : 'CollectionPage', '@id' => $canonical . '#webpage', 'url' => $canonical,
        'name' => $app ? $app['name'] . ' | Waiz Earn' : 'Waiz Earn apps', 'inLanguage' => 'en',
        'isPartOf' => ['@id' => waizSearchUrl() . '#website'], 'breadcrumb' => ['@id' => $canonical . '#breadcrumb']];
    $graph[] = waizBreadcrumbGraph($canonical, $crumbs);
    if ($app) {
        $sw = ['@type' => 'SoftwareApplication', '@id' => $canonical . '#app', 'name' => (string) $app['name'], 'url' => $canonical,
            'description' => $catalog[$slug]['summary'], 'operatingSystem' => 'Telegram', 'applicationCategory' => $catalog[$slug]['category'],
            'publisher' => ['@id' => waizSearchUrl() . '#organization']];
        if ($app['openable']) $sw['installUrl'] = (string) $app['url'];
        $graph[] = $sw;
    }
}

$rules = null;
if ($app) {
    try {
        require_once __DIR__ . '/shared/payout-rules.php';
        $rules = waizPayoutRules($slug);
        if (empty($rules['launched'])) $rules = null;
    } catch (Throwable $e) { error_log('apps.php rules: ' . $e->getMessage()); $rules = null; }
}

$title = $missing ? t('apps.missing_title') . ' | Waiz Earn' : ($app ? $app['name'] . ' — ' . waizAppSub($app) . ' | Waiz Earn' : 'Waiz Earn apps | Telegram apps for quizzes, music and games');
$desc = $app ? $catalog[$slug]['summary'] : 'Explore the official Waiz Earn apps on Telegram: Learnify, Hearnify and Pald Earn. Check availability, rules and the official links.';

waizPageOpen([
    'title' => $title,
    'description' => $desc,
    'canonical' => $missing ? null : $canonical,
    'robots' => $missing ? 'noindex, follow' : 'index, follow, max-image-preview:large',
    'world' => $app && waizWorld($slug) ? $slug : 'waiz',
    'nav' => 'choose',
    'css' => ['pages'],
    'graph' => $graph,
]);

/** One directory tile. */
$tile = static function (array $a) use ($catalog): string {
    $s = (string) $a['slug'];
    $world = waizWorld($s);
    [$cls, $label] = waizAppStatusLabel($a);
    $art = $world
        ? '<img src="' . e(waizImg("art/$s-portal-480.webp")) . '" srcset="' . e(waizImg("art/$s-portal-480.webp")) . ' 480w, ' . e(waizImg("art/$s-portal-960.webp")) . ' 960w" sizes="(min-width: 800px) 33vw, 100vw" width="960" height="960" alt="" loading="lazy" decoding="async">'
        : '<span></span>';
    $open = $a['openable']
        ? '<a class="btn btn-cta btn-sm btn-tg" href="' . e((string) $a['url']) . '" target="_blank" rel="noopener"><span class="tg-ring" aria-hidden="true"></span>' . waizIcon('send') . e(t('chooser.open')) . '<span class="sr-only"> ' . te('a11y.opens_telegram') . '</span></a>'
        : '';
    return '<article class="app-tile" data-app="' . e($s) . '" style="--w-base:' . e($world['base'] ?? '#071526') . ';--acc-rgb:' . e(waizHexRgb($world['acc'] ?? '#8FE3F2')) . '">'
        . '<div class="app-tile-art scope-dark">' . $art . waizLogoTag($a, 'app-tile-logo', '120px', '', 'lazy') . '</div>'
        . '<div class="app-tile-body"><span class="badge ' . e($cls) . '"><span class="dot"></span>' . e($label) . '</span>'
        . '<h2><a href="' . e(waizSearchAppPath($s)) . '">' . e((string) $a['name']) . '</a></h2>'
        . '<p><strong>' . e(waizAppSub($a)) . '.</strong> ' . e($catalog[$s]['summary'] ?? (string) $a['tagline']) . '</p>'
        . '<div class="app-tile-actions">' . $open . '<a class="btn btn-outline btn-sm" href="' . e(waizSearchAppPath($s)) . '">' . e(t('apps.details')) . '<span class="sr-only"> — ' . e((string) $a['name']) . '</span></a></div>'
        . '</div></article>';
};

if (!$app): ?>
<?php waizPageHero([
    'crumbs' => $missing ? [['Waiz Earn', './'], [t('foot.apps'), 'apps'], [$slug !== '' ? $slug : '?', null]] : [['Waiz Earn', './'], [t('foot.apps'), null]],
    'eyebrow' => t('foot.product'),
    'title' => $missing ? t('apps.missing_title') : t('apps.title'),
    'lede' => $missing ? t('apps.missing_lede') : t('apps.lede'),
]); ?>
<div class="container page-body">
  <?php if (!$publicApps): ?>
    <div class="status-msg is-warn"><?= waizIcon('alert') ?><p><?= te('apps.missing_lede') ?></p></div>
  <?php else: ?>
    <div class="app-tiles">
      <?php foreach ($publicApps as $a) echo $tile($a); ?>
    </div>
  <?php endif; ?>
  <div class="callout reveal" style="margin-top:32px"><?= waizIcon('info') ?><p><strong><?= te('apps.separate') ?></strong> <a href="payments#s3"><?= te('apps.rules_link') ?></a>.</p></div>
</div>
<?php else:
    $world = waizWorld($slug);
    [$cls, $label] = waizAppStatusLabel($app);
    $until = waizAppUntil($app);
    $maint = (array) ($app['maintenance'] ?? []);
    $cta = $app['openable']
        ? '<a class="btn btn-cta btn-tg" href="' . e((string) $app['url']) . '" target="_blank" rel="noopener"><span class="tg-ring" aria-hidden="true"></span>' . waizIcon('send') . e(t('chooser.open')) . '<span class="sr-only"> ' . te('a11y.opens_telegram') . '</span></a>'
        : '<span class="badge ' . e($cls) . '"><span class="dot"></span>' . e($label) . '</span>';
    $cta .= '<a class="btn btn-outline" href="payments#s3">' . waizIcon('shield') . e(t('hero.note_link')) . '</a>';
    if (in_array($slug, ['learnify', 'hearnify', 'paldearn'], true)) {
        // The app's own website (2026-11-14). Its address is the label, so it reads the same in every language.
        $cta .= '<a class="btn btn-outline" href="https://' . e($slug) . '.waizearn.com/">' . waizIcon('globe') . e($slug . '.waizearn.com') . '</a>';
    }
?>
<section class="page-hero app-hero" aria-labelledby="pageTitle">
  <div class="aurora-line" aria-hidden="true"></div>
  <div class="container app-hero-grid">
    <div>
      <?php waizBreadcrumb([['Waiz Earn', './'], [t('foot.apps'), 'apps'], [(string) $app['name'], null]]); ?>
      <p class="eyebrow"><span class="badge <?= e($cls) ?>"><span class="dot"></span><?= e($label) ?></span></p>
      <h1 id="pageTitle"><?= e((string) $app['name']) ?></h1>
      <p class="app-hero-sub"><?= e(waizAppSub($app)) ?></p>
      <p class="lede"><?= e($catalog[$slug]['intro']) ?></p>
      <div class="actions"><?= $cta ?></div>
      <?php if ($until): ?><p class="page-meta"><span><?= waizIcon('clock') ?><span data-waiz-countdown="<?= (int) $until ?>" data-waiz-countdown-prefix="<?= te('chooser.back_in') ?>"><?= te('chooser.back_in') ?></span></span></p><?php endif; ?>
    </div>
    <?php if ($world): ?>
    <figure class="app-feature scope-dark" aria-hidden="true">
      <div class="af-frame">
        <img class="af-art" src="<?= e(waizImg("cards/$slug-tall-448.webp")) ?>" srcset="<?= e(waizImg("cards/$slug-tall-448.webp")) ?> 448w, <?= e(waizImg("cards/$slug-tall-672.webp")) ?> 672w" sizes="(min-width: 900px) 340px, 70vw" width="672" height="848" alt="" decoding="async" fetchpriority="high">
        <svg class="af-portal" viewBox="0 0 672 848"><path class="portal-line glow" pathLength="1000" d="M178 462V244A156 156 0 0 1 490 244V462"/><path class="portal-line core" pathLength="1000" d="M178 462V244A156 156 0 0 1 490 244V462"/></svg>
        <?= waizLogoTag($app, 'af-logo', '150px', '', 'eager') ?>
      </div>
    </figure>
    <?php endif; ?>
  </div>
</section>

<div class="container page-body">
  <section class="section" aria-labelledby="whatTitle">
    <div class="section-head reveal"><p class="eyebrow">01</p><h2 id="whatTitle"><?= te('apps.what') ?></h2></div>
    <?php if ($world): ?>
      <ul class="icon-grid reveal" role="list">
        <?php foreach ($world['icons'] as [$icon, $k, $sub]): ?>
          <li><img src="<?= e(waizImg("icons/$icon.webp")) ?>" width="48" height="48" alt="" loading="lazy" decoding="async"><span><b><?= te($k) ?></b><small><?= te($sub) ?></small></span></li>
        <?php endforeach; ?>
      </ul>
      <p class="small muted" style="margin-top:12px"><?= te('apps.icons_note') ?></p>
    <?php endif; ?>
    <div class="panel reveal" style="margin-top:20px">
      <ul>
        <?php foreach ($catalog[$slug]['features'] as $f): ?><li><?= e($f) ?></li><?php endforeach; ?>
      </ul>
    </div>
  </section>

  <section class="section" aria-labelledby="startTitle">
    <div class="section-head reveal"><p class="eyebrow">02</p><h2 id="startTitle"><?= te('apps.start') ?></h2></div>
    <ol class="steps is-row reveal-steps">
      <li class="reveal" style="--i:0"><h3><?= te('apps.official') ?></h3><p><?= te('apps.start_1') ?></p></li>
      <li class="reveal" style="--i:1"><h3>Telegram</h3><p><?= e(t('apps.start_2', ['name' => (string) $app['name']])) ?></p></li>
      <li class="reveal" style="--i:2"><h3><?= te('home.how.2') ?></h3><p><?= te('apps.start_3') ?></p></li>
    </ol>
  </section>

  <section class="section" aria-labelledby="rulesTitle">
    <div class="section-head reveal"><p class="eyebrow">03</p><h2 id="rulesTitle"><?= te('apps.rules') ?></h2><p class="lede"><?= e(t('apps.rules_lede', ['name' => (string) $app['name']])) ?></p></div>
    <div class="panel reveal">
      <?php if (!$rules): ?>
        <div class="status-msg is-warn"><?= waizIcon('alert') ?><p><?= te('apps.rules_none') ?></p></div>
      <?php else: ?>
        <dl class="kv">
          <div><dt><?= te('apps.collect') ?></dt><dd><?php foreach ($rules['units'] as $u): ?><p><strong><?= e($u['name']) ?>:</strong> <?= e(waizRuleShort((string) $u['what'])) ?></p><?php endforeach; ?></dd></div>
          <div><dt><?= te('apps.min') ?></dt><dd><?= e((string) $rules['minimum']) ?></dd></div>
          <div><dt><?= te('apps.fees') ?></dt><dd><?= e((string) $rules['fees']) ?></dd></div>
          <div><dt><?= te('apps.methods') ?></dt><dd><?= e(implode(', ', (array) $rules['methods'])) ?> — <?= e((string) $rules['regions']) ?></dd></div>
          <div><dt><?= te('apps.time') ?></dt><dd><?= e((string) $rules['target']) ?></dd></div>
        </dl>
        <p style="margin-top:16px"><a class="link-arrow" href="payments#s3"><?= e(t('apps.rules_full', ['name' => (string) $app['name']])) ?><?= waizIcon('chevron') ?></a></p>
      <?php endif; ?>
    </div>
  </section>

  <section class="section" aria-labelledby="availTitle">
    <div class="section-head reveal"><p class="eyebrow">04</p><h2 id="availTitle"><?= te('apps.availability') ?></h2></div>
    <div class="status-msg reveal <?= $app['status'] === 'active' ? 'is-ok' : 'is-warn' ?>">
      <?= waizIcon($app['status'] === 'active' ? 'check' : 'clock') ?>
      <div>
        <p><strong><?= e(t($app['status'] === 'active' ? 'apps.avail_open' : ($app['status'] === 'maintenance' ? 'apps.avail_maint' : 'apps.avail_soon'), ['name' => (string) $app['name']])) ?></strong></p>
        <?php if (($maint['message'] ?? '') !== '' && $app['status'] === 'maintenance'): ?><p><?= e((string) $maint['message']) ?></p><?php endif; ?>
        <p><a href="status"><?= te('chooser.status_link') ?></a> · <a href="help"><?= te('nav.help') ?></a></p>
      </div>
    </div>
    <p class="small muted" style="margin-top:16px"><?= te('apps.separate') ?> Rewards are not guaranteed income.</p>
  </section>
</div>
<?php endif;
waizPageClose();

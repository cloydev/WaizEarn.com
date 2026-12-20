<?php
/**
 * Orbit Command — the @waizearn_bot hub screen (2026-11-04, waiz-orbit-command/prompt.md).
 *
 * Included by app/index.php after it has built the payload; every figure, link and name below comes from that
 * payload (see app/lib/orbit.php for the source of each). Order: header → hero → three-app tabs → selected-app
 * card → platform payouts → weekly earners → Community / Creators / Help dock. The page renders complete
 * before JavaScript runs; orbit.js adds the tab transitions, the Telegram bridge and the sheets.
 *
 * @var array $payload  @var array $apps  @var array $earners  @var array $buttons  @var array $ticker
 * @var array $settings @var ?array $me   @var ?array $avatar  @var bool $demo     @var bool $preview
 */
$os        = $hubDesign ?? whOrbitSettings($preview ? $_GET : []);
$orbitApps = whOrbitApps($apps, $os);
$extraApps = whOrbitExtraApps($apps);
// Deep link (?app=) first, then the player's last choice (a non-sensitive cookie set by orbit.js), then the dashboard default.
$selected  = whOrbitInitial($orbitApps, $os, (string) ($_GET['app'] ?? $_COOKIE['oc_app'] ?? ''));
$sel       = null;
foreach ($orbitApps as $oa) if ($oa['id'] === $selected) $sel = $oa;
$payouts   = $os['orbit_show_payouts'] === '1' ? whOrbitPayouts() : false;
/* Promo lines (Dashboard → Mini App Hub → Ticker), minus any that only repeat the all-time payout figure shown in the strip. */
$ticker = [];
foreach (whTickerItems() as $item) {
    if ($payouts && (str_contains($item['template'], '{paid_total}') || str_contains($item['template'], '{withdrawn_total}'))) continue;
    $vars = ['{app}' => 'Waiz Earn', '{local}' => ''];
    foreach ($item['figures'] as $tok => $peso) $vars[$tok] = whMoneyLocal($peso);
    $text = trim(preg_replace('/\s{2,}/', ' ', strtr($item['template'], $vars)) ?? '');
    if ($text !== '') $ticker[] = ['text' => $text];
}
$community = $buttons[0] ?? ['label' => 'Community', 'url' => 'https://t.me/waizearn', 'type' => 'telegram', 'icon' => 'send', 'variant' => 'primary'];
$moreButtons = array_slice($buttons, 1);
$creatorsUrl = $demo ? '../promoters/app/?demo=1' : $os['orbit_creators_url'];
$helpUrl     = $os['orbit_help_url'];
$linkType    = static fn(string $u): string => preg_match('#^https://(t\.me|telegram\.me)/#i', $u) ? 'telegram' : 'web';
$money       = static fn(array $r): string => (string) ($r['peso'] ?? '');
$fontBase    = rtrim(dirname(rtrim(WH_BASE_PATH, '/')), '/\\') . '/assets/waiz/fonts/';
$cssV        = (int) @filemtime(dirname(__DIR__) . '/assets/css/orbit.css');
$jsV         = (int) @filemtime(dirname(__DIR__) . '/assets/js/orbit.js');
$worldAsset  = static function (string $rel): string {
    $path = '/assets/waiz/' . $rel;
    return whEsc(rtrim(dirname(rtrim(WH_BASE_PATH, '/')), '/\\') . $path . '?v=' . filemtime(dirname(__DIR__, 2) . $path));
};
$bgSrcset    = static fn(array $a): string => $a['bg']['640'] . ' 640w, ' . $a['bg']['960'] . ' 960w, ' . $a['bg']['1600'] . ' 1600w';
$cardSrcset  = static fn(array $a): string => $a['card']['720'] . ' 720w, ' . $a['card']['1280'] . ' 1280w';
$statusLine  = static function (array $a): string {
    if ($a['live']) return '';
    return $a['status'] === 'maintenance' ? 'Under maintenance' : 'Coming soon';
};
?>
<!doctype html>
<html lang="en" data-app="<?= whEsc($selected ?: 'pald-earn') ?>" data-effects="<?= whEsc($os['orbit_effects']) ?>" data-preview="<?= $preview ? '1' : '0' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#060a14">
<title>Waiz Earn</title>
<link rel="icon" href="<?= whEsc(whOrbitAsset('brand/waiz-logo.webp')) ?>" type="image/webp">
<link rel="preload" as="font" type="font/woff2" href="<?= whEsc($fontBase) ?>inter-latin.v1.woff2" crossorigin>
<link rel="preload" as="font" type="font/woff2" href="<?= whEsc($fontBase) ?>inter-italic-latin.v1.woff2" crossorigin>
<?php if ($sel): ?>
<link rel="preload" as="image" media="(max-width:480px)" href="<?= whEsc($sel['bg']['640']) ?>" fetchpriority="high">
<link rel="preload" as="image" media="(max-width:480px)" href="<?= whEsc($sel['card']['720']) ?>" fetchpriority="high">
<link rel="preload" as="image" media="(min-width:480.01px)" imagesrcset="<?= whEsc($bgSrcset($sel)) ?>" imagesizes="(min-width: 760px) 720px, 100vw" fetchpriority="high">
<link rel="preload" as="image" media="(min-width:480.01px)" imagesrcset="<?= whEsc($cardSrcset($sel)) ?>" imagesizes="(min-width: 760px) 680px, calc(100vw - 32px)" fetchpriority="high">
<link rel="preload" as="image" href="<?= whEsc($sel['logo']) ?>" fetchpriority="high">
<?php endif ?>
<style>
@font-face{font-family:"Inter";font-style:normal;font-weight:400 700;font-display:swap;src:url("<?= whEsc($fontBase) ?>inter-latin.v1.woff2") format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
@font-face{font-family:"Inter";font-style:normal;font-weight:400 700;font-display:swap;src:url("<?= whEsc($fontBase) ?>inter-latin-ext.v1.woff2") format("woff2");unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+1D00-1DBF,U+1E00-1E9F,U+1EF2-1EFF,U+2020,U+2113,U+2C60-2C7F,U+A720-A7FF}
<?php /* The currency block (₱ and friends) comes from Manrope's 15 KB subset, as on the public site: the 83 KB Inter subset for one glyph would break the page budget. */ ?>
@font-face{font-family:"Inter";font-style:normal;font-weight:400 700;font-display:swap;src:url("<?= whEsc($fontBase) ?>manrope-latin-ext.v1.woff2") format("woff2");unicode-range:U+20A0-20AB,U+20AD-20C4}
@font-face{font-family:"Inter";font-style:italic;font-weight:700 800;font-display:swap;src:url("<?= whEsc($fontBase) ?>inter-italic-latin.v1.woff2") format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+0304,U+0308,U+0329,U+2000-206F,U+20AC,U+2122,U+2191,U+2193,U+2212,U+2215,U+FEFF,U+FFFD}
</style>
<link rel="stylesheet" href="assets/css/orbit.css?v=<?= $cssV ?>">
<link rel="stylesheet" href="<?= $worldAsset('css/worlds.css') ?>">
<script defer src="<?= $worldAsset('js/worlds.js') ?>"></script>
<script type="module" src="assets/js/orbit.js?v=<?= $jsV ?>"></script>
<?php if (!$demo && !$preview): ?><script id="ocBridge" defer src="https://telegram.org/js/telegram-web-app.js"></script><?php endif ?>
<?php require_once dirname(__DIR__, 2) . '/shared/activity-notice-assets.php'; waizRenderActivityNoticeAssets(true); ?>
</head>
<body<?= $demo ? ' class="is-demo"' : '' ?>>
<div class="oc-shell" id="ocShell">
  <span class="oc-shell-frame" aria-hidden="true"><i class="tl"></i><i class="br"></i><svg class="oc-edge" focusable="false" data-oc-edge><path class="e-glow" pathLength="1000"/><path class="e-core" pathLength="1000"/></svg></span>

  <header class="oc-header">
    <span class="oc-brand"><img src="<?= whEsc(whOrbitAsset('brand/waiz-logo.webp')) ?>" alt="" width="54" height="33" decoding="async"><b>Waiz Earn</b></span>
    <?php if ($avatar !== null && $me && $me['has_any']): ?>
      <button type="button" class="oc-me" data-open-sheet="ocBalance" aria-haspopup="dialog" aria-label="Your earnings across the apps">
        <?php if ($avatar['photo'] !== ''): ?><img src="<?= whEsc($avatar['photo']) ?>" alt="" width="32" height="32" loading="lazy" decoding="async" referrerpolicy="no-referrer"><?php else: ?><span><?= whEsc($avatar['initial']) ?></span><?php endif ?>
      </button>
    <?php endif ?>
    <button type="button" class="oc-menu-btn" data-open-sheet="ocMenu" aria-haspopup="dialog" aria-controls="ocMenu" aria-expanded="false" aria-label="Menu"><?= whOrbitIcon('menu') ?></button>
  </header>

  <section class="oc-hero" aria-labelledby="ocTitle">
    <div class="oc-scene" aria-hidden="true">
      <?php if ($sel): ?><picture><source media="(max-width:480px)" srcset="<?= whEsc($sel['bg']['640']) ?>"><img class="oc-scene-img is-on" src="<?= whEsc($sel['bg']['960']) ?>" srcset="<?= whEsc($bgSrcset($sel)) ?>" sizes="(min-width: 760px) 720px, 100vw" alt="" width="960" height="540" decoding="async" fetchpriority="high"></picture><?php endif ?>
      <span class="oc-stars"></span><span class="oc-atmo"></span><span class="oc-veil"></span>
    </div>
    <h1 class="oc-title" id="ocTitle"><span><?= whEsc($os['orbit_title_1']) ?></span> <em><?= whEsc($os['orbit_title_2']) ?></em></h1>
    <span class="oc-divider" aria-hidden="true"><i></i><i></i><i></i><b></b></span>
  </section>

  <?php if ($orbitApps): ?>
  <div class="oc-tabs" role="tablist" aria-label="Choose an app" data-count="<?= count($orbitApps) ?>">
    <?php $selIndex = max(0, (int) array_search($selected, array_column($orbitApps, 'id'), true)); ?>
    <span class="oc-tab-plate" aria-hidden="true" style="--i:<?= $selIndex ?>"><i></i><b></b></span>
    <?php foreach ($orbitApps as $i => $oa): $on = $oa['id'] === $selected; ?>
      <a class="oc-tab" role="tab" id="ocTab-<?= whEsc($oa['id']) ?>" href="?app=<?= whEsc($oa['slug']) ?>" data-app="<?= whEsc($oa['id']) ?>" data-index="<?= $i ?>"
         aria-controls="ocPanel" aria-selected="<?= $on ? 'true' : 'false' ?>" tabindex="<?= $on ? '0' : '-1' ?>">
        <?php if ($oa['tab'] !== ''): ?><img src="<?= whEsc($oa['tab']) ?>" alt="" width="34" height="34" decoding="async"><?php endif ?>
        <span><?= whEsc($oa['name']) ?></span>
      </a>
    <?php endforeach ?>
  </div>

  <section class="oc-card" role="tabpanel" id="ocPanel" aria-labelledby="ocTab-<?= whEsc($selected) ?>" tabindex="-1">
    <span class="oc-card-art" aria-hidden="true">
      <picture><source media="(max-width:480px)" srcset="<?= whEsc($sel['card']['720']) ?>"><img class="oc-card-img" src="<?= whEsc($sel['card']['720']) ?>" srcset="<?= whEsc($cardSrcset($sel)) ?>" sizes="(min-width: 760px) 680px, calc(100vw - 32px)" alt="" width="720" height="330" decoding="async"></picture>
      <i class="oc-scan"></i><i class="oc-glint g1"></i><i class="oc-glint g2"></i>
    </span>
    <?php if ($sel['badge'] !== ''): ?><span class="oc-badge" data-card-badge><?= whEsc($sel['badge']) ?></span><?php endif ?>
    <div class="oc-card-body" data-card-body>
      <h2 class="oc-card-title" data-card-title><?= whEsc($sel['name']) ?></h2>
      <p class="oc-card-sub" data-card-sub><?= whEsc($sel['sub']) ?></p>
      <span class="oc-card-rule" aria-hidden="true"><i></i><i></i><i></i><b></b></span>
      <div class="oc-card-act" data-card-act>
        <?php if ($sel['live']): ?>
          <a class="oc-cta" href="<?= whEsc($sel['url']) ?>" data-launch data-slug="<?= whEsc($sel['slug']) ?>" data-link-type="<?= $demo ? 'local' : 'telegram' ?>" rel="noopener" aria-label="<?= whEsc($os['orbit_cta'] . ' — ' . $sel['name']) ?>">
            <?= whOrbitIcon('paper-plane') ?><span><?= whEsc($os['orbit_cta']) ?></span><?= whOrbitIcon('arrow-right', 'oc-ic go') ?>
          </a>
        <?php else: ?>
          <p class="oc-status" role="status"><b><?= whEsc($statusLine($sel)) ?></b><?php if ($sel['until'] > time()): ?> <span data-countdown="<?= (int) $sel['until'] ?>"></span><?php endif ?></p>
        <?php endif ?>
      </div>
    </div>
    <div class="oc-illus" aria-hidden="true">
      <span class="oc-halo"></span>
      <svg class="oc-orbit back" viewBox="0 0 300 300" focusable="false"><ellipse class="ring" cx="150" cy="150" rx="138" ry="70"/><ellipse class="tail t1" cx="150" cy="150" rx="138" ry="70" pathLength="1000"/><ellipse class="tail t2" cx="150" cy="150" rx="138" ry="70" pathLength="1000"/><ellipse class="spark s1" cx="150" cy="150" rx="138" ry="70" pathLength="1000"/><ellipse class="spark s2" cx="150" cy="150" rx="138" ry="70" pathLength="1000"/><path class="arc a1" d="M38 118a124 60 0 0 1 224 0"/><path class="arc a2" d="M58 98a100 46 0 0 1 184 0"/></svg>
      <img class="oc-mark" data-card-mark src="<?= whEsc($sel['logo']) ?>" alt="" width="200" height="200" decoding="async">
      <svg class="oc-orbit front" viewBox="0 0 300 300" focusable="false"><defs><clipPath id="ocFront"><rect x="0" y="150" width="300" height="150"/></clipPath></defs><g clip-path="url(#ocFront)"><ellipse class="ring" cx="150" cy="150" rx="138" ry="70"/><ellipse class="tail t1" cx="150" cy="150" rx="138" ry="70" pathLength="1000"/><ellipse class="tail t2" cx="150" cy="150" rx="138" ry="70" pathLength="1000"/><ellipse class="spark s1" cx="150" cy="150" rx="138" ry="70" pathLength="1000"/><ellipse class="spark s2" cx="150" cy="150" rx="138" ry="70" pathLength="1000"/></g></svg>
    </div>
  </section>
  <?php else: ?>
  <p class="oc-empty" role="status">No apps are open right now. Please check back soon.</p>
  <?php endif ?>

  <?php if ($payouts !== false): ?>
  <section class="oc-pay" aria-label="Platform payouts">
    <span class="oc-pay-ic" aria-hidden="true"><?= whOrbitIcon('layers') ?></span>
    <span class="oc-pay-tx"><b>Platform payouts</b><small>Waiz Earn records</small></span>
    <span class="oc-pay-amt"<?php if ($payouts): ?> data-amount="<?= whEsc((string) $payouts['amount']) ?>" data-currency="<?= whEsc($payouts['currency']) ?>"<?php endif ?>>
      <?= $payouts ? whEsc($payouts['label']) : '<span title="The records could not be read right now">—</span>' ?>
    </span>
  </section>
  <?php endif ?>

  <?php if ($ticker): ?>
  <p class="oc-promo" id="ocPromo"><i aria-hidden="true"></i><span id="ocPromoText"><?= whEsc($ticker[0]['text']) ?></span></p>
  <?php endif ?>

  <section class="oc-earners" aria-labelledby="ocEarnTitle">
    <header><span class="oc-earners-ic" aria-hidden="true"><?= whOrbitIcon('trophy') ?></span><h2 id="ocEarnTitle">Weekly earners</h2>
      <small><?= whEsc((string) ($settings['rail_week'] ?? '')) ?></small>
      <?php if ($me && ($me['rank'] ?? null) !== null): ?><span class="oc-you" aria-label="Your rank"><b>#<?= (int) $me['rank'] ?></b><span><?= whEsc((string) ($me['rank_peso'] ?? $me['peso'])) ?></span></span><?php endif ?></header>
    <?php if (!$earners): ?>
      <p class="oc-earners-empty">No earnings recorded for this week yet.</p>
    <?php else: ?>
      <ol class="oc-rows" role="list">
        <?php foreach ($earners as $i => $row): $rank = (int) ($row['rank'] ?? $i + 1); ?>
          <li class="oc-row<?= $rank === 1 ? ' is-first' : '' ?>" style="--i:<?= (int) $i ?>"<?php if (!empty($row['breakdown'])): ?> title="<?= whEsc((string) $row['breakdown']) ?>"<?php endif ?>>
            <span class="oc-rank" aria-label="Rank <?= $rank ?>"><?= sprintf('%02d', $rank) ?></span>
            <span class="oc-face" aria-hidden="true"><span><?= whEsc((string) ($row['initial'] ?? '?')) ?></span><?php if (!empty($row['avatar'])): ?><img src="<?= whEsc((string) $row['avatar']) ?>" alt="" width="36" height="40" loading="lazy" decoding="async" referrerpolicy="no-referrer"><?php endif ?></span>
            <b class="oc-name"><?= whEsc((string) $row['name']) ?></b>
            <span class="oc-amt"><?= whEsc($money($row)) ?></span>
          </li>
        <?php endforeach ?>
      </ol>
    <?php endif ?>
  </section>

  <footer class="oc-foot">
  <nav class="oc-dock" aria-label="Community, creators and help">
    <a class="oc-dock-main" href="<?= whEsc((string) $community['url']) ?>" data-link-type="<?= whEsc((string) ($community['type'] ?? 'telegram')) ?>" rel="noopener"><?= whOrbitIcon('paper-plane') ?><span>Community</span></a>
    <a href="<?= whEsc($creatorsUrl) ?>" data-link-type="<?= $demo ? 'local' : $linkType($creatorsUrl) ?>" rel="noopener"><?= whOrbitIcon('users') ?><span>Creators</span></a>
    <a href="<?= whEsc($helpUrl) ?>" data-link-type="<?= $linkType($helpUrl) ?>" rel="noopener"><?= whOrbitIcon('help') ?><span>Help</span></a>
  </nav>

  <?php if (($payload['disclaimer'] ?? '') !== ''): ?><p class="oc-disclaimer"><?= whEsc((string) $payload['disclaimer']) ?></p><?php endif ?>
  </footer>
</div>

<dialog class="oc-sheet" id="ocMenu" aria-labelledby="ocMenuTitle">
  <div class="oc-sheet-panel">
    <header><h2 id="ocMenuTitle">Menu</h2><button type="button" class="oc-icon-btn" data-close-sheet aria-label="Close menu"><?= whOrbitIcon('close') ?></button></header>
    <nav class="oc-menu-list" aria-label="Waiz Earn">
      <a href="<?= whEsc((string) $community['url']) ?>" data-link-type="<?= whEsc((string) ($community['type'] ?? 'telegram')) ?>" rel="noopener"><?= whOrbitIcon('paper-plane') ?><span><b><?= whEsc((string) ($community['label'] ?: 'Community')) ?></b><small>News and updates on Telegram</small></span><?= whOrbitIcon('chevron-right', 'oc-ic go') ?></a>
      <a href="<?= whEsc($creatorsUrl) ?>" data-link-type="<?= $demo ? 'local' : $linkType($creatorsUrl) ?>" rel="noopener"><?= whOrbitIcon('users') ?><span><b>Creators</b><small>The creator programme</small></span><?= whOrbitIcon('chevron-right', 'oc-ic go') ?></a>
      <a href="<?= whEsc($helpUrl) ?>" data-link-type="<?= $linkType($helpUrl) ?>" rel="noopener"><?= whOrbitIcon('help') ?><span><b>Help</b><small>Answers, rules and support</small></span><?= whOrbitIcon('chevron-right', 'oc-ic go') ?></a>
      <?php foreach ($moreButtons as $b): ?>
        <a href="<?= whEsc((string) $b['url']) ?>" data-link-type="<?= whEsc((string) $b['type']) ?>" rel="noopener"><?= whOrbitIcon('layers') ?><span><b><?= whEsc((string) $b['label']) ?></b></span><?= whOrbitIcon('chevron-right', 'oc-ic go') ?></a>
      <?php endforeach ?>
      <?php if ($me && $me['has_any']): ?>
        <button type="button" data-open-sheet="ocBalance"><?= whOrbitIcon('layers') ?><span><b>Your earnings</b><small>Across <?= (int) $me['app_count'] ?> app<?= (int) $me['app_count'] === 1 ? '' : 's' ?></small></span><?= whOrbitIcon('chevron-right', 'oc-ic go') ?></button>
      <?php endif ?>
    </nav>
    <?php if ($extraApps): ?>
      <h3 class="oc-sheet-h">More apps</h3>
      <div class="oc-menu-list">
        <?php foreach ($extraApps as $xa): $xLive = !empty($xa['launchable']); ?>
          <?php if ($xLive): ?><a href="<?= whEsc((string) $xa['deeplink']) ?>" data-launch data-slug="<?= whEsc((string) $xa['slug']) ?>" data-link-type="<?= $demo ? 'local' : 'telegram' ?>" rel="noopener"><?php else: ?><div class="is-off" aria-disabled="true"><?php endif ?>
            <?php if (($xa['logo'] ?? '') !== ''): ?><img src="<?= whEsc((string) $xa['logo']) ?>" alt="" width="28" height="28" loading="lazy" decoding="async"><?php endif ?>
            <span><b><?= whEsc((string) $xa['name']) ?></b><small><?= $xLive ? whEsc((string) ($xa['tagline'] ?? '')) : (($xa['status'] ?? '') === 'maintenance' ? 'Under maintenance' : 'Coming soon') ?></small></span>
          <?php if ($xLive): ?><?= whOrbitIcon('chevron-right', 'oc-ic go') ?></a><?php else: ?></div><?php endif ?>
        <?php endforeach ?>
      </div>
    <?php endif ?>
    <h3 class="oc-sheet-h">Preferences</h3>
    <fieldset class="oc-seg" data-pref="effects"><legend><?= whOrbitIcon('motion') ?>Effects</legend>
      <label><input type="radio" name="ocEffects" value="auto" checked><span>Auto</span></label>
      <label><input type="radio" name="ocEffects" value="reduced"><span>Reduced</span></label>
      <label><input type="radio" name="ocEffects" value="off"><span>Off</span></label>
    </fieldset>
    <label class="oc-switch"><input type="checkbox" name="ocSound" data-pref="sound"><i aria-hidden="true"></i><span><?= whOrbitIcon('sound') ?>Sound on tab change</span></label>
    <label class="oc-switch"><input type="checkbox" name="ocHaptics" data-pref="haptics" checked><i aria-hidden="true"></i><span><?= whOrbitIcon('shield') ?>Haptic feedback</span></label>
    <?php if (($payload['disclaimer'] ?? '') !== ''): ?><p class="oc-sheet-note"><?= whEsc((string) $payload['disclaimer']) ?></p><?php endif ?>
  </div>
</dialog>

<?php if ($me && $me['has_any']): ?>
<dialog class="oc-sheet" id="ocBalance" aria-labelledby="ocBalTitle">
  <div class="oc-sheet-panel">
    <header><h2 id="ocBalTitle">Your earnings</h2><button type="button" class="oc-icon-btn" data-close-sheet aria-label="Close"><?= whOrbitIcon('close') ?></button></header>
    <ul class="oc-bal" role="list">
      <?php foreach ($me['apps'] as $row): ?>
        <li class="<?= $row['linked'] ? '' : 'is-off' ?>"><i style="--pip:<?= whEsc((string) $row['accent']) ?>" aria-hidden="true"></i><b><?= whEsc((string) $row['name']) ?></b><span><?= $row['linked'] ? whEsc((string) $row['money']['peso']) : 'Not linked' ?></span></li>
      <?php endforeach ?>
    </ul>
    <p class="oc-bal-total"><b>Total</b><span><strong><?= whEsc((string) $me['peso']) ?></strong><?php if (!empty($me['local'])): ?><small><?= whEsc((string) $me['local']) ?></small><?php endif ?></span></p>
    <p class="oc-sheet-note">Balances are read live from each app. Each app keeps its own balance and its own withdrawal rules.</p>
  </div>
</dialog>
<?php endif ?>

<script type="application/json" id="ocBoot"><?= json_encode([
    'base'     => WH_BASE_PATH,
    'selected' => $selected,
    'apps'     => array_map(static fn(array $a): array => [
        'id' => $a['id'], 'slug' => $a['slug'], 'name' => $a['name'], 'sub' => $a['sub'], 'url' => $a['url'], 'live' => $a['live'],
        'status' => $a['status'], 'until' => $a['until'], 'badge' => $a['badge'], 'bg' => $a['bg'], 'card' => $a['card'], 'logo' => $a['logo'],
        'statusLine' => $statusLine($a)], $orbitApps),
    'cta'      => $os['orbit_cta'],
    'effects'  => $os['orbit_effects'],
    'ticker'   => array_map(static fn($t) => $t['text'], $ticker),
    'demo'     => $demo,
    'preview'  => $preview,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php require __DIR__ . '/tutorials-chooser.php'; /* Choose App Tutorial (startapp=tutorials) */ ?>
<?php require __DIR__ . '/rankings-chooser.php'; /* Choose App Ranking (startapp=rankings — the Sunday pictures' Open Rank) */ ?>
<?php require __DIR__ . '/share-card.php'; /* /myinvite › 📤 Forward: share the invite card via @waizearn_bot (startapp=pinv) */ ?>
<script src="assets/js/agent-link.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/js/agent-link.js') ?>" defer></script><?php /* an agent's link (startapp=wpa_<code>) is recorded on open */ ?>
</body>
</html>

<?php
declare(strict_types=1);
/**
 * Waiz Prism — the waizearn_bot launcher hub.
 *
 * Server-rendered complete: apps, rail, ticker and buttons are all in the HTML
 * before a byte of JavaScript runs (§15). main.js only adds motion and live
 * refresh, so a slow PH connection still gets a finished screen.
 */
require __DIR__ . '/bootstrap.php';

$preview = isset($_GET['preview']) && $_GET['preview'] !== '0';
require_once dirname(__DIR__) . '/shared/local-demo.php';
$demo = waizLocalDemoRequest() && (string) ($_GET['demo'] ?? '') === '1'
    && waizLocalDemoDatabase(whDb());

/* Outside Telegram there is no initData, so no user — the screen still renders,
   it just has no referral payload to attach. */
$verified   = whVerifyInitData((string) ($_POST['initData'] ?? $_GET['initData'] ?? ''));
$telegramId = (int) ($verified['telegram_id'] ?? 0);
/* Promoters agent link (t.me/waizearn_bot?startapp=wpa_<code>, 2026-11-19): recorded for the agent (first link wins). */
if ($telegramId > 0 && stripos((string) ($verified['start_param'] ?? ''), 'wpa_') !== false) {
    require_once dirname(__DIR__) . '/shared/promoter-agents.php';
    waizAgentTouch('hub', $telegramId, (string) $verified['start_param'], (string) ($verified['user']['first_name'] ?? ''));
}

/* The dashboard preview may force an app count to exercise the stage presets. */
$forceApps = $preview ? max(0, min(9, (int) ($_GET['apps'] ?? 0))) : 0;

$payload = whHubPayload($telegramId, (string) ($verified['language_code'] ?? '') ?: null);

/* The visitor's own money, read live from each app. Null outside Telegram,
   where there is no verified identity to read a balance for. */
$me = whMyEarnings($telegramId);

$avatar = null;
if ($telegramId > 0 && !empty($verified['user'])) {
    $u = $verified['user'];
    $name = trim((string) ($u['first_name'] ?? $u['username'] ?? ''));
    $avatar = [
        // Telegram often omits photo_url; whMemberPhoto asks the bot once instead.
        'photo'   => whMemberPhoto($telegramId, (string) ($u['photo_url'] ?? '')),
        'initial' => $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1)) : '?',
    ];
}
if ($preview && isset($_GET['purse']) && $_GET['purse'] !== '0') {
    $avatar = ['photo' => '', 'initial' => 'J'];
    $sample = 1264.50;
    $money = whMoneyPair($sample);
    $me = ['total' => $sample, 'peso' => $money['peso'], 'local' => $money['local'],
           'app_count' => 3, 'has_any' => true, 'rank' => 18,
           'apps' => array_map(static fn(array $a): array => $a + [
               'linked' => true, 'peso' => 421.50,
               'money' => whMoneyPair(421.50)], $payload['apps'])];
}
$apps    = $payload['apps'];
if ($demo) {
    $apps = whActiveApps($telegramId, true);
    $localLinks = ['learnify' => '../learnify/?demo=1', 'waizearn' => '../learnify/?demo=1',
        'paldearn' => '../paldearn/?demo=1', 'hearnify' => '../hearnify/?demo=1',
        'tracearn' => '../tracearn/?demo=1', 'promoters' => '../promoters/app/?demo=1'];
    foreach ($apps as &$demoApp) {
        if (!isset($localLinks[$demoApp['slug']])) continue;
        $demoApp['deeplink'] = $localLinks[$demoApp['slug']];
        $demoApp['launchable'] = true;
        $demoApp['status'] = 'active';
        $demoApp['status_until'] = 0;
    }
    unset($demoApp);
}

/* The dashboard's Stage layout panel previews unsaved values through preview mode.
   Every value is validated; outside preview mode the saved layout always applies. */
$stageLayout = $payload['settings']['layout'] ?? whCardLayout();
if ($preview) {
    foreach (array_keys(whCardLayoutOptions()) as $layoutKey) {
        if (isset($_GET[$layoutKey])) $stageLayout[$layoutKey] = whCardPick($layoutKey, (string) $_GET[$layoutKey]);
    }
    if (isset($_GET['card_sort'])) {
        $apps = whCardSort($apps, $stageLayout['card_sort'],
            static fn(array $a): bool => !empty($a['featured']),
            static fn(array $a): bool => !empty($a['launchable']),
            static fn(array $a): string => (string) $a['name']);
    }
}

if ($forceApps > 0) {
    // Repeat the seeded apps up to the requested count so the safety check can
    // prove 4, 5, 6 and 7 all lay out without overlapping.
    $source = $apps ?: [['id' => 0, 'slug' => 'demo', 'name' => 'Demo', 'tagline' => null,
                         'logo' => '', 'accent' => '#7B4DFF', 'badge' => null, 'deeplink' => '#']];
    $apps = [];
    for ($i = 0; $i < $forceApps; $i++) {
        $clone = $source[$i % count($source)];
        $clone['name'] = $clone['name'] . ' ' . ($i + 1);
        $clone['slug'] = $clone['slug'] . '-' . ($i + 1);
        $apps[] = $clone;
    }
}

$maxStage = (int) $payload['settings']['max_stage_apps'];
$stage    = whResolveStage(count($apps), 360, 380, $maxStage);
$earners  = $payload['earners'];
$buttons  = $payload['buttons'];
$primary  = array_slice($buttons, 0, 2);
$overflow = array_slice($buttons, 2);
$ticker   = $payload['ticker'];
$settings = $payload['settings'];

/* Per-app money for the gems: the converted value only, never points or
   cash counts — those belong inside each app (§22). */
$myByApp = [];
foreach (($me['apps'] ?? []) as $row) {
    if (!empty($row['linked']) && $row['peso'] > 0) $myByApp[$row['slug']] = $row['money']['peso'];
}

/* The core's idle glow is the blend of every active app accent (§2.2). */
$coreGlow = $apps[0]['accent'] ?? '#7B4DFF';

/* The stage's own two inline scripts — the release countdown and the card tilt —
   are allowed by nonce. Without it this policy blocked them, so a scheduled card
   showed a frozen "Back soon" and hover tilt never ran. */
$scriptNonce = base64_encode(random_bytes(16));
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://telegram.org 'nonce-{$scriptNonce}'; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; connect-src 'self'; base-uri 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

/* Orbit Command (2026-11-04, waiz-orbit-command/prompt.md) is the hub's design. It renders from the same payload
   built above. Dashboard → Mini App Hub → Orbit design → "Hub design: Prism" brings the previous stage below back. */
$hubDesign = whOrbitSettings($preview ? $_GET : []);
if ($hubDesign['hub_design'] === 'orbit') {
    require __DIR__ . '/views/orbit.php';
    return;
}
?>
<!doctype html>
<html lang="en" data-preview="<?= $preview ? '1' : '0' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover,maximum-scale=1,minimum-scale=1,user-scalable=no">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#06050F">
<title>Waiz Earn</title>
<link rel="icon" href="<?= whEsc(WH_BASE_PATH) ?>/assets/img/apps/prism.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/tokens.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/tokens.css') ?>">
<link rel="stylesheet" href="assets/css/shell.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/shell.css') ?>">
<link rel="stylesheet" href="assets/css/stage.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/stage.css') ?>">
<link rel="stylesheet" href="assets/css/rail.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/rail.css') ?>">
<link rel="stylesheet" href="assets/css/actions.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/actions.css') ?>">
<?php if (!$demo && !$preview): ?><script src="https://telegram.org/js/telegram-web-app.js"></script><?php endif ?>
<?php require_once dirname(__DIR__) . '/shared/activity-notice-assets.php'; waizRenderActivityNoticeAssets(); ?>
</head>
<body<?= $demo ? ' class="is-demo"' : '' ?>>

<div id="app" style="--core-glow:<?= whEsc($coreGlow) ?>">

  <!-- ROW 1 — 8 words, the whole header copy budget -->
  <header class="hero reveal" style="--delay:80ms">
    <span class="hero-mark" aria-hidden="true">
      <img src="assets/img/waiz-logo.png" alt="" width="34" height="34" loading="eager" decoding="async">
    </span>
    <span class="hero-copy">
      <b>WAIZ EARN</b>
      <!-- Promoters (creator programme) — one small text link, never an app
           card: it stays out of wh_apps and the chooser on purpose. -->
      <a class="earn-more" href="<?= $demo ? '../promoters/app/?demo=1' : 'https://t.me/waizearnpromoters_bot?startapp=hub' ?>" data-link-type="<?= $demo ? 'local' : 'telegram' ?>" rel="noopener">Promote &amp; earn <i aria-hidden="true">&rarr;</i></a>
    </span>
    <?php if ($avatar !== null): ?>
    <!-- §82: informational only. Tapping it opens the balance sheet, never a
         second navigation system. -->
    <span class="hero-avatar" aria-hidden="true">
      <?php if ($avatar['photo'] !== ''): ?>
        <img src="<?= whEsc($avatar['photo']) ?>" alt="" width="32" height="32" loading="lazy" decoding="async">
      <?php else: ?>
        <span><?= whEsc($avatar['initial']) ?></span>
      <?php endif ?>
    </span>
    <?php endif ?>
    <?php $liveCount = count(array_filter($apps, static fn(array $a): bool => !empty($a['launchable']) && !empty($a['deeplink']))); ?>
    <span class="hero-live"><i aria-hidden="true"></i><?= $liveCount ?> <?= $liveCount === 1 ? 'app' : 'apps' ?> live</span>
  </header>

  <?php if ($me && $me['has_any']): ?>
  <!-- The visitor's own money, summed across every app they play. Only ever
       shown to someone Telegram actually identified. -->
  <section class="purse tappable reveal" style="--delay:140ms" id="purse"
           role="button" tabindex="0" aria-label="Your total earnings — open the breakdown">
    <span class="purse-label">Total earned</span>
    <span class="purse-more" aria-hidden="true">Details ›</span>
    <b class="purse-total" data-odometer="<?= whEsc((string) $me['total']) ?>"><?= whEsc($me['peso']) ?></b>
    <?php if ($me['local']): ?><small class="purse-local"><?= whEsc($me['local']) ?></small><?php endif ?>
    <span class="purse-apps">
      <?php foreach ($me['apps'] as $row): if (!$row['linked']) continue; ?>
        <i style="--pip:<?= whEsc($row['accent']) ?>" title="<?= whEsc($row['name']) ?>"></i>
      <?php endforeach ?>
      <em>across <?= (int) $me['app_count'] ?> app<?= $me['app_count'] === 1 ? '' : 's' ?></em>
    </span>
  </section>
  <?php endif ?>

  <!-- ROW 2 — the app chooser. A grid, so any number of apps reorganises
       cleanly instead of overlapping. -->
  <main class="stage" id="stage" data-max-stage="<?= (int) $maxStage ?>">

    <div class="stage-backdrop" aria-hidden="true">
      <span class="stage-glow a"></span>
      <span class="stage-glow b"></span>
      <svg class="facet-mesh" viewBox="0 0 360 380" preserveAspectRatio="xMidYMid slice">
        <g fill="none" stroke="#A08CFF" stroke-width="1">
          <path d="M-20 90 90 20 210 70 340 10 400 90"/>
          <path d="M-20 210 70 150 190 205 300 140 400 215"/>
          <path d="M-20 330 100 270 220 330 330 260 400 320"/>
          <path d="M60 -20 120 130 40 260 110 400"/>
          <path d="M250 -20 200 120 290 250 230 400"/>
        </g>
      </svg>
      <canvas class="shard-canvas" id="shards"></canvas>
    </div>

    <div class="prism-core" id="prismCore" aria-hidden="true">
      <canvas id="prismCanvas" width="184" height="184"></canvas>
    </div>

    <h1 class="stage-title"><span><?= whEsc(whSetting('stage_title', 'Choose Your Earning App')) ?></span></h1>

    <div class="app-grid" id="appGrid" data-count="<?= min(9, count($apps)) ?>"<?= whCardLayoutAttrs($stageLayout) ?>>
      <?php foreach ($apps as $i => $app):
        // A card that cannot be opened is not a link: it stays visible and says
        // why, rather than launching into a broken app.
        $live = $app['launchable'] ?? true;
        $tag  = $live ? 'a' : 'span';
        $a1   = $app['accent'];
        $a2   = $app['accent_2'] ?? $app['accent'];
        $worldLogo = whOrbitWorldMark((string) $app['slug'], 192);
        $cardLogo = $worldLogo ?: $app['logo'];
        $cardSubtitle = $worldLogo ? $hubDesign['orbit_sub_' . $app['slug']] : ($app['tagline'] ?? '');
      ?>
      <<?= $tag ?> class="app-card <?= whEsc(whCardClasses($app['design'] ?? [])) ?><?= $live ? '' : ' is-locked' ?>"<?= $live ? ' href="' . whEsc($app['deeplink']) . '"' : ' aria-disabled="true"' ?>
         data-slug="<?= whEsc($app['slug']) ?>" data-accent="<?= whEsc($a1) ?>"
         data-status="<?= whEsc($app['status'] ?? 'active') ?>"
         style="--index:<?= $i ?>;--a1:<?= whEsc($a1) ?>;--a2:<?= whEsc($a2) ?>">

        <span class="app-fx" aria-hidden="true"></span>
        <span class="app-logo-wrap">
          <?php if ($cardLogo !== ''): ?>
            <img class="app-logo" src="<?= whEsc($cardLogo) ?>" alt=""
                 width="54" height="54" decoding="async"<?= $i < 3 ? '' : ' loading="lazy"' ?>>
          <?php else: ?>
            <span class="app-logo-fallback" aria-hidden="true"><?= whEsc(mb_strtoupper(mb_substr($app['name'], 0, 1))) ?></span>
          <?php endif ?>
        </span>

        <strong class="app-name"><?= whEsc($app['name']) ?></strong>
        <?php if ($cardSubtitle): ?><span class="app-type"><?= whEsc($cardSubtitle) ?></span><?php endif ?>
        <?php if (isset($myByApp[$app['slug']])): ?><span class="app-money"><?= whEsc($myByApp[$app['slug']]) ?></span><?php endif ?>
        <span class="app-go" aria-hidden="true">&rsaquo;</span>

        <?php $locked = ($app['status'] ?? 'active') !== 'active'; ?>
        <?php $returnAt = (int) ($app['status_until'] ?? ($app['maintenance']['until'] ?? 0)); ?>
        <?php if ($locked): ?>
          <span class="app-state"><?= $app['status'] === 'maintenance' ? 'Maintenance' : 'Coming soon' ?></span>
          <?php if ($returnAt > time()): ?>
            <?php /* The countdown IS the promise: at zero the card opens itself. */ ?>
            <span class="app-return" data-waiz-countdown="<?= $returnAt ?>"
                  data-waiz-countdown-prefix="<?= $app['status'] === 'maintenance' ? 'Back' : 'Opens' ?>">
              <?= $app['status'] === 'maintenance' ? 'Back soon' : 'Opening soon' ?></span>
          <?php else: ?>
            <span class="app-return is-quiet"><?= $app['status'] === 'maintenance' ? 'Back shortly' : 'Date to be announced' ?></span>
          <?php endif ?>
        <?php endif ?>
        <?php if ($app['badge']): ?><span class="app-badge"><?= whEsc($app['badge']) ?></span><?php endif ?>
      </<?= $tag ?>>
      <?php endforeach ?>
      <?php if (!$apps): ?><p class="stage-empty">No earning apps available right now.</p><?php endif ?>
    </div>
    <script nonce="<?= whEsc($scriptNonce) ?>">
    (()=>{const nodes=[...document.querySelectorAll('[data-waiz-countdown]')];if(!nodes.length)return;
      const tick=()=>nodes.forEach(el=>{const s=Math.max(0,Number(el.dataset.waizCountdown)*1000-Date.now());
        if(s<=0){el.textContent='Opening…';if(!el.dataset.reloading){el.dataset.reloading='1';setTimeout(()=>location.reload(),900);}return;}
        const n=Math.floor(s/1000),d=Math.floor(n/86400),h=Math.floor(n%86400/3600),m=Math.floor(n%3600/60),q=n%60;
        el.textContent=(el.dataset.waizCountdownPrefix||'Opens')+' in '+(d?d+'d '+h+'h':h?h+'h '+m+'m':m+'m '+q+'s');});tick();setInterval(tick,1000);})();
    </script>
    <script nonce="<?= whEsc($scriptNonce) ?>">
    /* "3D tilt" hover: only with a real pointer, never with reduced motion or the
       stage's Motion set to Off. The tilt is written to `transform`, which composes
       with the float (`translate`) and the press (`scale`) instead of replacing them. */
    (()=>{const grid=document.getElementById('appGrid');if(!grid)return;
      if(!matchMedia('(hover: hover) and (pointer: fine)').matches)return;
      if(matchMedia('(prefers-reduced-motion: reduce)').matches||grid.dataset.motion==='off')return;
      grid.querySelectorAll('.app-card.hover-tilt').forEach(card=>{
        card.addEventListener('pointermove',e=>{const r=card.getBoundingClientRect();
          const x=(e.clientX-r.left)/r.width-.5,y=(e.clientY-r.top)/r.height-.5;
          card.style.transform=`perspective(520px) rotateX(${(-y*12).toFixed(2)}deg) rotateY(${(x*14).toFixed(2)}deg)`;
          card.style.setProperty('--mx',((x+.5)*100).toFixed(1)+'%');card.style.setProperty('--my',((y+.5)*100).toFixed(1)+'%');});
        card.addEventListener('pointerleave',()=>{card.style.transform='';});
      });})();
    </script>

    <?php if ($ticker): ?>
    <!-- One short promotional line, floating clear of the cards. It fades
         out and back in as the lines rotate. -->
    <p class="promo" id="promo" aria-live="off">
      <span class="promo-mark" aria-hidden="true">&#9672;</span>
      <span class="promo-text" id="promoText"><?= whEsc($ticker[0]['text']) ?></span>
    </p>
    <?php endif ?>
  </main>

  <!-- ROW 3 — the earnings rail -->
  <section class="rail reveal" style="--delay:420ms" id="rail" aria-label="Top earners">
    <span class="rail-label"><?= whEsc($settings['rail_label']) ?></span>
    <small class="rail-week" style="display:block;font-size:10px;opacity:.65;margin:4px 0 10px"><?= whEsc($settings['rail_week']) ?> · Mon–Sun</small>
    <div class="rail-body" id="railBody">
      <?php if (!$earners): ?>
        <div class="rail-empty">No earnings recorded yet.</div>
      <?php else: $lead = $earners[0]; ?>
        <article class="rail-lead">
          <span class="crest" aria-hidden="true">1</span>
          <span class="rail-face" aria-hidden="true"><span><?= whEsc($lead['initial'] ?? '?') ?></span><?php if (!empty($lead['avatar'])): ?><img src="<?= whEsc($lead['avatar']) ?>" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer"><?php endif ?></span>
          <span class="rail-who">
            <b><?= whEsc($lead['name']) ?></b>
            <?php /* Each app's share, already in the viewer's money. One app: its name. */ ?>
            <?php if (!empty($lead['parts'])): $one = count($lead['parts']) === 1; ?>
            <small class="rail-sub rail-parts" aria-label="<?= whEsc($lead['breakdown']) ?>">
              <?php foreach ($lead['parts'] as $part): ?><span class="rail-part"><i style="--pip:<?= whEsc($part['accent']) ?>"></i><?= whEsc($one ? $part['name'] : $part['money']) ?></span><?php endforeach ?>
            </small>
            <?php endif ?>
          </span>
          <span class="rail-money">
            <b data-odometer="<?= whEsc((string) $lead['peso_raw']) ?>"><?= whEsc($lead['peso']) ?></b>
            <?php if ($lead['local']): ?><small><?= whEsc($lead['local']) ?></small><?php endif ?>
          </span>
        </article>
        <?php foreach (array_slice($earners, 1) as $row): ?>
        <article class="rail-row"<?php if (!empty($row['breakdown'])): ?> title="<?= whEsc($row['breakdown']) ?>"<?php endif ?>>
          <span class="rail-rank"><?= (int) $row['rank'] ?></span>
          <span class="rail-face sm" aria-hidden="true"><span><?= whEsc($row['initial'] ?? '?') ?></span><?php if (!empty($row['avatar'])): ?><img src="<?= whEsc($row['avatar']) ?>" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer"><?php endif ?></span>
          <b><?= whEsc($row['name']) ?></b>
          <span><?= whEsc($row['peso']) ?></span>
        </article>
        <?php endforeach ?>
      <?php endif ?>
      <?php if ($me && $me['rank'] !== null): ?>
      <article class="rail-you" title="<?= whEsc((string) ($payload['settings']['rail_label'] ?? '')) ?>"><span>Your rank</span><b>#<?= (int) $me['rank'] ?></b><strong><?= whEsc($me['rank_peso'] ?? $me['peso']) ?></strong></article>
      <?php endif ?>
    </div>
  </section>

  <!-- ROW 4 — ticker and actions -->
  <footer class="actions reveal" style="--delay:480ms">
    <?php if ($payload['disclaimer'] !== ''): ?>
      <p class="disclaimer"><?= whEsc($payload['disclaimer']) ?></p>
    <?php endif ?>

    <div class="btn-row">
      <?php foreach ($primary as $b): ?>
      <a class="btn <?= whEsc($b['variant']) ?>" href="<?= whEsc($b['url']) ?>"
         data-link-type="<?= whEsc($b['type']) ?>" rel="noopener">
        <?= whIconSprite($b['icon']) ?><span><?= whEsc($b['label']) ?></span>
      </a>
      <?php endforeach ?>
      <?php if ($overflow): ?>
      <button class="btn ghost" type="button" id="moreBtn" aria-expanded="false" aria-controls="moreSheet">
        <?= whIconSprite('bolt') ?><span>More</span>
      </button>
      <?php endif ?>
    </div>
  </footer>

  <?php if ($me && $me['has_any']): ?>
  <!-- §83/§84 — the per-app split behind the total. A sheet, not a page:
       seeing your own breakdown should never navigate anywhere. -->
  <div class="balance-sheet" id="balanceSheet" hidden role="dialog" aria-modal="true" aria-label="Combined earnings">
    <div class="balance-panel">
      <div class="balance-grip" aria-hidden="true"></div>
      <h2>Combined earnings</h2>
      <?php foreach ($me['apps'] as $row): ?>
      <div class="balance-row<?= $row['linked'] ? '' : ' muted' ?>">
        <i style="--pip:<?= whEsc($row['accent']) ?>" aria-hidden="true"></i>
        <b><?= whEsc($row['name']) ?></b>
        <span><?= $row['linked'] ? whEsc($row['money']['peso']) : 'Not linked' ?></span>
      </div>
      <?php endforeach ?>
      <div class="balance-total">
        <b>Total</b>
        <span>
          <strong><?= whEsc($me['peso']) ?></strong>
          <?php if ($me['local']): ?><small><?= whEsc($me['local']) ?></small><?php endif ?>
        </span>
      </div>
      <button class="balance-close" type="button" data-balance-close>Close</button>
    </div>
  </div>
  <?php endif ?>

  <?php if ($overflow): ?>
  <!-- Extras beyond two live here so the button row height never grows (§12). -->
  <div class="sheet" id="moreSheet" hidden>
    <div class="sheet-panel">
      <?php foreach ($overflow as $b): ?>
      <a class="btn <?= whEsc($b['variant']) ?>" href="<?= whEsc($b['url']) ?>"
         data-link-type="<?= whEsc($b['type']) ?>" rel="noopener">
        <?= whIconSprite($b['icon']) ?><span><?= whEsc($b['label']) ?></span>
      </a>
      <?php endforeach ?>
      <button class="btn ghost" type="button" data-sheet-close>Close</button>
    </div>
  </div>
  <?php endif ?>
</div>

<?php /* The server already rendered everything above. This is the only state the
   client needs that it cannot read off the DOM.

   A JSON DATA block, not an inline script: this page's CSP allows no inline
   script, so the old `window.WH_BOOT = …` was blocked in every browser and the
   client started with no base path — the rail's 45-second refresh and the launch
   log both called /api/… at the site root and 404'd, so the rail never updated.
   A data block is never executed, so the CSP does not apply to it. HEX_TAG keeps
   any "</script>" inside a ticker line from closing it early. */ ?>
<?php require __DIR__ . '/views/tutorials-chooser.php'; /* Choose App Tutorial (both hub designs) */ ?>
<?php require __DIR__ . '/views/rankings-chooser.php'; /* Choose App Ranking (startapp=rankings — the Sunday pictures' Open Rank) */ ?>
<?php require __DIR__ . '/views/share-card.php'; /* /myinvite › 📤 Forward: share the invite card via @waizearn_bot (startapp=pinv) */ ?>
<script src="assets/js/agent-link.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/agent-link.js') ?>" defer></script><?php /* an agent's link (startapp=wpa_<code>) is recorded on open */ ?>
<script type="application/json" id="whBoot"><?= json_encode([
    'base'     => WH_BASE_PATH,
    'ticker'   => array_map(static fn($t) => $t['text'], $ticker),
    'settings' => $settings,
    'preview'  => $preview,
    'demo'     => $demo,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="../shared/no-zoom.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/no-zoom.js') ?>" defer></script>
<script type="module" src="assets/js/main.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/main.js') ?>"></script>
</body>
</html>

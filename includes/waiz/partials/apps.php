<?php
/**
 * The app grid — rendered from waizPublicApps(), like every other app surface.
 *
 * An app that cannot be opened is rendered as a <div>, not a dead <a>: a link
 * that goes nowhere is a worse experience than a tile that plainly says it is
 * not open yet.
 *
 * Inherited from the including scope (includes/waiz/bootstrap.php):
 *
 * @var array<int,array<string,mixed>> $waizApps waizPublicApps()
 */
global $waizApps;
?>
<section class="section shell" id="apps" aria-labelledby="appsTitle">
  <div class="section-head">
    <div>
      <h2 id="appsTitle"><span class="section-ic"><?= waizIcon('grid', '', 18) ?></span><?= te('apps.title') ?></h2>
      <p class="lede"><?= te('apps.lede') ?></p>
    </div>
    <button type="button" class="btn btn-ghost btn-sm" data-open-apps>
      <?= te('apps.view_all') ?><?= waizIcon('arrow', '', 16) ?>
    </button>
  </div>

  <div class="app-grid">
    <?php foreach ($waizApps as $a):
      $accent = htmlspecialchars($a['accent'], ENT_QUOTES, 'UTF-8');
      $name   = htmlspecialchars($a['name'], ENT_QUOTES, 'UTF-8');
      $tag    = htmlspecialchars($a['tagline'], ENT_QUOTES, 'UTF-8');
      $soon   = $a['status'] === 'coming_soon';
      $locked = $a['status'] !== 'active';
      $tone   = $a['status'] === 'active' ? 'is-ok' : ($soon ? '' : 'is-warn');
      $label  = t('apps.status.' . $a['status']);
      // Scheduled release (Mini App Hub › Applications), or an open-ended maintenance window.
      $until  = (int) ($a['status_until'] ?? 0) ?: (int) ($a['maintenance']['until'] ?? 0);

      $tag_    = $a['openable'] ? 'a' : 'div';
      $attrs   = $a['openable']
          ? ' href="' . htmlspecialchars($a['url'], ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener"'
            . ' aria-label="' . htmlspecialchars(t('apps.open_named', ['name' => $a['name']]), ENT_QUOTES, 'UTF-8') . '"'
          : ' aria-disabled="true"';
    ?>
    <<?= $tag_ ?> class="app-card effect-<?= htmlspecialchars($a['effect'] ?? 'none', ENT_QUOTES, 'UTF-8') ?><?= $locked ? ' is-locked' : '' ?><?= $soon ? ' is-soon' : '' ?>"
       data-status="<?= htmlspecialchars($a['status'], ENT_QUOTES, 'UTF-8') ?>" style="--ac:<?= $accent ?>"<?= $attrs ?>>
      <?php if ($locked): ?>
        <span class="app-lock"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
      <?php endif; ?>
      <div class="app-top">
        <img class="app-logo" src="<?= htmlspecialchars($a['logo'], ENT_QUOTES, 'UTF-8') ?>"
             width="48" height="48" alt="<?= $name ?>" loading="lazy" decoding="async">
        <span class="app-tx">
          <span class="app-name"><?= $name ?></span>
          <?php if (trim((string) ($a['badge'] ?? '')) !== ''): /* the Badge set in Mini App Hub › Applications */ ?>
            <span class="chooser-effect <?= strtolower(trim((string) $a['badge'])) === 'new' ? 'is-new' : '' ?>"><?= htmlspecialchars((string) $a['badge'], ENT_QUOTES, 'UTF-8') ?></span>
          <?php endif; ?>
        </span>
        <?php if ($a['openable']): ?><span class="app-go"><?= waizIcon('arrow', '', 16) ?></span><?php endif; ?>
      </div>

      <p class="app-tag"><?= $tag ?></p>

      <div class="app-feats">
        <?php foreach ($a['features'] as $f): ?>
          <span class="app-feat"><?= waizIcon($f, '', 14) ?><?= te('apps.feature.' . $f) ?></span>
        <?php endforeach; ?>
      </div>

      <div class="app-foot">
        <span class="badge <?= $tone ?>"><span class="dot<?= $a['status'] === 'active' ? ' is-live' : '' ?>"></span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
        <?php if ($locked && $until > time()): ?>
          <span class="app-countdown" data-waiz-countdown="<?= $until ?>"
                data-waiz-countdown-prefix="<?= $soon ? 'Opens' : 'Back' ?>"><?= $soon ? 'Opening soon' : 'Back soon' ?></span>
        <?php elseif ($locked): ?>
          <span class="app-countdown is-quiet"><?= $soon ? 'Date to be announced' : 'Back shortly' ?></span>
        <?php endif; ?>
      </div>
    </<?= $tag_ ?>>
    <?php endforeach; ?>

    <!-- Honest placeholder, and only while no real app is on its way. -->
    <?php $anySoon = false; foreach ($waizApps as $a) if (($a['status'] ?? '') === 'coming_soon') { $anySoon = true; break; } ?>
    <?php if (!$anySoon): ?>
    <div class="app-card is-soon" aria-hidden="true">
      <div class="app-top">
        <span class="app-logo"><?= waizIcon('plus', '', 20) ?></span>
        <span class="app-tx"><span class="app-name"><?= te('apps.soon_title') ?></span></span>
      </div>
      <p class="app-tag"><?= te('apps.soon_sub') ?></p>
      <div class="app-foot"><span class="badge"><?= te('apps.status.coming_soon') ?></span></div>
    </div>
    <?php endif; ?>
  </div>
</section>

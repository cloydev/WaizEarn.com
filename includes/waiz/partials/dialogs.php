<?php
/**
 * The app chooser and the preferences sheet.
 *
 * Both are native <dialog> elements. That is not a stylistic preference: the
 * browser then owns focus containment, Escape, the top layer and making the
 * rest of the page inert — four things hand-rolled modals in this codebase have
 * each got wrong at least once.
 *
 * Both are server-rendered, so the app list is present with JavaScript off and
 * opening the chooser costs no request.
 *
 * Inherited from the including scope (includes/waiz/bootstrap.php):
 *
 * @var array<int,array<string,mixed>>      $waizApps       waizPublicApps()
 * @var array<string,mixed>|null            $waizPrimaryApp first openable app
 * @var string                              $waizLang       active language key
 * @var array<string,array<string,mixed>>   $waizLangs      offered languages
 */
global $waizApps, $waizPrimaryApp, $waizLang, $waizLangs;

$featured = null;
foreach ($waizApps as $candidate) {
    if (!empty($candidate['featured']) && $candidate['openable']) { $featured = $candidate; break; }
}
$featured ??= $waizPrimaryApp;
$others = array_values(array_filter($waizApps, static fn($a) => !$featured || $a['slug'] !== $featured['slug']));
?>

<!-- ======================= APP CHOOSER ======================= -->
<dialog class="wz-dialog" id="appDialog" aria-labelledby="appDlgTitle">
  <div class="wz-panel">
    <span class="wz-grip" aria-hidden="true"></span>
    <div class="wz-head">
      <div>
        <h2 id="appDlgTitle"><?= te('modal.title') ?></h2>
        <p><?= te('modal.sub') ?></p>
      </div>
      <button type="button" class="icon-btn" data-close-dialog aria-label="<?= te('modal.close') ?>">
        <?= waizIcon('x', '', 20) ?>
      </button>
    </div>

    <div class="wz-body">
      <label class="field" for="appSearch">
        <?= waizIcon('search', '', 17) ?>
        <input type="search" id="appSearch" autocomplete="off"
               placeholder="<?= te('modal.search') ?>" aria-label="<?= te('modal.search') ?>">
      </label>

      <?php if ($featured): ?>
        <p class="chooser-label" style="margin-top:var(--sp-4)"><?= te('apps.status.active') ?></p>
        <div class="chooser-list is-featured"<?= function_exists('whCardLayoutAttrs') ? whCardLayoutAttrs(whCardLayout(), true) : '' ?>>
          <a class="chooser-row <?= htmlspecialchars($featured['classes'] ?? 'effect-none', ENT_QUOTES, 'UTF-8') ?>" data-app-row
             data-name="<?= htmlspecialchars(mb_strtolower($featured['name'] . ' ' . $featured['tagline']), ENT_QUOTES, 'UTF-8') ?>"
             style="--ac:<?= htmlspecialchars($featured['accent'], ENT_QUOTES, 'UTF-8') ?>;--i:0"
             href="<?= htmlspecialchars($featured['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"
             aria-label="<?= htmlspecialchars(t('apps.open_named', ['name' => $featured['name']]), ENT_QUOTES, 'UTF-8') ?>">
            <span class="cr-fx" aria-hidden="true"></span>
            <img src="<?= htmlspecialchars($featured['logo'], ENT_QUOTES, 'UTF-8') ?>" width="42" height="42"
                 alt="<?= htmlspecialchars($featured['name'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy" decoding="async">
            <span class="cr-tx">
              <?php if (trim((string) $featured['badge']) !== ''): ?><span class="chooser-effect <?= strtolower(trim((string) $featured['badge'])) === 'new' ? 'is-new' : '' ?>"><?= htmlspecialchars($featured['badge'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
              <b><?= htmlspecialchars($featured['name'], ENT_QUOTES, 'UTF-8') ?></b>
              <small><?= htmlspecialchars($featured['tagline'], ENT_QUOTES, 'UTF-8') ?></small>
              <small class="app-meta"><?= htmlspecialchars($featured['regions'] ?: 'Global', ENT_QUOTES, 'UTF-8') ?> · <?= count($featured['languages']) ?> <?= count($featured['languages']) === 1 ? 'language' : 'languages' ?></small>
            </span>
            <span class="badge is-ok"><span class="dot is-live"></span><?= te('apps.status.active') ?></span>
            <span class="app-go"><?= waizIcon('arrow', '', 16) ?></span>
          </a>
        </div>
      <?php endif; ?>

      <p class="chooser-label"><?= te('apps.title') ?></p>
      <div class="chooser-list is-grid" id="chooserList"<?= function_exists('whCardLayoutAttrs') ? whCardLayoutAttrs(whCardLayout(), true) : '' ?>>
        <?php foreach ($others as $rowIndex => $a):
          $open  = $a['openable'];
          $tone  = $a['status'] === 'active' ? 'is-ok' : ($a['status'] === 'maintenance' ? 'is-warn' : '');
          $el    = $open ? 'a' : 'div';
          $attrs = $open
            ? ' href="' . htmlspecialchars($a['url'], ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener"'
              . ' aria-label="' . htmlspecialchars(t('apps.open_named', ['name' => $a['name']]), ENT_QUOTES, 'UTF-8') . '"'
            : ' aria-disabled="true" title="' . te('modal.unavailable') . '"';
        ?>
          <<?= $el ?> class="chooser-row <?= htmlspecialchars($a['classes'] ?? 'effect-none', ENT_QUOTES, 'UTF-8') ?>" data-app-row
             data-name="<?= htmlspecialchars(mb_strtolower($a['name'] . ' ' . $a['tagline']), ENT_QUOTES, 'UTF-8') ?>"
             style="--ac:<?= htmlspecialchars($a['accent'], ENT_QUOTES, 'UTF-8') ?>;--i:<?= (int) $rowIndex + 1 ?>"<?= $attrs ?>>
            <span class="cr-fx" aria-hidden="true"></span>
            <img src="<?= htmlspecialchars($a['logo'], ENT_QUOTES, 'UTF-8') ?>" width="42" height="42"
                 alt="<?= htmlspecialchars($a['name'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy" decoding="async">
            <span class="cr-tx">
              <?php if (trim((string) $a['badge']) !== ''): ?><span class="chooser-effect <?= strtolower(trim((string) $a['badge'])) === 'new' ? 'is-new' : '' ?>"><?= htmlspecialchars($a['badge'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
              <b><?= htmlspecialchars($a['name'], ENT_QUOTES, 'UTF-8') ?></b>
              <small><?= htmlspecialchars($a['tagline'], ENT_QUOTES, 'UTF-8') ?></small>
              <small class="app-meta"><?= htmlspecialchars($a['regions'] ?: 'Global', ENT_QUOTES, 'UTF-8') ?> · <?= count($a['languages']) ?> <?= count($a['languages']) === 1 ? 'language' : 'languages' ?></small>
            </span>
            <span class="cr-status">
              <span class="badge <?= $tone ?>"><?= htmlspecialchars(t('apps.status.' . $a['status']), ENT_QUOTES, 'UTF-8') ?></span>
              <?php $rowUntil = (int) ($a['status_until'] ?? ($a['maintenance']['until'] ?? 0)); ?>
              <?php if (!$open && $rowUntil > time()): ?>
                <span class="cr-countdown" data-waiz-countdown="<?= $rowUntil ?>"
                      data-waiz-countdown-prefix="<?= $a['status'] === 'maintenance' ? 'Back' : 'Opens' ?>">Back soon</span>
              <?php endif; ?>
            </span>
            <?php if ($open): ?><span class="app-go"><?= waizIcon('arrow', '', 16) ?></span><?php endif; ?>
          </<?= $el ?>>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="wz-foot"><?= waizIcon('shield', '', 15) ?><span><?= te('modal.note') ?></span></div>
  </div>
</dialog>

<!-- ======================= PREFERENCES ======================= -->
<dialog class="wz-dialog" id="prefsDialog" aria-labelledby="prefsDlgTitle">
  <div class="wz-panel">
    <span class="wz-grip" aria-hidden="true"></span>
    <div class="wz-head">
      <div><h2 id="prefsDlgTitle"><?= te('prefs.title') ?></h2></div>
      <button type="button" class="icon-btn" data-close-dialog aria-label="<?= te('prefs.close') ?>">
        <?= waizIcon('x', '', 20) ?>
      </button>
    </div>

    <div class="wz-body">
      <div class="pref-group">
        <h3><?= te('prefs.appearance') ?></h3>
        <div class="pref-row">
          <span><?= te('prefs.theme') ?></span>
          <button type="button" class="theme-switch theme-switch-wide" data-theme-toggle
                  role="switch" aria-checked="false" aria-label="<?= te('prefs.theme') ?>">
            <span class="theme-switch-label theme-dark-label"><?= te('prefs.theme.dark') ?></span>
            <span class="theme-switch-track" aria-hidden="true">
              <?= waizIcon('moon', 'theme-switch-moon', 13) ?>
              <?= waizIcon('sun', 'theme-switch-sun', 13) ?>
              <i class="theme-switch-thumb"></i>
            </span>
            <span class="theme-switch-label theme-light-label"><?= te('prefs.theme.light') ?></span>
          </button>
        </div>
      </div>

      <div class="pref-group">
        <h3><?= te('prefs.language') ?></h3>
        <div class="lang-list">
          <?php foreach ($waizLangs as $code => $meta):
              $on = $code === $waizLang; $qs = $_GET; $qs['lang'] = $code; ?>
            <a class="pop-item" href="?<?= htmlspecialchars(http_build_query($qs), ENT_QUOTES, 'UTF-8') ?>"
               hreflang="<?= htmlspecialchars(waizHtmlLang($code), ENT_QUOTES, 'UTF-8') ?>"
               <?= $on ? 'aria-current="true"' : '' ?>>
              <?= waizIcon('globe', '', 16) ?>
              <?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?>
              <?= $on ? '<span class="tick">' . waizIcon('check', '', 16) . '</span>' : '' ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="pref-group">
        <h3><?= te('prefs.access') ?></h3>
        <div class="pref-row">
          <span><?= te('prefs.text_size') ?></span>
          <div class="seg" role="group" aria-label="<?= te('prefs.text_size') ?>">
            <button type="button" data-text-set="default"><?= te('prefs.text.default') ?></button>
            <button type="button" data-text-set="large"><?= te('prefs.text.large') ?></button>
            <button type="button" data-text-set="larger"><?= te('prefs.text.larger') ?></button>
          </div>
        </div>
        <label class="switch">
          <span><?= te('prefs.contrast') ?></span>
          <input type="checkbox" id="prefContrast"><span class="track"></span>
        </label>
        <label class="switch">
          <span><?= te('prefs.motion') ?></span>
          <input type="checkbox" id="prefMotion"><span class="track"></span>
        </label>
        <label class="switch">
          <span><?= te('prefs.underline') ?></span>
          <input type="checkbox" id="prefUnderline"><span class="track"></span>
        </label>
        <p class="pref-note"><?= te('prefs.stored') ?></p>
        <button type="button" class="btn btn-ghost btn-sm" id="prefReset" style="margin-top:12px">
          <?= waizIcon('refresh', '', 15) ?><?= te('prefs.reset') ?>
        </button>
      </div>
    </div>
  </div>
</dialog>

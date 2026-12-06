<?php
/**
 * Waiz Earn — Status.
 *
 * Honest by construction: what the Waiz Earn team has SET (app availability and
 * maintenance, from wh_apps and protected/maintenance.json, with when it last
 * changed) and what our records MEASURE (withdrawals waiting, how long recent
 * ones took). It is not automatic uptime monitoring and never claims "all
 * systems operational".
 *
 * 2026-11-04: uses the full bootstrap so the registry is the real one. Through
 * the light layer the database was never opened and the page showed the
 * built-in fallback list instead of the configured apps.
 */
require_once __DIR__ . '/includes/waiz/seo.php';
waizSearchHeaders(false);
require __DIR__ . '/includes/waiz/bootstrap.php';
require_once __DIR__ . '/shared/maintenance.php';
require_once __DIR__ . '/shared/payout-transparency.php';
waizSearchHeaders();

/** @var array<int,array<string,mixed>> $waizApps */
global $waizApps;

$maintFile = __DIR__ . '/protected/maintenance.json';
$maintChanged = is_file($maintFile) ? (int) filemtime($maintFile) : 0;
$pt = null;
try { $pt = waizPayoutTransparency(30); } catch (Throwable $e) { error_log('status figures: ' . $e->getMessage()); }
$notice = trim(waizSetting('status_notice', ''));
$manila = new DateTimeZone('Asia/Manila');
$when = static fn(int $ts): string => (new DateTimeImmutable('@' . $ts))->setTimezone($manila)->format('j M Y, H:i') . ' (Manila)';
$now = (new DateTimeImmutable('now', $manila))->format('j M Y, H:i');

$canonical = waizSearchUrl('status.php');
$crumbs = [['Waiz Earn', './', ''], [t('foot.status'), null, 'status.php']];
waizPageOpen([
    'title' => 'Status | Waiz Earn',
    'description' => 'Waiz Earn app availability and maintenance as set by the team, and how long withdrawals are currently waiting, from our own records.',
    'canonical' => $canonical,
    'css' => ['pages'],
    'graph' => [
        ['@type' => 'WebPage', '@id' => $canonical . '#webpage', 'url' => $canonical, 'name' => 'Status | Waiz Earn', 'inLanguage' => 'en',
         'isPartOf' => ['@id' => waizSearchUrl() . '#website'], 'breadcrumb' => ['@id' => $canonical . '#breadcrumb']],
        waizBreadcrumbGraph($canonical, $crumbs),
    ],
]);
waizPageHero([
    'crumbs' => $crumbs,
    'eyebrow' => t('foot.trust'),
    'title' => 'Status',
    'lede' => 'App availability and maintenance as set by the Waiz Earn team, and how long withdrawals are currently waiting. Not automatic monitoring.',
    'meta' => [['clock', 'Page generated ' . $now . ' (Manila)'], ['server', $maintChanged ? 'Maintenance settings last changed ' . $when($maintChanged) : 'No maintenance has been recorded']],
]);
?>
<div class="container page-body">
  <?php if ($notice !== ''): ?>
    <div class="callout is-warn reveal" style="margin-bottom:24px"><?= waizIcon('alert') ?><p><strong>Notice from the team:</strong> <?= e($notice) ?></p></div>
  <?php endif; ?>

  <section aria-labelledby="appsTitle">
    <div class="section-head reveal"><p class="eyebrow">01</p><h2 id="appsTitle">Apps</h2><p class="lede">Set by the team. If an app has a problem that has not been announced yet, it will not show here until the team updates it.</p></div>
    <?php if (!$waizApps): ?>
      <div class="status-msg is-warn"><?= waizIcon('alert') ?><p>The app list could not be loaded right now.</p></div>
    <?php else: ?>
    <div class="status-grid">
      <?php foreach ($waizApps as $i => $a):
          $m = (array) ($a['maintenance'] ?? []);
          [$cls, $label] = waizAppStatusLabel($a);
          $world = waizWorld((string) $a['slug']);
          if ($a['status'] === 'coming_soon') $line = 'Not open yet.' . (!empty($a['status_until']) && (int) $a['status_until'] > time() ? ' Scheduled to open ' . $when((int) $a['status_until']) . '.' : '');
          elseif (!empty($m['active'])) $line = 'Under maintenance' . (!empty($m['until']) ? ' until ' . $when((int) $m['until']) : '') . '.' . (($m['message'] ?? '') !== '' ? ' ' . $m['message'] : '');
          elseif (!empty($m['scheduled'])) $line = 'Open. Maintenance is scheduled from ' . $when((int) $m['starts_at']) . '.';
          else $line = 'Open — no maintenance announced.'; ?>
        <article class="status-card reveal" style="--i:<?= (int) $i ?>;--card-rgb:<?= e(waizHexRgb($world['acc'] ?? '#8FE3F2')) ?>">
          <header><?= waizLogoTag($a, '', '44px', '', 'lazy') ?><div><h3><?= e((string) $a['name']) ?></h3><span class="badge <?= e($cls) ?>"><span class="dot"></span><?= e($label) ?></span></div></header>
          <p><?= e($line) ?></p>
          <?php if ($a['openable']): ?><a class="link-arrow" href="<?= e((string) $a['url']) ?>" target="_blank" rel="noopener"><?= e(t('apps.open_named', ['name' => (string) $a['name']])) ?><?= waizIcon('external') ?></a><?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>

  <section class="section" id="payouts" aria-labelledby="payTitle">
    <div class="section-head reveal"><p class="eyebrow">02</p><h2 id="payTitle">Withdrawals</h2><p class="lede">Measured from Waiz Earn's own records. Requested, approved and sent are different states; only sent ones count as paid.</p></div>
    <?php if (!$pt): ?>
      <div class="status-msg is-warn"><?= waizIcon('alert') ?><p>Withdrawal figures could not be produced right now. This is a problem on our side, not a zero.</p></div>
    <?php else: ?>
    <div class="status-grid">
      <?php foreach ($pt['apps'] as $slug => $a): $world = waizWorld((string) $slug); ?>
        <article class="status-card reveal" style="--card-rgb:<?= e(waizHexRgb($world['acc'] ?? '#8FE3F2')) ?>">
          <header><div><h3><?= e((string) $a['name']) ?></h3></div></header>
          <?php if (!$a['available']): ?>
            <p>No figures available right now.</p>
          <?php else: ?>
          <dl>
            <div><dt>Waiting for review</dt><dd><?= number_format((int) $a['pending_count']) ?></dd></div>
            <div><dt>Oldest waiting</dt><dd><?= $a['oldest_pending_days'] === null ? '—' : (int) $a['oldest_pending_days'] . ' day' . ((int) $a['oldest_pending_days'] === 1 ? '' : 's') ?></dd></div>
            <div><dt>Typical time to send (<?= (int) $pt['recent_days'] ?> days)</dt><dd><?= $a['median_hours'] === null ? 'None sent' : e($a['median_hours'] . ' h') ?></dd></div>
            <div><dt>Based on</dt><dd><?= $a['median_hours'] === null ? '—' : e($a['median_sample'] . ' payouts') ?></dd></div>
          </dl>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
    <p class="small muted" style="margin-top:14px">Figures produced <?= e($when((int) strtotime((string) $pt['generated_at']))) ?>. <?= e((string) $pt['source']) ?> How they are counted: <a href="payments#transparency">Payments and Rewards</a>.</p>
    <?php endif; ?>
  </section>

  <section class="section" id="report" aria-labelledby="repTitle">
    <div class="section-head reveal"><p class="eyebrow">03</p><h2 id="repTitle">Report a problem</h2></div>
    <div class="panel reveal">
      <p>Contact support from the app (Help › Support) with what you saw and when. For a security problem, see <a href="about#security">Security reports</a>.</p>
    </div>
  </section>
</div>
<?php waizPageClose();

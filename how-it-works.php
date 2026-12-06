<?php
/**
 * Waiz Earn — How it works.
 *
 * Three steps, then the honest part: eligibility, separate balances, where
 * rewards come from, how redemption works and the app-specific requirements a
 * player should know BEFORE committing time. The exact numbers live on
 * payments.php (read from what each app enforces), so they cannot drift here.
 */
require_once __DIR__ . '/includes/waiz/seo.php';
waizSearchHeaders(false);
require __DIR__ . '/includes/waiz/bootstrap.php';
waizSearchHeaders();

/** @var array<int,array<string,mixed>> $waizApps */
global $waizApps;

$canonical = waizSearchUrl('how-it-works.php');
$crumbs = [['Waiz Earn', './', ''], [t('nav.how'), null, 'how-it-works.php']];
$sections = [
    'apps' => 'Separate apps, one front door',
    'eligibility' => 'Who can take part',
    'balances' => 'Balances are separate',
    'ads' => 'Where rewards come from',
    'redeem' => 'How redemption works',
    'requirements' => 'App-specific requirements',
    'not' => 'What does not earn',
];
waizPageOpen([
    'title' => t('how.title') . ' | Waiz Earn',
    'description' => 'How Waiz Earn works: choose an app on Telegram, read its rules, take part. Eligibility, separate balances, advertising and redemption explained.',
    'canonical' => $canonical,
    'nav' => 'how',
    'css' => ['pages'],
    'modules' => ['doc'],
    'graph' => [
        ['@type' => 'WebPage', '@id' => $canonical . '#webpage', 'url' => $canonical, 'name' => t('how.title'), 'inLanguage' => 'en',
         'isPartOf' => ['@id' => waizSearchUrl() . '#website'], 'breadcrumb' => ['@id' => $canonical . '#breadcrumb']],
        waizBreadcrumbGraph($canonical, $crumbs),
    ],
]);
waizPageHero([
    'crumbs' => $crumbs,
    'eyebrow' => t('foot.product'),
    'title' => t('how.title'),
    'lede' => t('how.lede'),
    'actions' => '<a class="btn btn-cta" href="./#choose">' . waizIcon('grid') . te('nav.choose') . '</a><a class="btn btn-outline" href="payments#s3">' . waizIcon('shield') . te('apps.rules_link') . '</a>',
]);
?>
<div class="container page-body">
  <section aria-labelledby="stepsTitle">
    <h2 id="stepsTitle" class="sr-only"><?= te('home.how.title') ?></h2>
    <ol class="steps is-row reveal-steps">
      <li class="reveal" style="--i:0"><h3><?= te('home.how.1') ?></h3><p><?= te('home.how.1_sub') ?></p></li>
      <li class="reveal" style="--i:1"><h3><?= te('home.how.2') ?></h3><p><?= te('home.how.2_sub') ?></p></li>
      <li class="reveal" style="--i:2"><h3><?= te('home.how.3') ?></h3><p><?= te('home.how.3_sub') ?></p></li>
    </ol>
  </section>

  <div class="doc" style="margin-top:32px">
    <?php waizDocToc($sections); ?>
    <div class="doc-main">
      <section class="doc-sec" id="apps"><?= waizSecHead(1, $sections['apps']) ?>
        <p>Waiz Earn is a group of free apps that run inside Telegram. This website introduces them and links to the official bots; the activities themselves happen in the apps.</p>
        <div class="res-list is-boxed">
          <?php foreach ($waizApps as $a): [$cls, $label] = waizAppStatusLabel($a); ?>
            <a class="res-link" href="<?= e(waizSearchAppPath((string) $a['slug'])) ?>">
              <span class="res-ic" style="background:none;border:0"><?= waizLogoTag($a, '', '40px', '', 'lazy') ?></span>
              <span class="res-tx"><b><?= e((string) $a['name']) ?> <span class="badge <?= e($cls) ?>" style="margin-left:6px"><span class="dot"></span><?= e($label) ?></span></b><small><?= e(waizAppSub($a)) ?></small></span>
              <?= waizIcon('chevron', 'res-go') ?>
            </a>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="doc-sec" id="eligibility"><?= waizSecHead(2, $sections['eligibility']) ?>
        <ul>
          <li>You need a Telegram account. Your Waiz Earn identity in each app is tied to it.</li>
          <li>One person, one account. Running several accounts is not allowed.</li>
          <li>Withdrawal methods depend on your region; each app shows only the methods it supports where you are.</li>
          <li>The minimum age that applies across Telegram, the payment providers and the regions served is still being confirmed by the operator; see the <a href="terms#s2">Terms</a>.</li>
        </ul>
      </section>

      <section class="doc-sec" id="balances"><?= waizSecHead(3, $sections['balances']) ?>
        <p><strong>Learnify, Hearnify and Pald Earn each keep their own balance with their own minimum.</strong> Balances are never pooled: reaching a minimum in one app does not unlock a withdrawal in another, and nothing earned in one app can be spent in another.</p>
        <p>Points and other in-app units are game rewards. They become money only when a withdrawal is actually sent.</p>
      </section>

      <section class="doc-sec" id="ads"><?= waizSecHead(4, $sections['ads']) ?>
        <p>Rewards are funded by advertising. When you choose to watch a rewarded advertisement in an app, the ad network pays for it, and that revenue is what pays out. Apps say before an activity whether it includes an advertisement.</p>
        <p>That is why reward amounts, daily limits and withdrawal minimums exist: what is paid out has to stay within what advertising actually earns. You never pay anything to take part or to withdraw.</p>
      </section>

      <section class="doc-sec" id="redeem"><?= waizSecHead(5, $sections['redeem']) ?>
        <ol>
          <li><strong>Request</strong> a withdrawal inside the app that holds the balance, once you meet its minimum.</li>
          <li><strong>Review:</strong> the team checks each request by hand. <em>Approved</em> means ready for transfer — not yet paid.</li>
          <li><strong>Sent:</strong> a withdrawal is complete only when it is marked sent or paid together with the transfer's payment reference.</li>
          <li><strong>Declined</strong> requests return the balance, with the reason.</li>
        </ol>
        <p>No processing time is promised yet; the <a href="payments#transparency">payment records</a> show how long recent withdrawals actually took, and <a href="status">Status</a> shows what is waiting now.</p>
      </section>

      <section class="doc-sec" id="requirements"><?= waizSecHead(6, $sections['requirements']) ?>
        <p>Each app shows what a conversion or withdrawal needs on its own screen, <strong>before</strong> you start, and those requirements are fixed when your request begins.</p>
        <p>Inviting friends is optional everywhere. It can earn a bonus; it is never a condition for withdrawing. <a href="payments#s3">How a withdrawal works</a>.</p>
      </section>

      <section class="doc-sec" id="not"><?= waizSecHead(7, $sections['not']) ?>
        <ul>
          <li>Activities completed by bots, scripts, emulators or any automation.</li>
          <li>Duplicate, incomplete or interrupted activities, including skipping a required advertisement.</li>
          <li>Activity from more than one account per person.</li>
        </ul>
        <p>Waiz Earn is not employment, an investment or a guaranteed source of income. See the <a href="terms#s7">Terms</a> for the full list.</p>
      </section>
    </div>
  </div>
</div>
<?php waizPageClose();

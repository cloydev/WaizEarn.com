<?php
/**
 * Waiz Earn — Help and safety.
 *
 * Official channels first, then help by app, a searchable FAQ (the search is an
 * enhancement: every answer is in the HTML), how to recognise impersonation and
 * what to include for a faster answer. Availability comes from the registry.
 */
require_once __DIR__ . '/includes/waiz/seo.php';
waizSearchHeaders(false);
require __DIR__ . '/includes/waiz/bootstrap.php';
waizSearchHeaders();

/** @var array<int,array<string,mixed>> $waizApps */
global $waizApps;

$l = waizOfficialLinks();
$canonical = waizSearchUrl('help.php');
$crumbs = [['Waiz Earn', './', ''], [t('nav.help'), null, 'help.php']];
/* Extra answers (English): each one is checked against the rules the apps enforce. */
$moreFaq = [
    ['Do I have to invite friends to withdraw?', 'No. Inviting friends is optional in every app. It can earn a bonus, but it is never a condition for withdrawing. Each app shows what a withdrawal needs on its own withdrawal screen; see <a href="payments#s3">Payments and Rewards</a>.'],
    ['My withdrawal is still pending. What should I do?', 'Requests are reviewed by hand and no processing time is promised yet. <a href="status#payouts">Status</a> shows how many requests are waiting and how long recent ones took. If yours has waited noticeably longer, contact support from the app with its reference.'],
    ['Someone messaged me saying they are Waiz Earn. Is it real?', 'Only the channels on this page are official. Waiz Earn never asks for your wallet PIN, a one-time code, a password, your Telegram login code or a payment to release a reward. See <a href="#safety">how to report impersonation</a>.'],
    ['Why can I not see an app?', 'An app under maintenance or not yet open cannot be launched. The card shows its status, and <a href="status">Status</a> explains what the team has announced.'],
];
waizPageOpen([
    'title' => t('help.title') . ' | Waiz Earn',
    'description' => 'Get help with Waiz Earn: official Telegram channels, answers to common questions, app availability and how to recognise impersonation.',
    'canonical' => $canonical,
    'nav' => 'help',
    'css' => ['pages'],
    'modules' => ['help'],
    'graph' => [
        ['@type' => 'WebPage', '@id' => $canonical . '#webpage', 'url' => $canonical, 'name' => t('help.title'), 'inLanguage' => 'en',
         'isPartOf' => ['@id' => waizSearchUrl() . '#website'], 'breadcrumb' => ['@id' => $canonical . '#breadcrumb']],
        waizBreadcrumbGraph($canonical, $crumbs),
    ],
]);
waizPageHero(['crumbs' => $crumbs, 'eyebrow' => t('foot.trust'), 'title' => t('help.title'), 'lede' => t('help.lede')]);
?>
<div class="container page-body">
  <section aria-labelledby="chanTitle">
    <div class="section-head reveal"><p class="eyebrow">01</p><h2 id="chanTitle">Official channels</h2><p class="lede">These are the only official ones. Anything else using our name is not us.</p></div>
    <ul class="res-list is-boxed reveal" role="list">
      <li><a class="res-link" href="<?= e($l['channel']) ?>" target="_blank" rel="noopener"><span class="res-ic"><?= waizIcon('send') ?></span><span class="res-tx"><b><?= te('help.telegram') ?></b><small>t.me/waizearn — <?= te('help.telegram_sub') ?></small></span><?= waizIcon('external', 'res-go') ?><span class="sr-only"><?= te('a11y.opens_telegram') ?></span></a></li>
      <li><a class="res-link" href="<?= e($l['support']) ?>" target="_blank" rel="noopener"><span class="res-ic"><?= waizIcon('message') ?></span><span class="res-tx"><b><?= te('help.support') ?></b><small>@learnifyapp_bot — <?= te('help.support_sub') ?></small></span><?= waizIcon('external', 'res-go') ?><span class="sr-only"><?= te('a11y.opens_telegram') ?></span></a></li>
      <li><a class="res-link" href="mailto:<?= e($l['email']) ?>"><span class="res-ic"><?= waizIcon('mail') ?></span><span class="res-tx"><b>Email</b><small><?= e($l['email']) ?></small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
      <li><a class="res-link" href="account-tools"><span class="res-ic"><?= waizIcon('key') ?></span><span class="res-tx"><b><?= te('foot.account_tools') ?></b><small>Move a balance from the old Waiz Earn website</small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
    </ul>
  </section>

  <section class="section" aria-labelledby="byAppTitle">
    <div class="section-head reveal"><p class="eyebrow">02</p><h2 id="byAppTitle">Help with a specific app</h2><p class="lede">Balances and rules are per app. Inside each app, Help › Support links your message to your account and gives you a reference.</p></div>
    <div class="app-help reveal">
      <?php foreach ($waizApps as $a): [$cls, $label] = waizAppStatusLabel($a); ?>
        <a href="<?= e(waizSearchAppPath((string) $a['slug'])) ?>"><?= waizLogoTag($a, '', '40px', '', 'lazy') ?><span><b><?= e((string) $a['name']) ?></b><small><?= e($label) ?> · <?= e(waizAppSub($a)) ?></small></span></a>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section" id="faq" aria-labelledby="faqTitle">
    <div class="section-head reveal"><p class="eyebrow">03</p><h2 id="faqTitle"><?= te('faq.title') ?></h2></div>
    <div class="field search-field help-search needs-js">
      <label for="faqSearch" class="sr-only"><?= te('help.search') ?></label>
      <?= waizIcon('search') ?>
      <input type="search" id="faqSearch" placeholder="<?= te('help.search') ?>" autocomplete="off" data-faq-search>
    </div>
    <div class="faq" data-faq>
      <?php for ($i = 1; $i <= 7; $i++): ?>
        <details id="q<?= $i ?>"><summary><?= te('faq.q' . $i) ?><?= waizIcon('plus') ?></summary><div class="faq-a"><p><?= te('faq.a' . $i) ?></p></div></details>
      <?php endfor; ?>
      <?php foreach ($moreFaq as $k => [$q, $a]): ?>
        <details id="q<?= 8 + $k ?>" lang="en"><summary><?= e($q) ?><?= waizIcon('plus') ?></summary><div class="faq-a"><p><?= $a ?></p></div></details>
      <?php endforeach; ?>
    </div>
    <p class="status-msg" data-faq-empty hidden role="status"><?= waizIcon('info') ?><span><?= te('help.search_none') ?></span></p>
  </section>

  <section class="section" id="safety" aria-labelledby="safetyTitle">
    <div class="section-head reveal"><p class="eyebrow">04</p><h2 id="safetyTitle">Impersonation and scams</h2></div>
    <div class="grid-2">
      <div class="panel reveal">
        <h3>Waiz Earn will never ask for</h3>
        <ul class="never-list" role="list">
          <li><?= waizIcon('x') ?>Your GCash, Maya or other wallet PIN</li>
          <li><?= waizIcon('x') ?>A one-time code (OTP) or your Telegram login code</li>
          <li><?= waizIcon('x') ?>A bank password or a wallet recovery phrase</li>
          <li><?= waizIcon('x') ?>Any payment or "release fee" to receive a reward</li>
        </ul>
      </div>
      <div class="panel reveal" style="--i:1">
        <h3>If someone does</h3>
        <p>Do not send the information. Report the account from Help › Support in the app (category: Impersonation) or by email to <a href="mailto:<?= e($l['email']) ?>"><?= e($l['email']) ?></a>, with a screenshot and the account's username.</p>
        <p>Official accounts are listed on <a href="about#official">About and contact</a>.</p>
      </div>
    </div>
  </section>

  <section class="section" aria-labelledby="tipsTitle">
    <div class="section-head reveal"><p class="eyebrow">05</p><h2 id="tipsTitle">Getting a useful answer faster</h2></div>
    <ol class="steps is-row reveal-steps">
      <li class="reveal"><h3>Which app</h3><p>Balances and rules are per app, so this is the first thing support needs.</p></li>
      <li class="reveal" style="--i:1"><h3>What happened, and when</h3><p>What you expected, what happened instead, and a rough date and time.</p></li>
      <li class="reveal" style="--i:2"><h3>The reference</h3><p>For a withdrawal, the reference from your withdrawal history. Never a password or code.</p></li>
    </ol>
  </section>

  <section class="section" aria-labelledby="polTitle">
    <div class="section-head reveal"><p class="eyebrow">06</p><h2 id="polTitle">Rules and policies</h2></div>
    <ul class="res-list is-boxed reveal" role="list">
      <li><a class="res-link" href="how-it-works"><span class="res-ic"><?= waizIcon('book') ?></span><span class="res-tx"><b><?= te('nav.how') ?></b><small>Eligibility, balances, advertising and redemption.</small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
      <li><a class="res-link" href="payments"><span class="res-ic"><?= waizIcon('banknote') ?></span><span class="res-tx"><b><?= te('foot.payments') ?></b><small>Withdrawal rules, fees and payment records.</small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
      <li><a class="res-link" href="status"><span class="res-ic"><?= waizIcon('server') ?></span><span class="res-tx"><b><?= te('foot.status') ?></b><small>Maintenance and withdrawals waiting.</small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
      <li><a class="res-link" href="terms"><span class="res-ic"><?= waizIcon('scale') ?></span><span class="res-tx"><b><?= te('foot.terms') ?></b><small>The rules for accounts and rewards.</small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
      <li><a class="res-link" href="privacy"><span class="res-ic"><?= waizIcon('lock') ?></span><span class="res-tx"><b><?= te('foot.privacy') ?></b><small>What is collected and why.</small></span><?= waizIcon('chevron', 'res-go') ?></a></li>
    </ul>
  </section>
</div>
<?php waizPageClose();

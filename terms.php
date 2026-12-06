<?php
/**
 * Waiz Earn — Terms and Conditions.
 *
 * These terms describe the mechanics the system actually implements — separate
 * balances per app, ad-funded rewards, per-app minimums, no purchases — and
 * stop where the operator's legal facts begin (minimum age, governing law and
 * operator identity are visibly pending).
 *
 * 2026-11-04 (Crystal Odyssey redesign): layout only.
 * 2026-11-04 (later the same day): "Your content" now discloses points back for payout reviews
 * (shared/payout-reviews.php), a material change, so the review date moved to 4 November 2026.
 */
require __DIR__ . '/includes/waiz/ui.php';

$sections = [
    's1' => 'The service', 's2' => 'Eligibility', 's3' => 'Your account', 's4' => 'Points, balances and rewards', 's5' => 'Redemption',
    's6' => 'Advertising', 's7' => 'What is not allowed', 's8' => 'Incorrect rewards and technical errors', 's9' => 'Suspension and closure',
    's10' => 'Availability and maintenance', 's11' => 'Your content', 's12' => 'Our content', 's13' => 'Third-party services', 's14' => 'Liability',
    's15' => 'Changes, law and contact',
];
waizLegalOpen('terms.php', 'Terms and Conditions', '4 November 2026',
    'These terms apply to this website and to the Waiz Earn apps. By using them you agree to what is set out below. If you do not agree, please do not use the service.',
    ['eyebrow' => t('foot.legal'), 'iso' => '2026-11-04']);
?>
<div class="container page-body">
  <div class="doc">
    <?php waizDocToc($sections); ?>
    <div class="doc-main">

<section class="doc-sec" id="s1"><?= waizSecHead(1, $sections['s1']) ?>
  <p>Waiz Earn is a rewards platform. It is a collection of applications that run inside Telegram, in which you complete supported activities and collect rewards according to each application's rules.</p>
  <p><strong>Waiz Earn is not employment, an investment, a bank, a lottery, or a guaranteed source of income.</strong> Nothing in the service should be understood as a promise of earnings.</p>
</section>

<section class="doc-sec" id="s2"><?= waizSecHead(2, $sections['s2']) ?>
  <p>You need a Telegram account to use the apps, and you must satisfy Telegram's own requirements. Redemption providers set their own conditions, including minimum age and identity requirements, and those apply to you independently of these terms.</p>
  <div class="callout is-warn"><?= waizIcon('alert') ?><p><strong>Minimum age pending confirmation.</strong> A single minimum age across our regions and providers is being confirmed and will be stated here.</p></div>
</section>

<section class="doc-sec" id="s3"><?= waizSecHead(3, $sections['s3']) ?>
  <p>Your Waiz Earn identity is tied to your Telegram account. You are responsible for keeping access to that account secure, and for everything done through it.</p>
  <p><strong>One person, one account.</strong> Operating more than one account, whether directly or through another person, is not permitted.</p>
  <p>If you played on the original Waiz Earn website, you may still be able to migrate that balance. Migration is a one-time move, and once completed it cannot be reversed.</p>
</section>

<section class="doc-sec" id="s4"><?= waizSecHead(4, $sections['s4']) ?>
  <ul>
    <li><strong>Points are not money.</strong> They are a record of activity within an app. They have no cash value outside the service and cannot be sold, transferred between people or exchanged other than through the redemption process in section 5.</li>
    <li><strong>Balances are separate per app.</strong> Each app keeps its own balance and its own rules. A balance in one app is not spendable in another and they are not combined.</li>
    <li><strong>Rewards depend on eligible activity.</strong> An activity that is incomplete, duplicated, automated or otherwise outside an app's rules does not earn.</li>
    <li><strong>Rates and rules can change.</strong> Reward amounts, activity limits and redemption minimums are set per app and may be adjusted. Changes apply from when they are made and do not reduce a balance you have already accrued.</li>
  </ul>
</section>

<section class="doc-sec" id="s5"><?= waizSecHead(5, $sections['s5']) ?>
  <p>You can request a redemption inside the app that holds the balance, once you meet that app's minimum. Redemption is subject to:</p>
  <ul>
    <li>the minimum balance for that app,</li>
    <li>the redemption methods supported in your region,</li>
    <li>any processing fee shown to you <strong>before</strong> you confirm,</li>
    <li>a review for eligibility and abuse.</li>
  </ul>
  <p>Any fee is displayed on the request screen before you confirm, and the amount you will receive is shown net of it. We do not deduct a charge you were not shown.</p>
  <p>Requests are reviewed before payment. We do not promise a processing time, because it depends on the provider and on the review. Providing correct payout details is your responsibility; a payment sent to details you supplied incorrectly cannot always be recovered.</p>
</section>

<section class="doc-sec" id="s6"><?= waizSecHead(6, $sections['s6']) ?>
  <p>Rewards in the apps are funded by advertising. Some activities require you to watch a rewarded advertisement before the reward is credited, and that will always be made clear before you start.</p>
  <p>Attempting to obtain a reward without genuinely completing the advertisement — including through blockers, automation or interfering with the ad network's verification — is a breach of section 7.</p>
</section>

<section class="doc-sec" id="s7"><?= waizSecHead(7, $sections['s7']) ?>
  <ul>
    <li>More than one account per person.</li>
    <li>Bots, scripts, emulators, automation or any tool that completes activities for you.</li>
    <li>Interfering with reward calculation, advertisement verification or the redemption process.</li>
    <li>Exploiting a bug rather than reporting it.</li>
    <li>Buying, selling, renting or transferring accounts.</li>
    <li>Fake, abusive or misleading ratings and reviews.</li>
    <li>Harassment of other users, of our team, or of our support channels.</li>
    <li>Attempting to gain unauthorised access to any part of the service.</li>
    <li>Using the service where doing so would breach the law that applies to you.</li>
  </ul>
</section>

<section class="doc-sec" id="s8"><?= waizSecHead(8, $sections['s8']) ?>
  <p>If a fault credits you with something you did not earn, we may correct the balance. We will not remove rewards you legitimately earned in order to fix an unrelated problem.</p>
  <p>If a fault costs you a reward you did earn, tell support and we will look at the record and put it right where we can.</p>
</section>

<section class="doc-sec" id="s9"><?= waizSecHead(9, $sections['s9']) ?>
  <p>We may suspend or close an account that breaches these terms. Where a breach is established, an affected balance may be withheld, and a pending redemption may be refused.</p>
  <p>We aim to tell you why, and you can respond through support. Where a suspension turns out to be mistaken, the account and its balance are restored.</p>
  <p>You can stop using the service at any time and ask us to close your account.</p>
</section>

<section class="doc-sec" id="s10"><?= waizSecHead(10, $sections['s10']) ?>
  <p>The service is provided as it is. Apps go down for maintenance, are updated, and occasionally break. An app may be unavailable in your region. We do not guarantee uninterrupted availability, and an outage does not by itself entitle you to compensation.</p>
</section>

<section class="doc-sec" id="s11"><?= waizSecHead(11, $sections['s11']) ?>
  <p>If you submit a review, a display name or any other content, you keep ownership of it and you give us permission to display it publicly within the service. You are responsible for what you submit. You can edit or delete your own review at any time. We may hide content that breaches these terms; for reviews, only under the published <a href="reviews#policy">review policy</a>, with the reason shown to you, and we never change what you wrote. Reviews are never bought. After a payout in Learnify, Hearnify or Pald Earn you may rate that app from the link in your receipt and get 3% of that payout back in its Points, once per app, whatever rating you give; such reviews are labelled “Points back”. Leaving a review is never a condition of support or of a withdrawal.</p>
</section>

<section class="doc-sec" id="s12"><?= waizSecHead(12, $sections['s12']) ?>
  <p>The Waiz Earn name, logo, application names, designs, text and software belong to us or to our licensors. You may not copy, reproduce or build a competing service from them without permission.</p>
</section>

<section class="doc-sec" id="s13"><?= waizSecHead(13, $sections['s13']) ?>
  <p>The service depends on third parties, including Telegram, Google, redemption providers and advertising networks. Each has its own terms and its own privacy policy, and those apply to you when you use them.</p>
  <p><strong>We are not affiliated with, sponsored by or endorsed by any of them.</strong> Where we name a redemption provider, we are describing a method you can use, not claiming a partnership.</p>
</section>

<section class="doc-sec" id="s14"><?= waizSecHead(14, $sections['s14']) ?>
  <p>Nothing in these terms limits liability that cannot lawfully be limited, and nothing here takes away consumer rights the law in your country gives you.</p>
  <p>Beyond that, we are not liable for indirect or consequential loss, for loss caused by a third-party service we do not control, or for loss arising from your breach of these terms.</p>
</section>

<section class="doc-sec" id="s15"><?= waizSecHead(15, $sections['s15']) ?>
  <p>We may update these terms. The review date at the top will change, and where a change is material we will say so in the apps. Continuing to use the service after that means you accept the updated terms.</p>
  <div class="callout is-warn"><?= waizIcon('alert') ?><p><strong>Governing law and operator identity pending.</strong> The operating entity, its registered address and the governing law for these terms are being confirmed and will be stated here.</p></div>
  <p>Questions about these terms: email <a href="mailto:contact@waizearn.com">contact@waizearn.com</a>, message the <a href="https://t.me/waizearn" target="_blank" rel="noopener">official Telegram channel</a>, or use the support link in any app.</p>
</section>

    </div>
  </div>
</div>
<?php waizPageClose();

<?php
/**
 * Waiz Earn — Privacy Policy.
 *
 * Written from the actual implementation, not a template. The review date is
 * hard-coded and bumped by hand when the policy changes.
 *
 * 2026-11-04: browser storage now lists the two new preferences (effects,
 * sound) and the agent-invite cookie (waiz_aref) the site already set but no
 * policy mentioned. Reviews (section 4) are account-based (shared/reviews.php);
 * the retired device-locked rating form is described there with what happens to
 * the data it stored. Missing operator facts stay visible as "pending".
 */
require __DIR__ . '/includes/waiz/ui.php';

$sections = [
    's1' => 'Who we are', 's2' => 'What we collect', 's3' => 'Why we collect it', 's4' => 'Reviews', 's5' => 'Storage in your browser',
    's6' => 'Who we share with', 's7' => 'Where data is processed', 's8' => 'How long we keep it', 's9' => 'Security', 's10' => 'Your rights',
    's11' => 'Children', 's12' => 'Changes and contact',
];
waizLegalOpen('privacy.php', 'Privacy Policy', '4 November 2026',
    'This policy explains what Waiz Earn collects, why, how long we keep it and the choices you have. It covers this website and the Waiz Earn apps: <strong>Learnify</strong>, <strong>Hearnify</strong>, <strong>Pald Earn</strong> and <strong>Tracearn</strong> (not yet open).',
    ['eyebrow' => t('foot.legal'), 'iso' => '2026-11-04']);
?>
<div class="container page-body">
  <div class="doc">
    <?php waizDocToc($sections); ?>
    <div class="doc-main">

<section class="doc-sec" id="s1"><?= waizSecHead(1, $sections['s1']) ?>
  <p>Waiz Earn operates a set of reward applications that run as Telegram Mini Apps. You take part in supported activities inside an app — quizzes, listening, games, missions — and collect rewards according to that app's rules. This website is the public front door; the apps themselves run inside Telegram.</p>
  <div class="callout is-warn"><?= waizIcon('alert') ?><p><strong>Operator details pending.</strong> The registered operating entity and its business address are being confirmed and will be published here. If you need to reach us about privacy before then, use the contacts in section 12.</p></div>
</section>

<section class="doc-sec" id="s2"><?= waizSecHead(2, $sections['s2']) ?>
  <p>Different features collect different things. Nothing below is collected "just in case".</p>
  <div class="table-wrap has-stack" role="region" aria-labelledby="privCap" tabindex="0">
    <table class="data is-stack">
      <caption id="privCap">Data and where it comes from</caption>
      <thead><tr><th scope="col">Data</th><th scope="col">Where it comes from</th><th scope="col">When</th></tr></thead>
      <tbody>
        <tr><th scope="row">Telegram ID</th><td data-label="Source">Telegram, when you open an app</td><td data-label="When">Every app session</td></tr>
        <tr><th scope="row">Telegram username and display name</th><td data-label="Source">Telegram</td><td data-label="When">Every app session</td></tr>
        <tr><th scope="row">Profile photo</th><td data-label="Source">Telegram, if you have one</td><td data-label="When">Every app session</td></tr>
        <tr><th scope="row">Google name and email address</th><td data-label="Source">You, if you use Google sign-in on this website</td><td data-label="When">Legacy account migration only</td></tr>
        <tr><th scope="row">Legacy website account details</th><td data-label="Source">Your original Waiz Earn web account</td><td data-label="When">Only if you migrate one</td></tr>
        <tr><th scope="row">Points, balances and XP</th><td data-label="Source">Your activity in each app</td><td data-label="When">Continuously</td></tr>
        <tr><th scope="row">Activity records — quizzes, listens, missions, routes</th><td data-label="Source">Your use of the apps</td><td data-label="When">Continuously</td></tr>
        <tr><th scope="row">Redemption requests and payout account details</th><td data-label="Source">You, when you request a redemption</td><td data-label="When">Per request</td></tr>
        <tr><th scope="row">IP address and the country derived from it</th><td data-label="Source">Your connection</td><td data-label="When">Every request</td></tr>
        <tr><th scope="row">Session identifier</th><td data-label="Source">Set by our server</td><td data-label="When">When you sign in or submit a form</td></tr>
        <tr><th scope="row">Agent invite reference</th><td data-label="Source">The invite link you arrived through (waizearn.com/free50pesos=agent…)</td><td data-label="When">Only if you use an agent's invite link; kept 30 days</td></tr>
        <tr><th scope="row">Review — stars, optional title and text, and how your name is shown</th><td data-label="Source">You, if you write a review</td><td data-label="When">One per account; you can edit or delete it</td></tr>
        <tr><th scope="row">Review history — edits, deletions, and any moderation with its reason</th><td data-label="Source">Our records</td><td data-label="When">When a review changes</td></tr>
        <tr><th scope="row">Support messages</th><td data-label="Source">You, when you contact support</td><td data-label="When">Per message</td></tr>
        <tr><th scope="row">Abuse and fraud signals</th><td data-label="Source">Derived from activity patterns</td><td data-label="When">Continuously</td></tr>
      </tbody>
    </table>
  </div>
  <p>We do <strong>not</strong> collect your precise location, your contacts, your phone's identifiers, or anything from your device beyond what is listed above.</p>
</section>

<section class="doc-sec" id="s3"><?= waizSecHead(3, $sections['s3']) ?>
  <ul>
    <li><strong>To run your account.</strong> Your Telegram ID is how an app knows which balance is yours.</li>
    <li><strong>To calculate rewards.</strong> Activity records are what a reward is based on.</li>
    <li><strong>To pay out redemptions.</strong> A payout needs an account to send to.</li>
    <li><strong>To show the right region.</strong> Country determines which currency and redemption methods apply to you.</li>
    <li><strong>To credit an invite.</strong> If you arrived through an agent's invite link, the reference lets the app credit that agent when you start.</li>
    <li><strong>To prevent abuse.</strong> Multiple accounts, automation and fake reviews take rewards and trust from people who earned them.</li>
    <li><strong>To answer support requests</strong>, and <strong>to meet record-keeping obligations</strong> that apply to payouts.</li>
  </ul>
</section>

<section class="doc-sec" id="s4"><?= waizSecHead(4, $sections['s4']) ?>
  <p>Players who are signed in and have earned at least one reward in an app can write one review of Waiz Earn, inside Learnify or on this website. Staff and managed accounts cannot review.</p>
  <ul>
    <li><strong>What is public:</strong> the stars, the optional title and text, the date (and "edited" if you changed it), your name either masked (first and last letter, like j******a) or as "Anonymous player" — your choice — and two factual labels: "Telegram account" when the review came from an account linked to Telegram, and "Withdrawal sent on record" when our records show a withdrawal sent to that account.</li>
    <li><strong>What we keep with it:</strong> the account it belongs to, when it was written and changed, and a history of edits, deletions and any moderation with its reason.</li>
    <li><strong>What we do not collect for reviews:</strong> no device fingerprint, no browser identifier and no IP address. One review per account is enforced by the account itself.</li>
    <li><strong>Your control:</strong> you can edit or delete your review at any time. The team can hide a review only under the published <a href="reviews#policy">review policy</a>, with a reason shown to you; nobody on the team can change your stars or words.</li>
  </ul>
  <p><strong>The retired rating form.</strong> Until 21 October 2026 this website had a rating form that allowed one rating per device. To enforce that it stored a random identifier in your browser, a hash of seven browser attributes (user-agent, language, platform, screen size, colour depth, time zone and CPU cores) and a hash of your IP address. That form is gone: those ratings are no longer shown or counted, only ratings left by a signed-in account with activity were carried over as reviews, and the stored hashes are no longer used for anything and will be deleted.</p>
</section>

<section class="doc-sec" id="s5"><?= waizSecHead(5, $sections['s5']) ?>
  <p>This website stores a small number of items in your own browser: your preferences (theme, text size, contrast, motion, underlined links, visual effects and sound), your language choice, the session cookie when you sign in, and — only if you arrived through an agent's invite link — the invite reference.</p>
  <p>Preferences stay on your device and are not sent to us. The language cookie and the session cookie are sent with your requests, because that is how the page loads in your language and how you stay signed in. There is no analytics, advertising or tracking storage on this website. The full list, with how long each item lasts and how to clear it, is in the <a href="cookies">Cookie and Storage Policy</a>.</p>
</section>

<section class="doc-sec" id="s6"><?= waizSecHead(6, $sections['s6']) ?>
  <p>We do not sell your personal information, and we do not share it for anyone else's advertising.</p>
  <ul>
    <li><strong>Telegram</strong> — the apps run on their platform, so they necessarily process your use of them under their own policy.</li>
    <li><strong>Google</strong> — only if you use Google sign-in on this website to migrate a legacy account. Authentication is handled through Firebase.</li>
    <li><strong>Payment and redemption providers</strong> — the provider you choose receives what it needs to complete your payout.</li>
    <li><strong>Advertising networks inside the apps</strong> — the Mini Apps show rewarded advertisements. Those networks receive what their SDK requires to serve and verify an ad. They do not receive your Waiz Earn balance or your payout details.</li>
    <li><strong>Hosting and infrastructure providers</strong> — who store the data on our behalf and are not permitted to use it for anything else.</li>
    <li><strong>Where the law requires it</strong>, or to investigate fraud and abuse.</li>
  </ul>
</section>

<section class="doc-sec" id="s7"><?= waizSecHead(7, $sections['s7']) ?>
  <p>Waiz Earn is available in multiple regions and our infrastructure providers may process and store data in a country other than your own. Where that happens, the provider is bound by contract to protect it to the standard described in this policy.</p>
  <div class="callout is-warn"><?= waizIcon('globe') ?><p><strong>Under review.</strong> The specific processing locations and the transfer mechanism that applies to each are being documented and will be named here. We would rather leave this open than state something we have not verified.</p></div>
</section>

<section class="doc-sec" id="s8"><?= waizSecHead(8, $sections['s8']) ?>
  <ul>
    <li><strong>Account and balance data</strong> — while your account exists.</li>
    <li><strong>Activity records</strong> — while they are needed to calculate and support your balance.</li>
    <li><strong>Redemption and payout records</strong> — kept after a payout completes, because we are required to be able to evidence a payment that was made.</li>
    <li><strong>Reviews</strong> — until you delete yours, which you can do yourself at any time. Its history is kept with it.</li>
    <li><strong>Abuse and fraud signals</strong> — kept long enough to be useful against repeat abuse.</li>
    <li><strong>Support messages</strong> — kept while the matter is open and for a reasonable period after.</li>
  </ul>
  <p>If you ask us to delete your account, we will — but we cannot delete the record that a payout was made to you. That specific record is retained, and everything not subject to that obligation is removed.</p>
</section>

<section class="doc-sec" id="s9"><?= waizSecHead(9, $sections['s9']) ?>
  <p>Access to personal data is limited to the people who need it to operate the service. Traffic to this website is encrypted in transit. Passwords, where legacy accounts still have them, are stored hashed, never in readable form. Payout account details are treated as sensitive and are masked wherever they are displayed.</p>
  <p>We will not tell you the service is "100% secure", because no service is. We will tell you what we do and, if something goes wrong that affects you, we will tell you that too.</p>
</section>

<section class="doc-sec" id="s10"><?= waizSecHead(10, $sections['s10']) ?>
  <p>Depending on where you live, you may have the right to ask us to tell you what personal data we hold about you, correct it, delete it (subject to section 8), object to or restrict a particular use, give you a copy in a portable form, or withdraw a consent you gave.</p>
  <p>To make a request, contact us through the channels in section 12 from the account you are asking about, so we can be reasonably sure it is you. We aim to respond within 30 days.</p>
</section>

<section class="doc-sec" id="s11"><?= waizSecHead(11, $sections['s11']) ?>
  <p>Waiz Earn is not directed at young children. The apps run on Telegram, and the redemption providers we work with each set their own minimum age.</p>
  <div class="callout is-warn"><?= waizIcon('alert') ?><p><strong>Minimum age pending confirmation.</strong> We are confirming the minimum age that applies across Telegram, our redemption providers and the regions we serve, and will state a single figure here. We are not going to publish a number we have not checked.</p></div>
</section>

<section class="doc-sec" id="s12"><?= waizSecHead(12, $sections['s12']) ?>
  <p>If this policy changes materially we will update the review date at the top and, where the change affects how we use data you have already given us, tell you in the apps.</p>
  <p>For any privacy question or request, email <a href="mailto:contact@waizearn.com">contact@waizearn.com</a>, message us on the <a href="https://t.me/waizearn" target="_blank" rel="noopener">official Telegram channel</a>, or use the support link in any app.</p>
</section>

    </div>
  </div>
</div>
<?php waizPageClose();

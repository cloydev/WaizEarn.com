<?php
/**
 * Waiz Earn — About and contact.
 *
 * Only facts the project itself establishes are stated here. The operator's
 * legal identity, business status and address are NOT in the project, so the
 * page says plainly that they are pending instead of inventing them. Nothing
 * here is a certification, an audit or an endorsement.
 */
require __DIR__ . '/includes/waiz/ui.php';

$l = waizOfficialLinks();
$sections = [
    's1' => 'What Waiz Earn is',
    'operator' => 'Who runs it',
    'official' => 'Official channels',
    'support' => 'Support',
    'impersonation' => 'Impersonation and scams',
    'security' => 'Security reports',
    'independence' => 'What we do not claim',
];
waizLegalOpen('about.php', 'About and contact', '4 November 2026',
    'Who runs Waiz Earn, the official channels, how to reach support, how to report impersonation, and where to send security reports.',
    ['iso' => '2026-11-04', 'graph' => [['@type' => 'AboutPage', '@id' => waizSearchUrl('about.php') . '#about', 'url' => waizSearchUrl('about.php'), 'about' => ['@id' => waizSearchUrl() . '#organization']]]]);
?>
<div class="container page-body">
  <div class="doc">
    <?php waizDocToc($sections); ?>
    <div class="doc-main">

<section class="doc-sec" id="s1"><?= waizSecHead(1, $sections['s1']) ?>
  <p>Waiz Earn is a group of free apps that run inside Telegram: Learnify (quizzes), Hearnify (music) and Pald Earn (games). You complete activities the apps describe and collect rewards. The rewards are funded by advertising; you never pay to use the apps or to withdraw. Each app has its own balance and its own <a href="payments#s3">withdrawal rules</a>.</p>
</section>

<section class="doc-sec" id="operator"><?= waizSecHead(2, $sections['operator']) ?>
  <p>Waiz Earn is run by its operator. The details below are being prepared for publication.</p>
  <div class="callout is-warn"><?= waizIcon('alert') ?><p><strong>Operator details are being prepared.</strong> The operator's legal name, business registration (if any) and contact address will be published on this page. Until then, use the contacts below — they are the only official ones.</p></div>
</section>

<section class="doc-sec" id="official"><?= waizSecHead(3, $sections['official']) ?>
  <ul>
    <li><strong>Website:</strong> waizearn.com</li>
    <li><strong>Announcements:</strong> <a href="<?= e($l['channel']) ?>" target="_blank" rel="noopener">t.me/waizearn</a></li>
    <li><strong>Apps:</strong> <a href="https://t.me/learnifyapp_bot" target="_blank" rel="noopener">@learnifyapp_bot</a> (Learnify), <a href="https://t.me/hearnify_bot" target="_blank" rel="noopener">@hearnify_bot</a> (Hearnify), <a href="https://t.me/paldearn_bot" target="_blank" rel="noopener">@paldearn_bot</a> (Pald Earn)</li>
    <li><strong>Email:</strong> <a href="mailto:<?= e($l['email']) ?>"><?= e($l['email']) ?></a></li>
  </ul>
</section>

<section class="doc-sec" id="support"><?= waizSecHead(4, $sections['support']) ?>
  <p>The quickest route is Help › Support inside the app you use: your request is linked to your account and gets a reference you can quote later. For a withdrawal, include its reference from your withdrawal history. You can also email <a href="mailto:<?= e($l['email']) ?>"><?= e($l['email']) ?></a>.</p>
  <p>Support is answered by the Waiz Earn team. Replies are not instant and there is no 24-hour service. Support never requires a review, a rating or an invitation before helping you.</p>
</section>

<section class="doc-sec" id="impersonation"><?= waizSecHead(5, $sections['impersonation']) ?>
  <p>Waiz Earn will never ask for your wallet PIN, a one-time code (OTP), a bank password, your Telegram login code or a wallet recovery phrase — not in a chat, not on a call, not to "release" a payout. We never ask you to pay a fee to receive a reward.</p>
  <p>If someone contacts you as Waiz Earn from an account not listed above, or asks for any of these, do not reply with the information. Report it from Help › Support (category: Impersonation) or by email, with a screenshot and the account's username.</p>
</section>

<section class="doc-sec" id="security"><?= waizSecHead(6, $sections['security']) ?>
  <p>If you find a security problem in the apps or this website, email <a href="mailto:<?= e($l['email']) ?>?subject=Security%20report"><?= e($l['email']) ?></a> with the subject "Security report": what you found, where, and the steps to see it. Please do not access other people's data, change balances or disrupt the service while checking, and give us reasonable time to fix it before telling anyone else. The same contact is published in <a href=".well-known/security.txt">security.txt</a>.</p>
</section>

<section class="doc-sec" id="independence"><?= waizSecHead(7, $sections['independence']) ?>
  <p>Waiz Earn has not been audited or certified by an outside organisation. The payout figures we publish come from our own records, and we explain how they are counted. Reviews on our website are written by players with an account or a payout on record; we do not buy or write reviews. After an eligible payout, the private receipt states the Points reward for rating the app, regardless of the star rating; each player can claim it once per app. Those reviews carry a “Points back” label. A website redesign does not change any of these facts.</p>
</section>

    </div>
  </div>
</div>
<?php waizPageClose();

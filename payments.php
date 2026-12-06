<?php
/**
 * Waiz Earn — Payments and Rewards.
 *
 * This page exists INSTEAD of a refund policy: nothing is sold (no purchase,
 * subscription or checkout surface exists, and the one deposits table holds
 * zero rows since recharge was retired).
 *
 * The withdrawal rules of every app are rendered from the one rules source
 * (shared/payout-rules.php — read from what each app enforces), and the payout
 * figures from Waiz Earn's own records (shared/payout-transparency.php), with
 * what they count, what they leave out and when they were produced. Requested,
 * approved and sent are kept apart; nothing here is hard-coded audit-day data.
 * Anchors kept stable: #rules, #rules-<app>, #transparency.
 */
require __DIR__ . '/includes/waiz/ui.php';
require_once __DIR__ . '/shared/payout-rules.php';
require_once __DIR__ . '/shared/payout-transparency.php';

$pt = null;
try { $pt = waizPayoutTransparency(30); } catch (Throwable $e) { error_log('payments figures: ' . $e->getMessage()); }
$peso = static fn(float $v): string => '₱' . number_format($v, 2);

$sections = [
    's1' => 'Waiz Earn does not sell anything',
    's2' => 'Where rewards come from',
    's3' => 'How a withdrawal works',
    // 'Withdrawal rules by app' was removed from the public site (operator, 2026-11-12):
    // each app shows its own requirements on its withdrawal screen.
    'transparency' => 'Payment records',
    's6' => 'Processing time',
    's7' => 'When a payout fails',
    's8' => 'Corrections',
    's9' => 'Payment providers',
    's10' => 'Getting help',
];
waizLegalOpen('payments.php', 'Payments and Rewards', '4 November 2026',
    'How money moves in Waiz Earn: how withdrawals work, what they cost, how requests are processed, and the payment records from our own books.',
    ['css' => ['pages'], 'iso' => '2026-11-04']);
?>
<div class="container page-body">
  <div class="doc">
    <?php waizDocToc($sections); ?>
    <div class="doc-main">

<section class="doc-sec" id="s1"><?= waizSecHead(1, $sections['s1']) ?>
  <p>There is no subscription, no premium tier, no paid entry, no credits to buy and no in-app purchase. You never pay Waiz Earn money, and we never ask for card details. No reward is ever "released" by paying a fee.</p>
  <p>Money moves in one direction only: from us to you, when you withdraw.</p>
  <div class="callout"><?= waizIcon('shield') ?><p><strong>We never ask for your secrets.</strong> Waiz Earn and its support will never ask for your GCash or Maya PIN, a one-time code (OTP), a bank password, your Telegram login code or a wallet recovery phrase. Anyone who asks is not us — do not send it, and report it to support.</p></div>
</section>

<section class="doc-sec" id="s2"><?= waizSecHead(2, $sections['s2']) ?>
  <p>Rewards are funded by advertising. When you choose to watch a rewarded advertisement in an app, that generates revenue, and that revenue is what pays out. Each app tells you before an activity whether it includes an advertisement.</p>
  <p>That is why reward amounts, daily limits and withdrawal minimums exist: what is paid out has to stay within what the advertising actually earns. Points and other in-app balances are game rewards — they become money only when a withdrawal is sent.</p>
</section>

<section class="doc-sec" id="s3"><?= waizSecHead(3, $sections['s3']) ?>
  <ol>
    <li><strong>Earn.</strong> Complete supported activities in an app and build that app's balance.</li>
    <li><strong>Reach the minimum.</strong> Each app shows its minimum on its withdrawal screen.</li>
    <li><strong>Choose a method.</strong> Only methods supported in your region are offered.</li>
    <li><strong>Review the amount.</strong> The fee, the amount you receive and where it goes are shown before you confirm.</li>
    <li><strong>Review by the team.</strong> Requests are checked by hand before payment. "Approved" is not "paid": a withdrawal is complete only when it is marked sent or paid with the transfer's reference.</li>
  </ol>
  <p><strong>Balances are separate per app.</strong> Learnify, Hearnify and Pald Earn each hold their own balance with their own minimum. They are not pooled, and reaching the minimum in one does not unlock a withdrawal in another. Inviting friends is optional everywhere: it can earn bonuses, but it is never a condition for withdrawing.</p>
</section>



<section class="doc-sec" id="transparency"><?= waizSecHead(4, $sections['transparency']) ?>
  <?php if (!$pt): ?>
    <div class="status-msg is-warn"><?= waizIcon('alert') ?><p>The figures could not be produced right now. This is a problem on our side, not a zero; please try again later.</p></div>
  <?php else: $t = $pt['total']; ?>
    <p><strong><?= number_format((int) $t['sent_count']) ?> withdrawals sent to players, <?= e($peso((float) $t['sent_php'])) ?> in total</strong> — <?= number_format((int) $t['recent_count']) ?> of them (<?= e($peso((float) $t['recent_php'])) ?>) in the last <?= (int) $pt['recent_days'] ?> days. <?= number_format((int) $t['pending_count']) ?> request<?= (int) $t['pending_count'] === 1 ? ' is' : 's are' ?> waiting for review (<?= e($peso((float) $t['pending_php'])) ?>).</p>
    <div class="table-wrap has-stack" role="region" aria-labelledby="ptCaption" tabindex="0">
      <table class="data is-stack">
        <caption id="ptCaption">Withdrawals by app, from Waiz Earn's own records</caption>
        <thead><tr><th scope="col">App</th><th scope="col">Sent (all time)</th><th scope="col">With a recorded payment reference</th><th scope="col">Last <?= (int) $pt['recent_days'] ?> days</th><th scope="col">Waiting for review</th><th scope="col">Typical time to send</th></tr></thead>
        <tbody>
        <?php foreach ($pt['apps'] as $a): ?>
          <tr>
            <th scope="row"><?= e((string) $a['name']) ?></th>
            <?php if (!$a['available']): ?>
              <td colspan="5">No figures available right now.</td>
            <?php else: ?>
              <td data-label="Sent (all time)"><?= number_format((int) $a['sent_count']) ?> · <?= e($peso((float) $a['sent_php'])) ?></td>
              <td data-label="With a payment reference"><?= number_format((int) $a['with_reference_count']) ?> · <?= e($peso((float) $a['with_reference_php'])) ?></td>
              <td data-label="Last <?= (int) $pt['recent_days'] ?> days"><?= number_format((int) $a['recent_count']) ?> · <?= e($peso((float) $a['recent_php'])) ?></td>
              <td data-label="Waiting for review"><?= number_format((int) $a['pending_count']) ?><?php if ($a['oldest_pending_days'] !== null): ?> · oldest <?= (int) $a['oldest_pending_days'] ?> day<?= (int) $a['oldest_pending_days'] === 1 ? '' : 's' ?><?php endif; ?></td>
              <td data-label="Typical time to send"><?= $a['median_hours'] === null ? '—' : e('median ' . $a['median_hours'] . ' h, ' . $a['median_sample'] . ' payouts') ?></td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <h3>What these numbers count</h3>
    <ul>
      <li><strong>Sent</strong> means the withdrawal was marked sent (Learnify) or paid (Hearnify, Pald Earn) in our records. Pending requests, declined or cancelled requests and refunds are not included. Balances and ranking prizes are never counted as withdrawals.</li>
      <li><strong>Payment reference.</strong> Since 21 October 2026 every Learnify withdrawal is recorded with the reference of its transfer; Hearnify and the current Pald Earn already recorded one. Earlier Learnify and earlier Pald Earn withdrawals were marked sent by the team without a recorded reference, so they are shown separately in the column before.</li>
      <li><strong>Left out:</strong> accounts run by Waiz Earn for demonstrations, staff accounts, and test accounts.</li>
      <li><strong>Money</strong> is shown in pesos. Payouts made in another currency are converted at the platform's own fixed rate (₱60 = $1).</li>
      <li><strong>Typical time</strong> is the median time from request to sent over the last <?= (int) $pt['recent_days'] ?> days, with the number of withdrawals it is based on. Before 21 October 2026 Learnify did not record the exact sending time, so its older figures use the time the request was last updated.</li>
      <li><strong>Not independent verification.</strong> <?= e((string) $pt['source']) ?> Figures produced <?= e(gmdate('j M Y, H:i', strtotime((string) $pt['generated_at']))) ?> UTC.</li>
    </ul>
  <?php endif; ?>
</section>

<section class="doc-sec" id="s6"><?= waizSecHead(5, $sections['s6']) ?>
  <p>We do not publish a guaranteed processing time yet, because requests are reviewed and sent by hand and a number we could not always meet would be worse than no number. The measured times above show how long recent withdrawals actually took.</p>
  <p>Requests that wait a long time stay visible — they are counted above until they are sent or declined. If yours has been waiting noticeably longer than the typical time, contact support with its reference and we will look at it.</p>
</section>

<section class="doc-sec" id="s7"><?= waizSecHead(6, $sections['s7']) ?>
  <ul>
    <li><strong>Wrong details supplied.</strong> If a payment is sent to an account you entered incorrectly, it cannot always be recovered. Check your details carefully before confirming — this is the single most common cause of a lost payout.</li>
    <li><strong>Rejected by the provider.</strong> If the provider rejects the payment, the balance is returned to your account once and you can request again with corrected details.</li>
    <li><strong>Unclear outcome.</strong> If we cannot tell whether a transfer went through, it is checked with the provider before anything is sent again — a payment is never sent twice and never refunded while it may already have arrived.</li>
    <li><strong>Declined on review.</strong> If a request is declined, you are told the reason and the balance returns to you. If you disagree, contact support with the request reference.</li>
  </ul>
</section>

<section class="doc-sec" id="s8"><?= waizSecHead(7, $sections['s8']) ?>
  <p>If a fault credits you with rewards you did not earn, we may correct the balance. If a fault costs you rewards you did earn, tell support — we will check the record and put it right where we can.</p>
  <p>We do not claw back rewards you legitimately earned to compensate for an unrelated problem on our side, and rules are never changed backwards on rewards already earned.</p>
</section>

<section class="doc-sec" id="s9"><?= waizSecHead(8, $sections['s9']) ?>
  <p>Withdrawal methods differ by region and are shown to you based on where you are. Each provider has its own terms, its own limits and its own identity requirements, and those apply to you directly.</p>
  <p><strong>We are not affiliated with, sponsored by or endorsed by any payment provider.</strong> Naming one as an available method is a description of how you can be paid, not a claim of partnership.</p>
</section>

<section class="doc-sec" id="s10"><?= waizSecHead(9, $sections['s10']) ?>
  <p>For anything about a specific withdrawal, contact support from the account that made the request and include its reference. See the <a href="terms">Terms and Conditions</a> for the rules that govern rewards, and <a href="status">Status</a> for maintenance and payout delays.</p>
</section>

    </div>
  </div>
</div>
<?php waizPageClose();

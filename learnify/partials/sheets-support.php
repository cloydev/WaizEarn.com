<?php
/**
 * Redeem transactions, and Feedback & Support.
 *
 * Both are reached from the Profile screen — the receipt button in the hero
 * corner, and the Support row at the foot of Settings — and neither existed, so
 * both taps dead-ended. They are real screens now.
 *
 * Server contracts:
 *   get_redeem_tx           -> {ok, transactions[]} raw rows {points, pesos,
 *                              currency, method, status, acc_number,
 *                              admin_comment, created_at}
 *   support_get_threads     -> {ok, threads[]}
 *   support_create_thread   -> {ok, msg}  category, subject, message
 *
 * The status vocabulary is the server's: pending / success / approved /
 * declined / rejected. It is mapped to a colour here rather than re-worded,
 * because a receipt that renames the state the operator set is a receipt the
 * operator cannot support.
 */
declare(strict_types=1);
?>

<!-- ── Redeem transactions ─────────────────────────────────────────────────-->
<section class="sheet" id="sheetRedeemTx" role="dialog" aria-modal="true"
         aria-label="Redeem transactions" data-screen-load="get_redeem_tx">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Transactions</span>
  </header>
  <div class="sheet-body">
    <div data-tx-list>
      <div class="card" style="text-align:center;color:var(--muted)"><?= nlTe('ui.loading', 'Loading…') ?></div>
    </div>
  </div>
</section>

<!-- ── Feedback & Support ──────────────────────────────────────────────────
     FAQs first, then the player's own threads. Most questions are answered by
     the FAQ, and a support queue that only takes new messages buries the
     answers people already have. -->
<section class="sheet" id="sheetSupport" role="dialog" aria-modal="true"
         aria-label="<?= nlTe('set.support', 'Feedback & Support') ?>" data-screen-load="support_get_threads">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title"><?= nlTe('set.support', 'Feedback & Support') ?></span>
  </header>
  <div class="sheet-body">

    <div class="card">
      <div class="card-head"><span class="eyebrow">Common questions</span></div>
      <?php
      /* The operator's own FAQ copy, carried over from the old support modal so
         the two apps answer identically while both exist. */
      $faqs = [
          ['How long does a withdrawal take?',
           'Each withdrawal is reviewed and sent by the Waiz Earn team. How long it currently takes is published, from our own records, at waizearn.com/status.php. Make sure your wallet name and number are correct to avoid delays.'],
          ['Why did my withdrawal fail?',
           'Withdrawal may fail if the account number is wrong, the wallet name does not match, the wallet is inactive, the balance is not enough, or the request needs more verification.'],
          ['How can I earn more?',
           'Answer quizzes every day, finish your Daily Mission, claim Get Codes, complete the Weekly Task, join the Wednesday Exam and invite friends.'],
          ['What do I get for inviting friends?',
           'Your friends start with a welcome gift and earn as they play. You earn a bonus each time an invited friend reaches a new rank, invite milestones pay extra, and friends you invite this week count toward the Weekly Invite League prizes.'],
          ['How much are my points worth?',
           nlPointValueLabel() . '. Your points keep the same value in every language — only the currency shown changes.'],
          ['When is the Weekly Exam?',
           'Every Wednesday (Philippine time). Join Batch 1 before 12:00 PM or Batch 2 from 1:00 PM to 7:30 PM, then stay on the exam page when your batch starts.'],
          ['Why is my reward not showing?',
           'Rewards may take a few minutes to update while the system checks your activity. Refresh the app or wait a little. If it still does not show, message Waiz Support.'],
      ];      foreach ($faqs as $i => [$q, $a]): ?>
      <details class="faq"<?= $i === 0 ? ' open' : '' ?>>
        <summary><?= nlEsc($q) ?></summary>
        <p><?= nlEsc($a) ?></p>
      </details>
      <?php endforeach ?>
    </div>

    <?php /* Reviews (2026-10-21): one per account, published as written, editable and deletable by its author.
             Moderation can only hide a review that breaks the review policy, with a reason. Points back (2026-11-04): a payout receipt
             invites a review with the stated Points amount for ANY rating, once; those reviews are labelled publicly (shared/payout-reviews.php). */ ?>
    <div class="card" id="rvCard">
      <div class="card-head"><span class="eyebrow">Your review of Waiz Earn</span></div>
      <p class="rv-lede" data-rv-state>Loading…</p>
      <div class="rv-form" data-rv-form hidden>
        <div class="rv-stars" role="radiogroup" aria-label="Your rating">
          <?php for ($rv = 1; $rv <= 5; $rv++): ?>
          <button type="button" role="radio" aria-checked="false" data-rv-star="<?= $rv ?>" aria-label="<?= $rv ?> star<?= $rv > 1 ? 's' : '' ?>">★</button>
          <?php endfor ?>
        </div>
        <label class="field-label" for="rvTitle" style="margin-top:var(--s3)">Title (optional)</label>
        <input class="field" id="rvTitle" maxlength="80" autocomplete="off" placeholder="In a few words">
        <label class="field-label" for="rvBody" style="margin-top:var(--s3)">Your experience (optional)</label>
        <textarea class="field" id="rvBody" rows="3" maxlength="600" placeholder="What worked and what did not. No phone numbers, emails or wallet numbers — reviews are public."></textarea>
        <label class="field-label" for="rvDisplay" style="margin-top:var(--s3)">Show my name as</label>
        <select class="field" id="rvDisplay">
          <option value="masked">Masked username (like j******a)</option>
          <option value="anonymous">Anonymous player</option>
        </select>
        <div class="rv-actions">
          <button class="btn btn-primary" type="button" id="rvSave">Publish review</button>
          <button class="btn btn-ghost" type="button" id="rvDelete" hidden>Delete my review</button>
        </div>
        <div class="form-note" data-rv-msg></div>
      </div>
      <p class="rv-foot">Every rating is published, including critical ones. Reviews are never bought. After an eligible payout, the “Rate &amp; review” button in your receipt shows the Points amount offered for any rating, once; those reviews show a “Points back” label. <a href="https://waizearn.com/reviews.php" target="_blank" rel="noopener">Read all reviews</a></p>
    </div>

    <div class="card">
      <div class="card-head"><span class="eyebrow">Message Waiz Support</span></div>
      <label class="field-label" for="spCat">Category</label>
      <select class="field" id="spCat">
        <?php /* The VALUES are the server's own list: supportCreateThread() rejects
                 anything not in supportCategories(). The first version of this
                 form used short slugs ("withdrawal", "bug"), which every submit
                 would have answered with "Please choose a valid category." */
        $spCats = function_exists('supportCategories') ? supportCategories()
            : ['Withdrawal Concern', 'Account Concern', 'Reward Concern', 'Task Concern', 'Invite / Friends Income', 'Bug Report', 'Other'];
        foreach ($spCats as $spCat): ?>
        <option value="<?= nlEsc((string) $spCat) ?>"><?= nlEsc((string) $spCat) ?></option>
        <?php endforeach ?>
      </select>

      <label class="field-label" for="spSubject" style="margin-top:var(--s3)">Subject</label>
      <input class="field" id="spSubject" maxlength="120" autocomplete="off" placeholder="Short summary">

      <label class="field-label" for="spBody" style="margin-top:var(--s3)">Message</label>
      <textarea class="field" id="spBody" rows="4" maxlength="2000"
                placeholder="Describe your concern clearly so we can help you faster."></textarea>

      <button class="btn btn-primary btn-block btn-shine" type="button" id="spSend" style="margin-top:var(--s3)">
        Submit feedback
      </button>
      <div class="form-note" data-sp-msg></div>
    </div>

    <div class="card">
      <div class="card-head"><span class="eyebrow">My messages</span></div>
      <div data-sp-threads style="color:var(--muted);font-size:12.5px">
        <?= nlTe('ui.loading', 'Loading…') ?>
      </div>
    </div>
  </div>
</section>

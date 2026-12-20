<?php
/**
 * Bonus — the three-level flow, as the old app really works it.
 *
 *   list   (sheetBonus)        every active bonus, admin image + reward chips
 *   detail (sheetBonusDetail)  instructions, Download, promo code, proof, or
 *                              live requirement bars for a task-type bonus
 *   card   (sheetBonusCard)    an admin-designed card INSIDE a bonus
 *
 * Tapping a card opened nothing in my first build because sheets replaced each
 * other instead of stacking. They stack now, so Back walks card → detail → list
 * exactly like the old modal stack did.
 *
 * Shapes are the live `custom_bonus_state` response, not assumptions:
 *   id, btype(download|task|quiz_cash), title, description, image,
 *   reward_display ("5000{point} {arrow} 1,000,000{point}"), reward_points,
 *   reward_wc, reward_tickets, claimed, cards[], reqs[{label,have,need,done}],
 *   download_url, promo_code, instructions
 *
 * Images arrive SITE-ABSOLUTE (/uploads/bonuses/…, /waiz/learnify/images/…) and
 * are used verbatim — rewriting them is what produced 404s elsewhere.
 */
declare(strict_types=1);

/** @var int $NL_UID */
global $NL_UID;
?>

<section class="sheet" id="sheetBonus" role="dialog" aria-modal="true" aria-label="Bonus"
         data-load="custom_bonus_state">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Bonus</span>
  </header>
  <div class="sheet-body">
    <?php /* Same Task block and shared daily cap as Daily Mission; AdsGram supports one Task block per app. */ ?>
    <div id="learnify-adsgram-task" class="card adsgram-task-card" data-adsgram-task="task-56836" data-adsgram-scope="bonus" hidden aria-label="Sponsored task · 50 Points"></div>
    <?php /* Quiz Cash Bonus — the three sequential cash tasks the dashboard sets
             (Rewards Manager → Quiz Cash Bonus). Rendered by screens.js from
             quiz_cash_bonus_state, and only while the campaign is enabled. */ ?>
    <div data-qcb hidden></div>
    <div data-bx-list><div class="card" style="text-align:center;color:var(--muted)">Loading…</div></div>
    <?php /* Notification Posts — the bell cards from Dashboard › Notification
             Posts (notif_posts). The old Bonus modal listed them under the
             bonus cards, and opening it marked them seen (notif_promo_mark_seen). */ ?>
    <div class="np-list" data-np-posts hidden></div>
  </div>
</section>

<section class="sheet" id="sheetBonusDetail" role="dialog" aria-modal="true" aria-label="Bonus details">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title" data-bx-detail-title>Bonus</span>
  </header>
  <div class="sheet-body" data-bx-detail></div>
</section>

<section class="sheet" id="sheetBonusCard" role="dialog" aria-modal="true" aria-label="Bonus card">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title" data-bx-card-title>Card</span>
  </header>
  <div class="sheet-body" data-bx-card></div>
</section>

<?php
/**
 * Waiz Cash v2 (owner, 2026-11-19) — the sub-sheets of the new Waiz Cash page. The page itself is drawn into
 * #sheetCash [data-wc2-root] by assets/js/wc2.js; these open on top of it through the app's sheet stack, so the
 * phone's Back closes one level at a time. Rendered only while v2 is on (lwcOn()).
 */
declare(strict_types=1);
if (!function_exists('lwcOn')) return;
?>
<section class="sheet wc2-sub" id="sheetWc2Pay" role="dialog" aria-modal="true" aria-label="Withdraw Waiz Cash">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg></button>
    <span class="sheet-title">Withdraw</span>
  </header>
  <div class="sheet-body" data-wc2-pay></div>
</section>

<section class="sheet wc2-sub" id="sheetWc2Daily" role="dialog" aria-modal="true" aria-label="Daily Waiz Cash">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg></button>
    <span class="sheet-title">Daily Waiz Cash</span>
  </header>
  <div class="sheet-body" data-wc2-daily></div>
</section>

<section class="sheet wc2-sub" id="sheetWc2Invite" role="dialog" aria-modal="true" aria-label="Invite friends">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg></button>
    <span class="sheet-title">Invite friends</span>
  </header>
  <div class="sheet-body" data-wc2-invite></div>
</section>

<section class="sheet wc2-sub" id="sheetWc2Info" role="dialog" aria-modal="true" aria-label="How Waiz Cash works">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg></button>
    <span class="sheet-title">How Waiz Cash works</span>
  </header>
  <div class="sheet-body" data-wc2-info></div>
</section>

<section class="sheet wc2-sub" id="sheetWc2Hist" role="dialog" aria-modal="true" aria-label="Waiz Cash history">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back"><svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg></button>
    <span class="sheet-title">History</span>
  </header>
  <div class="sheet-body" data-wc2-hist></div>
</section>

<?php
/**
 * Friends, and Friend Requests.
 *
 * These are the two screens the operator photographed as proof the language
 * engine was broken — "MY MGA KAIBIGAN (0)", "No mga kaibigan yet — search
 * above to add some!", "Kaibigan Requests", "No nakabinbin kaibigan requests."
 *
 * Every one of those came from waiz-textpass.js rewriting a finished English
 * sentence word by word. Here the strings are whole phrases from lib/i18n.php,
 * written as Filipino, so Tagalog reads as Tagalog:
 *
 *   fr.mine        MGA KAIBIGAN KO
 *   fr.none        Wala ka pang kaibigan — maghanap sa itaas para magdagdag!
 *   fr.requests    Mga Hiling sa Pagkakaibigan
 *   fr.norequests  Walang nakabinbing hiling.
 *
 * Requests is its OWN sheet, opened from the header icon, so Back returns to
 * the friends list rather than leaving the app — the same stacking rule the
 * Bonus flow follows.
 *
 * Server contract (learnify/index.php 1659-1690):
 *   friends_list          -> {friends[], incoming[]}
 *   friends_search        -> {users[]}  each with friend_status
 *   friends_send_request  -> {ok,msg}   target_id
 *   friends_respond       -> {ok,msg}   requester_id, accept 1|0
 *   friends_remove        -> {ok,msg}   friend_id
 *   friends_send_points   -> {ok,msg,balance}  friend_id, amount
 */
declare(strict_types=1);
?>

<section class="sheet" id="sheetFriends" role="dialog" aria-modal="true"
         aria-label="<?= nlTe('fr.title', 'Friends') ?>" data-screen-load="friends_list">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title"><?= nlTe('fr.title', 'Friends') ?></span>
    <!-- Requests live behind this icon, with a count dot when any are waiting. -->
    <button class="sheet-act" type="button" data-sheet="sheetFriendRequests"
            aria-label="<?= nlTe('fr.requests', 'Friend Requests') ?>">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
           stroke-linecap="round" stroke-linejoin="round">
        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
        <circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/>
      </svg>
      <i class="sheet-act-dot" data-fr-reqdot hidden></i>
    </button>
  </header>

  <div class="sheet-body">
    <input class="field fr-search" id="frSearch" type="search" autocomplete="off"
           placeholder="<?= nlTe('fr.search', 'Search by username or ID...') ?>">
    <div data-fr-results></div>

    <div class="fr-title"><?= nlTe('fr.mine', 'MY FRIENDS') ?> (<span data-fr-count>0</span>)</div>
    <div data-fr-list>
      <div class="fr-empty"><?= nlTe('ui.loading', 'Loading…') ?></div>
    </div>
  </div>
</section>

<!-- ── Send points ──────────────────────────────────────────────────────────
     Dashboard: Rewards Manager → Send Points to Friends (enabled, minimum and
     maximum per send). The transfer is atomic and balance-checked server-side
     (friends_send_points), with a points-history row for both players. This
     screen checks the same limits first only so nobody waits on a refusal. -->
<section class="sheet" id="sheetFriendSend" role="dialog" aria-modal="true" aria-label="Send points">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Send points</span>
  </header>
  <div class="sheet-body">
    <div class="card">
      <div class="fs-to">
        <img class="fr-av" data-fs-avatar src="images/learnify-logo-192.webp" alt="">
        <span><small>Sending to</small><b data-fs-name>—</b></span>
      </div>
      <label class="field-label" for="fsAmount" style="margin-top:var(--s3)">Amount in points</label>
      <input class="field fs-amount" id="fsAmount" type="number" inputmode="numeric" min="1" step="1" placeholder="0">
      <div class="fs-info">
        <span>Min <b data-fs-min>—</b></span>
        <span>Max <b data-fs-max>—</b></span>
        <span>You have <b data-fs-bal>—</b></span>
      </div>
      <button class="btn btn-gold btn-block btn-shine" type="button" id="fsSubmit" style="margin-top:var(--s3)">Send points</button>
      <div class="form-note" data-fs-msg></div>
    </div>
  </div>
</section>

<section class="sheet" id="sheetFriendRequests" role="dialog" aria-modal="true"
         aria-label="<?= nlTe('fr.requests', 'Friend Requests') ?>">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title"><?= nlTe('fr.requests', 'Friend Requests') ?></span>
  </header>
  <div class="sheet-body">
    <div data-fr-requests>
      <div class="fr-empty"><?= nlTe('fr.norequests', 'No pending friend requests.') ?></div>
    </div>
  </div>
</section>

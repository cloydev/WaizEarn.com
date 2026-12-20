<?php
/**
 * Daily Check-in, and the Daily Mission reward rail.
 *
 * ── CHECK-IN (the operator's screenshot 4) ───────────────────────────────────
 * A streak header — "SUNOD-SUNOD  0 / 7" with a lightning glyph — then seven
 * day cards in a two-column grid. Each card shows its day, its rewards as icon
 * chips, and a state mark: a tick when claimed, a lock when still ahead, and
 * nothing at all on today's card, which is the one you can tap.
 *
 * The reward ladder is the server's, read off learnify/assets/js/app.js:5052:
 *   day 1..7  points 4/6/8/10/12/14/20, exp 20 each, spins 0/0/1/0/2/0/3
 * It is rendered here as a fallback only — get_daily_checkin_state is what the
 * client actually paints from, so a dashboard change lands without a redeploy.
 *
 * ── DAILY MISSION ────────────────────────────────────────────────────────────
 * Five reward tiers at 10 / 25 / 50 / 75 / 100 % of the day's stars. EVERY tier
 * is an ad placement: claim_daily_mission_reward answers {ads_required,
 * ad_token} on the first call and only pays after the rewarded ad is shown and
 * the token comes back. The placement name the server expects is
 * `daily_mission_<index>` — index is 1-based, not 0-based.
 *
 * The tier payouts come from the dashboard (Rewards Manager -> Daily Mission
 * Rewards), so they are read from the server rather than printed from a
 * constant here. Defaults, for reference: 10%→4 pts, 25%→8 pts, 50%→20 exp,
 * 75%→4 pts + 10 exp, 100%→50 pts + 1 easy ticket.
 *
 * @var int $NL_UID
 */
declare(strict_types=1);

global $NL_UID;

/* Rendered server-side so the grid has shape before the state arrives; the
   client replaces it on open. Mirrors CI_REWARDS in the old client. */
$ciLadder = [
    ['day' => 1, 'points' => 4,  'exp' => 20, 'spins' => 0],
    ['day' => 2, 'points' => 6,  'exp' => 20, 'spins' => 0],
    ['day' => 3, 'points' => 8,  'exp' => 20, 'spins' => 1],
    ['day' => 4, 'points' => 10, 'exp' => 20, 'spins' => 0],
    ['day' => 5, 'points' => 12, 'exp' => 20, 'spins' => 2],
    ['day' => 6, 'points' => 14, 'exp' => 20, 'spins' => 0],
    ['day' => 7, 'points' => 20, 'exp' => 20, 'spins' => 3],
];
?>

<!-- ── Daily Check-in ──────────────────────────────────────────────────────-->
<section class="sheet" id="sheetCheckin" role="dialog" aria-modal="true"
         aria-label="<?= nlTe('ci.title', 'Daily Check-in') ?>" data-screen-load="get_daily_checkin_state">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">
      <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#A855F7" stroke-width="2"
           stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px;margin-right:5px">
        <rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>
      </svg><?= nlTe('ci.title', 'Daily Check-in') ?>
    </span>
  </header>
  <div class="sheet-body">

    <div class="ci-head">
      <div>
        <div class="ci-kicker"><?= nlTe('ci.streak', 'Streak') ?></div>
        <div class="ci-val"><span data-ci-streak>0</span> / 7</div>
        <div class="ci-sub" data-ci-sub><?= nlTe('ci.daily', 'Check in daily') ?></div>
      </div>
      <svg viewBox="0 0 24 24" fill="#F59E0B" width="28" height="28" aria-hidden="true">
        <path d="M13 2L4.09 12.26c-.4.46-.09 1.16.51 1.16H11v8l8.91-10.26c.4-.46.09-1.16-.51-1.16H13V2z"/>
      </svg>
    </div>

    <div class="ci-grid" data-ci-grid>
      <?php foreach ($ciLadder as $c): ?>
      <div class="ci-card is-locked">
        <span class="ci-day"><?= nlTe('ci.day', 'Day') ?> <?= (int) $c['day'] ?><?= $c['day'] === 7 ? ' 🎁' : '' ?></span>
        <span class="ci-rw">
          <span class="ci-chip"><img src="images/icons/point.webp" alt="">+<?= (int) $c['points'] ?></span>
          <span class="ci-chip"><svg viewBox="0 0 24 24" fill="#60A5FA" width="12" height="12"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg>+<?= (int) $c['exp'] ?></span>
          <?php if ($c['spins'] > 0): ?>
          <span class="ci-chip"><svg viewBox="0 0 24 24" fill="none" stroke="#A855F7" stroke-width="2" width="12" height="12"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3" fill="rgba(168,85,247,.3)"/></svg>+<?= (int) $c['spins'] ?></span>
          <?php endif ?>
        </span>
      </div>
      <?php endforeach ?>
    </div>
    <div class="form-note" data-ci-msg></div>
  </div>
</section>

<!-- ── Daily Mission ─────────────────────────────────────────────────────────
     Progress, the five reward tiers (each an ad-gated claim, with its rewards as
     icons), and the missions — each card goes where that mission is done. -->
<section class="sheet" id="sheetDaily" role="dialog" aria-modal="true"
         aria-label="<?= nlTe('dm.title', 'Daily Mission') ?>" data-screen-load="get_daily_mission_state">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title"><?= nlTe('dm.title', 'Daily Mission') ?></span>
  </header>
  <div class="sheet-body dmx-page">
    <?php /* AdsGram task-56836: +50 Points per completed sponsor task, up to 5 a day. The provider's reward event is
             claimed once by the server; its optional signed Reward URL is also accepted (shared/adsgram-tasks.php). */ ?>
    <div id="learnify-adsgram-task2" class="card adsgram-task-card" data-adsgram-task="task-56836" data-adsgram-scope="daily_mission" hidden aria-label="Sponsored task · 50 Points"></div>
    <div class="dmx-hero">
      <div class="dmx-ring" data-dm-ring style="--p:0"><b data-dm-pct>0%</b></div>
      <div class="dmx-hero-tx">
        <span class="eyebrow"><?= nlTe('dm.progress', 'Mission progress') ?></span>
        <b><span data-dm-of>0 / 100</span> <svg viewBox="0 0 24 24"><path d="m12 2 3 6.5 7 .8-5.2 4.8 1.4 7L12 17.7 5.8 21l1.4-7L2 9.3l7-.8z"/></svg></b>
        <small><?= nlTe('dm.hint', 'Finish missions to unlock rewards') ?></small>
      </div>
    </div>

    <div class="dmx-rewards">
      <div class="dmx-track"><i data-dm-rail-fill style="width:0%"></i><span data-dm-ticks></span></div>
      <div class="dmx-tiers" data-dm-nodes></div>
      <div class="form-note" data-dm-msg></div>
    </div>

    <div class="dmx-title"><?= nlTe('dm.missions', 'Daily missions') ?></div>
    <div class="dmx-list" data-dm-list><div class="dmx-empty"><?= nlTe('ui.loading', 'Loading…') ?></div></div>
  </div>
</section>

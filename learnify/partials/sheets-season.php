<?php
/**
 * Season Task — the weekly goal.
 *
 * Laid out from the operator's screenshot: a header with the Waiz Cash reward
 * and its money value, four task rows with an accent bar and a progress bar,
 * the "Take Exam or Top 100" row with its two routes as chips, and one Claim
 * button that pays the week's Waiz Cash.
 *
 * Server contract (learnify/functions.php getSeasonTaskState / claimSeasonTaskReward):
 *   season_task_state -> {week_start, tasks[{key, title, sub, progress, target,
 *                         unit ('×'|'pts'), done, [exam: source, rank, exam_done,
 *                         is_sunday, rank_qualifies]}], all_done, claimed,
 *                         reward_wc, reward_wc_label, season_locked,
 *                         season_start_ts, server_ts}
 *   claim_season_task -> the refreshed state, or {ok:false, msg}
 *
 * The four targets are the dashboard's (Rewards Manager → Season Task & Home
 * Object): reward Waiz Cash, weekly points target, correct answers per day, and
 * how many correct-answer and Daily Mission days are required.
 */
declare(strict_types=1);
?>

<section class="sheet" id="sheetSeason" role="dialog" aria-modal="true" aria-label="Weekly Task"
         data-screen-load="season_task_state">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Weekly Task</span>
  </header>
  <div class="sheet-body">
    <div class="ss-card wk-card">
      <div class="wk-top">
        <span class="wk-ring" data-ss-ring style="--p:0"><b data-ss-done>0/0</b></span>
        <div class="ss-head-tx">
          <b>Weekly Task <em class="wk-live">LIVE</em></b>
          <small data-ss-sub>Finish required tasks this week · invites are optional</small>
          <span class="wk-cd" data-ss-cd hidden></span>
        </div>
        <span class="ss-reward">
          <img src="images/icons/waizcash.webp" alt="" width="20" height="20">
          <b data-ss-reward>+0</b>
          <small data-ss-money></small>
        </span>
      </div>

      <div class="ss-lock" data-ss-lock hidden></div>

      <div class="ss-tasks" data-ss-tasks>
        <div class="ss-task"><div class="ss-task-top"><b><?= nlTe('ui.loading', 'Loading…') ?></b></div></div>
      </div>

      <button class="btn btn-block btn-shine ss-claim" type="button" data-ss-claim disabled>Claim</button>
      <div class="form-note" data-ss-msg></div>
      <div class="wk-burst" data-ss-burst aria-hidden="true"></div>
    </div>
  </div>
</section>

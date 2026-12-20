<?php
/**
 * Take a Quiz, and Earn More.
 *
 * ── TAKE A QUIZ (docs/recreate the learnify.md) ──────────────────────────────
 * One quiz, not a grid of cards:
 *   • 20 questions a session, 12 seconds each, costs 1 BrainPass
 *   • +50 Points and +5 XP for every 20 correct answers — the reward progress
 *     circle, collected with one rewarded ad
 *   • a rewarded ad every 12 answered questions (server-enforced in
 *     quizSubmitAnswer; the client shows the ad and resubmits the same answer)
 *   • leaving the app ends the round — it cannot be resumed, and the BrainPass
 *     spent on it is not refunded
 * Every number comes from waizTakeQuizSettings() — Rewards Manager → Quiz Rewards.
 *
 * Server contract:
 *   quiz_start  (difficulty=take_quiz) -> session_id, config, question, bundle_meter, brainpass
 *   quiz_answer -> correct, correct_answer, bundle_meter, finished, next_question,
 *                  or {ads_required, answer_ad, ad_token} when the ad beat is due
 *   quiz_abandon, quiz_claim_bundle (ad), quiz_add_time (ad), ac_ticket_*
 */
declare(strict_types=1);

/**
 * @var int        $NL_UID
 * @var array|null $NL_USER
 */
global $NL_UID, $NL_USER;

$tq = function_exists('waizTakeQuizSettings') ? waizTakeQuizSettings()
    : ['questions' => 20, 'time_limit' => 12, 'cost' => 1, 'meter_target' => 20, 'bundle_points' => 50, 'bundle_xp' => 5, 'ad_every' => 12];

/* Earn More is server-rendered. There is NO `partner_apps` action — only the PHP
   helper and a `partner_app_claim` action. */
$qzPartners = function_exists('waizPartnerApps') ? waizPartnerApps() : [];
$qzClaimed  = ($NL_UID > 0 && function_exists('waizPartnerAppsClaimedToday'))
    ? waizPartnerAppsClaimedToday($NL_UID) : [];
?>

<section class="sheet qz-sheet" id="sheetQuiz" role="dialog" aria-modal="true" aria-label="Take a Quiz"
         data-qz-points="<?= (int) $tq['bundle_points'] ?>" data-qz-xp="<?= (int) $tq['bundle_xp'] ?>" data-qz-waiz-cash="<?= number_format((float) ($tq['bundle_waiz_cash'] ?? 0), 2, '.', '') ?>" data-qz-target="<?= (int) $tq['meter_target'] ?>">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Take a Quiz</span>
  </header>
  <div class="sheet-body">

    <!-- LOBBY — one screen, no scrolling: energy, the quiz, the reward goal. -->
    <div class="qz-lobby" data-qz-lobby>
      <div class="qz-energy">
        <span class="qz-energy-ic"><svg viewBox="0 0 24 24"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg></span>
        <span class="qz-energy-mid">
          <span class="qz-energy-row"><b data-qz-bp>– / –</b><small data-qz-bp-sub>&nbsp;</small></span>
          <span class="qz-energy-bar"><i data-qz-bp-bar style="width:0%"></i></span>
        </span>
        <button class="qz-energy-add" type="button" data-sheet="sheetGetBP" aria-label="Get BrainPass">
          <svg viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg><span><?= (int) (function_exists('brainpassClaimAmount') ? brainpassClaimAmount() : 1) ?></span>
        </button>
      </div>

      <div class="qz-stage">
        <span class="qz-stage-art"><img src="images/icons/quiz.webp" alt="" width="64" height="64"></span>
        <b class="qz-stage-title">Take a Quiz</b>
        <div class="qz-facts">
          <span title="Questions"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .8-1 1.5v.7M12 17h.01"/></svg><b><?= (int) $tq['questions'] ?></b></span>
          <span title="Seconds per question"><svg viewBox="0 0 24 24"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 1.5M9 2h6"/></svg><b><?= (int) $tq['time_limit'] ?>s</b></span>
          <span title="BrainPass per round"><svg viewBox="0 0 24 24"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg><b>−<?= (int) $tq['cost'] ?></b></span>
        </div>

        <div class="qz-goal">
          <span class="qz-goal-head">
            <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/></svg>
            <b><?= (int) $tq['meter_target'] ?></b><small>correct</small><i>→</i>
            <?php if ((int) $tq['bundle_points'] > 0): ?><span class="chip is-points"><img src="images/icons/point.webp" alt="">+<?= number_format((int) $tq['bundle_points']) ?></span><?php endif ?>
            <?php if ((float) ($tq['bundle_waiz_cash'] ?? 0) > 0): ?><span class="chip is-cash"><img src="images/icons/waizcash.webp" alt="">+<?= number_format((float) $tq['bundle_waiz_cash'], 2) ?> WaizCash</span><?php endif ?>
            <?php if ((int) $tq['bundle_xp'] > 0): ?><span class="chip is-xp">⚡+<?= (int) $tq['bundle_xp'] ?> XP</span><?php endif ?>
          </span>
          <span class="qz-goal-track"><i data-qz-meter-bar style="width:0%"></i></span>
          <small class="qz-goal-txt" data-qz-meter-txt>0 / <?= (int) $tq['meter_target'] ?></small>
        </div>

        <button class="btn btn-gold btn-block btn-shine" type="button" id="qzCollect" disabled>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M7 4v16l13-8z"/></svg>Collect reward
        </button>
        <button class="btn btn-primary btn-block btn-shine qz-start" type="button" data-qz-card="take_quiz">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M7 4v16l13-8z"/></svg>Start
        </button>
        <small class="qz-leave-note">Leaving the app ends the round</small>
        <div class="form-note" data-qz-collect-msg></div>
      </div>
    </div>

    <!-- PLAY: one question at a time, exactly the shape quiz_answer returns. -->
    <div class="qz-play" data-qz-play hidden>
      <div class="qz-hud">
        <span class="qz-hud-count"><b data-qz-num>1</b><small>/<span data-qz-total><?= (int) $tq['questions'] ?></span></small></span>
        <span class="qz-ring" data-qz-ring style="--p:100"><b data-qz-secs><?= (int) $tq['time_limit'] ?></b></span>
        <button class="qz-quit" type="button" id="qzQuit" aria-label="End this round">
          <svg viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg>
        </button>
      </div>
      <div class="qz-steps" data-qz-steps></div>

      <div class="card qz-qcard">
        <span class="qz-hud-cat" data-qz-cat hidden></span>
        <b class="qz-q" data-qz-question>&nbsp;</b>
        <div class="qz-choices" data-qz-choices></div>
      </div>

      <!-- Bonus question: cuts in every N seconds; answering plays a rewarded ad. -->
      <div class="card qz-bonus" data-qz-bonus hidden>
        <div class="qz-bonus-head">
          <span class="qz-bonus-badge"><svg viewBox="0 0 24 24"><path d="m12 2 3 6.5 7 .8-5.2 4.8 1.4 7L12 17.7 5.8 21l1.4-7L2 9.3l7-.8z"/></svg>BONUS</span>
          <span class="chip is-points"><img src="images/icons/point.webp" alt="">+<b data-qz-bonus-pts>25</b></span>
        </div>
        <b class="qz-q" data-qz-bonus-q>&nbsp;</b>
        <div class="qz-choices" data-qz-bonus-choices></div>
        <div class="qz-bonus-foot">
          <small><svg viewBox="0 0 24 24"><path d="M7 4v16l13-8z"/></svg>An ad plays when you answer</small>
          <button class="qz-bonus-skip" type="button" data-qz-bonus-skip>Skip</button>
        </div>
        <div class="form-note" data-qz-bonus-msg></div>
      </div>

      <!-- Reward progress: correct answers toward the fixed reward. Nothing partial. -->
      <div class="qz-reward" data-qz-reward>
        <span class="qz-reward-ic"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/></svg></span>
        <span class="qz-reward-mid">
          <span class="qz-reward-top">
            <b><span data-qz-goal>0</span><small>/<span data-qz-goal-t><?= (int) $tq['meter_target'] ?></span></small></b>
            <span class="qz-reward-pay"><?php if ((int) $tq['bundle_points'] > 0): ?><img src="images/icons/point.webp" alt="">+<?= number_format((int) $tq['bundle_points']) ?><?php endif ?><?php if ((float) ($tq['bundle_waiz_cash'] ?? 0) > 0): ?><em class="is-cash"><img src="images/icons/waizcash.webp" alt="">+<?= number_format((float) $tq['bundle_waiz_cash'], 2) ?> WaizCash</em><?php endif ?><?php if ((int) $tq['bundle_xp'] > 0): ?><em>⚡+<?= (int) $tq['bundle_xp'] ?> XP</em><?php endif ?></span>
          </span>
          <span class="qz-reward-bar"><i data-qz-meter-bar2 style="width:0%"></i></span>
        </span>
        <button class="qz-reward-go" type="button" id="qzCollectPlay" hidden>Collect</button>
      </div>

      <div class="qz-tools">
        <button class="qz-tool" type="button" id="qzAutoCorrect">
          <svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg><span>Correct</span><em>AD</em>
        </button>
        <button class="qz-tool" type="button" id="qzAddTime">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 1.5M9 2h6"/></svg><span>+20s</span><em>AD</em>
        </button>
      </div>
      <?php if ((int) $tq['ad_every'] > 0): ?>
      <small class="qz-ad-hint" data-qz-ad-hint>A short ad every <?= (int) $tq['ad_every'] ?> answers</small>
      <?php endif ?>
      <div class="form-note" data-qz-play-msg></div>
    </div>

  </div>
</section>
<!-- Earn More — the partner directory the old app opens from Play & Earn. -->
<section class="sheet" id="sheetPartners" role="dialog" aria-modal="true" aria-label="Earn More">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Earn More</span>
  </header>
  <div class="sheet-body">
    <small style="display:block;color:var(--muted)">Partner apps — extra games and bonuses.</small>
    <?php foreach ($qzPartners as $pk => $p):
      $done = in_array((string) $pk, array_map('strval', (array) $qzClaimed), true);
      /* A path starting with "/" is SITE-ABSOLUTE and left alone; only a bare
         relative path ("images/icons/paldearn.png") resolves inside this app folder. */
      $icon = trim((string) ($p['icon'] ?? ''));
      if ($icon !== '' && !preg_match('#^(?:https?:)?//#', $icon) && !str_starts_with($icon, '/')) {
          $icon = (str_starts_with($icon, './') ? substr($icon, 2) : $icon);
      }
    ?>
    <a class="row" href="<?= nlEsc((string) ($p['url'] ?? '#')) ?>" target="_blank" rel="noopener">
      <span class="row-art">
        <img src="<?= nlEsc($icon !== '' ? $icon : 'images/icons/paldearn.webp?v=20261020') ?>" alt=""
             onerror="this.src='images/icons/paldearn.webp?v=20261020'">
      </span>
      <span class="row-copy">
        <b><?= nlEsc((string) ($p['label'] ?? 'Partner app')) ?><?php if (!empty($p['tier'])): ?>
          <em style="font-style:normal;color:var(--subtle);font-size:10px;font-weight:800;letter-spacing:.08em"> · <?= nlEsc((string) $p['tier']) ?></em>
        <?php endif ?></b>
        <small><?= nlEsc((string) ($p['sub'] ?? 'Play and earn')) ?></small>
      </span>
      <?php if (!empty($p['claim_points'])): ?>
        <span class="chip is-points"><img src="images/icons/point.webp" alt="">+<?= number_format((int) $p['claim_points']) ?></span>
      <?php endif ?>
      <?php if ($done): ?><span class="chip">✓</span><?php endif ?>
    </a>
    <?php endforeach ?>
    <?php if (!$qzPartners): ?>
      <div class="card" style="text-align:center;color:var(--muted)">No partner apps right now.</div>
    <?php endif ?>
  </div>
</section>

<!-- Get BrainPass — the old get_brainpass.php funnel, drawn natively. -->
<section class="sheet" id="sheetGetBP" role="dialog" aria-modal="true" aria-label="Get BrainPass">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Get BrainPass</span>
  </header>
  <div class="sheet-body">
    <div class="card bp-head">
      <span class="bp-head-art"><svg viewBox="0 0 24 24"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg></span>
      <span class="bp-head-tx"><b data-bp-title>+<?= (int) (function_exists('brainpassClaimAmount') ? brainpassClaimAmount() : 1) ?> BrainPass</b><small data-bp-have>&nbsp;</small></span>
      <span class="chip" data-bp-today>&nbsp;</span>
    </div>
    <div class="bp-segs" data-bp-segs></div>
    <small class="bp-page" data-bp-page>&nbsp;</small>
    <div class="card bp-step" data-bp-step><div style="text-align:center;color:var(--muted)"><?= nlTe('ui.loading', 'Loading…') ?></div></div>
    <div class="form-note" data-bp-msg></div>
  </div>
</section>

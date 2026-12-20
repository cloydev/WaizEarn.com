<?php
/**
 * The social + progress sheets: Rankings, Invite, Bonus, Reviewer, 1v1.
 *
 * All five carry live state, so each is a shell with `data-load` naming the old
 * app's own action. The client fills it on first open. Shapes were read off the
 * live endpoints rather than assumed:
 *
 *   rank_board            board, period{label,ends_in}, rows[], me{}
 *   invite_milestone_state invited_count, tiers[{threshold,reward,reward_label,
 *                          reached,claimed,remaining}]
 *   get_daily_mission_state stars/max_stars/activities   (Bonus reuses it)
 *   reviewer_questions    level, bank, total, items[{id,type,question,...}]
 *   battle_state_home     settings{enabled,time_per_question,...}
 */
declare(strict_types=1);
?>

<!-- ── Rankings ─────────────────────────────────────────────────────────────
     Two boards. Weekly is your own correct answers; monthly is your friends'.
     The countdown is the point of the header, so it leads. -->
<?php
/* ── Rankings ──────────────────────────────────────────────────────────────
   Redesigned from the Hearnify rankings the operator supplied, retuned to
   Learnify's content:
     Weekly  = the Weekly Quiz Chart — the player's OWN correct answers, reset
               every Monday 00:00 PH time (waiz_rank_counts, per day)
     Weekly Invite = the Weekly Invite League — friends invited this week, scored by
               those friends' correct answers
   Page layout: the Weekly Task pill (Season Task) → two-board tabs → a hero with
   a live clock → your standing with its call to action → the top-three podium →
   ranks 4–10 → ranks 11–30 → the prize ladder → last period's champions.

   Everything is rank_board (shared/learnify-rankings.php wlrBoard): period,
   rows[{rank, name, avatar, score, friends, you}], me{rank, score, friends, gap,
   next_name}, participants, leader_score, to_top30, tiers[{rank_from, rank_to,
   points, wc, xp, min}], champions and last_week_winners{period, available,
   rows[{rank, name, avatar, score, prize, status}]}. Prizes are the dashboard's Rankings tiers. */
?>
<section class="sheet sheet-page" id="sheetRanking" role="dialog" aria-modal="true" aria-label="Rankings"
         data-screen-load="rank_board">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Rankings</span>
    <!-- The Weekly Task container (Season Task): a shortcut in the panel header
         since Signal Lab (2026-11-11). Same button, same data-lr-task hooks. -->
    <button class="lg-task wk-pill" type="button" data-sheet="sheetSeason">
      <span class="wk-pill-ring" data-lr-task-ring style="--p:0"><img src="images/icons/dailymission.webp" alt="" width="22" height="22"></span>
      <span class="wk-pill-tx">
        <b>Weekly Task <em class="wk-live">LIVE</em></b>
        <small data-lr-task-sub>Finish all tasks this week</small>
        <small class="wk-pill-cd" data-lr-task-cd></small>
      </span>
      <span class="lg-task-rw"><img src="images/icons/waizcash.webp" alt="">+<b data-lr-task-rw>0</b></span>
      <i class="pf-dot" data-lr-task-dot hidden></i>
    </button>
  </header>
  <div class="sheet-body lg-page">

    <?php /* This week / Last week: a view switch over the same rank_board read.
             Last week shows the board's own final results and Hall of Fame. */ ?>
    <div class="sl-seg sl-seg-2" role="group" aria-label="Ranking period" data-on="this">
      <span class="sl-seg-ind" aria-hidden="true"></span>
      <button type="button" aria-pressed="true" data-sl-week="this">This week</button>
      <button type="button" aria-pressed="false" data-sl-week="last">Last week</button>
    </div>

    <?php /* One board since 2026-10-19: the Weekly Invite League was retired (operator).
             The Ad Bonus Pool strip and the animated "How it works" live inside the board (screens.js). */ ?>
    <div class="lg-board" data-lr-weekly></div>
    <div class="lg-me" data-lg-me hidden></div>
  </div>
</section>
<!-- ── Invite ─────────────────────────────────────────────────────────────── -->
<?php
/* Rebuilt from the old app's modalInvite: the referral link (copy + share), the
   referral code box for players who have not entered one, Invite Milestones
   (invite_milestone_state / claim_invite_milestone), Level-Up Bonuses per friend,
   and the Active / Invited friend lists (get_active_invites). Laid out so the
   whole thing reads in one short scroll: the long bonus table is folded. */
$ivRefEntered = true;
if ($NL_UID > 0) {
    if (array_key_exists('ref_entered', (array) $NL_USER)) {
        $ivRefEntered = !empty($NL_USER['ref_entered']);
    } else {
        try { $st = getDB()->prepare('SELECT ref_entered FROM users WHERE id = ?'); $st->execute([$NL_UID]); $ivRefEntered = !empty($st->fetchColumn()); }
        catch (Throwable $e) { $ivRefEntered = true; }
    }
}
$ivWc = function_exists('getInviteLevelWcBonusAmount') ? getInviteLevelWcBonusAmount() : 5;
$ivLevels = [2 => 'Earner', 3 => 'Grinder', 4 => 'Hustler', 5 => 'Achiever', 6 => 'Waiz VIP'];
/* Who invited this player — Hearnify's Invite shows it, and Learnify stores the
   inviter's user id in users.referred_by (set by the referral code / start link). */
$ivInviter = '';
if ($NL_UID > 0) {
    try {
        $st = getDB()->prepare('SELECT i.username FROM users u JOIN users i ON i.id = u.referred_by WHERE u.id = ? LIMIT 1');
        $st->execute([$NL_UID]);
        $ivInviter = trim((string) ($st->fetchColumn() ?: ''));
    } catch (Throwable $e) { $ivInviter = ''; }
}
?>
<section class="sheet" id="sheetInvite" role="dialog" aria-modal="true" aria-label="Invite friends"
         data-screen-load="invite_milestone_state">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Invite Friends</span>
  </header>
  <div class="sheet-body iv-page iv2">
    <!-- The same shape as Hearnify's Invite, in Learnify's colours: what you
         get, ONE big button that opens Telegram's own share sheet, the link
         with a copy button, the reward ladder, who invited you, and the two
         friend counts. Every data-iv-* hook is the one screens.js already
         drives — only the layout changed. -->
    <section class="iv-banner">
      <span class="iv-banner-art"><img src="images/icons/invitecoin.webp" alt="" width="32" height="32" onerror="this.src='images/icons/invite.webp'"></span>
      <div><b>Invite friends</b><em>Get more rewards · up to 5,000 Waiz Cash &amp; 999,999 points</em></div>
    </section>

    <button class="iv-cta" type="button" id="ivShare">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21.5 3.6 2.9 10.8c-1.1.4-1.1 1.1-.2 1.4l4.8 1.5 1.8 5.6c.2.6.1.9.8.9.5 0 .7-.2 1-.5l2.4-2.3 4.9 3.6c.9.5 1.5.2 1.8-.8l3.2-15.1c.3-1.3-.5-1.9-1.9-1.5zM9.8 14.9l-.4 3.9-1.5-4.8 11-7-9.1 7.9z"/></svg>
      <span>Invite friends</span>
    </button>

    <div class="iv-code">
      <span class="iv-code-copy"><small>YOUR INVITE LINK</small>
        <input type="text" readonly data-iv-link value="" aria-label="Your referral link"></span>
      <button class="iv-copy" type="button" data-iv-copy aria-label="Copy link">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
        <span>Copy</span>
      </button>
    </div>
    <div class="form-note" data-iv-msg></div>

    <!-- Promote your link (2026-11-29): shared/promote-offer.js fills this button and opens the English/Tagalog
         explanation (Tagalog first for players from the Philippines) → the request form in Waiz Promoters. -->
    <button class="wpo-entry" type="button" data-waiz-promote="learnify" data-country="<?= nlEsc((string) ($GLOBALS['NL_COUNTRY'] ?? '')) ?>"></button>

    <div class="iv-steps-head"><span class="eyebrow">Invite milestones</span><span class="chip"><b data-iv-invited>0</b>&nbsp;invited</span></div>
    <ol class="iv-steps" data-iv-tiers><li class="ivl-empty">Loading…</li></ol>

    <section class="iv-panel">
      <div><small>YOUR INVITER</small><b><?= $ivInviter !== '' ? nlEsc($ivInviter) : '—' ?></b></div>
    </section>
    <?php if (!$ivRefEntered): ?>
    <details class="iv-ref" data-iv-refbox>
      <summary>Have a referral code?</summary>
      <div class="iv-row">
        <input type="text" maxlength="8" data-iv-ref placeholder="Enter referral code" autocomplete="off" spellcheck="false">
        <button class="btn btn-primary" type="button" data-iv-apply>Apply</button>
      </div>
    </details>
    <?php endif ?>

    <section class="iv-counts">
      <button class="iv-count on" type="button" data-iv-list="active"><small>ACTIVE</small><b>(<span data-iv-active>0</span>)</b><em>Tap to view</em></button>
      <button class="iv-count" type="button" data-iv-list="all"><small>INVITED</small><b>(<span data-iv-count>0</span>)</b><em>Tap to view</em></button>
    </section>
    <p class="iv-hint">A friend counts as ACTIVE once they reach the Earner rank.</p>

    <details class="card iv-lvl">
      <summary><span class="eyebrow">Level-up bonuses</span><small>per friend</small></summary>
      <div class="iv-lvl-rows">
        <?php foreach ($ivLevels as $lvl => $name): ?>
        <div class="iv-lvl-row<?= $lvl === 6 ? ' is-vip' : '' ?>">
          <span class="iv-lvl-badge"><?= $lvl === 6 ? '★' : $lvl ?></span>
          <span>Friend reaches <?= nlEsc($name) ?></span>
          <b><img src="images/icons/point.webp" alt="" width="12" height="12">+<?= number_format(function_exists('getInviteLevelBonusAmount') ? getInviteLevelBonusAmount($lvl) : 0) ?>
            · <img src="images/icons/waizcash.webp" alt="" width="12" height="12">+<?= (int) $ivWc ?></b>
        </div>
        <?php endforeach ?>
      </div>
      <p class="iv-lvl-note">Paid once per friend per level — the points plus +<?= (int) $ivWc ?> Waiz Cash each time.</p>
    </details>
  </div>
</section>

<!-- Active / Invited friends — the old modalActiveInvites and modalInviteDetails. -->
<section class="sheet" id="sheetInviteList" role="dialog" aria-modal="true" aria-label="Friends list">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title" data-ivl-title>Friends</span>
  </header>
  <div class="sheet-body" data-ivl-body></div>
</section>
<?php /* Bonus now lives in partials/sheets-bonus.php as a three-level flow
         (list -> detail -> admin card), which is what the old app does. It used
         to be a copy of the Daily Mission feed here, which is why it showed the
         wrong content and why tapping a card led nowhere. */ ?>

<!-- ── Reviewer ─────────────────────────────────────────────────────────── -->
<section class="sheet" id="sheetReviewer" role="dialog" aria-modal="true" aria-label="Reviewer">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Reviewer</span>
  </header>
  <!-- A practice room over the live bank, in the player's language (the server
       localizes every question). Tap a choice to check it — nothing is scored,
       no BrainPass is used and no points move. -->
  <div class="sheet-body rv-page">
    <div class="rv-hero">
      <img src="images/icons/reviewer.webp" alt="" width="40" height="40">
      <div><b>Practice before you play</b><small>Practice only · no points are used or earned</small></div>
    </div>
    <div class="rv-tabs" role="tablist">
      <button type="button" class="on" data-rv-level="easy">Easy</button>
      <button type="button" data-rv-level="starter">Starter</button>
      <button type="button" data-rv-level="challenger">Challenger</button>
      <button type="button" data-rv-level="hard">Hard</button>
    </div>
    <div class="rv-bar">
      <span data-rv-count>—</span>
      <span class="rv-score" data-rv-score>Practiced 0 · Correct 0</span>
      <label class="rv-toggle"><input type="checkbox" data-rv-show><i></i><span>Show answers</span></label>
    </div>
    <div class="rv-list" data-rv-list></div>
    <button class="btn btn-block rv-more" type="button" data-rv-more hidden>Load more</button>
  </div>
</section>
<!-- ── 1v1 ──────────────────────────────────────────────────────────────── -->
<?php
/* ── 1v1 Quiz Marathon ─────────────────────────────────────────────────────
   Dashboard: Rewards Manager → 1v1 Quiz Marathon (enabled, questions per match,
   seconds per question, checkpoint every N, rewarded ad every N answers, prep
   seconds, cooldown, win / lose / tie rewards, Freeze). Every number on this
   screen is read from the server, never restated here.

   Five views of one sheet, driven by screens.js:
     hub     rules, rewards, record, top ten, incoming invites, cooldown
     lobby   queue heartbeat (battle_queue_poll) until a match is made
     prep    both players and the prep countdown (battle_match_state: prep)
     play    both progress lanes, the timer ring, Freeze and +Time; the in-match
             rewarded ad arrives as {ads_required} on battle_submit_answer
     result  win / loss / tie / voided, and the reward bundle
   It is a full page (sheet-page) because a marathon is a place you stay, not a
   drawer you glance into. */
?>
<section class="sheet sheet-page" id="sheetDuel" role="dialog" aria-modal="true" aria-label="1v1 Quiz Marathon"
         data-screen-load="battle_state_home">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">1v1 Quiz Marathon</span>
  </header>
  <div class="sheet-body">

    <!-- HUB -->
    <div data-bt-view="hub">
      <div class="card bt-hero">
        <span class="bt-hero-art"><img src="images/icons/1v1.webp" alt="" width="54" height="54"></span>
        <b class="bt-hero-title">1v1 Quiz Marathon</b>
        <small>Race a live opponent through the same questions</small>
        <div class="qz-rules">
          <span class="qz-rule"><b data-bt-q>—</b><small>questions</small></span>
          <span class="qz-rule"><b data-bt-t>—</b><small>sec each</small></span>
          <span class="qz-rule"><b data-bt-min>—</b><small>max min</small></span>
          <span class="qz-rule" data-bt-ck-rule hidden><b data-bt-ck>—</b><small>checkpoints</small></span>
        </div>
        <small class="bt-adnote" data-bt-adnote hidden></small>
        <div class="bt-rewards" data-bt-rewards></div>
        <button class="btn btn-block btn-shine bt-find" type="button" id="btFind" disabled>Find an opponent</button>
        <div class="form-note" data-bt-msg></div>
      </div>
      <?php /* Visual "How it works" (screens.js nlTutorial with this server's numbers). */ ?>
      <button type="button" class="nl-how-btn" data-bt-how>
        <span class="nl-how-vis" aria-hidden="true"><i>VS</i><i>⏱</i><i>🏆</i></span>
        <span class="nl-how-tx"><b>How it works</b><small>Find a rival → answer fast → win · watch it</small></span><i class="nl-how-play" aria-hidden="true">▶</i>
      </button>

      <div data-bt-invites></div>

      <div class="card">
        <div class="card-head"><span class="eyebrow">Your record</span><span class="chip" data-bt-rank style="margin-left:auto">—</span></div>
        <div class="bt-record">
          <span><b data-bt-w>0</b><small>Wins</small></span>
          <span><b data-bt-l>0</b><small>Losses</small></span>
          <span><b data-bt-ties>0</b><small>Ties</small></span>
        </div>
      </div>

      <div class="card">
        <div class="card-head"><span class="eyebrow">Top 10</span></div>
        <div data-bt-top><div style="text-align:center;color:var(--muted);font-size:12.5px"><?= nlTe('ui.loading', 'Loading…') ?></div></div>
      </div>
    </div>

    <!-- LOBBY -->
    <div data-bt-view="lobby" hidden>
      <div class="card bt-lobby">
        <div class="bt-radar" aria-hidden="true"><i></i><i></i><img src="images/icons/1v1.webp" alt="" width="46" height="46"></div>
        <b>Finding an opponent…</b>
        <small data-bt-queue>&nbsp;</small>
        <div class="bt-atmo" data-bt-atmo></div>
        <button class="btn btn-ghost btn-block" type="button" id="btCancelQueue" style="margin-top:var(--s3)">Cancel</button>
      </div>
    </div>

    <!-- PREP -->
    <div data-bt-view="prep" hidden>
      <div class="card bt-prep">
        <div class="bt-players">
          <span class="bt-p is-me"><img data-bt-me-av src="images/learnify-logo-192.webp" alt=""><b>You</b></span>
          <span class="bt-vs">VS</span>
          <span class="bt-p"><img data-bt-op-av src="images/learnify-logo-192.webp" alt=""><b data-bt-op-name>—</b></span>
        </div>
        <div class="bt-count" data-bt-prep>0</div>
        <small>The match starts when the timer reaches zero</small>
        <button class="btn btn-ghost btn-block" type="button" id="btCancelPrep" style="margin-top:var(--s3)">Leave before it starts</button>
      </div>
    </div>

    <!-- PLAY -->
    <div data-bt-view="play" hidden>
      <div class="bt-race">
        <div class="bt-lane is-me"><span>You</span><div class="bar"><i data-bt-mebar style="width:0%"></i></div><b data-bt-mescore>0</b></div>
        <div class="bt-lane"><span data-bt-opname>Opponent</span><div class="bar"><i data-bt-opbar style="width:0%"></i></div><b data-bt-opscore>0</b></div>
      </div>
      <?php /* The marathon strip: one dot per checkpoint (Rewards Manager › 1v1 ›
               Checkpoint every N). Every number is state.progress from the server. */ ?>
      <div class="bt-mara" data-bt-mara hidden>
        <span class="bt-mara-pct" data-bt-mara-pct>0%</span>
        <div class="bt-mara-dots" data-bt-mara-dots></div>
        <span class="bt-mara-next" data-bt-mara-next>&nbsp;</span>
      </div>
      <div class="bt-ckpop" data-bt-ckpop aria-live="polite">🏁 Checkpoint <b data-bt-ckpop-n>1</b></div>
      <div class="qz-top" style="margin-top:var(--s2)">
        <span class="chip" data-bt-count>1 / 1</span>
        <span class="qz-ring" data-bt-ring style="--p:100"><b data-bt-secs>0</b></span>
        <span class="chip" data-bt-streak>🔥 0</span>
      </div>
      <div class="bt-frozen" data-bt-frozen hidden>❄ You are frozen for <b data-bt-frozen-s>0</b>s</div>
      <div class="bt-wait" data-bt-wait hidden>You finished — waiting for your opponent…</div>
      <div class="card" data-bt-qcard>
        <b class="bt-q" data-bt-question>&nbsp;</b>
        <div data-bt-choices style="margin-top:var(--s3);display:grid;gap:var(--s1)"></div>
      </div>
      <div class="grid-2" style="margin-top:var(--s2)">
        <button class="btn btn-ghost" type="button" id="btFreeze" disabled>❄ Freeze</button>
        <button class="btn btn-primary btn-shine" type="button" id="btAddTime">+ Time (ad)</button>
      </div>
      <div class="form-note" data-bt-play-msg></div>
      <button class="btn btn-ghost btn-block" type="button" id="btLeave" style="margin-top:var(--s2)">Leave match</button>
    </div>

    <!-- RESULT -->
    <div data-bt-view="result" hidden>
      <div class="card bt-result" data-bt-result-card>
        <div class="bt-result-emoji" data-bt-emoji>🏆</div>
        <b class="bt-result-title" data-bt-result-title>&nbsp;</b>
        <small data-bt-final>&nbsp;</small>
        <div class="bt-rewards" data-bt-result-rw></div>
        <button class="btn btn-primary btn-block btn-shine" type="button" id="btAgain" style="margin-top:var(--s3)">Back to the lobby</button>
      </div>
    </div>
  </div>
</section>

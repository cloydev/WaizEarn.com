<?php
/**
 * The Weekly Exam — native, no hand-off to learnify/exam.php.
 *
 * Copied from the old exam page's flow and rules, laid out as one sheet with
 * five views: lobby → prep (the synchronized 60-second countdown) → play →
 * wait → result. Participants and Top scorers are their own sheets so they can
 * layer over any view.
 *
 * Everything the dashboard manages for the exam shows here:
 *   topic, timer, per-question seconds, points per correct (exam_state)
 *   top_rewards ranks 1-3 (lobby + results), reward tiers (results, claimable)
 *   the question composition (question_count), chat + its filters (chat state)
 *   leaderboard + hall of fame (Top scorers), local demo reset (local only)
 */
declare(strict_types=1);
$exLocal = function_exists('waizIsLocalRequest') && waizIsLocalRequest() && (($_COOKIE['nl_exam_demo'] ?? '') === '1'); // opt-in demo only
$exI = [
    'users'  => '<svg class="ex-ic" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5M16 4.6a3.2 3.2 0 0 1 0 6.2M18 14.8c1.8.7 3 2.5 3.5 5.2"/></svg>',
    'trophy' => '<svg class="ex-ic" viewBox="0 0 24 24"><path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M7 6H4v1.5A3.5 3.5 0 0 0 7.5 11M17 6h3v1.5a3.5 3.5 0 0 1-3.5 3.5M12 14v4M8 21h8"/></svg>',
    'q'      => '<svg class="ex-ic" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17.2v.1"/></svg>',
    'clock'  => '<svg class="ex-ic" viewBox="0 0 24 24"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9.5 2.5h5"/></svg>',
    'info'   => '<svg class="ex-ic" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.8v.1"/></svg>',
    'chat'   => '<svg class="ex-ic" viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/></svg>',
    'send'   => '<svg class="ex-ic f" viewBox="0 0 24 24"><path d="M3 20.5 21.5 12 3 3.5 3 10l13 2-13 2z"/></svg>',
    'lock'   => '<svg class="ex-ic" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>',
    'check'  => '<svg class="ex-ic" viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    'crown'  => '<svg class="ex-ic" viewBox="0 0 24 24"><path d="M3 17h18l-1.8-10-5.2 4-2-6-2 6L4.8 7z"/><path d="M4 20.5h16"/></svg>',
    'medal'  => '<svg class="ex-ic" viewBox="0 0 24 24"><path d="M8 2h3l1.6 5.4M16 2h-3l-1 3.4"/><circle cx="12" cy="14.5" r="6.5"/><path d="M12 12v5"/></svg>',
];
?>

<section class="sheet ex-sheet" id="sheetExam" role="dialog" aria-modal="true" aria-label="Weekly Exam"
         data-screen-load="exam_state">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Weekly Exam</span>
    <span class="ex-hacts">
      <button class="ex-hbtn" type="button" data-ex-people aria-label="Participants"><?= $exI['users'] ?></button>
      <button class="ex-hbtn is-gold" type="button" data-ex-scores aria-label="Top scorers"><?= $exI['trophy'] ?></button>
    </span>
  </header>

  <div class="sheet-body ex-body">

    <!-- ── LOBBY ──────────────────────────────────────────────────────── -->
    <div class="ex-view" data-ex-view="lobby">
      <div class="ex-hero">
        <span class="ex-hero-art"><img src="images/icons/exam.webp" alt=""></span>
        <span class="ex-hero-tx"><b>Weekly Exam</b><small>Every Wednesday · 2 batches · 1 attempt</small></span>
        <span class="ex-pill" data-ex-pill>—</span>
      </div>

      <div class="ex-topic" data-ex-topic hidden><span>Topic</span><b data-ex-topic-text></b></div>

      <?php if ($exLocal): ?>
      <!-- DEMO TEST MODE — rendered only for local (XAMPP) requests; the live
           host never sees it, and exam_demo_reset refuses non-local requests. -->
      <div class="ex-demo"><span>🧪 Demo test mode · local only</span><button type="button" data-ex-demo-reset>Reset attempt</button></div>
      <?php endif ?>

      <div class="ex-batches">
        <?php foreach ([1 => '12:00 PM', 2 => '7:30 PM'] as $bn => $bAt): ?>
        <div class="ex-batch" data-ex-batch="<?= $bn ?>">
          <span class="ex-bn"><?= $bn ?></span>
          <span class="ex-bt"><b>Batch <?= $bn ?> · <?= $bAt ?></b><small data-ex-bstat>—</small></span>
          <span class="ex-bcount" data-ex-bcount hidden></span>
          <button class="ex-bjoin" type="button" data-ex-join="<?= $bn ?>" hidden>Join</button>
        </div>
        <?php endforeach ?>
        <small class="ex-note">One batch only. Keep the app open — the 60-second countdown takes you in.</small>
      </div>

      <div class="ex-cd" data-ex-cd hidden><small data-ex-cd-label>Exam starts in</small><b data-ex-cd-time>--:--</b></div>

      <button class="ex-joined" type="button" data-ex-joined hidden>
        <?= $exI['users'] ?><span data-ex-joined-text>0 joined</span><i>›</i>
      </button>

      <button class="btn btn-primary btn-block btn-shine ex-primary" type="button" data-ex-primary disabled>Loading…</button>
      <div class="form-note" data-ex-msg></div>

      <div class="ex-facts">
        <span><?= $exI['q'] ?><b data-ex-fq>—</b><small>Questions</small></span>
        <span><?= $exI['clock'] ?><b data-ex-fs>—</b><small>Per question</small></span>
        <span><img src="images/icons/point.webp" alt=""><b data-ex-fp>—</b><small>Per correct</small></span>
      </div>

      <div class="ex-card" data-ex-prizes-card hidden>
        <div class="ex-card-h"><?= $exI['trophy'] ?><b>Top 3 rewards</b></div>
        <div data-ex-prizes></div>
      </div>

      <?php /* "How it works" is an animated tutorial now (screens.js exTutorial), not a text list. */ ?>
      <button type="button" class="nl-how-btn" data-ex-how>
        <span class="nl-how-vis" aria-hidden="true"><i>1</i><i>2</i><i>3</i><i>4</i></span>
        <span class="nl-how-tx"><b>How it works</b><small>Batch → start → answer fast → top 3 · watch it</small></span><i class="nl-how-play" aria-hidden="true">▶</i>
      </button>

      <div class="ex-chat" data-ex-chat hidden>
        <button class="ex-chat-h" type="button" data-ex-chat-toggle>
          <?= $exI['chat'] ?><b>Exam chat</b><small data-ex-chat-count></small><i data-ex-chat-lbl>Open</i>
        </button>
        <div class="ex-chat-body" data-ex-chat-body hidden>
          <div class="ex-chat-msgs" data-ex-chat-msgs></div>
          <div class="ex-chat-warn" data-ex-chat-warn hidden></div>
          <div class="ex-chat-muted" data-ex-chat-muted hidden>You are suspended from chat today.</div>
          <div class="ex-chat-closed" data-ex-chat-closed hidden>Exam chat opens every Wednesday.</div>
          <form class="ex-chat-in" data-ex-chat-form hidden>
            <input type="text" maxlength="280" autocomplete="off" placeholder="Type a message…" data-ex-chat-input>
            <button type="submit" aria-label="Send"><?= $exI['send'] ?></button>
          </form>
        </div>
      </div>
    </div>

    <!-- ── PREP: the synchronized countdown ───────────────────────────── -->
    <div class="ex-view" data-ex-view="prep" hidden>
      <div class="ex-prep">
        <small data-ex-prep-label>Exam starts in</small>
        <div class="ex-prep-ring" data-ex-prep-ring><b data-ex-prep-cd>60</b></div>
        <p data-ex-prep-sub>Get ready — see who is in below</p>
      </div>
      <div class="ex-card">
        <div class="ex-card-h"><?= $exI['users'] ?><b>Who's in this exam</b><em data-ex-prep-count>0</em></div>
        <div class="ex-people" data-ex-prep-people><div class="ex-empty">Loading players…</div></div>
      </div>
    </div>

    <!-- ── PLAY ───────────────────────────────────────────────────────── -->
    <div class="ex-view" data-ex-view="play" hidden>
      <div class="ex-segs" data-ex-segs></div>
      <div class="ex-q">
        <div class="ex-q-top">
          <span class="ex-q-no" data-ex-qno>Q 1 / 1</span>
          <span class="ex-q-pts"><img src="images/icons/point.webp" alt=""><b data-ex-qpts>0</b></span>
          <span class="ex-q-secs" data-ex-qsecs>0s</span>
        </div>
        <div class="ex-tbar" data-ex-tbar><i data-ex-tfill></i></div>
        <div class="ex-q-text" data-ex-qtext></div>
        <div class="ex-choices" data-ex-choices></div>
        <input class="ex-input" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" data-ex-input hidden>
        <div class="ex-reveal" data-ex-reveal hidden></div>
      </div>
      <div class="ex-flash" data-ex-flash hidden></div>
      <button class="btn btn-gold btn-block ex-lock" type="button" data-ex-lock disabled><?= $exI['lock'] ?>Lock answer</button>
      <div class="ex-locked" data-ex-locked hidden><?= $exI['check'] ?><span>Answer locked</span><b data-ex-locktime></b></div>
      <small class="ex-play-note">Your answer is checked when the timer ends.</small>
    </div>

    <!-- ── WAIT ───────────────────────────────────────────────────────── -->
    <div class="ex-view" data-ex-view="wait" hidden>
      <div class="ex-wait">
        <span class="ex-wait-ic"><?= $exI['check'] ?></span>
        <b>Exam complete!</b><small>Loading your results…</small><span class="ex-spin"></span>
      </div>
    </div>

    <!-- ── RESULT ─────────────────────────────────────────────────────── -->
    <div class="ex-view" data-ex-view="result" hidden>
      <div class="ex-res">
        <small class="ex-res-kick" data-ex-rbatch>Exam results</small>
        <div class="ex-ring" data-ex-ring><span><b data-ex-score>0/0</b><small>correct</small></span></div>
        <div class="ex-res-pts"><img src="images/icons/point.webp" alt=""><b data-ex-rpts>+0</b><small>points earned</small></div>
        <div class="ex-res-stats">
          <span><b data-ex-rrank>#—</b><small data-ex-rof>of —</small></span>
          <span><b data-ex-rtop>Top —</b><small>Percentile</small></span>
          <span><b data-ex-rtime>0.0s</b><small>Total time</small></span>
        </div>
      </div>

      <div class="ex-myrw" data-ex-myrw hidden>
        <div class="ex-card-h"><?= $exI['crown'] ?><b data-ex-myrw-title>Your Top-3 reward</b></div>
        <div class="ex-myrw-grid" data-ex-myrw-grid></div>
        <small data-ex-myrw-note></small>
      </div>

      <div class="ex-card" data-ex-tiers hidden>
        <div class="ex-card-h"><?= $exI['medal'] ?><b>Score rewards</b></div>
        <div data-ex-tier-list></div>
        <button class="btn btn-primary btn-block btn-shine" type="button" data-ex-claim hidden style="margin-top:10px">Claim</button>
        <div class="form-note" data-ex-claim-msg></div>
      </div>

      <div class="ex-card">
        <div class="ex-card-h"><?= $exI['trophy'] ?><b>Top 3 highest scorers</b></div>
        <div class="ex-rows is-flush" data-ex-top3></div>
      </div>

      <div class="ex-res-acts">
        <button class="btn btn-ghost" type="button" data-ex-scores><?= $exI['trophy'] ?>Leaderboard</button>
        <button class="btn btn-ghost" type="button" data-ex-tolobby>Back to lobby</button>
      </div>
    </div>
  </div>
</section>

<!-- ── Participants ─────────────────────────────────────────────────────── -->
<section class="sheet ex-side" id="sheetExamPeople" role="dialog" aria-modal="true" aria-label="Exam participants">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Participants</span>
  </header>
  <div class="sheet-body">
    <div class="ex-pp-head"><b data-exp-title>Participants</b><small data-exp-sub></small></div>
    <div class="ex-cd" data-exp-cd hidden><small>Exam starts in</small><b data-exp-cd-time>--:--</b></div>
    <div class="ex-card" style="margin-top:10px">
      <div class="ex-card-h"><?= $exI['users'] ?><b>Joined</b><em data-exp-count>0</em></div>
      <div class="ex-people" data-exp-grid></div>
    </div>
    <button class="btn btn-primary btn-block" type="button" data-sheet-close style="margin-top:12px">Got it</button>
  </div>
</section>

<!-- ── Top scorers: Batch 1 · Batch 2 · Past seasons ──────────────────────── -->
<section class="sheet ex-side" id="sheetExamScores" role="dialog" aria-modal="true" aria-label="Top scorers">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Top scorers</span>
  </header>
  <div class="sheet-body">
    <nav class="ex-tabs" role="tablist">
      <button type="button" class="on" data-exs-tab="1">Batch 1</button>
      <button type="button" data-exs-tab="2">Batch 2</button>
      <button type="button" data-exs-tab="hall">Past seasons</button>
    </nav>
    <small class="ex-tabs-sub" data-exs-sub>Batch 1 · most correct, then fastest</small>
    <div data-exs-body></div>
  </div>
</section>
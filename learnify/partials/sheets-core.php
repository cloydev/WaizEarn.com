<?php
/**
 * The three balance sheets: Rank & Badge, My Points, Waiz Cash.
 *
 * Server-rendered from the row bootstrap.php already loaded, so opening one is
 * instant — no spinner, no second query, nothing to fetch before the player can
 * read their own number. The client only repaints them after something moves.
 *
 * Laid out from the screenshots and then tightened to the operator's rules:
 * icons over sentences, small controls, and everything above the fold so a
 * sheet never becomes a scrolling chore.
 *
 * @var array|null $NL_USER
 * @var int        $NL_POINTS
 * @var float      $NL_CASH
 */
declare(strict_types=1);

$xp     = (int) ($NL_USER['xp'] ?? 0);
$tiers  = function_exists('getRankTiers') ? getRankTiers() : [];
$rankIx = function_exists('getRankIndexForXp') ? getRankIndexForXp($xp) : 0;
$rank   = $tiers[$rankIx] ?? ['name' => 'Beginner', 'desc' => 'Just started the Learnify journey.', 'xp' => 0];
$next   = $tiers[$rankIx + 1] ?? null;

/* Progress through the CURRENT band, not from zero — a bar that never visibly
   moves for the first 6,000 XP tells the player nothing. */
$bandFrom = (int) ($rank['xp'] ?? 0);
$bandTo   = $next ? (int) $next['xp'] : $bandFrom;
$bandPct  = ($next && $bandTo > $bandFrom)
    ? max(0, min(100, (int) round((($xp - $bandFrom) / ($bandTo - $bandFrom)) * 100)))
    : 100;

?>

<!-- ── Rank & Badge ─────────────────────────────────────────────────────── -->
<section class="sheet" id="sheetRank" role="dialog" aria-modal="true" aria-label="Rank and badge"
         data-screen-load="get_rank_data">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Rank &amp; Badge</span>
  </header>
  <div class="sheet-body">
    <div class="card" style="text-align:center">
      <div class="badge-hex" aria-hidden="true">
        <img src="images/icons/Achievements.webp" alt="" width="38" height="38">
      </div>
      <b style="display:block;font-size:21px;margin-top:var(--s2)"><?= nlEsc($rank['name']) ?></b>
      <small style="display:block;color:var(--muted);margin-top:4px"><?= nlEsc($rank['desc'] ?? '') ?></small>

      <div class="bar" style="margin-top:var(--s3)"><i style="width:<?= $bandPct ?>%"></i></div>
      <div style="display:flex;justify-content:space-between;margin-top:7px;font-size:11.5px">
        <span style="color:var(--muted)"><?= number_format($xp) ?> XP</span>
        <span style="font-weight:700">
          <?= $next
              ? 'Next: ' . nlEsc($next['name']) . ' · ' . number_format(max(0, $bandTo - $xp)) . ' XP to go'
              : 'Highest rank reached' ?>
        </span>
      </div>
    </div>

    <!-- The whole ladder, so a player can see what they are climbing toward
         rather than only the next step. -->
    <div class="card">
      <div class="card-head"><span class="eyebrow">The ladder</span></div>
      <?php /* Server-rendered so the ladder has shape instantly; get_rank_data
               then repaints it with each tier's claim state, its Waiz Cash, its
               money value in the player's own currency, and a Claim button on
               every rank reached but not yet collected — the same fields the
               dashboard's Rank Ladder editor writes. */ ?>
      <div data-rk-ladder>
      <?php foreach ($tiers as $i => $t): $done = $xp >= (int) $t['xp']; ?>
      <div class="row" style="cursor:default<?= $i === $rankIx ? ';border-color:rgba(59,130,246,.45)' : '' ?>">
        <span class="row-art" style="<?= $done ? 'background:rgba(59,130,246,.14)' : 'opacity:.45' ?>">
          <?php if ($done): ?>
          <img src="images/icons/Achievements.webp" alt="">
          <?php else: /* lowgo.ico is gone from disk with no surviving copy — a code-drawn lock, per the operator's rule */ ?>
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#64748B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
          <?php endif ?>
        </span>
        <span class="row-copy">
          <b><?= nlEsc($t['name']) ?><?= $i === $rankIx ? ' · you' : '' ?></b>
          <small><?= number_format((int) $t['xp']) ?> XP</small>
        </span>
        <?php if ((int) $t['points'] > 0): ?>
          <span class="chip is-points"><img src="images/icons/point.webp" alt=""><?= number_format((int) $t['points']) ?></span>
        <?php endif ?>
      </div>
      <?php endforeach ?>
      </div>
      <div class="form-note" data-rk-msg></div>
    </div>
  </div>
</section>

<!-- ── My Points ────────────────────────────────────────────────────────── -->
<?php
$ptRegion = (int) ($NL_UID ?? 0) > 0 && function_exists('waizUserRegionInfo') ? waizUserRegionInfo((int) $NL_UID) : [];
$ptMin    = (int) ($ptRegion['min_redeem_points'] ?? (function_exists('getMinRedeemPoints') ? getMinRedeemPoints() : 200000));
$ptPpu    = max(1, (int) ($ptRegion['points_per_unit'] ?? 1000));
// High-value currencies (KHR, VND, IDR) read "1,000 = ៛60"; an int ppu would print "16 = ៛1".
$ptRateLbl = ((float) ($ptRegion['points_per_unit'] ?? 1000)) >= 1000
    ? number_format((float) ($ptRegion['points_per_unit'] ?? 1000)) . ' = ' . (string) ($ptRegion['symbol'] ?? '₱') . '1'
    : '1,000 = ' . nlMoney(1);
$ptSym    = (string) ($ptRegion['symbol'] ?? '₱');
$ptPct    = $ptMin > 0 ? max(0, min(100, (int) floor($NL_POINTS / $ptMin * 100))) : 100;
$ptReady  = $NL_POINTS >= $ptMin;
?>
<section class="sheet pt-sheet" id="sheetPoints" role="dialog" aria-modal="true" aria-label="My points"
         data-pt-min="<?= $ptMin ?>">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">My Points</span>
  </header>
  <div class="sheet-body">
    <div class="pt-hero">
      <div class="pt-hero-top">
        <span class="pt-coin"><img src="images/icons/point.webp" alt=""></span>
        <span class="pt-hero-lbl">Points balance</span>
        <span class="pt-rate"><?= nlEsc($ptRateLbl) ?></span>
      </div>
      <b class="pt-bal" id="pointsBig"><?= number_format($NL_POINTS) ?></b>
      <!-- The money value, in the player's OWN currency. -->
      <span class="pt-money" data-pt-money>≈ <?= nlEsc(nlPointsMoney($NL_POINTS)) ?></span>
      <section class="pt-hold" data-pt-hold hidden aria-label="Converted cash points on hold">
        <div class="pt-hold-line"><span>On hold</span><b><strong data-pt-hold-amount>0</strong><img class="pt-ico" src="images/icons/point.webp" alt="points"></b></div>
        <div class="pt-hold-cards">
          <article class="pt-hold-card pt-hold-mission">
            <b class="pt-hold-t">Daily mission</b>
            <span class="pt-hold-r"><span data-pt-hold-r-mission>+<?= number_format(function_exists('waizLearnifyPointsHoldAmount') ? waizLearnifyPointsHoldAmount('mission') : 100) ?></span><img class="pt-ico" src="images/icons/point.webp" alt="points"></span>
            <small data-pt-hold-mission-status>Once daily</small>
            <button type="button" data-sheet="sheetDaily" data-pt-hold-mission>Open</button>
          </article>
          <article class="pt-hold-card pt-hold-ads">
            <b class="pt-hold-t">Ads</b>
            <span class="pt-hold-r"><span data-pt-hold-r-ad>+<?= number_format(function_exists('waizLearnifyPointsHoldAmount') ? waizLearnifyPointsHoldAmount('ad') : 10) ?></span><img class="pt-ico" src="images/icons/point.webp" alt="points"><em>each</em></span>
            <small data-pt-hold-cap>0/5 today</small>
            <button type="button" class="pt-hold-ad" data-pt-hold-ad>Watch ad <span data-pt-hold-ad-count>0/3</span></button>
            <div class="pt-hold-task adsgram-task-card" data-adsgram-task="task-56836" data-adsgram-scope="conversion_hold" hidden aria-label="AdsGram held-points task"></div>
            <small class="pt-hold-msg" data-pt-hold-ad-status role="status" aria-live="polite"></small>
          </article>
        </div>
      </section>
      <div class="pt-goal<?= $ptReady ? ' is-ready' : '' ?>" data-pt-goal>
        <div class="pt-goal-row"><span data-pt-goal-lbl><?= $ptReady ? 'Ready to redeem' : 'Next payout' ?></span><b data-pt-goal-pct><?= $ptPct ?>%</b></div>
        <div class="pt-goal-bar"><i data-pt-goal-bar style="width:<?= $ptPct ?>%"></i></div>
        <small data-pt-goal-sub><?= $ptReady
          ? 'Your balance clears the ' . number_format($ptMin) . '-point minimum.'
          : number_format($ptMin - $NL_POINTS) . ' more points to reach ' . number_format($ptMin) ?></small>
      </div>
    </div>

    <div class="pt-acts">
      <button class="pt-act is-gold" type="button" data-sheet="sheetRedeem"><span class="pt-act-ic"><svg class="ex-ic" viewBox="0 0 24 24"><rect x="2.5" y="6" width="19" height="12" rx="2.5"/><circle cx="12" cy="12" r="2.6"/><path d="M6 9.5v5M18 9.5v5"/></svg></span><b>Redeem</b></button>
      <button class="pt-act is-blue" type="button" data-sheet="sheetWallet"><span class="pt-act-ic"><svg class="ex-ic" viewBox="0 0 24 24"><path d="M3 7a2 2 0 0 1 2-2h13v4"/><path d="M3 7v11a2 2 0 0 0 2 2h15V9H5a2 2 0 0 1-2-2z"/><circle cx="16" cy="14.5" r="1.3"/></svg></span><b>Wallet</b></button>
      <button class="pt-act is-violet" type="button" data-sheet="sheetHistory"><span class="pt-act-ic"><svg class="ex-ic" viewBox="0 0 24 24"><path d="M3.5 12a8.5 8.5 0 1 0 2.5-6"/><path d="M3.5 4v4h4M12 7.5V12l3 2"/></svg></span><b>History</b></button>
      <button class="pt-act is-green" type="button" data-sheet="sheetInvite"><span class="pt-act-ic"><img src="images/icons/invite.webp" alt=""></span><b>Invite</b></button>
    </div>

    <div class="pt-card">
      <div class="pt-card-h"><b>Recent activity</b><button type="button" data-sheet="sheetHistory">See all ›</button></div>
      <div data-pt-feed><div class="pt-skel"></div><div class="pt-skel"></div><div class="pt-skel"></div></div>
    </div>

    <button class="pt-earn" type="button" data-sheet="sheetQuiz">
      <span class="pt-earn-ic"><img src="images/icons/quiz.webp" alt=""></span>
      <span class="pt-earn-tx"><b>Earn points by answering quiz</b><small>20 questions a round</small></span><i>›</i>
    </button>
  </div>
</section>
<!-- ── Waiz Cash ────────────────────────────────────────────────────────────
     1,000 Waiz Cash = $1 = ₱60, withdrawn directly from ₱30 / $0.50 (shared/learnify-wc-cash.php).
     assets/js/wc2.js draws the page into [data-wc2-root]; Withdraw, Daily 5/5, Invite, How it works and
     History open as the stacked sheets in partials/sheets-wc2.php. -->
<section class="sheet" id="sheetCash" role="dialog" aria-modal="true" aria-label="Waiz Cash">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Waiz Cash</span>
    <!-- PAYOUTS (owner 2026-11-26): proof of payouts on Telegram, beside the withdraw page's title — adds no height. -->
    <a class="sheet-act lf-proof" href="https://t.me/+WrL7WGJPEqdhM2U1" target="_blank" rel="noopener" data-tg-link data-waiz-payouts aria-label="PAYOUTS · proof of payouts on Telegram"><img src="images/icons/cashouts.webp" alt="" width="26" height="26"><span data-no-i18n>PAYOUTS</span></a>
  </header>
  <div class="sheet-body">
    <div class="wc2" data-wc2-root hidden></div>
  </div>
</section>

<?php
/**
 * The earning sheets: Get Code and Wallet.
 *
 * ── GET CODE (rebuilt 2026-09-14) ────────────────────────────────────────────
 * The operator's rule for this app: a random code is earned by passing TWO
 * pages, each with a Monetag rewarded ad, and codes
 * are one every 60 seconds. Both numbers are dashboard settings (Rewards
 * Manager → Get Code → Funnel). The server side is api.php (code_state,
 * code_start, code_page); the reward is still paid by the old
 * redeem_waiz_code handler, which owns the daily limit and the single claim.
 *
 * Daily Missions and Tricks used to live here; they moved to sheets-daily.php
 * and sheets-tricks.php, and were deleted from this file so no id is declared
 * twice (getElementById returns the first match).
 *
 * @var int $NL_UID
 */
declare(strict_types=1);

global $NL_UID;
$gc = ($NL_UID > 0 && function_exists('nlCodeCfg')) ? nlCodeCfg()
    : ['reward_points' => 20, 'reward_xp' => 10, 'reward_wc' => 0, 'daily_limit' => 30, 'pages' => 2, 'cooldown' => 60, 'countdown' => 10];
$codeWarn = trim((string) ((function_exists('getWaizCodeSettings') ? getWaizCodeSettings() : [])['cheat_warning'] ?? ''));
?>

<!-- ── Get Code ─────────────────────────────────────────────────────────── -->
<section class="sheet" id="sheetGetCode" role="dialog" aria-modal="true" aria-label="Get Code"
         data-screen-load="code_state">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Get Code</span>
  </header>
  <div class="sheet-body">

    <!-- What a reward pays, and the two counters that decide everything:
         codes toward the next reward, and rewards collected today. -->
    <div class="card gc-top">
      <span class="gc-top-art"><img src="images/icons/getcode.webp" alt="" width="40" height="40"></span>
      <div class="gc-top-mid">
        <b>Every <span data-gc-need><?= (int) ($gc['codes_per_token'] ?? 3) ?></span> codes</b>
        <span class="gc-top-rw">
          <span class="chip is-points"><img src="images/icons/point.webp" alt="">+<?= number_format((int) $gc['reward_points']) ?></span>
          <?php if ((int) $gc['reward_xp'] > 0): ?>
          <span class="chip"><svg viewBox="0 0 24 24" fill="#60A5FA" width="12" height="12"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg>+<?= (int) $gc['reward_xp'] ?></span>
          <?php endif ?>
          <?php if ((float) $gc['reward_wc'] > 0): ?>
          <span class="chip is-cash"><img src="images/icons/waizcash.webp" alt="">+<?= rtrim(rtrim(number_format((float) $gc['reward_wc'], 2), '0'), '.') ?></span>
          <?php endif ?>
        </span>
      </div>
    </div>

    <div class="gc-meters">
      <div class="gc-meter">
        <span class="gc-dots" data-gc-dots></span>
        <small><b data-gc-have>0</b> / <span data-gc-need><?= (int) ($gc['codes_per_token'] ?? 3) ?></span> codes</small>
      </div>
      <div class="gc-meter">
        <b class="gc-big"><span data-gc-rtoday>0</span><em>/<span data-gc-rlimit><?= (int) ($gc['reward_limit'] ?? 5) ?></span></em></b>
        <small>rewards today</small>
      </div>
    </div>

    <!-- The 60-second cooldown between claimed codes. -->
    <div class="gc-cool" data-gc-cool hidden>
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
      <span>Next code in <b data-gc-cool-s>0</b>s</span>
    </div>

    <!-- The funnel: one page at a time, each unlocked by its ad. -->
    <div class="card gc-funnel" data-gc-funnel hidden>
      <div class="gc-steps" data-gc-steps></div>
      <b class="gc-page-title" data-gc-page-title>Page 1</b>
      <small class="gc-page-sub" data-gc-page-sub>Watch the ad to unlock the next page</small>
      <button class="btn btn-primary btn-block btn-shine" type="button" id="gcGo">Continue</button>
      <div class="form-note" data-gc-go-msg></div>
    </div>

    <!-- The revealed code: copy it, or claim it right here. -->
    <div class="card gc-reveal" data-gc-reveal hidden>
      <span class="eyebrow">Your code</span>
      <div class="gc-code-row">
        <code class="gc-code" data-gc-code>——</code>
        <button class="gc-copy" type="button" id="gcCopy" aria-label="Copy code">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>
          <span>Copy</span>
        </button>
      </div>
      <button class="btn btn-gold btn-block btn-shine" type="button" id="gcClaim">Claim code</button>
      <div class="form-note" data-gc-claim-msg></div>
    </div>

    <button class="btn btn-gold btn-block btn-shine" type="button" id="gcStart">Get a code</button>
    <div class="form-note" data-gc-start-msg></div>

    <!-- A code copied earlier can still be claimed. -->
    <details class="card gc-manual">
      <summary>Have a code already?</summary>
      <div class="gc-manual-row">
        <input class="field" id="gcInput" maxlength="32" autocomplete="off" spellcheck="false" placeholder="Paste your code">
        <button class="btn btn-primary" type="button" id="gcSubmit">Claim</button>
      </div>
      <div class="form-note" data-gc-msg></div>
    </details>
    <?php if ($codeWarn !== ''): ?>
    <div class="card" style="border-color:rgba(239,68,68,.28);background:rgba(239,68,68,.07)">
      <small style="color:#FCA5A5;line-height:1.6"><?= nlEsc($codeWarn) ?></small>
    </div>
    <?php endif ?>
  </div>
</section>

<!-- ── Wallet ───────────────────────────────────────────────────────────────
     Three methods, one selected. Editing one never disturbs the others — the
     old app keeps a separate record per method and so does this screen. -->
<section class="sheet" id="sheetWallet" role="dialog" aria-modal="true" aria-label="My wallet"
         data-load="get_wallet">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">My Wallet</span>
  </header>
  <div class="sheet-body">
    <small style="display:block;color:var(--muted)">Choose where payouts are sent.</small>
    <div data-wl-list><div class="card" style="text-align:center;color:var(--muted)">Loading…</div></div>
  </div>
</section>

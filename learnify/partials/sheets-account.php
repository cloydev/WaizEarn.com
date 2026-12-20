<?php
/**
 * The account sheets: Redeem, Edit wallet, Earnings record, Edit profile.
 *
 * PROFILE AND SETTINGS USED TO LIVE HERE. They now live in sheets-profile.php,
 * rebuilt against the operator's reference screenshots with the eight code-SVG
 * tiles and the settings-card stack. They were removed from this file rather
 * than left in place because two elements sharing an id is not a cosmetic
 * problem: getElementById returns the FIRST match, so the old markup would have
 * kept winning and the new screens would never have opened.
 *
 * Redeem renders its RULES server-side. The minimum, the maximum, the rate and
 * the fee are region-aware — a player in Manila and a player abroad are held to
 * different numbers — and those come from waizUserRegionInfo(), the same source
 * the old redeem handler validates against. Printing them from a constant here
 * would be a second set of rules that disagrees with the one enforced.
 *
 * @var array|null $NL_USER
 * @var int        $NL_UID
 * @var int        $NL_POINTS
 */
declare(strict_types=1);

$region   = ($NL_UID > 0 && function_exists('waizUserRegionInfo')) ? waizUserRegionInfo($NL_UID) : [];
$minPts   = (int) ($region['min_redeem_points'] ?? (function_exists('getMinRedeemPoints') ? getMinRedeemPoints() : 200000));
$maxPts   = (int) ($region['max_redeem_points'] ?? 0);
$ppu      = max(1, (int) ($region['points_per_unit'] ?? 1000));
$curCode  = strtoupper((string) ($region['currency'] ?? 'PHP'));
$methods  = function_exists('waizWalletMethods') ? waizWalletMethods() : [];
/* What the minimum is actually worth, after the 3% payout fee. */
$minNet   = function_exists('waizRedeemNetForPoints') ? waizRedeemNetForPoints($region ?: ['points_per_unit' => $ppu], $minPts) : 0.0;
$canRedeem = $NL_POINTS >= $minPts;
?>

<!-- ── Redeem ───────────────────────────────────────────────────────────── -->
<?php
/* The old modalRedeem, rebuilt: amount → Gross / Fee 3% / You receive, a wallet
   picker with each method's own mark, and only the fields that method needs —
   PayPal = name + email, GCash / Maya = name + 11-digit number, TON = name +
   wallet address. Only the methods the player's region allows are offered;
   redeem re-checks every one of these rules server-side. */
$rdSym   = (string) ($region['symbol'] ?? '₱');
$rdAllow = (array) ($region['methods'] ?? array_keys($methods));
$rdRules = function_exists('waizWithdrawalRules') ? waizWithdrawalRules('learnify') : [];
$rdDefinition = waizCurrency($curCode);
$rdMoney = static fn(float $v): string => waizDisplayMoney($v, $curCode);
?>
<section class="sheet rd-sheet" id="sheetRedeem" role="dialog" aria-modal="true" aria-label="Redeem points"
         data-rd-ppu="<?= $ppu ?>" data-rd-min="<?= $minPts ?>" data-rd-max="<?= $maxPts ?>"
         data-rd-bal="<?= $NL_POINTS ?>" data-rd-sym="<?= nlEsc($rdSym) ?>"
         data-rd-pos="<?= nlEsc($rdDefinition['pos']) ?>" data-rd-space="<?= $rdDefinition['space'] ? '1' : '0' ?>"
         data-rd-dec="<?= max(2, (int) $rdDefinition['dec']) ?>">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Redeem Points</span>
    <button class="rd-hbtn" type="button" data-sheet="sheetRedeemTx" aria-label="My payout requests"><svg class="ex-ic" viewBox="0 0 24 24"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/></svg></button>
  </header>
  <div class="sheet-body">
    <div class="rd-bal">
      <span class="rd-bal-ic"><img src="images/icons/point.webp" alt=""></span>
      <span class="rd-bal-tx"><small>Available points</small><b data-rd-balv><?= number_format($NL_POINTS) ?></b></span>
      <span class="rd-bal-rate"><b><?= number_format($ppu) ?></b><img class="nl-pt" src="images/icons/point.webp" alt="points" width="14" height="14"> = <?= nlEsc($rdSym) ?>1</span>
    </div>

    <div class="rd-card">
      <div class="rd-lbl"><span>Amount</span><small>Min <?= number_format($minPts) ?><?= $maxPts > 0 ? ' · Max ' . number_format($maxPts) : '' ?></small></div>
      <div class="rd-amt">
        <img src="images/icons/point.webp" alt="">
        <input id="rdAmount" type="number" inputmode="numeric" min="<?= $minPts ?>"<?= $maxPts > 0 ? ' max="' . $maxPts . '"' : '' ?>
               step="1" placeholder="<?= $minPts ?>" autocomplete="off" aria-label="Amount in points">
        <button class="rd-chip" type="button" data-rd-fill="min">MIN</button>
        <button class="rd-chip" type="button" data-rd-fill="max">MAX</button>
      </div>
      <div class="rd-calc">
        <span><small>Gross</small><b data-rd-gross><?= $rdMoney(0) ?></b></span>
        <span><small>Fee 3%</small><b data-rd-fee><?= $rdMoney(0) ?></b></span>
        <span class="is-net"><small>You receive</small><b data-rd-net><?= $rdMoney(0) ?></b></span>
      </div>
      <small class="rd-hint" data-rd-hint>The minimum pays out about <?= $rdMoney($minNet) ?> after the 3% fee.</small>
    </div>

    <div class="rd-card">
      <div class="rd-lbl"><span>Send to</span><small data-rd-saved hidden>✓ Saved wallet</small></div>
      <div class="rd-methods" role="radiogroup" aria-label="Payout method">
        <?php foreach ($methods as $key => $m): if (!in_array($key, $rdAllow, true)) continue; ?>
        <button class="rd-m" type="button" role="radio" aria-checked="false" data-rd-method="<?= nlEsc($key) ?>"
                data-type="<?= nlEsc((string) ($m['type'] ?? '')) ?>" data-hint="<?= nlEsc((string) ($m['placeholder'] ?? '')) ?>">
          <img src="<?= nlEsc((string) ($m['icon_url'] ?? '')) ?>" alt="" width="30" height="30">
          <b><?= nlEsc((string) ($m['label'] ?? $key)) ?></b>
        </button>
        <?php endforeach ?>
      </div>
      <div class="rd-qr" data-rd-qr></div>
      <label class="rd-f"><span>Account name</span>
        <input class="field" id="rdName" maxlength="100" autocomplete="name" placeholder="Name of the account owner"></label>
      <label class="rd-f" data-rd-accf><span data-rd-acc-lbl>Account</span>
        <input class="field" id="rdAccount" maxlength="128" autocomplete="off"></label>
    </div>
    <p class="pay-warn" role="note">Check your wallet address carefully — a payout sent to a wrong address cannot be refunded.</p>

    <?php if ($rdRules): ?>
    <details class="rd-rules">
      <summary><svg class="ex-ic" viewBox="0 0 24 24"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/></svg><b>Withdrawal rules</b><i>›</i></summary>
      <ol><?php foreach ($rdRules as $rule): ?><li><?= nlEsc($rule) ?></li><?php endforeach ?></ol>
    </details>
    <?php endif ?>

    <button class="btn btn-gold btn-block btn-shine rd-go" type="button" id="rdGo" disabled>
      <?= $canRedeem ? 'Enter an amount' : 'Need ' . number_format(max(0, $minPts - $NL_POINTS)) . ' more points' ?>
    </button>
    <div class="form-note" data-rd-msg></div>

    <!-- PAYOUTS (owner 2026-11-26): proof of payouts on Telegram — shown only here, in Waiz Cash and in Settings. -->
    <a class="sc rd-proof" href="https://t.me/+WrL7WGJPEqdhM2U1" target="_blank" rel="noopener" data-tg-link data-waiz-payouts>
      <span class="sc-ic sc-ic-img"><img src="images/icons/cashouts.webp" alt="" width="38" height="38" loading="lazy"></span>
      <span class="sc-tx"><b data-no-i18n>PAYOUTS</b>
        <small><?= nlTe('set.payouts.sub', 'Proof of payouts · Telegram channel') ?></small></span>
      <svg class="sc-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
    </a>
  </div>
</section>
<!-- ── Edit wallet ──────────────────────────────────────────────────────────
     One method at a time. The server validates the account against the method
     (an 11-digit number for GCash, an email for PayPal), so this screen does
     not restate those rules — it shows whatever the server says went wrong. -->
<section class="sheet" id="sheetWalletEdit" role="dialog" aria-modal="true" aria-label="Edit wallet">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title" data-we-title>Edit Wallet</span>
  </header>
  <div class="sheet-body">
    <div class="card">
      <input type="hidden" id="weMethod" value="">
      <label class="field-label" for="weName">Wallet name</label>
      <input class="field" id="weName" maxlength="120" autocomplete="off" placeholder="Name of the wallet owner">

      <div data-we-qr style="margin-top:var(--s3)"></div>
      <div data-we-accf>
      <label class="field-label" for="weNumber" style="margin-top:var(--s3)" data-we-hint>Account</label>
      <input class="field" id="weNumber" maxlength="190" autocomplete="off" inputmode="text">
      </div>
      <p class="pay-warn" role="note">Check your wallet address carefully — a payout sent to a wrong address cannot be refunded.</p>

      <button class="btn btn-primary btn-block btn-shine" type="button" id="weSave" style="margin-top:var(--s3)">Save wallet</button>
      <div class="form-note" data-we-msg></div>
    </div>
  </div>
</section>

<!-- ── History ──────────────────────────────────────────────────────────── -->
<section class="sheet" id="sheetHistory" role="dialog" aria-modal="true" aria-label="Earnings record"
         data-load="get_earnings_record">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Earnings Record</span>
  </header>
  <div class="sheet-body">
    <nav class="tabs" role="tablist">
      <button class="tab on" type="button" data-rec="points" role="tab" aria-selected="true"><b>Points</b><small>Earned &amp; spent</small></button>
      <button class="tab" type="button" data-rec="xp" role="tab" aria-selected="false"><b>XP</b><small>Progress</small></button>
    </nav>
    <div data-rec-list><div class="card" style="text-align:center;color:var(--muted)">Loading…</div></div>
  </div>
</section>

<!-- ── Edit profile ─────────────────────────────────────────────────────────
     The username can be changed ONCE. The server owns that rule; this screen
     only warns before it is spent. -->
<section class="sheet" id="sheetProfileEdit" role="dialog" aria-modal="true" aria-label="Edit profile">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Edit Profile</span>
  </header>
  <div class="sheet-body">
    <div class="card" style="text-align:center">
      <img class="idbar-avatar" style="width:82px;height:82px;margin:0 auto"
           src="<?= nlEsc(nlAvatar($NL_USER['avatar'] ?? '')) ?>" alt="">
      <label class="field-label" for="peName" style="margin-top:var(--s3);text-align:left">
        Username <?= empty($NL_USER['username_changed']) ? '· can be changed once' : '· already changed' ?>
      </label>
      <input class="field" id="peName" maxlength="50" autocomplete="off"
             value="<?= nlEsc($NL_USER['username'] ?? '') ?>"
             <?= !empty($NL_USER['username_changed']) ? 'disabled' : '' ?>>
      <button class="btn btn-primary btn-block btn-shine" type="button" id="peSave" style="margin-top:var(--s3)"
              <?= !empty($NL_USER['username_changed']) ? 'disabled' : '' ?>>Save</button>
      <div class="form-note" data-pe-msg></div>
    </div>
  </div>
</section>

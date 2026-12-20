<?php
/**
 * Profile, Settings and Language.
 *
 * ── WHAT THIS IS A COPY OF ───────────────────────────────────────────────────
 * learnify/profile.php lines 37-216 (the hero card and the eight tiles) and
 * learnify/index.php line 4304 (the Settings hub). The operator's two reference
 * screenshots are those two screens, so they are reproduced element for element:
 *
 *   hero      avatar with edit pip, name, ID pill, rank chip, transactions
 *             button top-right, then Points and Waiz Cash side by side
 *   tiles     EIGHT, in this order: Check in · Redeem · Invite · Friends ·
 *             Chat · Record · Settings · Language
 *   settings  one card per row: icon square, title, subtitle, chevron — with
 *             the Waiz Cash Conversion row carrying an "Admin" badge and the
 *             Profile Background row carrying a switch instead of a chevron
 *
 * THE ICONS ARE CODE, NOT FILES. The operator was explicit: "in profile page the
 * 8 buttons is not right icons, as you can see in the image i attached is code
 * icons". Every <svg> below is copied from profile.php verbatim — same path
 * data, same viewBox — because generated art came out blurry and wrong. Where
 * learnify has a real .ico (points, Waiz Cash) that file is used instead.
 *
 * @var array|null $NL_USER
 * @var int        $NL_UID
 * @var int        $NL_POINTS
 * @var float      $NL_CASH
 * @var bool       $NL_IS_ADMIN
 */
declare(strict_types=1);

global $NL_USER, $NL_UID, $NL_POINTS, $NL_CASH, $NL_IS_ADMIN;

$pfXp    = (int) ($NL_USER['xp'] ?? 0);
$pfTiers = function_exists('getRankTiers') ? getRankTiers() : [];
$pfRankI = function_exists('getRankIndexForXp') ? getRankIndexForXp($pfXp) : 0;
$pfRank  = $pfTiers[$pfRankI]['name'] ?? 'Beginner';

/* Redeem readiness, so the hero can say "ready" without a round trip. */
$pfMinRedeem = function_exists('getMinRedeemPoints') ? (int) getMinRedeemPoints() : 3000;

/* The language chooser is generated from the shared locale engine, so the
   languages offered here can never drift from the dashboard or the other apps. */
$pfLangs = function_exists('waizLanguageTable') ? waizLanguageTable() : [];
$pfGeo   = '';
if ($NL_UID > 0 && function_exists('waizUserCountry')) {
    try { $pfGeo = (string) waizUserCountry($NL_UID); } catch (Throwable $e) { $pfGeo = ''; }
}
$pfCov     = function_exists('waizTranslationCoverage') ? waizTranslationCoverage() : [];
$pfCurLang = nlLang();
$pfMinPhp  = max(1, $pfMinRedeem) / 1000;
?>

<!-- ── Profile ─────────────────────────────────────────────────────────────-->
<?php /* A tall modal over the background art. It used to be a full-screen page,
         which slid under the empty top bar Telegram draws its own controls in. */ ?>
<section class="sheet sheet-page" id="sheetProfile" role="dialog" aria-modal="true" aria-label="<?= nlTe('profile.title', 'Profile') ?>">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title"><?= nlTe('profile.title', 'Profile') ?></span>
  </header>
  <div class="sheet-body">

    <!-- Hero. Transactions is a corner button, exactly as prof-tx-btn is. -->
    <div class="pf-card">
      <button class="pf-tx" type="button" data-sheet="sheetRedeemTx"
              aria-label="<?= nlTe('profile.tx', 'Transactions') ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
             stroke-linecap="round" stroke-linejoin="round">
          <path d="M5 3h14v18l-2.5-1.5L14 21l-2-1.5L10 21l-2.5-1.5L5 21V3z"/><path d="M9 8h6M9 12h6"/>
        </svg>
      </button>

      <div class="pf-top">
        <div class="pf-av-wrap">
          <div class="pf-av-ring">
            <img class="pf-av" src="<?= nlEsc(nlAvatar($NL_USER['avatar'] ?? '')) ?>" alt=""
                 onerror="this.src='images/learnify-logo-192.webp'">
          </div>
          <button class="pf-av-edit" type="button" data-sheet="sheetProfileEdit"
                  aria-label="<?= nlTe('profile.edit', 'Edit profile') ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                 stroke-linecap="round" stroke-linejoin="round">
              <path d="M11 4H4a2 2 0 0 0-2 2v14c0 1.1.9 2 2 2h14a2 2 0 0 0 2-2v-7"/>
              <path d="M18.5 2.5a2.12 2.12 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
            </svg>
          </button>
        </div>

        <div class="pf-id">
          <div class="pf-name"><?= nlEsc($NL_USER['username'] ?? 'Guest') ?></div>
          <div class="pf-idrow">
            <span class="pf-uid"><b>ID</b><?= nlEsc((string) ($NL_USER['user_code'] ?? '—')) ?></span>
            <button class="pf-rank" type="button" data-sheet="sheetRank"><?= nlEsc($pfRank) ?></button>
          </div>
        </div>
      </div>

      <div class="pf-bals">
        <button class="pf-bal is-pts" type="button" data-sheet="sheetPoints">
          <span class="pf-bal-ic"><img src="images/icons/point.webp" alt="" width="24" height="24"></span>
          <span class="pf-bal-tx">
            <small><?= nlTe('profile.points', 'Points') ?></small>
            <b id="pfPoints"><?= number_format($NL_POINTS) ?></b>
            <?php if ($NL_POINTS >= $pfMinRedeem): ?>
              <em class="pf-ready"><?= nlTe('profile.ready', 'Ready to redeem') ?></em>
            <?php endif ?>
          </span>
          <svg class="pf-bal-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
               stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg>
        </button>

        <button class="pf-bal is-wc" type="button" data-sheet="sheetCash">
          <span class="pf-bal-ic"><img src="images/icons/waizcash.webp" alt="" width="24" height="24"></span>
          <span class="pf-bal-tx">
            <small><?= nlTe('profile.waizcash', 'Waiz Cash') ?></small>
            <b id="pfCash"><?= number_format($NL_CASH, 2) ?></b>
          </span>
          <svg class="pf-bal-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
               stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg>
        </button>
      </div>
    </div>

    <!-- The eight tiles. Every icon below is the SAME path data as
         learnify/profile.php — copied, not redrawn. -->
    <div class="pf-grid">

      <button class="pf-tile t-checkin" type="button" data-sheet="sheetCheckin">
        <i class="pf-dot" data-nl-dot="checkin" hidden></i>
        <span class="pf-tile-ic">
          <svg viewBox="0 0 24 24"><path d="M7 2h2v2h6V2h2v2h3a1 1 0 0 1 1 1v15a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a1 1 0 0 1 1-1h3V2zm12 8H5v10h14V10zm-2-4H7v2h10V6z" fill="currentColor"/></svg>
        </span>
        <strong><?= nlTe('tile.checkin', 'Check in') ?></strong>
        <small><?= nlTe('tile.checkin.sub', 'Claim today') ?></small>
      </button>

      <button class="pf-tile t-redeem" type="button" data-sheet="sheetRedeem">
        <span class="pf-tile-ic">
          <svg viewBox="0 0 24 24"><path d="M4 5h16a2 2 0 0 1 2 2v2c-1.66 0-3 1.34-3 3s1.34 3 3 3v2a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-2c1.66 0 3-1.34 3-3S3.66 9 2 9V7a2 2 0 0 1 2-2zm7 4v6h2V9h-2z" fill="currentColor"/></svg>
        </span>
        <strong><?= nlTe('tile.redeem', 'Redeem') ?></strong>
        <small><?= nlTe('tile.redeem.sub', 'Cash out') ?></small>
      </button>

      <button class="pf-tile t-invite" type="button" data-sheet="sheetInvite">
        <span class="pf-tile-ic">
          <svg viewBox="0 0 24 24"><path d="M15 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm-9-2V7H4v3H1v2h3v3h2v-3h3v-2H6zm9 4c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z" fill="currentColor"/></svg>
        </span>
        <strong><?= nlTe('tile.invite', 'Invite') ?></strong>
        <small><?= nlTe('tile.invite.sub', 'Earn more') ?></small>
      </button>

      <button class="pf-tile t-friends" type="button" data-sheet="sheetFriends">
        <i class="pf-dot" data-nl-dot="friends" hidden></i>
        <span class="pf-tile-ic">
          <svg viewBox="0 0 24 24"><path d="M9 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zm0 2c-3.33 0-8 1.67-8 5v2h16v-2c0-3.33-4.67-5-8-5zm8.5-2c1.66 0 3-1.34 3-3s-1.34-3-3-3c-.32 0-.62.05-.91.14a5.98 5.98 0 0 1 0 5.72c.29.09.59.14.91.14zm2.5 2.16c1.79.9 3 2.27 3 4.09v1.75h4v-1.75c0-2.44-2.75-3.83-5.5-4.34-.53.1-1.03.19-1.5.25z" fill="currentColor"/></svg>
        </span>
        <strong><?= nlTe('tile.friends', 'Friends') ?></strong>
        <small><?= nlTe('tile.friends.sub', '1v1 & connect') ?></small>
      </button>

      <button class="pf-tile t-chat" type="button" id="pfTelegram">
        <span class="pf-tile-ic">
          <svg viewBox="0 0 24 24"><path d="M21.4 4.6 18 20.2c-.25 1.12-.91 1.4-1.84.87l-5.1-3.76-2.46 2.37c-.27.27-.5.5-1.02.5l.37-5.23 9.52-8.6c.42-.37-.09-.58-.64-.22L5.06 13.55.98 12.28c-1.1-.34-1.12-1.1.23-1.63L19.4 3.63c.84-.31 1.57.2 2 0 .43-.2.73.17.01.97z" fill="currentColor"/></svg>
        </span>
        <strong><?= nlTe('tile.chat', 'Chat') ?></strong>
        <small id="pfTelegramSub"><?= nlTe('tile.chat.sub', 'Telegram +50') ?></small>
      </button>

      <button class="pf-tile t-record" type="button" data-sheet="sheetHistory">
        <span class="pf-tile-ic">
          <svg viewBox="0 0 24 24"><path d="M12 2a10 10 0 1 0 10 10h-2a8 8 0 1 1-2.34-5.66L15 9h7V2l-2.93 2.93A9.97 9.97 0 0 0 12 2zm-1 5h2v5.2l4 2.4-1 1.73-5-3V7z" fill="currentColor"/></svg>
        </span>
        <strong><?= nlTe('tile.record', 'Record') ?></strong>
        <small><?= nlTe('tile.record.sub', 'Earnings') ?></small>
      </button>

      <button class="pf-tile t-settings" type="button" data-sheet="sheetSettings">
        <i class="pf-dot" data-nl-dot="support" hidden></i>
        <span class="pf-tile-ic">
          <svg viewBox="0 0 24 24"><path d="m19.14 12.94.04-.94-.04-.94 2.03-1.58a.5.5 0 0 0 .12-.64l-1.92-3.32a.5.5 0 0 0-.6-.22l-2.39.96a7.32 7.32 0 0 0-1.63-.94l-.36-2.54a.5.5 0 0 0-.5-.42h-3.84a.5.5 0 0 0-.5.42l-.36 2.54c-.58.22-1.12.53-1.63.94l-2.39-.96a.5.5 0 0 0-.6.22L2.7 8.84a.5.5 0 0 0 .12.64l2.03 1.58-.04.94.04.94-2.03 1.58a.5.5 0 0 0-.12.64l1.92 3.32a.5.5 0 0 0 .6.22l2.39-.96c.5.41 1.05.72 1.63.94l.36 2.54a.5.5 0 0 0 .5.42h3.84a.5.5 0 0 0 .5-.42l.36-2.54c.58-.22 1.13-.53 1.63-.94l2.39.96a.5.5 0 0 0 .6-.22l1.92-3.32a.5.5 0 0 0-.12-.64l-2.03-1.58zM12 15.5A3.5 3.5 0 1 1 12 8a3.5 3.5 0 0 1 0 7.5z" fill="currentColor"/></svg>
        </span>
        <strong><?= nlTe('tile.settings', 'Settings') ?></strong>
        <small><?= nlTe('tile.settings.sub', 'Manage app') ?></small>
      </button>

      <button class="pf-tile t-lang" type="button" data-sheet="sheetLanguage">
        <span class="pf-tile-ic">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
            <circle cx="12" cy="12" r="9"/>
            <path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18" stroke-linecap="round"/>
          </svg>
        </span>
        <strong><?= nlTe('tile.language', 'Language') ?></strong>
        <small><?= nlEsc($pfLangs[$pfCurLang]['native'] ?? 'English') ?></small>
      </button>

    </div>
  </div>
</section>

<!-- ── Settings ─────────────────────────────────────────────────────────────
     The operator's screenshot is a stack of cards, each an icon square + two
     lines + a chevron. Conversion settings live in the dashboard only. -->
<section class="sheet" id="sheetSettings" role="dialog" aria-modal="true" aria-label="<?= nlTe('set.title', 'Settings') ?>">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title"><?= nlTe('set.title', 'Settings') ?></span>
  </header>
  <div class="sheet-body">
    <div class="sc-list">

      <button class="sc" type="button" data-sheet="sheetWallet">
        <i class="pf-dot sc-dot" data-nl-dot="wallet" hidden></i>
        <span class="sc-ic"><svg viewBox="0 0 24 24"><path d="M21 18v1c0 1.1-.9 2-2 2H5c-1.1 0-2-.9-2-2V5c0-1.1.9-2 2-2h14c1.1 0 2 .9 2 2v1h-9c-1.1 0-2 .9-2 2v8c0 1.1.9 2 2 2h9zm-9-2h10V8H12v8zm4-2.5c-.83 0-1.5-.67-1.5-1.5s.67-1.5 1.5-1.5 1.5.67 1.5 1.5-.67 1.5-1.5 1.5z" fill="currentColor"/></svg></span>
        <span class="sc-tx"><b><?= nlTe('set.wallet', 'Wallet') ?></b>
          <small><?= nlTe('set.wallet.sub', 'Payment methods & payouts') ?></small></span>
        <svg class="sc-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg>
      </button>

      <button class="sc" type="button" data-sheet="sheetProfileEdit">
        <span class="sc-ic"><svg viewBox="0 0 24 24"><path d="M19 5h-4V4a3 3 0 0 0-6 0v1H5a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2zm-8-1a1 1 0 0 1 2 0v1h-2V4zm1 11a2 2 0 1 1 .001-3.999A2 2 0 0 1 12 15zm5 2H7V7h10v10z" fill="currentColor"/></svg></span>
        <span class="sc-tx"><b><?= nlTe('set.account', 'Account') ?></b>
          <small><?= nlTe('set.account.sub', 'Profile & login details') ?></small></span>
        <svg class="sc-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg>
      </button>

      <button class="sc" type="button" data-sheet="sheetAbout">
        <span class="sc-ic"><svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z" fill="currentColor"/></svg></span>
        <span class="sc-tx"><b><?= nlTe('set.about', 'About') ?></b>
          <small><?= nlTe('set.about.sub', 'How Learnify works') ?></small></span>
        <svg class="sc-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg>
      </button>

      <!-- Tutorial (2026-11-25): opens the Tutorials page (shared/tutorials/loader.js) — short "How to earn" videos.
           No data-sheet here, so the sheet router never sees this button. -->
      <button class="sc" type="button" data-waiz-tutorials="learnify">
        <span class="sc-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M10 8.6v6.8a.6.6 0 0 0 .9.5l5.3-3.4a.6.6 0 0 0 0-1l-5.3-3.4a.6.6 0 0 0-.9.5z" fill="currentColor" stroke="none"/></svg></span>
        <span class="sc-tx"><b><?= nlTe('set.tutorial', 'Tutorial') ?></b>
          <small><?= nlTe('set.tutorial.sub', 'How to earn · short videos') ?></small></span>
        <svg class="sc-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg>
      </button>

      <!-- Notifications (2026-11-26): @learnifyapp_bot's automatic updates (rankings, exams, BrainPass). On by default;
           receipts and replies to the player's own messages always arrive. screens.js saves the switch. -->
      <?php $nlBotUpdates = !isset($NL_BOOT['bot_updates']) || !empty($NL_BOOT['bot_updates']); ?>
      <button class="sc" type="button" role="switch" data-bot-updates aria-checked="<?= $nlBotUpdates ? 'true' : 'false' ?>">
        <span class="sc-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg></span>
        <span class="sc-tx"><b><?= nlTe('set.notify', 'Notifications') ?></b>
          <small><?= nlTe('set.notify.sub', 'Bot updates: rankings, exams and events') ?></small></span>
        <span class="sw<?= $nlBotUpdates ? ' on' : '' ?>" aria-hidden="true"><i></i></span>
      </button>

      <!-- PAYOUTS (owner 2026-11-26, formerly CASHOUTS): the public Telegram channel where sent payouts' receipts are
           posted. Never required — shown only here in Settings and on the Waiz Cash withdraw sheet. -->
      <a class="sc" href="https://t.me/+WrL7WGJPEqdhM2U1" target="_blank" rel="noopener" data-tg-link data-waiz-payouts>
        <span class="sc-ic sc-ic-img"><img src="images/icons/cashouts.webp" alt="" width="38" height="38" loading="lazy"></span>
        <span class="sc-tx"><b data-no-i18n>PAYOUTS</b>
          <small><?= nlTe('set.payouts.sub', 'Proof of payouts · Telegram channel') ?></small></span>
        <svg class="sc-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
      </a>

    </div>
    <!-- Support sits apart from the stack, as it does in the screenshot. -->
    <button class="sc sc-support" type="button" data-sheet="sheetSupport">
      <span class="sc-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg></span>
      <span class="sc-tx"><b><?= nlTe('set.support', 'Feedback & Support') ?></b>
        <small><?= nlTe('set.support.sub', 'Need help? Message Waiz Support') ?></small></span>
      <svg class="sc-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg>
    </button>
  </div>
</section>

<!-- Language changes translation; currency follows the detected country. -->
<section class="sheet" id="sheetLanguage" role="dialog" aria-modal="true" aria-label="<?= nlTe('tile.language', 'Language') ?>">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title"><?= nlTe('tile.language', 'Language') ?></span>
  </header>
  <div class="sheet-body">
    <div class="lang-list">
      <?php foreach ($pfLangs as $lKey => $lRow):
        $loc = function_exists('waizResolveAppLocale') ? waizResolveAppLocale((string) $lKey, $pfGeo) : ['currency' => 'PHP', 'symbol' => '₱', 'flag_cc' => 'ph'];
        $cov = (int) ($pfCov[$lKey] ?? 0);
        $lFull = $lKey === 'english' || (defined('NL_UI_LANGS') && in_array($lKey, NL_UI_LANGS, true));
        $min = function_exists('waizFormatMoney') && function_exists('waizMinWithdrawal')
            ? waizFormatMoney((float) waizMinWithdrawal($pfMinPhp, $loc['currency']), $loc['currency'])
            : '';
      ?>
      <button type="button" class="lang-row<?= $pfCurLang === $lKey ? ' on' : '' ?>" data-nl-lang="<?= nlEsc((string) $lKey) ?>">
        <span class="lang-sym"><em><?= nlEsc((string) ($loc['symbol'] ?? '')) ?></em></span>
        <span class="lang-tx">
          <b data-no-i18n><?= nlEsc((string) $lRow['native']) ?></b>
          <small><?= nlEsc((string) $lRow['label']) ?> · <?= nlEsc((string) ($loc['currency'] ?? '')) ?></small>
          <em class="lang-tag <?= $lFull || $cov >= 60 ? 'full' : ($cov > 0 ? 'part' : 'money') ?>">
            <?= $lFull || $cov >= 60 ? 'Translated' : ($cov > 0 ? $cov . '% translated' : 'English fallback') ?>
          </em>
        </span>
        <?php if ($min !== ''): ?><span class="lang-min"><small>MIN</small><b><?= nlEsc($min) ?></b></span><?php endif ?>
      </button>
      <?php endforeach ?>
    </div>
    <p id="languageSaveMessage" class="lang-note" role="status"></p>
    <p class="lang-note">
      Your points never change — 1,000 points is always worth the same. Only the
      currency follows the country you connect from. Language changes the words.
    </p>
    <?php
      // Money sign (2026-11-26): the balances' currency — the country's (Auto) or one the player picks. Display only:
      // withdrawals are quoted and paid in the payout currency by the server. screens.js saves it ([data-nl-cur]).
      $pfMoneyPick = (string) ($NL_DISPLAY_PICK ?? '');
      $pfMoneyChoices = function_exists('waizDisplayCurrencyChoices') ? waizDisplayCurrencyChoices((string) $pfGeo) : [];
      $pfMoneyOwn = $pfMoneyChoices[0] ?? null;
    ?>
    <?php if ($pfMoneyChoices): ?>
    <h3 class="money-h"><?= nlTe('set.money', 'Money sign') ?></h3>
    <div class="money-list" role="radiogroup" aria-label="<?= nlTe('set.money', 'Money sign') ?>">
      <button type="button" class="money-chip<?= $pfMoneyPick === '' ? ' on' : '' ?>" data-nl-cur="" role="radio" aria-checked="<?= $pfMoneyPick === '' ? 'true' : 'false' ?>">
        <span class="money-sym" data-no-i18n><?= nlEsc((string) ($pfMoneyOwn['symbol'] ?? '')) ?></span>
        <span class="money-tx"><b><?= nlTe('set.money.auto', 'Auto') ?></b><small data-no-i18n><?= nlEsc((string) ($pfMoneyOwn['code'] ?? '')) ?> · <?= nlEsc((string) $pfGeo) ?></small></span>
      </button>
      <?php foreach ($pfMoneyChoices as $mc): $mOn = $pfMoneyPick === $mc['code']; ?>
      <button type="button" class="money-chip<?= $mOn ? ' on' : '' ?>" data-nl-cur="<?= nlEsc($mc['code']) ?>" role="radio" aria-checked="<?= $mOn ? 'true' : 'false' ?>" title="<?= nlEsc($mc['name']) ?>">
        <span class="money-sym" data-no-i18n><?= nlEsc($mc['symbol']) ?></span>
        <span class="money-tx"><b data-no-i18n><?= nlEsc($mc['code']) ?></b><small data-no-i18n><?= nlEsc($mc['name']) ?></small></span>
      </button>
      <?php endforeach ?>
    </div>
    <p class="lang-note"><?= nlTe('set.money.note', 'Changes how your balances are shown — the value stays the same. Withdrawals are paid in your payout method’s currency.') ?></p>
    <?php endif ?>
  </div>
</section>

<!-- ── About ────────────────────────────────────────────────────────────────-->
<section class="sheet" id="sheetAbout" role="dialog" aria-modal="true" aria-label="<?= nlTe('set.about', 'About') ?>">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title"><?= nlTe('set.about', 'About') ?></span>
  </header>
  <div class="sheet-body">
    <div class="ab-hero">
      <img src="images/learnify-logo-192.webp" alt="" width="52" height="52">
      <div><b>Learnify</b><small>Answer quizzes · earn real rewards</small></div>
    </div>

    <!-- Account recovery (2026-11-28): a player who lost a Telegram account brings the old Learnify account back with the
         email it used for withdrawal receipts (shared/account-recovery.js; app.js opens it for [data-wzr-open]). -->
    <div class="sc-list ab-recover">
      <button class="sc" type="button" data-wzr-open>
        <span class="sc-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3.5 4.5v4h4"/><circle cx="12" cy="10.2" r="2.5"/><path d="M8.4 16.4c.8-1.6 2.1-2.4 3.6-2.4s2.8.8 3.6 2.4"/></svg></span>
        <span class="sc-tx"><b><?= nlTe('set.recover', 'Recover my old account') ?></b>
          <small><?= nlTe('set.recover.sub', 'Lost your Telegram account? Bring it back with your receipt email.') ?></small></span>
        <svg class="sc-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg>
      </button>
    </div>

    <div class="card ab-value">
      <img src="images/icons/point.webp" alt="" width="30" height="30">
      <span><b><?= nlEsc(nlPointValueLabel()) ?></b>
        <small>Your points never change — 1,000 points is always worth the same. The currency follows the country you connect from.</small></span>
    </div>

    <div class="card">
      <div class="card-head"><span class="eyebrow">How Learnify works</span></div>
      <div class="ab-steps">
        <div class="ab-step"><img src="images/icons/quiz.webp" alt=""><span><b>Answer quizzes</b><small>Every correct answer earns points and XP.</small></span></div>
        <div class="ab-step"><img src="images/icons/dailymission.webp" alt=""><span><b>Finish daily tasks</b><small>Daily Check-in, Daily Mission, Get Code and the Weekly Task pay extra points and Waiz Cash.</small></span></div>
        <div class="ab-step"><i class="ab-ic is-star"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/></svg></i><span><b>Rank up</b><small>XP raises your rank, and every rank pays a one-time reward.</small></span></div>
        <div class="ab-step"><i class="ab-ic is-cup"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h8M12 17v4M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/></svg></i><span><b>Climb the rankings</b><small>The Weekly Quiz League and the Weekly Invite League pay prizes to the top players.</small></span></div>
        <div class="ab-step"><i class="ab-ic is-wallet"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h13v4"/><path d="M3 7v11a2 2 0 0 0 2 2h15V9H5a2 2 0 0 1-2-2z"/><circle cx="16" cy="14.5" r="1.2"/></svg></i><span><b>Cash out</b><small>Redeem your points to your own wallet once you reach the minimum.</small></span></div>
      </div>
    </div>

    <div class="card">
      <div class="card-head"><span class="eyebrow">Invite friends, earn more</span></div>
      <ul class="ab-list">
        <li>Your friends start with a welcome gift and earn from every quiz they answer.</li>
        <li>You earn a bonus each time an invited friend reaches a new rank.</li>
        <li>Invite milestones pay extra rewards as your team grows.</li>
        <li>Friends you invite this week count toward the Weekly Invite League prizes.</li>
      </ul>
      <button class="btn btn-primary btn-block" type="button" data-sheet="sheetInvite" style="margin-top:10px">Invite friends</button>
    </div>

    <div class="card">
      <div class="card-head"><span class="eyebrow">Payouts</span></div>
      <ul class="ab-list">
        <li>Withdrawals are reviewed and sent within 1–3 working days.</li>
        <li>The wallet name and number must match your own account.</li>
        <li>You can withdraw at most once a day.</li>
        <li>Cheating tools, emulators or multiple accounts void rewards and withdrawals.</li>
      </ul>
    </div>
  </div>
</section>

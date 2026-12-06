<?php
/**
 * Waiz Earn — Account tools (legacy web account migration).
 *
 * A calm, focused flow for the few people who played on the original website:
 * sign in with the same Google account, then move that balance into a Telegram
 * account. Clearly separate from opening an app. The POST contract is untouched
 * (google_login / merge_to_telegram_username / logout, same field names), and
 * the Firebase SDK still loads only when the button is pressed.
 *
 * 2026-11-04: the signed-in state now comes from the backend's own $currentUser
 * and $view. The previous page tested an undefined $user, so it showed the
 * sign-in step again even after a successful sign-in.
 */
define('WAIZ_NEEDS_SESSION', true);
require __DIR__ . '/includes/waiz/bootstrap.php';

/**
 * Set by includes/waiz/backend.php.
 * @var array<string,mixed>|null $currentUser
 * @var string $view guest | merged | transfer
 * @var string $mergedIntoName
 */
global $currentUser, $view, $mergedIntoName;
$state = in_array($view ?? 'guest', ['guest', 'merged', 'transfer'], true) ? $view : 'guest';
$l = waizOfficialLinks();

waizPageOpen([
    'title' => 'Account tools | Waiz Earn',
    'description' => 'Move a balance from the original Waiz Earn website into your Telegram account.',
    'canonical' => null,
    'robots' => 'noindex, nofollow',
    'css' => ['pages'],
    'modules' => ['account'],
]);
waizPageHero([
    'crumbs' => [['Waiz Earn', './'], [t('foot.account_tools'), null]],
    'eyebrow' => t('foot.account_tools'),
    'title' => 'Move a legacy account',
    'lede_html' => 'If you played Waiz Earn on the original website, you can move that balance into your Telegram account. <strong>Most people do not need this page</strong> — if you started in Telegram, your balance is already where it belongs.',
]);
?>
<div class="container page-body">
  <div class="flow">
    <?php if ($state === 'merged'): ?>
      <section class="panel" aria-labelledby="doneTitle">
        <div class="status-msg is-ok"><?= waizIcon('check') ?><div><p><strong id="doneTitle">Already moved</strong></p><p>This account was merged<?= ($mergedIntoName ?? '') !== '' ? ' into @' . e((string) $mergedIntoName) : '' ?>. Your balance and history live in Telegram now — open an app to see them.</p></div></div>
        <div class="form-actions">
          <a class="btn btn-cta" href="./#choose"><?= waizIcon('grid') ?><?= te('nav.choose') ?></a>
          <form method="post" data-logout><input type="hidden" name="action" value="logout"><button type="submit" class="btn btn-outline"><?= waizIcon('logout') ?>Sign out</button></form>
        </div>
      </section>

    <?php elseif ($state === 'transfer'): ?>
      <section class="panel" aria-labelledby="linkTitle">
        <h2 id="linkTitle">Link this account to Telegram</h2>
        <p>Signed in as <strong><?= e((string) ($currentUser['username'] ?? '')) ?></strong>. Enter the Telegram username you use with the Waiz Earn apps; your legacy balance and history are merged into that account.</p>
        <ol class="flow-steps" role="list">
          <li><div><b>Open a Waiz Earn app in Telegram</b><p>This creates your Telegram-side account if you do not have one yet.</p></div></li>
          <li><div><b>Check your Telegram username</b><p>Telegram › Settings › Username — the one starting with @.</p></div></li>
          <li><div><b>Enter it below</b><p>The merge happens once and cannot be undone.</p></div></li>
        </ol>
        <form class="form-grid" id="mergeForm" method="post" autocomplete="off" novalidate>
          <input type="hidden" name="action" value="merge_to_telegram_username">
          <div class="field" id="tgField">
            <label for="tgUser">Telegram username</label>
            <div class="input-affix"><span aria-hidden="true">@</span>
              <input id="tgUser" name="telegram_username" type="text" inputmode="text" autocomplete="username" required minlength="3" maxlength="32" pattern="[A-Za-z0-9_.\-]{3,32}" aria-describedby="tgHelp tgErr" placeholder="your_username">
            </div>
            <p class="hint" id="tgHelp">Letters, numbers, underscores, dots and hyphens — 3 to 32 characters, without the @.</p>
            <p class="err" id="tgErr" hidden></p>
          </div>
          <div class="form-actions">
            <button type="submit" class="btn btn-cta"><?= waizIcon('arrow') ?><span>Move my balance</span></button>
            <button type="submit" class="btn btn-outline" form="logoutForm"><?= waizIcon('logout') ?>Sign out</button>
          </div>
          <p class="status-msg" id="mergeMsg" role="status" aria-live="polite" hidden></p>
        </form>
        <form method="post" id="logoutForm" data-logout hidden><input type="hidden" name="action" value="logout"></form>
      </section>

    <?php else: ?>
      <section class="panel" aria-labelledby="signTitle">
        <h2 id="signTitle">Sign in to your legacy account</h2>
        <p>Use the Google account you originally signed up with. It is used only to find your old balance — see the <a href="privacy">Privacy Policy</a>. Google's sign-in loads only after you press the button.</p>
        <div class="form-actions">
          <button type="button" class="btn btn-outline" id="googleBtn"><?= waizIcon('globe') ?><span>Continue with Google</span></button>
        </div>
        <noscript><div class="status-msg"><?= waizIcon('info') ?><p>Google sign-in needs JavaScript.</p></div></noscript>
        <p class="status-msg" id="authMsg" role="status" aria-live="polite" hidden></p>
        <p class="small muted">Never played on the website? You do not need this page. <a href="./#choose">Choose an app</a> instead.</p>
      </section>
    <?php endif; ?>

    <div class="callout"><?= waizIcon('help') ?><p>Stuck? Message <a href="<?= e($l['support']) ?>" target="_blank" rel="noopener">support on Telegram</a> and include the email you used on the old website. Support never asks for a password or a login code.</p></div>
  </div>
</div>
<?php waizPageClose();

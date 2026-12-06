<?php
/**
 * Waiz Earn — Cookie and Storage Policy.
 *
 * Written from an audit of what the site actually stores. 2026-11-04: adds the
 * two new preference keys (waiz_effects, waiz_sound) and the agent-invite
 * cookie (waiz_aref), which backend.php already set but this page never listed.
 * #choices is operational: it shows what this browser holds and can clear it.
 *
 * There is still no consent banner: nothing here is analytics or advertising.
 * Whether the referral cookie needs consent in a given jurisdiction is an owner
 * decision (listed in the implementation report), not something to guess here.
 */

/* Clearing a cookie the browser cannot clear itself (waiz_aref is HttpOnly). POST, then back to #choices. */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['forget'])) {
    $which = (string) $_POST['forget'];
    $opts = ['expires' => time() - 3600, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Lax'];
    if ($which === 'referral') setcookie('waiz_aref', '', $opts + ['httponly' => true]);
    if ($which === 'language') setcookie('waiz_language', '', $opts + ['httponly' => false]);
    header('Cache-Control: no-store');
    header('Location: cookies?cleared=' . rawurlencode(in_array($which, ['referral', 'language'], true) ? $which : 'none') . '#choices', true, 303);
    exit;
}

require __DIR__ . '/includes/waiz/ui.php';

$cleared = (string) ($_GET['cleared'] ?? '');
$hasAref = isset($_COOKIE['waiz_aref']);
$hasLang = isset($_COOKIE['waiz_language']);
$sections = ['s1' => 'What we store', 's2' => 'Third parties on this website', 's3' => 'Advertising in the apps', 's4' => 'Why there is no cookie banner', 'choices' => 'Your privacy choices'];
waizLegalOpen('cookies.php', 'Cookie and Storage Policy', '4 November 2026',
    'Everything Waiz Earn stores in your browser on this website, what each item is for, how long it lasts and how to clear it. It is a short list, and that is deliberate.',
    ['eyebrow' => t('foot.legal'), 'css' => ['pages'], 'modules' => ['cookies'], 'iso' => '2026-11-04', 'robots' => $cleared !== '' ? 'noindex, follow' : 'index, follow']);
$rows = [
    ['PHPSESSID', 'Cookie', 'Keeps you signed in and protects forms against cross-site request forgery. Only set when you sign in or submit a form.', 'Until you sign out, or 30 days', 'Strictly necessary'],
    ['waiz_language', 'Cookie', 'Remembers the language you chose, so the page loads in it next time.', '1 year', 'Functional'],
    ['waiz_aref', 'Cookie (HttpOnly)', 'Only if you arrive through an agent\'s invite link (waizearn.com/free50pesos=agent…): remembers that agent\'s reference so the app link can credit the invite. Not shared with anyone else.', '30 days', 'Referral attribution'],
    ['waiz_theme_mode, waiz_theme', 'Local storage', 'Your theme: system, dark or light (waiz_theme is an older copy that other Waiz Earn pages still read).', 'Until you clear it', 'Functional'],
    ['waiz_textsize, waiz_contrast, waiz_motion, waiz_underline', 'Local storage', 'Your accessibility preferences: text size, high contrast, reduced motion, underlined links.', 'Until you clear it', 'Functional'],
    ['waiz_effects', 'Local storage', 'How much moving light, water and particle effect you want: full, reduced or off.', 'Until you clear it', 'Functional'],
    ['waiz_sound', 'Local storage', 'Whether the short selection sound is on. Off unless you turn it on.', 'Until you clear it', 'Functional'],
];
?>
<div class="container page-body">
  <div class="doc">
    <?php waizDocToc($sections); ?>
    <div class="doc-main">

<section class="doc-sec" id="s1"><?= waizSecHead(1, $sections['s1']) ?>
  <p>Everything below is stored by us, on this website. Nothing here is used to track you across sites, build a profile or target advertising.</p>
  <div class="table-wrap has-stack" role="region" aria-labelledby="ckCap" tabindex="0">
    <table class="data is-stack">
      <caption id="ckCap">Cookies and browser storage on waizearn.com</caption>
      <thead><tr><th scope="col">Name</th><th scope="col">Type</th><th scope="col">Purpose</th><th scope="col">Lasts</th><th scope="col">Category</th></tr></thead>
      <tbody>
        <?php foreach ($rows as [$n, $type, $purpose, $lasts, $cat]): ?>
          <tr><th scope="row"><code><?= e($n) ?></code></th><td data-label="Type"><?= e($type) ?></td><td data-label="Purpose"><?= e($purpose) ?></td><td data-label="Lasts"><?= e($lasts) ?></td><td data-label="Category"><?= e($cat) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p>The local-storage preferences never leave your browser; we cannot read them. The two functional cookies are sent with your requests because that is how the page loads in your language and how you stay signed in.</p>
</section>

<section class="doc-sec" id="s2"><?= waizSecHead(2, $sections['s2']) ?>
  <p>One, and only when you use it:</p>
  <ul>
    <li><strong>Google (Firebase Authentication)</strong> — loaded only if you open <a href="account-tools">Account tools</a> and press "Continue with Google". It then keeps its own sign-in data in your browser under Google's policy. It is never loaded on the homepage.</li>
  </ul>
  <p>There is <strong>no</strong> Google Analytics, Google Tag Manager, Meta Pixel, TikTok Pixel, Hotjar, Clarity or any other analytics or advertising script on this website. Fonts and images are served from this website itself.</p>
</section>

<section class="doc-sec" id="s3"><?= waizSecHead(3, $sections['s3']) ?>
  <p>The Waiz Earn apps inside Telegram do show rewarded advertisements — that is how rewards are funded — and those ad networks set their own storage inside the app. That is separate from this website and is covered by the <a href="privacy">Privacy Policy</a> and by each network's own policy. This website carries no advertising at all.</p>
</section>

<section class="doc-sec" id="s4"><?= waizSecHead(4, $sections['s4']) ?>
  <p>A consent banner exists so you can refuse optional tracking. Nothing on this website is analytics or advertising: the items above are needed for the site to work, settings you chose yourself, or — only after you use an invite link — the invite reference. Interrupting every visitor to request permission for their own theme preference would be consent theatre, so we wrote this page instead and made the choices below work.</p>
  <div class="callout"><?= waizIcon('shield') ?><p><strong>If this ever changes.</strong> If analytics or any optional tracking is added, a real preference manager ships at the same time — Necessary, Analytics, Advertising and Functional categories, nothing optional loading before you choose, and "Reject optional" exactly as prominent as "Accept". This page is updated before the tracker goes live, not after.</p></div>
</section>

<section class="doc-sec" id="choices" tabindex="-1"><?= waizSecHead(5, $sections['choices']) ?>
  <?php if ($cleared === 'referral'): ?><div class="status-msg is-ok" role="status"><?= waizIcon('check') ?><p>The agent invite reference was removed from this browser.</p></div><?php endif; ?>
  <?php if ($cleared === 'language'): ?><div class="status-msg is-ok" role="status"><?= waizIcon('check') ?><p>Your language choice was forgotten. Pages open in English until you choose again.</p></div><?php endif; ?>
  <div class="choice-grid">
    <div class="choice">
      <h3>Preferences on this device</h3>
      <p>Theme, text size, contrast, motion, link underlining, effects and sound.</p>
      <p class="store-current needs-js" data-store-list>Checking this browser…</p>
      <div class="form-actions needs-js">
        <button type="button" class="btn btn-outline btn-sm" data-open-dialog="prefsDialog"><?= waizIcon('sliders') ?>Open preferences</button>
        <button type="button" class="btn btn-outline btn-sm" data-clear-prefs><?= waizIcon('trash') ?>Clear them</button>
      </div>
      <noscript><p>Preferences need JavaScript. Without it nothing is stored.</p></noscript>
      <p class="small" role="status" aria-live="polite" data-clear-status></p>
    </div>
    <div class="choice">
      <h3>Language choice</h3>
      <p><?= $hasLang ? 'This browser has a saved language (waiz_language).' : 'No language is saved in this browser.' ?></p>
      <form method="post" action="cookies"><input type="hidden" name="forget" value="language"><button type="submit" class="btn btn-outline btn-sm"<?= $hasLang ? '' : ' disabled' ?>><?= waizIcon('globe') ?>Forget my language choice</button></form>
    </div>
    <div class="choice">
      <h3>Agent invite reference</h3>
      <p><?= $hasAref ? 'This browser holds an agent invite reference (waiz_aref).' : 'This browser holds no agent invite reference.' ?></p>
      <form method="post" action="cookies"><input type="hidden" name="forget" value="referral"><button type="submit" class="btn btn-outline btn-sm"<?= $hasAref ? '' : ' disabled' ?>><?= waizIcon('trash') ?>Remove it</button></form>
    </div>
    <div class="choice">
      <h3>Session and reviews</h3>
      <p>Signing out on <a href="account-tools">Account tools</a> ends your session. Your review is tied to your account, not this browser: edit or delete it on the <a href="reviews#write">Reviews page</a> or in Learnify.</p>
    </div>
  </div>
  <p>Clearing this website's data in your browser removes every item above. The site still works; it simply forgets your settings.</p>
</section>

    </div>
  </div>
</div>
<?php waizPageClose();

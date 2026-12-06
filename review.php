<?php
/**
 * Waiz Earn — rate an app after a payout (2026-11-04).
 *
 * Opened from the "Rate & review · points back" button in a player's private payout receipt
 * (shared/payout-reviews.php). The signed link names the app, the player and the payout, so no
 * sign-in is needed and nobody else can write this player's review.
 *
 * Honesty rules, all visible on the page: the points back (the signed offer percentage of the player's total approved cash payouts, once per player per app)
 * are given for ANY rating; the review is published as written with a "Points back" label; the author
 * can edit or delete it later. The page is personal, so it is never indexed and sends no referrer.
 */
declare(strict_types=1);

require __DIR__ . '/includes/waiz/ui.php';
require_once __DIR__ . '/shared/app-dbs.php';
require_once __DIR__ . '/shared/payout-reviews.php';

header('X-Robots-Tag: noindex, nofollow', true);
header('Referrer-Policy: no-referrer', true);
header('Cache-Control: no-store, private', true);

$token = (string) ($_POST['t'] ?? $_GET['t'] ?? '');
$db = null; $tok = null; $error = ''; $payoutOk = false; $authorName = ''; $bot = '';
try {
    $db = waizMainPdo();
    if (!$db) throw new RuntimeException('main db');
    $tok = waizPayoutReviewParse($db, $token);
} catch (Throwable $e) {
    error_log('review.php: ' . $e->getMessage());
    $error = 'down';
}
if (!$error && !$tok) $error = 'invalid';

$apps = waizPayoutReviewApps();
$app = $tok['app'] ?? '';
$meta = $apps[$app] ?? null;

/* The payout must still be an approved or paid withdrawal of this player in this app. */
if (!$error && $tok) {
    try {
        if ($app === 'learnify') {
            $q = $db->prepare("SELECT rt.status, COALESCE(u.username, '') name FROM redeem_transactions rt LEFT JOIN users u ON u.id = rt.user_id WHERE rt.id = ? AND rt.user_id = ?");
            $q->execute([$tok['redeem_id'], $tok['uid']]);
            $r = $q->fetch(PDO::FETCH_ASSOC) ?: null;
            $payoutOk = $r && in_array(strtolower((string) $r['status']), ['success', 'approved', 'paid', 'completed'], true);
            $authorName = (string) ($r['name'] ?? '');
        } elseif ($app === 'hearnify') {
            $hf = waizHearnifyPdo();
            if (!$hf) throw new RuntimeException('hearnify db');
            $q = $hf->prepare("SELECT r.status, COALESCE(NULLIF(u.username,''), u.first_name, '') name FROM hf_redemptions r LEFT JOIN hf_users u ON u.id = r.user_id WHERE r.id = ? AND r.user_id = ?");
            $q->execute([$tok['redeem_id'], $tok['uid']]);
            $r = $q->fetch(PDO::FETCH_ASSOC) ?: null;
            $payoutOk = $r && in_array(strtolower((string) $r['status']), ['approved', 'paid', 'completed', 'success'], true);
            $authorName = (string) ($r['name'] ?? '');
        } elseif ($app === 'paldearn') {
            $pe = waizPaldearnPdo();
            if (!$pe) throw new RuntimeException('paldearn db');
            $hasModern = waizPayoutReviewSchemaObject($pe, 'pe_withdrawals_v2');
            $kind = $hasModern && waizPayoutReviewSchemaObject($pe, 'pe_withdrawals_v2', 'kind') ? 'w.kind' : "'cash'";
            $item = $hasModern && waizPayoutReviewSchemaObject($pe, 'pe_withdrawals_v2', 'item_json') ? 'w.item_json' : 'NULL';
            $modernStatus = $hasModern ? 'w.status' : 'NULL';
            $join = $hasModern ? ' LEFT JOIN pe_withdrawals_v2 w ON w.redeem_id=r.id' : '';
            $q = $pe->prepare("SELECT r.status, {$modernStatus} withdrawal_status, {$kind} withdrawal_kind, {$item} item_json, COALESCE(u.username, '') name
                               FROM pe_redeem r LEFT JOIN pe_users u ON u.id = r.user_id{$join} WHERE r.id = ? AND r.user_id = ?");
            $q->execute([$tok['redeem_id'], $tok['uid']]);
            $r = $q->fetch(PDO::FETCH_ASSOC) ?: null;
            $legacyOk = $r && in_array(strtolower((string) $r['status']), ['success', 'approved', 'paid', 'completed'], true);
            $modernOk = $r && in_array(strtolower((string) ($r['withdrawal_status'] ?? '')), ['approved', 'processing', 'paid'], true);
            $cashOnly = $r && strtolower((string) ($r['withdrawal_kind'] ?? 'cash')) === 'cash' && !is_array(json_decode((string) ($r['item_json'] ?? ''), true));
            $payoutOk = $r && $cashOnly && ($legacyOk || $modernOk);
            $authorName = (string) ($r['name'] ?? '');
        }
        if (!$payoutOk) $error = 'payout';
        $b = $db->prepare('SELECT bot_username FROM wh_apps WHERE slug = ? LIMIT 1');
        $b->execute([$app]);
        $bot = (string) ($b->fetchColumn() ?: '');
    } catch (Throwable $e) {
        error_log('review.php payout check: ' . $e->getMessage());
        $error = 'down';
    }
}
if ($bot === '' && $meta) {
    foreach (waizAppFallbackRowsLite() as $row) if ($row[0] === $app) $bot = $row[1];
}
function waizAppFallbackRowsLite(): array { return [['learnify', 'learnifyapp_bot'], ['hearnify', 'hearnify_bot'], ['paldearn', 'paldearn_bot']]; }

$result = null; $fieldErr = '';
if (!$error && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $result = waizPayoutReviewSubmit($db, $tok, (int) ($_POST['stars'] ?? 0), (string) ($_POST['title'] ?? ''), (string) ($_POST['body'] ?? ''), (string) ($_POST['display'] ?? 'masked'), $authorName);
    if (!empty($result['ok'])) {
        header('Location: review.php?t=' . rawurlencode($token) . '&done=' . (!empty($result['new_claim']) ? 'new' : 'edit'), true, 303);
        exit;
    }
    $fieldErr = (string) ($result['field'] ?? '');
}

$mine = (!$error && $tok) ? waizPayoutReviewMine($db, $app, (int) $tok['uid']) : null;
$claim = (!$error && $tok) ? waizPayoutReviewClaim($db, $app, (int) $tok['uid']) : null;
$points = (!$error && $tok) ? waizPayoutReviewPoints($db, $app, (float) $tok['php'], (float) ($tok['pct'] ?? 3.0)) : 0;
$pointsPct = (float) ($tok['pct'] ?? 3.0);
$pointsPctLabel = rtrim(rtrim(number_format($pointsPct, 2, '.', ''), '0'), '.');
$done = (string) ($_GET['done'] ?? '');
$v = static fn(string $k, string $d = '') => htmlspecialchars((string) ($_POST[$k] ?? ($mine[$k] ?? $d)), ENT_QUOTES, 'UTF-8');
$curStars = (int) ($_POST['stars'] ?? ($mine['stars'] ?? 0));
$curDisplay = (string) ($_POST['display'] ?? ($mine['display_mode'] ?? 'masked'));
$appUrl = $bot !== '' ? 'https://t.me/' . rawurlencode($bot) : '';
$appName = $meta['name'] ?? 'the app';
$fmt = static fn(int $n): string => number_format($n);

waizPageOpen([
    'title' => ($meta ? 'Rate ' . $appName : 'Rate your payout') . ' | Waiz Earn',
    'description' => 'Rate the app that paid you. Any honest rating earns Points back once.',
    'canonical' => null,
    'robots' => 'noindex, nofollow',
    'world' => $meta ? $app : 'waiz',
    'nav' => '',
    'css' => ['pages'],
    'modules' => [],
    'head' => '<meta name="referrer" content="no-referrer">',
]);
?>
<section class="rp-wrap container" aria-labelledby="rpTitle">
  <div class="rp-card scope-dark">
    <div class="rp-glow" aria-hidden="true"></div>
    <?php if ($error === 'invalid' || $error === 'down' || $error === 'payout'): ?>
      <div class="rp-head">
        <span class="rp-badge"><?= waizIcon($error === 'down' ? 'alert' : 'lock') ?></span>
        <h1 id="rpTitle"><?= $error === 'down' ? 'Reviews are not available right now' : ($error === 'payout' ? 'This payout cannot be reviewed' : 'This review link is not valid') ?></h1>
      </div>
      <p class="rp-lede"><?= $error === 'down'
          ? 'This is a problem on our side. Nothing was saved. Please open the link from your receipt again later.'
          : ($error === 'payout'
              ? 'Review links open for approved or paid withdrawals only. If you think this is a mistake, contact support from the app.'
              : 'Open the “Rate & review” button from your own payout receipt in Telegram. Links cannot be typed or shared.') ?></p>
      <p class="rp-actions"><a class="btn btn-outline" href="reviews.php"><?= waizIcon('star') ?>Read reviews</a></p>

    <?php elseif ($done !== ''): ?>
      <div class="rp-head rp-done" role="status">
        <span class="rp-badge is-ok"><?= waizIcon('check') ?></span>
        <h1 id="rpTitle"><?= $done === 'new' ? 'Thank you — your review is published' : 'Your review was updated' ?></h1>
      </div>
      <?php if ($done === 'new' && $claim): ?>
        <div class="rp-points" aria-label="Points back">
          <span class="rp-burst" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
          <b>+<?= e($fmt((int) $claim['points'])) ?></b><span><?= e($appName) ?> Points back</span>
        </div>
        <p class="rp-lede"><?= $claim['state'] === 'credited'
            ? 'The points are already in your ' . e($appName) . ' balance.'
            : 'They are added to your ' . e($appName) . ' balance the next time you open ' . e($appName) . '.' ?></p>
      <?php else: ?>
        <p class="rp-lede">Your review shows the changes now.<?= $claim ? ' Points back were already used for this account, so nothing more is added.' : '' ?></p>
      <?php endif; ?>
      <p class="rp-actions">
        <?php if ($appUrl): ?><a class="btn btn-cta btn-tg" href="<?= e($appUrl) ?>" rel="noreferrer"><span class="tg-ring" aria-hidden="true"></span><?= waizIcon('send') ?><span>Open <?= e($appName) ?></span></a><?php endif; ?>
        <a class="btn btn-outline" href="reviews.php" rel="noreferrer"><?= waizIcon('star') ?>See all reviews</a>
        <a class="btn btn-outline" href="review.php?t=<?= e(rawurlencode($token)) ?>"><?= waizIcon('pencil') ?>Edit my review</a>
      </p>

    <?php else: ?>
      <div class="rp-head">
        <span class="rp-logo"><?= waizLogoTag(['slug' => $app, 'name' => $appName], 'rp-logo-img', '72px', '', 'eager') ?></span>
        <div>
          <p class="eyebrow">Your <?= e($appName) ?> review · latest approved receipt #<?= (int) $tok['redeem_id'] ?></p>
          <h1 id="rpTitle"><?= $mine ? 'Update your review of ' . e($appName) : 'How was ' . e($appName) . '?' ?></h1>
        </div>
      </div>
      <ul class="rp-chips" role="list">
        <li><?= waizIcon('banknote') ?>₱<?= e(number_format((float) $tok['php'], 2)) ?> total approved cash payouts</li>
        <?php if (!$claim && $points > 0): ?><li class="is-gift"><?= waizIcon('sparkles') ?>+<?= e($fmt($points)) ?> Points back</li>
        <?php elseif ($claim): ?><li><?= waizIcon('check') ?>Points back used <?= e(substr((string) $claim['created_at'], 0, 10)) ?></li><?php endif; ?>
      </ul>
      <p class="rp-lede"><?php if (!$claim && $points > 0): ?>Rate <?= e($appName) ?> honestly — <strong>any rating, 1 to 5 stars, gets the same <?= e($fmt($points)) ?> Points back</strong> (<?= e($pointsPctLabel) ?>% of your total approved cash payouts), once per player.<?php else: ?>Your review is public and you can change it at any time.<?php endif; ?></p>

      <?php if ($result && empty($result['ok'])): ?>
        <div class="status-msg is-bad" role="alert" tabindex="-1" id="rpErr"><?= waizIcon('alert') ?><p><?= e((string) $result['msg']) ?></p></div>
      <?php endif; ?>

      <form class="rp-form" method="post" action="review.php" novalidate>
        <input type="hidden" name="t" value="<?= e($token) ?>">
        <fieldset class="rp-stars<?= $fieldErr === 'stars' ? ' is-err' : '' ?>">
          <legend>Your rating <span class="muted">(required)</span></legend>
          <div class="rp-star-row">
            <?php for ($s = 5; $s >= 1; $s--): ?>
              <input type="radio" name="stars" id="rpS<?= $s ?>" value="<?= $s ?>"<?= $curStars === $s ? ' checked' : '' ?> required>
              <label for="rpS<?= $s ?>" title="<?= $s ?> star<?= $s > 1 ? 's' : '' ?>"><span aria-hidden="true">★</span><span class="sr-only"><?= $s ?> star<?= $s > 1 ? 's' : '' ?></span></label>
            <?php endfor; ?>
          </div>
        </fieldset>
        <div class="field"><label for="rpTitleIn">Title <span class="muted">(optional)</span></label><input type="text" id="rpTitleIn" name="title" maxlength="80" autocomplete="off" value="<?= $v('title') ?>"<?= $fieldErr === 'title' ? ' aria-invalid="true"' : '' ?>></div>
        <div class="field"><label for="rpBody">Your experience <span class="muted">(optional)</span></label><textarea id="rpBody" name="body" rows="4" maxlength="600" aria-describedby="rpBodyHint"<?= $fieldErr === 'body' ? ' aria-invalid="true"' : '' ?>><?= $v('body') ?></textarea>
          <p class="hint" id="rpBodyHint">Public. Leave out phone numbers, emails and wallet numbers. Up to 600 characters.</p></div>
        <div class="field"><label for="rpDisplay">Show my name as</label>
          <select id="rpDisplay" name="display"><option value="masked"<?= $curDisplay !== 'anonymous' ? ' selected' : '' ?>>Masked username (like <?= e($authorName !== '' ? waizPayoutReviewMaskPreview($authorName) : 'j******n') ?>)</option><option value="anonymous"<?= $curDisplay === 'anonymous' ? ' selected' : '' ?>>Anonymous player</option></select></div>
        <div class="form-actions"><button type="submit" class="btn btn-cta rp-submit"><?= waizIcon('star') ?><span><?= $mine ? 'Save my review' : 'Publish my review' ?></span></button></div>
      </form>
      <p class="rp-fine">Every review is published as written, including critical ones, with a “Points back” label when points were given. You can edit or delete it later. <a href="reviews.php#policy" rel="noreferrer">Review policy</a></p>
    <?php endif; ?>
  </div>
</section>
<?php
function waizPayoutReviewMaskPreview(string $name): string { require_once __DIR__ . '/shared/public-names.php'; return waizMaskPublicName($name); }
waizPageClose();

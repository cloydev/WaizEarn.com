<?php
/**
 * Waiz Earn — Reviews.
 *
 * Every published review, newest first, from shared/reviews.php: written by
 * signed-in players with real activity, one per account, editable and deletable
 * by its author. The summary counts every published rating, critical ones
 * included. Moderation can only hide a review that breaks the policy below,
 * with a recorded reason — never edit stars or text. No review is bought or
 * written by staff, and no fingerprint or IP address is stored. Since
 * 2026-11-04 a payout receipt can invite a review with the stated share of the payout back in
 * the app's Points, for ANY rating; those reviews carry a "Points back" label
 * (shared/payout-reviews.php), and Hearnify and Pald Earn reviews are included.
 * There is deliberately no review structured data (rich-result stars): these
 * are our own users' reviews of our own service.
 *
 * An empty list and a failed request are different states and read differently.
 * The write/edit/delete flow posts to index.php (backend.php), unchanged.
 */
require __DIR__ . '/includes/waiz/ui.php';
require_once __DIR__ . '/shared/app-dbs.php';
require_once __DIR__ . '/shared/reviews.php';

$filters = ['all' => 'All', 'critical' => 'Critical (1–2★)', 'mixed' => 'Mixed (3★)', 'positive' => 'Positive (4–5★)'];
$filter = (string) ($_GET['filter'] ?? 'all');
if (!isset($filters[$filter])) $filter = 'all';
$page = max(1, min(500, (int) ($_GET['page'] ?? 1)));
$per = 20;
$sum = ['count' => 0, 'average' => null, 'dist' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0], 'ok' => false];
$list = [];
$failed = false;
try {
    $db = waizMainPdo();
    if ($db) {
        $sum = waizReviewsSummary($db);
        $failed = empty($sum['ok']);
        if (!$failed) $list = waizReviewsList($db, $filter, $per + 1, ($page - 1) * $per);
    } else { $failed = true; }
} catch (Throwable $e) { $failed = true; error_log('reviews page: ' . $e->getMessage()); }
$more = count($list) > $per;
$list = array_slice($list, 0, $per);
$legend = waizReviewLabelsLegend();
$stars = static fn(int $n): string => str_repeat('★', $n) . str_repeat('☆', 5 - $n);
$url = static fn(string $f, int $p = 1): string => 'reviews' . ($f !== 'all' || $p > 1 ? '?' . http_build_query(array_filter(['filter' => $f !== 'all' ? $f : null, 'page' => $p > 1 ? $p : null])) : '');

$sections = ['ratings' => 'Ratings', 'reviews' => 'Reviews, newest first', 'write' => 'Write a review', 'labels' => 'What the labels mean', 'policy' => 'Review policy'];
waizLegalOpen('reviews.php', 'Reviews', '4 November 2026',
    'Reviews of Learnify, Hearnify and Pald Earn written by players with activity or a payout on record. Every rating is published and counted, including the critical ones.',
    ['modules' => ['reviews'], 'iso' => '2026-11-04', 'robots' => ($filter !== 'all' || $page > 1) ? 'noindex, follow' : 'index, follow']);
?>
<div class="container page-body">
  <div class="doc">
    <?php waizDocToc($sections); ?>
    <div class="doc-main">

<section class="doc-sec" id="ratings"><?= waizSecHead(1, $sections['ratings']) ?>
  <?php if ($failed): ?>
    <div class="status-msg is-bad"><?= waizIcon('alert') ?><div><p><strong>Reviews could not be loaded right now.</strong></p><p>This is a problem on our side, not an empty list. Please try again later.</p></div></div>
  <?php elseif ((int) $sum['count'] === 0): ?>
    <div class="status-msg"><?= waizIcon('star') ?><div><p><strong>No reviews yet.</strong></p><p>Reviews open to players after their first reward in an app. When the first ones arrive they will appear here exactly as written.</p></div></div>
  <?php else: $total = (int) $sum['count']; ?>
    <div class="rv-summary">
      <div class="rv-avg"><span aria-hidden="true"><?= e(number_format((float) $sum['average'], 1)) ?></span><span class="sr-only">Average <?= e(number_format((float) $sum['average'], 1)) ?> out of 5</span>
        <small><span class="stars" aria-hidden="true"><?= e($stars((int) round((float) $sum['average']))) ?></span> · <?= e(number_format($total)) ?> review<?= $total === 1 ? '' : 's' ?></small></div>
      <ul class="rv-bars" aria-label="Ratings by stars">
        <?php foreach ([5, 4, 3, 2, 1] as $s): $n = (int) ($sum['dist'][$s] ?? 0); $pct = $total ? round($n * 100 / $total) : 0; ?>
          <li class="rv-bar"><span><?= $s ?>★</span><i aria-hidden="true"><b style="width:<?= (int) $pct ?>%"></b></i><span><?= e(number_format($n)) ?><span class="sr-only"> reviews with <?= $s ?> stars</span></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
</section>

<section class="doc-sec" id="reviews"><?= waizSecHead(2, $sections['reviews']) ?>
  <nav class="chip-row" aria-label="Filter reviews">
    <?php foreach ($filters as $k => $label): ?>
      <a href="<?= e($url($k)) ?>#reviews"<?= $k === $filter ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($failed): ?>
    <p>Reviews could not be loaded right now.</p>
  <?php elseif (!$list): ?>
    <p><?= $filter === 'all' ? 'No reviews yet.' : 'No reviews in this group yet.' ?></p>
  <?php else: ?>
    <ol class="rv-list" role="list">
      <?php foreach ($list as $r): ?>
        <li class="rv-item">
          <span class="stars" role="img" aria-label="<?= (int) $r['stars'] ?> out of 5 stars"><?= e($stars((int) $r['stars'])) ?></span>
          <?php if ($r['title'] !== ''): ?><h3><?= e($r['title']) ?></h3><?php endif; ?>
          <?php if ($r['body'] !== ''): ?><p><?= e($r['body']) ?></p><?php endif; ?>
          <div class="rv-meta">
            <span><?= e($r['name']) ?></span><?php if (!empty($r['app'])): ?><span class="rv-app"><?= e($r['app']) ?></span><?php endif; ?><span><?= e($r['date']) ?><?= $r['edited'] ? ' · edited' : '' ?></span>
            <?php foreach ($r['labels'] as $lab): ?><span class="rv-label" title="<?= e($legend[$lab] ?? '') ?>"><?= e($lab) ?></span><?php endforeach; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ol>
    <nav class="page-end" aria-label="More reviews">
      <?php if ($page > 1): ?><a class="btn btn-outline btn-sm" href="<?= e($url($filter, $page - 1)) ?>#reviews"><?= waizIcon('chevron-l') ?>Newer reviews</a><?php endif; ?>
      <?php if ($more): ?><a class="btn btn-outline btn-sm" href="<?= e($url($filter, $page + 1)) ?>#reviews">Older reviews<?= waizIcon('chevron') ?></a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>

<section class="doc-sec" id="write"><?= waizSecHead(3, $sections['write']) ?>
  <p>Reviews come from players who have earned at least one reward in an app. Each account has one review, which you can edit or delete at any time.</p>
  <p><strong>Got a payout?</strong> Your private receipt in Telegram has a “Rate &amp; review” button: rate the app that paid you and receive the Points amount stated in that offer, for any rating, once per app. <strong>Playing Learnify?</strong> You can also write it in the app: Profile › Feedback &amp; Support › Your review. <strong>Signed in on this website?</strong> Use the form below.</p>
  <noscript><div class="status-msg"><?= waizIcon('info') ?><p>The form on this page needs JavaScript. You can write your review inside Learnify instead.</p></div></noscript>
  <div class="form-grid needs-js" id="rvWeb" data-state="loading">
    <p class="status-msg" id="rvWebState" role="status"><?= waizIcon('info') ?><span>Checking your sign-in…</span></p>
    <form id="rvForm" class="form-grid" hidden novalidate>
      <div class="err-summary" id="rvErrors" tabindex="-1" hidden><h3>Please check your review</h3><ul></ul></div>
      <fieldset class="field" id="rvStarsField" style="border:0;padding:0;margin:0">
        <legend class="label">Your rating <span class="muted">(required)</span></legend>
        <div class="rv-pick" role="radiogroup" aria-labelledby="rvStarsLabel" aria-describedby="rvStarsErr">
          <span id="rvStarsLabel" class="sr-only">Your rating</span>
          <?php for ($s = 1; $s <= 5; $s++): ?><button type="button" role="radio" aria-checked="false" data-star="<?= $s ?>" aria-label="<?= $s ?> star<?= $s > 1 ? 's' : '' ?>" tabindex="<?= $s === 1 ? '0' : '-1' ?>">★</button><?php endfor; ?>
        </div>
        <p class="err" id="rvStarsErr" hidden>Choose 1 to 5 stars.</p>
      </fieldset>
      <div class="field"><label for="rvWebTitle">Title <span class="muted">(optional)</span></label><input type="text" id="rvWebTitle" name="title" maxlength="80" autocomplete="off"></div>
      <div class="field"><label for="rvWebBody">Your experience <span class="muted">(optional)</span></label><textarea id="rvWebBody" name="body" rows="5" maxlength="600" aria-describedby="rvBodyHint"></textarea><p class="hint" id="rvBodyHint">Reviews are public: leave out phone numbers, emails and wallet numbers. Up to 600 characters.</p></div>
      <div class="field"><label for="rvWebDisplay">Show my name as</label><select id="rvWebDisplay" name="display"><option value="masked">Masked username (like j******a)</option><option value="anonymous">Anonymous player</option></select></div>
      <div class="form-actions"><button type="submit" class="btn btn-accent" id="rvWebSave">Publish review</button><button type="button" class="btn btn-outline" id="rvWebDelete" hidden><?= waizIcon('trash') ?>Delete my review</button></div>
      <p class="status-msg" id="rvWebMsg" role="status" aria-live="polite" hidden></p>
    </form>
  </div>
</section>

<section class="doc-sec" id="labels"><?= waizSecHead(4, $sections['labels']) ?>
  <ul>
    <?php foreach ($legend as $lab => $meaning): ?><li><strong><?= e($lab) ?>:</strong> <?= e($meaning) ?></li><?php endforeach; ?>
  </ul>
  <p>Names are shown masked (first and last letter) or as "Anonymous player", as the author chooses. We never show a player's full username, Telegram ID or wallet.</p>
</section>

<section class="doc-sec" id="policy"><?= waizSecHead(5, $sections['policy']) ?>
  <ul>
    <li>Every published rating is counted, including 1-star reviews. This list is never filtered, reordered or sampled to look better: it is every published review, newest first. The homepage shows a rotating selection of recent 5-star reviews and always links here.</li>
    <li>We never buy or write reviews, and support never asks for a review before helping you.</li>
    <li><strong>Points back:</strong> after an eligible payout in Learnify, Hearnify or Pald Earn, the receipt states the Points amount offered for rating that app. Any rating, from 1 to 5 stars, gets the same stated amount once per player per app. What you write never changes the amount, and those reviews show a “Points back” label.</li>
    <li>The Waiz Earn team can <strong>hide</strong> a review only for spam, threats or harassment, personal data (phone numbers, wallet numbers, addresses), or a review shown to be inauthentic (for example, several accounts run by one person). Every hide is recorded with its reason, and the author sees the reason in the app.</li>
    <li>The team can never change a review's stars or words. Authors can edit or delete their own review at any time.</li>
    <li>If your review was hidden and you disagree, contact support from the app (category: Appeal).</li>
  </ul>
</section>

    </div>
  </div>
</div>
<?php waizPageClose();

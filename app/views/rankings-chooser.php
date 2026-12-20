<?php
/* Choose App Ranking (owner, 2026-11-29) — one copy for both hub designs (Orbit: views/orbit.php, Prism: index.php).
   The Sunday ranking pictures' "Open Rank" button opens @waizearn_bot with startapp=rankings; assets/js/rankings.js shows this
   panel. Each app then opens on its own bot with startapp=rankings, straight on its ranking page. It wears the Choose App
   Tutorial panel's look (views/tutorials-chooser.php, on the same page). Logos come from the hub's own cards ($apps). */
$whRank = [];
try {
    foreach (whRows("SELECT slug, name, bot_username FROM wh_apps WHERE slug IN ('learnify','paldearn','hearnify') AND bot_username <> ''") as $r) $whRank[(string) $r['slug']] = $r;
} catch (Throwable $e) { error_log('Hub rankings: ' . $e->getMessage()); }
// The card's logo when this server has its file, else the hub's own PNG of the app (views/chooser-logos.php, 2026-11-29).
require_once __DIR__ . '/chooser-logos.php';
$whRankLogo = whChooserLogos((array) ($apps ?? []), ['paldearn', 'learnify', 'hearnify']);
$whRankSub = ['paldearn' => 'Global ranking · Gold + Iron prizes', 'learnify' => 'Quiz League · Points + Waiz Cash prizes', 'hearnify' => 'Pulse ranking · Points + Hearn Cash prizes'];
?>
<section class="wh-tuts wh-ranks" id="whRankings" hidden role="dialog" aria-modal="true" aria-labelledby="whRankTitle">
  <div class="wh-tuts-card">
    <button type="button" class="wh-tuts-x" data-rank-close aria-label="Close">×</button>
    <span class="wh-tuts-k">RANKINGS</span>
    <h2 id="whRankTitle">Choose App Ranking</h2>
    <p>This week’s top 30 win prizes. Pick an app — it opens on its ranking page, so you can see the board and climb.</p>
    <div class="wh-tuts-list">
      <?php foreach (['paldearn', 'learnify', 'hearnify'] as $whSlug): if (!isset($whRank[$whSlug])) continue; $whR = $whRank[$whSlug]; ?>
        <a class="wh-tut" href="https://t.me/<?= whEsc((string) $whR['bot_username']) ?>?startapp=rankings">
          <?php if (($whRankLogo[$whSlug] ?? '') !== ''): ?><img src="<?= whEsc($whRankLogo[$whSlug]) ?>" alt="" width="46" height="46" decoding="async"><?php else: ?><i class="wh-tut-fb"><?= whEsc(mb_substr((string) $whR['name'], 0, 1)) ?></i><?php endif ?>
          <span><b><?= whEsc((string) $whR['name']) ?></b><small><?= whEsc($whRankSub[$whSlug]) ?></small></span>
          <em aria-hidden="true">›</em>
        </a>
      <?php endforeach ?>
    </div>
  </div>
</section>
<style>
.wh-ranks .wh-tuts-k{color:#ffd76a}
.wh-ranks .wh-tuts-card{background:linear-gradient(180deg,#1b1640,#0b0a1a)}
</style>
<script src="assets/js/rankings.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/js/rankings.js') ?>" defer></script>

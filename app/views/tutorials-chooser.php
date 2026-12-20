<?php
/* Choose App Tutorial (owner, 2026-11-25) — one copy for both hub designs (Orbit: views/orbit.php, Prism: index.php).
   @waizearn_bot's /tutorial and "How to Earn" buttons open the hub with startapp=tutorials; assets/js/tutorials.js shows
   this panel. Each app then opens on its own bot with startapp=tutorial and shows where its tutorials are. Logos come
   from the hub's own cards ($apps), bot usernames from its app table. */
$whTut = [];
try {
    foreach (whRows("SELECT slug, name, bot_username FROM wh_apps WHERE slug IN ('learnify','paldearn','hearnify') AND bot_username <> ''") as $r) $whTut[(string) $r['slug']] = $r;
} catch (Throwable $e) { error_log('Hub tutorials: ' . $e->getMessage()); }
// The card's logo when this server has its file, else the hub's own PNG of the app (views/chooser-logos.php, 2026-11-29).
require_once __DIR__ . '/chooser-logos.php';
$whTutLogo = whChooserLogos((array) ($apps ?? []), ['learnify', 'paldearn', 'hearnify']);
$whTutSub = ['learnify' => 'Quizzes · Weekly Task · Waiz Cash', 'paldearn' => 'Games · Pald Raffle · rankings', 'hearnify' => 'Music · Pulse · Weekly Task'];
?>
<section class="wh-tuts" id="whTutorials" hidden role="dialog" aria-modal="true" aria-labelledby="whTutTitle">
  <div class="wh-tuts-card">
    <button type="button" class="wh-tuts-x" data-tut-close aria-label="Close">×</button>
    <span class="wh-tuts-k">TUTORIALS</span>
    <h2 id="whTutTitle">Choose App Tutorial</h2>
    <p>Pick an app — it opens and shows you where its tutorials are, starting with How to Earn.</p>
    <div class="wh-tuts-list">
      <?php foreach (['learnify', 'paldearn', 'hearnify'] as $whSlug): if (!isset($whTut[$whSlug])) continue; $whT = $whTut[$whSlug]; ?>
        <a class="wh-tut" href="https://t.me/<?= whEsc((string) $whT['bot_username']) ?>?startapp=tutorial">
          <?php if (($whTutLogo[$whSlug] ?? '') !== ''): ?><img src="<?= whEsc($whTutLogo[$whSlug]) ?>" alt="" width="46" height="46" decoding="async"><?php else: ?><i class="wh-tut-fb"><?= whEsc(mb_substr((string) $whT['name'], 0, 1)) ?></i><?php endif ?>
          <span><b><?= whEsc((string) $whT['name']) ?></b><small><?= whEsc($whTutSub[$whSlug]) ?></small></span>
          <em aria-hidden="true">›</em>
        </a>
      <?php endforeach ?>
    </div>
  </div>
</section>
<style>
.wh-tuts{position:fixed;inset:0;z-index:9000;display:flex;align-items:flex-end;justify-content:center;padding:12px;background:rgba(3,2,10,.72);backdrop-filter:blur(6px)}
.wh-tuts[hidden]{display:none}
.wh-tuts-card{position:relative;width:min(440px,100%);margin-bottom:env(safe-area-inset-bottom,0px);padding:20px 16px 16px;border-radius:24px;background:linear-gradient(180deg,#15122c,#0b0a1a);border:1px solid rgba(170,150,255,.25);box-shadow:0 30px 80px rgba(0,0,0,.6);color:#f4f2ff;font-family:inherit}
.wh-tuts-x{position:absolute;right:12px;top:12px;width:40px;height:40px;border-radius:12px;border:1px solid rgba(255,255,255,.15);background:rgba(255,255,255,.06);color:#fff;font-size:20px;line-height:1;cursor:pointer}
.wh-tuts-k{display:block;font-size:11px;font-weight:800;letter-spacing:1.6px;color:#a99bff}
.wh-tuts-card h2{margin:4px 48px 6px 0;font-size:22px;line-height:1.2}
.wh-tuts-card p{margin:0 0 14px;color:#b9b4d6;font-size:13.5px;line-height:1.45}
.wh-tuts-list{display:grid;gap:10px}
.wh-tut{display:flex;align-items:center;gap:12px;min-height:66px;padding:10px 12px;border-radius:16px;background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.1);color:inherit;text-decoration:none}
.wh-tut:active{transform:scale(.99)}
.wh-tut img,.wh-tut-fb{flex:0 0 auto;width:46px;height:46px;border-radius:13px;object-fit:cover}
.wh-tut-fb{display:grid;place-items:center;background:#2a2360;font-style:normal;font-weight:900}
.wh-tut span{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}
.wh-tut b{font-size:16px}
.wh-tut small{color:#a8a3c8;font-size:12px}
.wh-tut em{font-style:normal;font-size:22px;color:#a99bff}
</style>
<script src="assets/js/tutorials.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/js/tutorials.js') ?>" defer></script>

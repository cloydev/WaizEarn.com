<?php
declare(strict_types=1);
/* App Tutorials (owner, 2026-11-25). The same CSS "videos" the apps show in Settings › Tutorial — the real screens, a
   camera that zooms, a finger that taps — here with basic-English subtitles only (no voice), an intro and an outro card.
   Every video runs 15 seconds or longer. Full screen makes a clean 4:3 frame to record or share. Read-only page. */
$wtuDir = dirname(__DIR__, 2) . '/shared/tutorials';
$wtuV = (int) @max(array_map('filemtime', glob($wtuDir . '/*') ?: [__FILE__]));
$wtuApps = [
    'paldearn' => ['Pald Earn', '../paldearn/images/logo-64.png', 'paldearn_bot'],
    'learnify' => ['Learnify', '../learnify/images/learnify-logo-64.png', 'learnifyapp_bot'],
    'tracearn' => ['Tracearn', '../tracearn/assets/logo.webp', ''],
    'hearnify' => ['Hearnify', '../hearnify/images/hearnify-logo-64.png', 'hearnify_bot'],
];
?>
<link rel="stylesheet" href="../shared/tutorials/tutor.css?v=<?= $wtuV ?>">
<link rel="stylesheet" href="../tracearn/assets/lessons.css?v=1">
<style>
.wtd{display:grid;gap:16px;max-width:1180px}
.wtd-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px}
.wtd-head h1{margin:0;font-size:22px}
.wtd-head p{margin:4px 0 0;max-width:760px;color:var(--muted,#8a93ab);font-size:13.5px;line-height:1.5}
.wtd-tabs{display:flex;gap:6px;flex-wrap:wrap}
.wtd-tabs button{display:flex;align-items:center;gap:8px;height:40px;padding:0 14px 0 6px;border-radius:12px;border:1px solid rgba(140,150,200,.3);background:rgba(127,127,160,.08);color:inherit;font:700 13.5px/1 system-ui,sans-serif;cursor:pointer}
.wtd-tabs button img{width:28px;height:28px;border-radius:8px}
.wtd-tabs button[aria-selected="true"]{border-color:#7c6cff;background:rgba(124,108,255,.16)}
.wtd-app{border-radius:18px;padding:12px;background:var(--a-bg1,#0b1030)}
.wtd-app[hidden]{display:none}
.wtd-app .wtu-list{padding:0;overflow:visible}
.wtd-note{display:flex;flex-wrap:wrap;gap:8px 16px;font-size:12.5px;color:var(--muted,#8a93ab)}
.wtd-note code{padding:2px 6px;border-radius:6px;background:rgba(127,127,160,.14);user-select:all}
@media (min-width:900px){.wtd-app .wtu-list{display:grid;grid-template-columns:1fr 1fr;align-items:start}}
</style>
<section class="wtd" id="wtd">
  <div class="wtd-head">
    <div>
      <h1>App Tutorials</h1>
      <p>These animated walkthroughs use example screens and English subtitles. Each dashboard video includes opening and closing titles. To play along, open Tutorials on Tracearn Home or Settings › Tutorial in the other apps.</p>
    </div>
    <div class="wtd-tabs" role="tablist">
      <?php $i = 0; foreach ($wtuApps as $key => [$name, $logo]): ?>
        <button type="button" role="tab" data-wtd-tab="<?= $key ?>" aria-selected="<?= $i++ === 0 ? 'true' : 'false' ?>"><img src="<?= htmlspecialchars($logo) ?>" alt=""><?= htmlspecialchars($name) ?></button>
      <?php endforeach; ?>
    </div>
  </div>
  <?php $i = 0; foreach ($wtuApps as $key => [$name, $logo, $bot]): ?>
    <div class="wtd-app" data-wtd-app="<?= $key ?>"<?= $i++ === 0 ? '' : ' hidden' ?>>
      <div class="wtu-list" data-wtd-list="<?= $key ?>"></div>
      <div class="wtd-note" style="margin-top:10px">
        <?php if ($key==='tracearn'): ?><a href="../tracearn/?demo=1&amp;tutorial=1" target="_blank" rel="noopener">Open Tracearn demo tutorials →</a>
        <?php else: ?><span>Opens the app on its Tutorials page: <code>https://t.me/<?= $bot ?>?startapp=tutorial</code></span><?php endif ?>
      </div>
    </div>
  <?php endforeach; ?>
</section>
<script src="../shared/tutorials/tutor.js?v=<?= $wtuV ?>"></script>
<script src="../tracearn/assets/lessons.js?v=2"></script>
<script src="../shared/tutorials/tut-paldearn.js?v=<?= $wtuV ?>"></script>
<script src="../shared/tutorials/tut-learnify.js?v=<?= $wtuV ?>"></script>
<script src="../shared/tutorials/tut-hearnify.js?v=<?= $wtuV ?>"></script>
<script>
(function () {
  var root = document.getElementById('wtd'); if (!root || !window.WaizTutor) return;
  var made = {};
  function show(app) {
    root.querySelectorAll('[data-wtd-tab]').forEach(function (b) { b.setAttribute('aria-selected', String(b.getAttribute('data-wtd-tab') === app)); });
    root.querySelectorAll('[data-wtd-app]').forEach(function (s) { s.hidden = s.getAttribute('data-wtd-app') !== app; });
    WaizTutor.players().forEach(function (p) { if (p.playing) p.pause(); });
    if (!made[app]) {
      var host = root.querySelector('[data-wtd-list="' + app + '"]');
      host.parentNode.classList.add('wtu-th-' + { paldearn: 'pe', learnify: 'lf', hearnify: 'hf', tracearn: 'tr' }[app]);
      made[app] = WaizTutor.studio(host, app);
    }
  }
  root.querySelectorAll('[data-wtd-tab]').forEach(function (b) { b.addEventListener('click', function () { show(b.getAttribute('data-wtd-tab')); }); });
  show('paldearn');
})();
</script>

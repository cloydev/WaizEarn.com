<?php
/* Invite card share (owner, 2026-11-26: "it should be via @waizearn_bot and not waizearnpromoters_bot"). The "📤 Forward"
   button under /myinvite in @waizearnpromoters_bot opens THIS app with startapp=pinv, so Telegram signs the shared card
   "via @waizearn_bot". assets/js/share-card.js prepares the card for the member who opened the app (signed launch data →
   ../share-launch.php, bot "company", kind "pinv"; managers only) and opens Telegram's share window. One copy for both hub
   designs (Prism: index.php, Orbit: views/orbit.php). Nothing shows for any other start parameter. */
?>
<section class="wh-share" id="whShare" hidden role="dialog" aria-modal="true" aria-labelledby="whShareTitle">
  <div class="wh-share-card" aria-live="polite">
    <span class="wh-share-logo" aria-hidden="true"><img src="assets/img/waiz-logo.png" alt="" width="64" height="64" decoding="async"><i class="wh-share-ring"></i></span>
    <h2 id="whShareTitle">Preparing your invite card…</h2>
    <p id="whShareNote">It goes to a group, channel or friend — with your invite buttons.</p>
    <div class="wh-share-acts" hidden><button type="button" class="ghost" data-share-close>Close</button><button type="button" data-share-again>Try again</button></div>
  </div>
</section>
<style>
.wh-share{position:fixed;inset:0;z-index:9500;display:grid;place-items:center;padding:24px;background:rgba(3,2,10,.82);backdrop-filter:blur(8px)}
.wh-share[hidden]{display:none}
.wh-share-card{display:grid;justify-items:center;gap:12px;width:min(340px,100%);padding:26px 20px 22px;border-radius:22px;text-align:center;
  background:linear-gradient(180deg,#15122c,#0b0a1a);border:1px solid rgba(169,155,255,.22);box-shadow:0 24px 60px -20px rgba(0,0,0,.8)}
.wh-share-logo{position:relative;display:grid;place-items:center;width:64px;height:64px;border-radius:18px;background:linear-gradient(145deg,#2a2360,#141030)}
.wh-share-logo img{width:100%;height:100%;border-radius:inherit;object-fit:cover}
.wh-share-ring{position:absolute;inset:-5px;border-radius:22px;border:3px solid transparent;border-top-color:#a99bff;animation:whShareSpin 1s linear infinite}
.wh-share.done .wh-share-ring,.wh-share.bad .wh-share-ring{display:none}
@keyframes whShareSpin{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion:reduce){.wh-share-ring{animation:none}}
.wh-share-card h2{margin:0;font-size:18px;line-height:1.25;color:#fff}
.wh-share-card p{margin:0;color:#b9b4d6;font-size:13.5px;line-height:1.45}
.wh-share-acts{display:flex;gap:8px;width:100%;margin-top:4px}
.wh-share-acts[hidden]{display:none}
.wh-share-acts button{flex:1;min-height:44px;border:0;border-radius:13px;background:#7c6cff;color:#fff;font:700 14px/1 inherit;font-family:inherit;cursor:pointer}
.wh-share-acts button.ghost{background:transparent;color:#c9c1ff;box-shadow:inset 0 0 0 1.5px rgba(169,155,255,.55)}
</style>
<script src="assets/js/share-card.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/assets/js/share-card.js') ?>" defer></script>

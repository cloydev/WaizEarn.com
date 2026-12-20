<?php
declare(strict_types=1);
/* Update video (owner, 2026-11-27: "create a video … and copyable text for this new update … send announcement to the
   channel … do not make this or display this inside the app"). The video is one standalone file
   (assets/update-video/waizearn-update-2026-11.html: canvas + Web Audio, logos inside) — Play with sound, or Download video
   saves an MP4 to post. Not shown in any app. The announcement below is ready to copy (English and Tagalog). */
$uvFile = 'assets/update-video/waizearn-update-2026-11.html';
$uvV = (int) @filemtime(dirname(__DIR__) . '/' . $uvFile);
$uvLinks = "Learnify: https://t.me/learnifyapp_bot/waizapp\nHearnify: https://t.me/hearnify_bot?startapp\nPald Earn: https://t.me/paldearn_bot?startapp=home";
$uvText = [
    'en' => ['English', "🚀 WAIZ EARN UPDATE · November 2026\n\n"
        . "🔓 Points on hold? Get them back!\n"
        . "In Learnify and Hearnify, open your Points wallet. Your points on hold come back 500 at a time:\n"
        . "✅ Daily mission — +500, once a day\n"
        . "📺 Watch an ad — +500 each (up to 3 a day)\n"
        . "📋 AdsGram task — +500 each (up to 3 a day)\n"
        . "Up to 5 ads and tasks a day, plus the daily mission.\n\n"
        . "💬 NEW: Chat in your language\n"
        . "Tap the Chat button in Learnify, Hearnify or Pald Earn → choose your language (Tagalog, English, Indo…) → your language chat opens in Telegram.\n"
        . "🔴 The red number shows your new messages.\n\n"
        . "💸 Withdrawals are open!\n"
        . "Request your withdrawal now — minimum \$2. It arrives in 3–5 business days.\n\n"
        . "Open the app and try it now 👇\n" . $uvLinks],
    'tl' => ['Tagalog', "🚀 WAIZ EARN UPDATE · Nobyembre 2026\n\n"
        . "🔓 May points kang naka-hold? Makukuha mo ulit!\n"
        . "Sa Learnify at Hearnify, buksan ang Points wallet mo. Bumabalik ang naka-hold mong points nang 500 kada beses:\n"
        . "✅ Daily mission — +500, isang beses kada araw\n"
        . "📺 Manood ng ad — +500 bawat isa (hanggang 3 kada araw)\n"
        . "📋 AdsGram task — +500 bawat isa (hanggang 3 kada araw)\n"
        . "Hanggang 5 ads at tasks kada araw, dagdag pa ang daily mission.\n\n"
        . "💬 BAGO: Chat sa sarili mong wika\n"
        . "I-tap ang Chat button sa Learnify, Hearnify o Pald Earn → piliin ang wika mo (Tagalog, English, Indo…) → bubukas ang language chat mo sa Telegram.\n"
        . "🔴 Ang pulang numero ang mga bago mong mensahe.\n\n"
        . "💸 Bukas na ang withdrawals!\n"
        . "Mag-request na ng withdrawal — minimum \$2. Darating ito sa loob ng 3–5 business days.\n\n"
        . "Buksan ang app at subukan na 👇\n" . $uvLinks],
];
?>
<style>
.uvd{display:grid;gap:16px;max-width:1240px}
.uvd-head h1{margin:0;font-size:22px}
.uvd-head p{margin:4px 0 0;max-width:820px;color:var(--gm-text-2,#a4b2be);font-size:13.5px;line-height:1.5}
.uvd-grid{display:grid;gap:16px;grid-template-columns:minmax(0,1fr)}
@media (min-width:1100px){.uvd-grid{grid-template-columns:minmax(380px,460px) minmax(0,1fr);align-items:start}}
.uvd-frame{display:block;width:100%;height:clamp(540px,calc(100vh - 200px),880px);border:0;border-radius:18px;background:#05070F;box-shadow:inset 0 0 0 1px rgba(255,255,255,.07)}
.uvd-acts{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}
.uvd-acts a{display:inline-flex;align-items:center;gap:6px;padding:9px 12px;border-radius:10px;border:1px solid var(--gm-border,#2b3741);color:var(--gm-text,#eff4f8);text-decoration:none;font:600 13px/1 var(--gm-font,system-ui)}
.uvd-acts a:hover{background:var(--gm-hover,#1d2b32)}
.uvd-copy{display:grid;gap:14px}
.uvd-card{padding:14px;border-radius:16px;border:1px solid var(--gm-border,#2b3741);background:var(--gm-surface,#141b21)}
.uvd-card-h{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px}
.uvd-card-h b{font-size:15px}
.uvd-card textarea{width:100%;min-height:300px;box-sizing:border-box;padding:12px;border-radius:12px;border:1px solid var(--gm-border-ctl,#3a4955);background:var(--gm-page,#0c1014);color:var(--gm-text,#eff4f8);font:13.5px/1.55 var(--gm-font,system-ui);resize:vertical}
.uvd-copybtn{padding:9px 14px;border-radius:10px;border:0;background:var(--gm-accent,#89d7c1);color:var(--gm-on-accent,#0b2019);font:700 13px/1 var(--gm-font,system-ui);cursor:pointer}
.uvd-note{font-size:12.5px;color:var(--gm-muted,#8e9daa)}
</style>
<section class="uvd" id="uvd">
  <div class="uvd-head">
    <h1>Update video · November 2026</h1>
    <p>48 seconds, 1080 × 1920 (vertical), music and sound effects: Waiz Earn intro → Learnify &amp; Hearnify points on hold (how to release them) → the new Chat button → withdrawals open ($2, 3–5 business days). Not shown in any app. Press <b>Download video (MP4)</b> under the video to save a file for the channel — keep the tab open while it records.</p>
  </div>
  <div class="uvd-grid">
    <div>
      <iframe class="uvd-frame" src="<?= dashEscape($uvFile) ?>?v=<?= $uvV ?>" title="Waiz Earn update video" allow="autoplay; fullscreen"></iframe>
      <div class="uvd-acts">
        <a href="<?= dashEscape($uvFile) ?>?v=<?= $uvV ?>" target="_blank" rel="noopener">Open in a new tab</a>
        <a href="<?= dashEscape($uvFile) ?>" download="waizearn-update-2026-11.html">Download the HTML file</a>
      </div>
    </div>
    <div class="uvd-copy">
      <?php foreach ($uvText as $key => [$label, $body]): ?>
      <div class="uvd-card">
        <div class="uvd-card-h"><b>Announcement · <?= dashEscape($label) ?></b><button type="button" class="uvd-copybtn" data-uvd-copy="<?= dashEscape($key) ?>">Copy</button></div>
        <textarea readonly data-uvd-text="<?= dashEscape($key) ?>"><?= dashEscape($body) ?></textarea>
      </div>
      <?php endforeach; ?>
      <p class="uvd-note">Post the MP4 first, then paste the text as its caption (Telegram allows about 1,024 characters in a caption — if it is longer, post the text as its own message).</p>
    </div>
  </div>
</section>
<script>
(function () {
  var root = document.getElementById('uvd'); if (!root) return;
  root.querySelectorAll('[data-uvd-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var ta = root.querySelector('[data-uvd-text="' + b.getAttribute('data-uvd-copy') + '"]'); if (!ta) return;
      var done = function () { b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1600); };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(ta.value).then(done, function () { ta.select(); document.execCommand('copy'); done(); });
      else { ta.select(); document.execCommand('copy'); done(); }
    });
  });
})();
</script>

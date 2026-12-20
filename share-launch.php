<?php
declare(strict_types=1);

/**
 * Share launcher — the page behind every bot Share button (web_app).
 *
 * GET  renders a tiny Telegram Mini App screen.
 * POST {init_data} verifies the launch data with THIS bot's token, prepares the
 *      member's card (their own invite link) with savePreparedInlineMessage and
 *      returns its id; the page then calls Telegram.WebApp.shareMessage() and
 *      closes itself. See shared/bot-share.php.
 *
 * No session: the member is identified by Telegram's signature, so opening a
 * share never costs a session file (inode) on the host.
 */
if (!defined('WAIZ_SKIP_AUTO_SESSION')) define('WAIZ_SKIP_AUTO_SESSION', true);
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/learnify/protected/config.local.php';
require_once __DIR__ . '/learnify/bot_functions.php';
require_once __DIR__ . '/shared/share-previews.php';
require_once __DIR__ . '/shared/bot-share.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$bot = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string) ($_GET['b'] ?? '')));
$kind = (string) ($_GET['k'] ?? 'invite');
if (!in_array($kind, waizBotShareKinds(), true)) $kind = 'invite';
$ref = (string) preg_replace('/[^a-z0-9_]/i', '', (string) ($_GET['r'] ?? ''));
$registry = waizBotRegistry();
$known = isset($registry[$bot]) && waizBotToken($bot) !== '';
$label = (string) ($registry[$bot]['label'] ?? 'Waiz');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $reply = static function (array $payload, int $status = 200): never {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    };
    $input = json_decode((string) file_get_contents('php://input'), true);
    $initData = (string) ($input['init_data'] ?? '');
    // The hub runs on @waizearn_bot or, after its move (2026-12-19, shared/hub-bot.php), on @ChooseWaizEarn_Bot — and an
    // older button may still open it on the first. A hub share is prepared by the bot whose app is open: the one whose
    // token verifies the launch data (Telegram's share window only takes a message that bot prepared).
    if ($bot === 'company' || $bot === 'hub') {
        foreach (array_unique([$bot, $bot === 'company' ? 'hub' : 'company']) as $slug) {
            if (!isset($registry[$slug]) || waizBotToken($slug) === '') continue;
            if (waizVerifyTelegramInitData($initData, waizBotToken($slug))) { $bot = $slug; $known = true; break; }
        }
    }
    if (!$known) $reply(['ok' => false, 'message' => 'This share button belongs to a bot that is not set up.'], 404);
    $launch = waizVerifyTelegramInitData($initData, waizBotToken($bot));
    if (!$launch) $reply(['ok' => false, 'message' => 'Open this from the Share button in Telegram.'], 403);
    try {
        $prepared = waizBotSharePrepare($bot, $kind, $ref, $launch['user']);
        $invite = (string) $prepared['invite_url'];
        $reply(['ok' => true, 'prepared_message_id' => $prepared['prepared_message_id'],
                'fallback_url' => 'https://t.me/share/url?url=' . rawurlencode($invite) . '&text=' . rawurlencode((string) $prepared['share_text']),
                'invite_url' => $invite]);
    } catch (DomainException $e) {
        $reply(['ok' => false, 'message' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        error_log('share-launch (' . $bot . '/' . $kind . '): ' . $e->getMessage());
        $reply(['ok' => false, 'message' => 'Telegram could not prepare this share right now. Try again in a moment.'], 502);
    }
}

$logos = ['learnify' => 'learnify/images/learnify-logo-128.png', 'company' => 'images/waiz-logo-128.png', 'hub' => 'images/waiz-logo-128.png', 'hearnify' => 'hearnify/images/hearnify-logo-256.png',
          'paldearn' => 'learnify/images/icons/paldearn.png?v=20261020', 'tracearn' => 'app/assets/img/apps/tracearn.svg', 'promoters' => 'promoters/promoters_logo_96.png'];
$root = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/share-launch.php'))), '/');
$logo = isset($logos[$bot]) ? $root . '/' . $logos[$bot] : '';
$e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
// A Promoters invite card (/myinvite) may go to groups and channels too; every other share reaches people only.
$note = $label . ($kind === 'pinv' ? ' · send it to a group, channel or friend' : ' · only people can receive it');
?><!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<title>Share · <?= $e($label) ?></title>
<script src="https://telegram.org/js/telegram-web-app.js?57"></script>
<style>
:root{--bg:var(--tg-theme-bg-color,#0e1621);--card:var(--tg-theme-secondary-bg-color,#17212b);--text:var(--tg-theme-text-color,#f5f7fb);--hint:var(--tg-theme-hint-color,#7f91a7);--accent:var(--tg-theme-button-color,#2ea6ff);--accent-text:var(--tg-theme-button-text-color,#fff)}
*{box-sizing:border-box}
html,body{margin:0;height:100%;background:var(--bg);color:var(--text);font:14px/1.45 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;-webkit-font-smoothing:antialiased}
main{display:grid;place-items:center;min-height:100%;padding:24px}
.card{display:grid;justify-items:center;gap:12px;width:min(320px,100%);padding:26px 20px;border-radius:20px;background:var(--card);text-align:center}
.logo{position:relative;display:grid;place-items:center;width:64px;height:64px;border-radius:18px;background:linear-gradient(145deg,#1f3150,#141d2e);overflow:hidden}
.logo img{width:100%;height:100%;object-fit:cover}
.ring{position:absolute;inset:-4px;border-radius:22px;border:3px solid transparent;border-top-color:var(--accent);animation:spin 1s linear infinite}
.done .ring,.bad .ring{display:none}
@keyframes spin{to{transform:rotate(360deg)}}
h1{margin:0;font-size:16px;font-weight:700}
p{margin:0;color:var(--hint);font-size:13px}
.acts{display:flex;gap:8px;width:100%;margin-top:4px}
button{flex:1;height:40px;border:0;border-radius:12px;background:var(--accent);color:var(--accent-text);font:600 14px/1 inherit;font-family:inherit;cursor:pointer}
button.ghost{background:transparent;color:var(--accent);box-shadow:inset 0 0 0 1.5px var(--accent)}
[hidden]{display:none!important}
</style></head>
<body><main><section class="card" id="card" aria-live="polite">
  <span class="logo"><?php if ($logo): ?><img src="<?= $e($logo) ?>" alt=""><?php endif ?><i class="ring"></i></span>
  <h1 id="title">Preparing your share…</h1>
  <p id="note"><?= $e($note) ?></p>
  <div class="acts" id="acts" hidden><button type="button" class="ghost" id="close">Close</button><button type="button" id="again">Try again</button></div>
</section></main>
<script>
(() => {
  const tg = window.Telegram && window.Telegram.WebApp;
  const $ = (id) => document.getElementById(id);
  const card = $('card');
  const state = (cls, title, note, acts) => { card.className = 'card ' + cls; $('title').textContent = title; $('note').textContent = note; $('acts').hidden = !acts; };
  const close = () => { try { tg && tg.close(); } catch (_) {} };
  $('close').onclick = close;
  $('again').onclick = () => run();
  if (tg) { try { tg.ready(); tg.expand && tg.expand(); } catch (_) {} }

  async function run() {
    state('', 'Preparing your share…', <?= json_encode($note) ?>, false);
    if (!tg || !tg.initData) { state('bad', 'Open this in Telegram', 'Tap the Share button under the bot’s message.', false); return; }
    let j;
    try {
      const r = await fetch(location.href, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ init_data: tg.initData }) });
      j = await r.json();
    } catch (_) { j = { ok: false, message: 'No connection. Check your internet and try again.' }; }
    if (!j || !j.ok) { state('bad', 'Could not prepare the share', (j && j.message) || 'Try again in a moment.', true); return; }
    if (typeof tg.shareMessage === 'function') {
      state('', 'Choose who gets it', 'Telegram is opening the share window…', false);
      try {
        tg.shareMessage(j.prepared_message_id, (sent) => {
          if (sent) { state('done', 'Shared ✓', 'Thanks for spreading the word.', false); setTimeout(close, 900); }
          else close();
        });
        return;
      } catch (_) { /* old client: fall through to the link share */ }
    }
    state('done', 'Share your link', 'This Telegram version shares a link instead of the card.', false);
    try { tg.openTelegramLink(j.fallback_url); } catch (_) { location.href = j.fallback_url; }
    setTimeout(close, 1200);
  }
  run();
})();
</script>
</body></html>

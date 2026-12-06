<?php
declare(strict_types=1);
/**
 * Unsubscribe from WaizEarn emails (Email Broadcast, 2026-11-26).
 *
 * Every broadcast email links here with the address and its signature (shared/email-broadcast.php waizEmailUnsubUrl).
 * Opening the link asks once — so the link checkers of mail providers, which open links, never unsubscribe anyone —
 * and a mail app's own "Unsubscribe" button (RFC 8058: POST "List-Unsubscribe=One-Click") unsubscribes at once.
 * The address leaves every campaign still waiting to send to it.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/shared/email-broadcast.php';
if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) @session_write_close();
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$e = (string) ($_GET['e'] ?? $_POST['e'] ?? '');
$t = (string) ($_GET['t'] ?? $_POST['t'] ?? '');
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$email = null;
try { $email = waizEmailUnsubVerify($e, $t); } catch (Throwable $x) { error_log('unsubscribe verify: ' . $x->getMessage()); }

// The mail app's one-click button: answer plainly, no page.
if ($isPost && (string) ($_POST['List-Unsubscribe'] ?? '') === 'One-Click') {
    $ok = false;
    try { $ok = $email !== null && waizEmailUnsubscribe($email, 'one-click'); } catch (Throwable $x) { error_log('unsubscribe one-click: ' . $x->getMessage()); }
    http_response_code($ok ? 200 : ($email === null ? 400 : 500));
    header('Content-Type: text/plain; charset=utf-8');
    echo $ok ? 'Unsubscribed.' : 'This unsubscribe link is not valid.';
    exit;
}

$state = $email === null ? 'invalid' : 'ask';
try {
    if ($email !== null && $isPost && (string) ($_POST['confirm'] ?? '') === '1') $state = waizEmailUnsubscribe($email, 'link') ? 'done' : 'error';
    elseif ($email !== null && waizEmailIsUnsubscribed($email)) $state = 'already';
} catch (Throwable $x) {
    error_log('unsubscribe: ' . $x->getMessage());
    $state = 'error';
}
if ($state === 'invalid') http_response_code(400);
$home = 'https://waizearn.com';
try { $home = rtrim((string) waizEmailSettings()['site_origin'], '/') ?: $home; } catch (Throwable $x) {}
$who = $email !== null ? waizEmailMask($email) : '';
$copy = [
    'ask' => ['Unsubscribe from WaizEarn emails?', 'We will stop sending announcement emails to <b>' . waizEmailEsc($who) . '</b>. Your account and everything in it stay exactly as they are.'],
    'done' => ['You are unsubscribed', '<b>' . waizEmailEsc($who) . '</b> will not get WaizEarn announcement emails any more. Changed your mind? Ask our support team to add you back.'],
    'already' => ['You are already unsubscribed', '<b>' . waizEmailEsc($who) . '</b> does not get WaizEarn announcement emails. Nothing else to do.'],
    'invalid' => ['This link does not work', 'The unsubscribe link is incomplete or was changed. Please use the link at the bottom of the email itself.'],
    'error' => ['Something went wrong', 'We could not save your choice just now. Please try the link again in a minute.'],
][$state];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="dark">
<title><?= waizEmailEsc($copy[0]) ?> · WaizEarn</title>
<link rel="icon" href="favicon.ico">
<style>
*{box-sizing:border-box}
html,body{margin:0;min-height:100%}
body{display:flex;align-items:center;justify-content:center;min-height:100vh;min-height:100dvh;padding:24px 16px;background:#0b0a18;background-image:radial-gradient(ellipse at top,#1f1747 0%,rgba(11,10,24,0) 60%),radial-gradient(ellipse at bottom right,#0f2a3a 0%,rgba(11,10,24,0) 55%);color:#e8e6f5;font:16px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;-webkit-text-size-adjust:100%}
.card{width:100%;max-width:440px;padding:30px 26px 26px;border:1px solid rgba(170,150,255,.18);border-radius:22px;background:rgba(20,17,42,.86);box-shadow:0 30px 80px rgba(0,0,0,.45);text-align:center}
.brand{display:inline-flex;align-items:center;gap:10px;margin-bottom:22px;color:#fff;font-weight:800;font-size:17px;letter-spacing:.2px;text-decoration:none}
.brand img{width:36px;height:36px;border-radius:10px}
.mark{display:grid;place-items:center;width:58px;height:58px;margin:0 auto 16px;border-radius:50%;background:rgba(124,92,255,.16);color:#c4b5fd}
.mark.ok{background:rgba(53,207,154,.14);color:#6ee7b7}
.mark.bad{background:rgba(240,107,124,.14);color:#ffa0ad}
.mark svg{width:28px;height:28px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
h1{margin:0 0 10px;color:#fff;font-size:22px;line-height:1.3;font-weight:800}
p{margin:0 0 22px;color:#b9b4d6;font-size:15px}
p b{color:#fff;word-break:break-all}
.btn{display:block;width:100%;min-height:50px;padding:14px 18px;border:0;border-radius:14px;background:#6247f5;background-image:linear-gradient(135deg,#7b5cff,#5a3cf0);color:#fff;font-family:inherit;font-size:16px;font-weight:700;line-height:1.2;text-align:center;text-decoration:none;cursor:pointer}
.btn:focus-visible{outline:3px solid #c4b5fd;outline-offset:2px}
.btn.ghost{margin-top:10px;background:transparent;background-image:none;border:1px solid rgba(255,255,255,.16);color:#e8e6f5;font-weight:600}
.fine{margin:18px 0 0;color:#8a86a6;font-size:12.5px}
</style>
</head>
<body>
<main class="card" role="main">
  <a class="brand" href="<?= waizEmailEsc($home) ?>"><img src="images/waiz-logo-128.png" alt="" width="36" height="36">WaizEarn</a>
  <?php $icon = ['ask' => ['', '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m3.8 6.8 8.2 6.2 8.2-6.2"/>'],
                 'done' => ['ok', '<path d="M5 12.5l4.5 4.5L19 7.5"/>'], 'already' => ['ok', '<path d="M5 12.5l4.5 4.5L19 7.5"/>'],
                 'invalid' => ['bad', '<path d="M12 3.8 21.5 20h-19z"/><path d="M12 10v4M12 17h.01"/>'],
                 'error' => ['bad', '<path d="M12 3.8 21.5 20h-19z"/><path d="M12 10v4M12 17h.01"/>']][$state]; ?>
  <div class="mark <?= $icon[0] ?>" aria-hidden="true"><svg viewBox="0 0 24 24"><?= $icon[1] ?></svg></div>
  <h1><?= waizEmailEsc($copy[0]) ?></h1>
  <p><?= $copy[1] ?></p>
  <?php if ($state === 'ask'): ?>
    <form method="post" action="unsubscribe.php?e=<?= rawurlencode($e) ?>&amp;t=<?= rawurlencode($t) ?>">
      <input type="hidden" name="confirm" value="1">
      <button type="submit" class="btn">Unsubscribe</button>
    </form>
    <a class="btn ghost" href="<?= waizEmailEsc($home) ?>">Keep getting emails</a>
  <?php elseif ($state === 'error'): ?>
    <a class="btn" href="unsubscribe.php?e=<?= rawurlencode($e) ?>&amp;t=<?= rawurlencode($t) ?>">Try again</a>
  <?php else: ?>
    <a class="btn" href="<?= waizEmailEsc($home) ?>">Go to WaizEarn</a>
  <?php endif ?>
  <p class="fine">You will still get messages that belong to your account, such as sign-in codes.</p>
</main>
</body>
</html>

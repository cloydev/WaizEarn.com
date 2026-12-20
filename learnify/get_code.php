<?php
/*
 * Waiz Get Code — multi-step verification flow.
 *
 * Pages: 1 quiz -> 2 verify -> 3 proof check -> 4 cooldown -> 5 brain warm-up
 * -> 6 safety check -> 7 code reveal.
 * All progress is stored server-side in the PHP session (see the
 * waizCodeFlow* helpers in functions.php). Quiz answers are validated by
 * the AJAX handler below and are never sent to the browser.
 */
date_default_timezone_set('Asia/Manila');
ini_set('default_charset', 'UTF-8');

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/functions.php';

$isAjax = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']);
$denyAccess = static function (int $httpCode, string $title, string $message) use ($isAjax): void {
    http_response_code($httpCode);
    if ($isAjax) {
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'msg' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=UTF-8');
    ?>
    <!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Waiz Get Code</title></head>
    <body style="font-family:'Segoe UI',Arial,sans-serif;background:#070D1B;color:#fff;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px;text-align:center">
        <div><h1><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h1><p style="color:#94A3B8"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><a href="index.php" style="color:#F59E0B;font-weight:700">Back to Learnify</a></div>
    </body></html>
    <?php
    exit;
};

// ---------------------------------------------------------------------------
// Auth: a logged-in, non-suspended user with an active Get Code claim.
// ---------------------------------------------------------------------------
// Sign in from a top-level POST carrying Telegram initData (boot form) so this page
// authenticates AND renders in one request — robust against WebViews that drop a
// cookie set via background fetch.
if (!$isAjax) {
    if (function_exists('waizDemoAuthIfLocal')) waizDemoAuthIfLocal();
    waizMiniAppAuthFromRequest();
}
$uid = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$user = $uid > 0 ? getUserById($uid) : null;
if (!$user || ($user['status'] ?? '') === 'suspended') {
    // Telegram Mini App: the session can be briefly missing on a fresh WebView
    // navigation. Silently restore it from the Telegram identity and reload before
    // ever showing a login screen (one-shot tgboot guard prevents any loop).
    if (!$user && !$isAjax && ($_GET['tgboot'] ?? '') !== '1') {
        $reloadParams = $_GET;
        $reloadParams['tgboot'] = '1';
        waizRenderTelegramAuthBootPage('get_code.php?' . http_build_query($reloadParams), 'index.php?web=1', 'Get Code');
    }
    $denyAccess(403, 'Login required', 'Please login before opening Get Code.');
}

$claim = getWaizCodeClaimForPage($uid);
if (!$claim) {
    $denyAccess(404, 'Session expired', 'Start a new Get Code session from the Waiz app.');
}

$nonce = (string) ($claim['access_nonce'] ?? '');
$next = static fn (int $target): string => 'get_code.php?access=' . rawurlencode($nonce) . '&step=' . $target;

// ---------------------------------------------------------------------------
// AJAX endpoint (same file). Validates quiz answers and advances steps.
// The correct answer never leaves the server.
// ---------------------------------------------------------------------------
if ($isAjax) {
    header('Content-Type: application/json; charset=UTF-8');
    $respond = static function (array $payload): void {
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };

    $action = (string) $_POST['action'];

    if ($action === 'quiz_answer') {
        $correct = waizCodeFlowSubmitQuizAnswer($nonce, (string) ($_POST['answer'] ?? ''));
        $respond([
            'ok' => true,
            'correct' => $correct,
            'msg' => $correct ? 'Tama! Pwede ka nang magpatuloy.' : 'Mali ang sagot. Subukan ulit.',
        ]);
    }

    if ($action === 'quiz_new') {
        $item = waizCodeFlowNewQuizQuestion($nonce);
        $respond(['ok' => true, 'question' => waizQuizClientPayload($item)]);
    }

    if ($action === 'advance') {
        $result = waizCodeFlowAdvance($nonce, (int) ($_POST['from'] ?? 0));
        if (empty($result['ok'])) {
            $respond(['ok' => false, 'msg' => (string) ($result['msg'] ?? 'Hindi pwedeng magpatuloy.')]);
        }
        $respond(['ok' => true, 'next_url' => $next((int) $result['next'])]);
    }

    $respond(['ok' => false, 'msg' => 'Unknown action.']);
}

header('Content-Type: text/html; charset=UTF-8');

// ---------------------------------------------------------------------------
// Step gating: ?step= can never exceed the server-side unlocked step.
// ---------------------------------------------------------------------------
$step = max(1, min(7, (int) ($_GET['step'] ?? 1)));
$unlockedStep = waizCodeFlowUnlockedStep($nonce);
if ($step > $unlockedStep) {
    header('Location: ' . $next($unlockedStep));
    exit;
}

// ---------------------------------------------------------------------------
// Page data.
// ---------------------------------------------------------------------------
$earnUrl = 'https://linktr.ee/waizearnify';
$returnUrl = 'index.php';
$e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$warmupTip = brainWarmupTip(); // Brain Warm-up content (shared with Get BrainPass)

// Proof gallery — rotate per step so every page shows a fresh arrangement.
$proofImages = glob(__DIR__ . '/images/ssproof/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
natsort($proofImages);
$proofImages = array_values(array_map(static fn (string $p): string => 'images/ssproof/' . basename($p), $proofImages));
if (!$proofImages) {
    $proofImages = ['images/learnify-logo-256.png'];
}
$rotateBy = (($step - 1) * 4) % max(1, count($proofImages));
$rotated = array_merge(array_slice($proofImages, $rotateBy), array_slice($proofImages, 0, $rotateBy));
$heroProofs = array_slice($rotated, 0, 5);
$galleryProofs = count($rotated) > 5 ? array_slice($rotated, 5) : $rotated;
$stripProofs = $rotated;

// Quiz state for page 1 (question only — never the answer).
$quizPassed = waizCodeFlowQuizPassed($nonce);
$quizItem = waizCodeFlowCurrentQuizQuestion($nonce);
$quizClient = waizQuizClientPayload($quizItem);

// Code reveal happens only on the final step, after every gate has been passed.
$codeValue = '';
if ($step >= 7) {
    $revealedClaim = revealWaizCodeForCurrentSession($uid);
    $codeValue = $revealedClaim ? (string) ($revealedClaim['code_value'] ?? '') : '';
}

$stepLabels = [1 => 'Quiz', 2 => 'Verify', 3 => 'Proof', 4 => 'Cooldown', 5 => 'Warm-up', 6 => 'Safety'];

// Renders one watermarked, save-deterrent proof card.
$renderProof = static function (string $src, int $i) use ($e): void {
    ?>
    <figure class="proof">
        <img src="<?= $e($src) ?>" alt="Waiz earning proof <?= $i + 1 ?>" loading="lazy" draggable="false">
        <span class="proof-wm" aria-hidden="true">Learnify</span>
        <span class="proof-shield" aria-hidden="true"></span>
        <span class="proof-badge">Learnify</span>
    </figure>
    <?php
};
?>
<!doctype html>
<html lang="en">
<head>
<?php waizRenderBaseTag(); ?>
<?php waizRenderAssetRescueScript(); ?>
<?php waizRenderHeadAds('get_code', $user, 'after_head'); ?>
<?php waizRenderAdRuntimeConfig('get_code', $user); ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
    <meta name="robots" content="noindex, nofollow">
    <title>Waiz Get Code — Verification</title>
    <style>
        @font-face { font-family: Sakana; src: url('Sakana.ttf') format('truetype'); font-display: swap; }
        :root {
            --bg: #070D1B;
            --panel: rgba(15, 23, 42, .72);
            --panel-deep: rgba(2, 6, 23, .45);
            --line: rgba(148, 163, 184, .16);
            --text: #F1F5F9;
            --muted: #94A3B8;
            --cyan: #22D3EE;
            --blue: #3B82F6;
            --purple: #8B5CF6;
            --teal: #2DD4BF;
            --gold: #F59E0B;
            --gold-soft: #FCD34D;
            --ok: #34D399;
            --err: #FCA5A5;
        }
        *, *::before, *::after { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        html { scroll-behavior: smooth; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: "Segoe UI", system-ui, Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            -webkit-user-select: none;
            user-select: none;
            -webkit-touch-callout: none;
            overflow-x: hidden;
            overscroll-behavior-y: contain;
            -webkit-font-smoothing: antialiased;
        }
        button, a, [onclick] { touch-action: manipulation; }
        img { pointer-events: none; -webkit-user-drag: none; }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            z-index: -2;
            background:
                radial-gradient(820px 480px at 8% -4%, rgba(34, 211, 238, .14), transparent 60%),
                radial-gradient(720px 460px at 96% 4%, rgba(139, 92, 246, .14), transparent 60%),
                radial-gradient(900px 540px at 50% 110%, rgba(45, 212, 191, .10), transparent 60%),
                linear-gradient(180deg, #070D1B 0%, #0B1426 52%, #070D1B 100%);
        }
        body::after {
            content: "Learnify";
            position: fixed;
            right: -10vw;
            bottom: 10vh;
            z-index: -1;
            font-family: Sakana, "Segoe UI", sans-serif;
            font-size: clamp(70px, 16vw, 220px);
            color: rgba(96, 165, 250, .045);
            transform: rotate(-12deg);
            pointer-events: none;
        }
        img { -webkit-user-drag: none; }

        .shell { width: min(1140px, 100%); margin: 0 auto; padding: calc(var(--waiz-standalone-top-bay, 86px) + 10px) 16px 48px; }

        /* ---------- top header ---------- */
        .gc-header {
            position: sticky; top: 0; z-index: 50;
            display: flex; flex-direction: column; gap: 0;
            margin: -20px -16px 14px; padding: 12px 14px 10px;
            background: rgba(7,13,27,.92);
            border-bottom: 1px solid rgba(148,163,184,.1);
            backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
        }
        .gc-header-top {
            display: flex; align-items: center; gap: 10px;
        }
        .gc-back {
            flex: 0 0 auto; width: 34px; height: 34px; border-radius: 10px;
            display: grid; place-items: center; border: none;
            background: rgba(255,255,255,.08); color: #fff; cursor: pointer;
        }
        .gc-back:active { background: rgba(255,255,255,.14); }
        .gc-back svg { width: 18px; height: 18px; }
        .gc-title { flex: 1; font-family: Sakana, "Segoe UI", sans-serif; font-size: 16px; font-weight: 800; color: #fff; }
        .gc-pill {
            flex-shrink: 0; display: inline-flex; align-items: center; height: 28px; padding: 0 11px;
            border-radius: 8px; white-space: nowrap;
            background: rgba(245,158,11,.16); border: 1px solid rgba(245,158,11,.35);
            color: #FDE68A; font-size: 12px; font-weight: 900;
        }
        .gc-bar {
            display: grid; grid-template-columns: repeat(6, 1fr); gap: 4px;
            margin-top: 10px;
        }
        .gc-seg {
            height: 4px; border-radius: 99px; overflow: hidden;
            background: rgba(255,255,255,.1);
        }
        .gc-seg > i { display: block; height: 100%; width: 0; border-radius: inherit; }
        .gc-seg.done > i { width: 100%; background: linear-gradient(90deg, #22D3EE, #3B82F6); }
        .gc-seg.active > i { width: 55%; background: linear-gradient(90deg, #F59E0B, #FBBF24); }

        /* ---------- glass panels ---------- */
        .glass {
            background: var(--panel);
            border: 1px solid var(--line);
            border-radius: 24px;
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            box-shadow: 0 24px 70px rgba(2, 6, 23, .45);
        }
        .neon { border-color: rgba(34, 211, 238, .22); box-shadow: 0 0 0 1px rgba(34, 211, 238, .07), 0 0 44px rgba(34, 211, 238, .10), 0 24px 70px rgba(2, 6, 23, .45); }

        .hero { display: grid; grid-template-columns: minmax(0, 1fr) clamp(300px, 36vw, 420px); gap: 16px; align-items: start; }
        .hero-card { padding: clamp(18px, 3vw, 28px); }
        .eyebrow { color: var(--cyan); font-size: 11px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
        h1 { margin: 8px 0 10px; font-size: clamp(22px, 3.6vw, 38px); line-height: 1.12; }
        .grad {
            background: linear-gradient(95deg, var(--cyan), var(--blue) 55%, var(--purple));
            -webkit-background-clip: text; background-clip: text; color: transparent;
        }
        .lead { margin: 0 0 4px; color: #CBD5E1; font-size: 14px; line-height: 1.5; font-weight: 600; }
        .lead-sub { margin: 0; color: var(--muted); font-size: 12.5px; line-height: 1.5; }
        .micro { margin: 10px 0 0; color: #7E8AA6; font-size: 11.5px; line-height: 1.45; }
        .sec-title { margin: 24px 4px 12px; font-size: clamp(17px, 2.2vw, 22px); }

        /* ---------- buttons ---------- */
        .btn {
            position: relative;
            display: inline-flex; align-items: center; justify-content: center; gap: 7px;
            min-height: 46px; padding: 0 22px; border: 0; border-radius: 13px;
            font: 800 13px / 1.1 "Segoe UI", system-ui, sans-serif;
            color: #fff; text-decoration: none; cursor: pointer; white-space: nowrap;
            transition: transform .15s ease, box-shadow .2s ease, filter .2s ease;
        }
        .btn:active:not(:disabled) { transform: translateY(1px) scale(.99); }
        .btn-primary {
            background: linear-gradient(135deg, #06B6D4 0%, var(--blue) 58%, var(--purple) 115%);
            box-shadow: 0 10px 28px rgba(34, 211, 238, .22), inset 0 1px 0 rgba(255, 255, 255, .18);
        }
        .btn-primary:hover:not(:disabled) { box-shadow: 0 12px 34px rgba(34, 211, 238, .32), inset 0 1px 0 rgba(255, 255, 255, .22); }
        .btn-gold {
            background: linear-gradient(135deg, var(--gold), #FBBF24);
            color: #1F1303;
            box-shadow: 0 10px 28px rgba(245, 158, 11, .24), inset 0 1px 0 rgba(255, 255, 255, .3);
        }
        .btn-gold:hover { box-shadow: 0 12px 34px rgba(245, 158, 11, .36), inset 0 1px 0 rgba(255, 255, 255, .35); }
        .btn-ghost {
            background: rgba(255, 255, 255, .06);
            border: 1px solid rgba(148, 163, 184, .22);
            color: #E2E8F0;
        }
        .btn-warn {
            background: rgba(245, 158, 11, .12);
            border: 1px solid rgba(245, 158, 11, .4);
            color: var(--gold-soft);
        }
        .btn:disabled { opacity: .5; filter: grayscale(.55); box-shadow: none; cursor: not-allowed; }
        .btn-block { width: 100%; }
        .btn.is-loading::after {
            content: ""; width: 14px; height: 14px; flex: 0 0 auto;
            border: 2px solid rgba(255, 255, 255, .35); border-top-color: #fff;
            border-radius: 50%; animation: gcspin .7s linear infinite;
        }
        @keyframes gcspin { to { transform: rotate(360deg); } }
        .cta-row { display: flex; gap: 10px; flex-wrap: wrap; margin: 16px 0 4px; }

        /* ---------- quiz card ---------- */
        .quiz {
            margin-top: 16px; padding: 16px; border-radius: 14px;
            display: grid; gap: 12px;
            background: var(--panel-deep);
            border: 1px solid rgba(34, 211, 238, .18);
        }
        .quiz-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
        .chip {
            display: inline-flex; align-items: center; padding: 4px 10px; border-radius: 999px;
            background: rgba(34, 211, 238, .12); color: #67E8F9;
            font-size: 10px; font-weight: 900; text-transform: uppercase; letter-spacing: .05em;
        }
        .quiz-help { color: var(--muted); font-size: 11px; }
        .quiz-q { font-size: 15px; font-weight: 800; line-height: 1.4; }
        .choice-grid { display: grid; gap: 7px; }
        .choice {
            width: 100%; min-height: 42px; border-radius: 11px; padding: 10px 12px;
            border: 1px solid rgba(148, 163, 184, .2);
            background: rgba(15, 23, 42, .78); color: #E2E8F0;
            display: flex; align-items: center; gap: 10px; text-align: left;
            font: 600 13px/1.35 "Segoe UI", system-ui, sans-serif; cursor: pointer;
            transition: border-color .15s, background .15s;
        }
        .choice:hover { border-color: rgba(34, 211, 238, .4); }
        .choice.is-selected { border-color: rgba(34, 211, 238, .8); background: rgba(34, 211, 238, .1); color: #fff; }
        .choice-key {
            flex: 0 0 auto; width: 24px; height: 24px; border-radius: 7px;
            display: grid; place-items: center;
            background: rgba(59, 130, 246, .18); color: #BFDBFE; font-weight: 900; font-size: 11px;
        }
        .answer-input {
            width: 100%; min-height: 42px; border-radius: 11px; padding: 0 12px;
            border: 1px solid rgba(148, 163, 184, .24);
            background: rgba(15, 23, 42, .85); color: #fff;
            font: 600 14px "Segoe UI", system-ui, sans-serif; outline: none;
        }
        .answer-input:focus { border-color: rgba(34, 211, 238, .65); box-shadow: 0 0 0 3px rgba(34, 211, 238, .12); }
        .quiz-status { min-height: 17px; font-size: 12px; font-weight: 700; color: var(--muted); }
        .quiz-status.is-err { color: var(--err); }
        .quiz-status.is-ok { color: var(--ok); }
        .quiz-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .quiz-actions .btn { min-height: 42px; }
        .quiz-passed {
            display: flex; align-items: center; gap: 8px;
            padding: 11px 13px; border-radius: 11px;
            border: 1px solid rgba(52, 211, 153, .35); background: rgba(16, 185, 129, .1);
            color: var(--ok); font-weight: 800; font-size: 13px;
        }
        .hidden { display: none !important; }

        /* ---------- notices ---------- */
        .popup-note, .flow-note {
            display: none; margin-top: 12px; padding: 10px 13px; border-radius: 11px;
            font-size: 12px; font-weight: 700; line-height: 1.45;
        }
        .popup-note { border: 1px solid rgba(245, 158, 11, .4); background: rgba(245, 158, 11, .1); color: var(--gold-soft); }
        .flow-note { border: 1px solid rgba(252, 165, 165, .35); background: rgba(239, 68, 68, .1); color: var(--err); }
        .popup-note.show, .flow-note.show { display: block; }
        .back-confirm {
            position: fixed; inset: 0; z-index: 1000; display:none; align-items:flex-end; justify-content:center;
            background: rgba(2,6,23,.68); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
            padding: 16px;
        }
        .back-confirm.show { display:flex; }
        .back-sheet {
            width: min(420px, 100%); border-radius: 20px; padding: 18px;
            background: linear-gradient(180deg, rgba(15,23,42,.98), rgba(8,13,30,.98));
            border: 1px solid rgba(148,163,184,.18); box-shadow: 0 24px 70px rgba(0,0,0,.45);
        }
        .back-sheet h3 { margin:0 0 6px; font-size:18px; }
        .back-sheet p { margin:0; color:var(--muted); font-size:13px; line-height:1.5; }
        .back-actions { display:grid; grid-template-columns: 1fr 1fr; gap:9px; margin-top:16px; }

        /* ---------- proof images (watermarked + save deterrents) ---------- */
        .proof {
            position: relative; margin: 0; overflow: hidden;
            aspect-ratio: 3 / 4; border-radius: 16px;
            border: 1px solid rgba(34, 211, 238, .14);
            background: #0B1322;
            box-shadow: 0 14px 30px rgba(2, 6, 23, .4), 0 0 0 1px rgba(139, 92, 246, .06);
        }
        .proof img:first-child {
            width: 100%; height: 100%; object-fit: cover; display: block;
            pointer-events: none; filter: saturate(1.05) contrast(1.02);
        }
        .proof::before {
            content: ""; position: absolute; inset: 0; z-index: 1;
            background: linear-gradient(180deg, rgba(2, 6, 23, 0) 55%, rgba(2, 6, 23, .5));
        }
        /* diagonal repeating watermark */
        .proof-wm {
            position: absolute; inset: 0; z-index: 2;
            display: grid; place-items: center;
            transform: rotate(-18deg) scale(1.25);
            font-family: Sakana, "Segoe UI", sans-serif;
            font-size: clamp(17px, 2.4vw, 28px);
            color: rgba(255, 255, 255, .38);
            text-shadow: 0 2px 10px rgba(0, 0, 0, .7), 0 0 18px rgba(34, 211, 238, .5);
            pointer-events: none;
        }
        .proof-wm::before, .proof-wm::after {
            content: "Learnify"; position: absolute; font-size: .58em; opacity: .55;
        }
        .proof-wm::before { top: 9%; left: 4%; }
        .proof-wm::after { bottom: 9%; right: 4%; }
        /* transparent overlay that intercepts right-click / long-press saves */
        .proof-shield { position: absolute; inset: 0; z-index: 4; background: linear-gradient(180deg, rgba(2, 6, 23, .02), rgba(2, 6, 23, .04)); }
        .proof-badge {
            position: absolute; left: 10px; bottom: 10px; z-index: 5;
            display: inline-flex; align-items: center;
            padding: 6px 11px; border-radius: 999px;
            background: rgba(2, 6, 23, .74); border: 1px solid rgba(34, 211, 238, .25);
            color: #DBEAFE; font-size: 12px;
            font-family: Sakana, "Segoe UI", sans-serif;
            pointer-events: none;
        }

        .collage { padding: 14px; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .collage .proof:first-child { grid-column: span 2; }
        .collage .proof:nth-child(odd):not(:first-child) { transform: translateY(10px); }

        .gallery { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; padding-bottom: 16px; }
        .gallery .proof:nth-child(even) { transform: translateY(12px); }

        .strip {
            display: flex; gap: 12px; overflow-x: auto; padding: 4px 4px 14px;
            scroll-snap-type: x mandatory; scrollbar-width: thin; scrollbar-color: rgba(34, 211, 238, .4) transparent;
        }
        .strip .proof { flex: 0 0 clamp(160px, 24vw, 215px); scroll-snap-align: start; }

        /* ---------- CTA sections ---------- */
        .cta-band {
            margin-top: 26px; padding: 20px 24px; border-radius: 22px;
            display: flex; align-items: center; justify-content: space-between; gap: 16px;
            background: linear-gradient(135deg, rgba(16, 185, 129, .12), rgba(59, 130, 246, .1) 55%, rgba(139, 92, 246, .12));
            border: 1px solid rgba(45, 212, 191, .22);
        }
        .cta-band p { margin: 4px 0 0; color: #B6C2D9; font-size: 14px; line-height: 1.5; }
        .end-cta { margin-top: 30px; text-align: center; }
        .end-cta .btn { min-width: 230px; }

        .sticky-cta { position: fixed; left: 14px; right: 14px; bottom: 14px; z-index: 60; display: none; }
        .sticky-cta .btn { width: 100%; box-shadow: 0 18px 44px rgba(245, 158, 11, .4); }

        /* ---------- lower gates / solo cards ---------- */
        .gate { margin-top: min(38vh, 360px); padding: clamp(26px, 4.5vw, 40px); text-align: center; }
        .gate h3 { margin: 10px 0 8px; font-size: clamp(22px, 3vw, 30px); }
        .gate p { margin: 0 auto; max-width: 480px; color: var(--muted); font-size: 14px; line-height: 1.55; }
        .gate .btn { margin-top: 20px; min-width: min(320px, 100%); }

        .solo { max-width: 560px; margin: 4vh auto 0; padding: clamp(28px, 5vw, 42px); text-align: center; }
        .solo .lead { margin-top: 4px; }
        .solo .btn { margin-top: 18px; }
        .icon-ring {
            width: 86px; height: 86px; border-radius: 50%; margin: 0 auto 18px;
            display: grid; place-items: center;
            background: radial-gradient(circle at 32% 28%, rgba(34, 211, 238, .25), rgba(59, 130, 246, .1));
            border: 1px solid rgba(34, 211, 238, .38);
            box-shadow: 0 0 36px rgba(34, 211, 238, .25);
        }
        .icon-ring.gold {
            background: radial-gradient(circle at 32% 28%, rgba(245, 158, 11, .28), rgba(245, 158, 11, .08));
            border-color: rgba(245, 158, 11, .45);
            box-shadow: 0 0 36px rgba(245, 158, 11, .28);
        }
        .code-box {
            margin: 22px 0 6px; min-height: 96px; padding: 16px;
            display: flex; align-items: center; justify-content: center;
            border-radius: 20px;
            border: 1px dashed rgba(45, 212, 191, .5);
            background: rgba(16, 185, 129, .08);
            color: #5EEAD4;
            font: 900 clamp(38px, 9vw, 62px) Consolas, "Courier New", monospace;
            letter-spacing: .16em; text-indent: .16em;
            text-shadow: 0 0 24px rgba(45, 212, 191, .45);
            -webkit-user-select: all; user-select: all;
        }

        /* ---------- responsive ---------- */
        @media (max-width: 920px) {
            .hero { grid-template-columns: 1fr; }
            .collage { grid-template-columns: repeat(4, minmax(0, 1fr)); }
            .collage .proof:first-child { grid-column: span 2; }
            .gallery { grid-template-columns: repeat(3, minmax(0, 1fr)); }
            .cta-band { flex-direction: column; align-items: stretch; text-align: center; }
            .cta-band .btn { width: 100%; }
        }
        @media (max-width: 768px) {
            .hero { grid-template-columns: 1fr; }
        }
        @media (max-width: 540px) {
            .shell { padding: calc(var(--waiz-standalone-top-bay, 86px) + 10px) 10px 36px; }
            .gc-header { margin: 0 -10px 12px; padding: 10px 10px 8px; }
            .gc-title { font-size: 14px; }
            .hero-card { border-radius: 16px; padding: 16px 14px; }
            .cta-row { display: grid; grid-template-columns: 1fr; }
            .cta-row .btn { width: 100%; }
            .collage { padding: 10px; gap: 8px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .gallery { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
            .gallery .proof:nth-child(even) { transform: translateY(8px); }
            .quiz-actions { display: grid; grid-template-columns: 1fr; }
            .gate .btn, .end-cta .btn { width: 100%; min-width: 0; }
            .btn { min-height: 42px; font-size: 12px; padding: 0 18px; border-radius: 11px; }
            .quiz { padding: 14px; border-radius: 12px; }
            .quiz-q { font-size: 14px; }
            .choice { min-height: 38px; padding: 9px 10px; font-size: 12px; border-radius: 10px; }
            .choice-key { width: 22px; height: 22px; font-size: 10px; border-radius: 6px; }
        }
        @media print { body { display: none; } }
    </style>
<link rel="stylesheet" href="assets/css/cosmos.css?v=<?= $e((string) (@filemtime(__DIR__ . '/assets/css/cosmos.css') ?: time())) ?>">
<?php waizRenderHeadAds('get_code', $user, 'before_head'); ?>
</head>
<body>
<?php include __DIR__ . '/includes/background.php'; ?>
<?php waizRenderStandaloneMiniAppChrome(); ?>
    <main class="shell">
        <header class="gc-header">
            <div class="gc-header-top">
                <button type="button" class="gc-back" onclick="waizAskBack()" aria-label="Back">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
                </button>
                <div class="gc-title">Get Code</div>
                <div class="gc-pill"><?= $step >= 7 ? '&#10003; Done' : 'Page ' . $step . ' / 6' ?></div>
            </div>
            <div class="gc-bar" aria-label="Page progress">
                <?php for ($i = 1; $i <= 6; $i++): ?>
                    <div class="gc-seg <?= $step >= 7 || $step > $i ? 'done' : ($step === $i ? 'active' : '') ?>"><i></i></div>
                <?php endfor; ?>
            </div>
        </header>

        <?php if ($step === 1): ?>
        <!-- ============================ PAGE 1: QUIZ ============================ -->
        <section class="hero">
            <article class="glass hero-card">
                <span class="eyebrow">Waiz Verification &middot; Page 1 ng 6</span>
                <h1>Unlock your <span class="grad">Waiz Code</span></h1>
                <p class="lead">Kumpletuhin muna ang quick verification para makuha ang Waiz Code mo.</p>
                <p class="lead-sub">Complete the quick verification to unlock your Waiz Code.</p>

                <div class="cta-row">
                    <a class="btn btn-gold" href="<?= $e($earnUrl) ?>" target="_blank" rel="noopener">Earn Now</a>
                    <button class="btn btn-ghost" type="button" onclick="scrollToProof()">View Proof</button>
                </div>

                <div class="quiz neon" id="quizCard" data-passed="<?= $quizPassed ? '1' : '0' ?>">
                    <div class="quiz-top">
                        <span class="chip" id="quizCategory"><?= $e($quizClient['category']) ?></span>
                        <span class="quiz-help">Sagutin ang tanong para magpatuloy.</span>
                    </div>
                    <div class="quiz-q" id="quizQuestion"><?= $e($quizClient['question']) ?></div>
                    <div id="quizArea">
                        <?php if ($quizPassed): ?>
                            <div class="quiz-passed">&#10004; Tama! Pwede ka nang magpatuloy.</div>
                        <?php elseif ($quizClient['type'] === 'multiple_choice' && $quizClient['choices']): ?>
                            <div class="choice-grid">
                                <?php foreach ($quizClient['choices'] as $letter => $text): ?>
                                    <button class="choice" type="button" data-choice="<?= $e((string) $letter) ?>">
                                        <span class="choice-key"><?= $e((string) $letter) ?></span>
                                        <span><?= $e((string) $text) ?></span>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <input class="answer-input" id="answerInput" type="text" autocomplete="off" placeholder="I-type ang sagot mo dito">
                        <?php endif; ?>
                    </div>
                    <div class="quiz-status" id="quizStatus" aria-live="polite"><?= $quizPassed ? '' : 'Isang tanong lang. Kaya mo yan!' ?></div>
                    <div class="quiz-actions">
                        <button class="btn btn-primary <?= $quizPassed ? 'hidden' : '' ?>" id="answerBtn" type="button">Answer</button>
                        <button class="btn btn-warn hidden" id="answerAgainBtn" type="button">Answer Again</button>
                    </div>
                </div>

                <div class="flow-note" id="flowNote"></div>
                <div class="popup-note" id="popupNote">May na-block na pop-up. I-allow ang pop-ups para sa page na ito, tapos ituloy lang ang button.</div>

                <div class="cta-row">
                    <button class="btn btn-primary btn-block" id="continueBtn" type="button" <?= $quizPassed ? '' : 'disabled' ?>>Click Here to Continue</button>
                </div>
                <p class="micro">Ma-e-enable ang continue button kapag tama na ang sagot mo. Pagkatapos, dadalhin ka sa Page 2.</p>
            </article>

            <aside class="glass neon collage" aria-label="Waiz earning proof collage">
                <?php foreach ($heroProofs as $i => $src) { $renderProof($src, $i); } ?>
            </aside>
        </section>

        <?php elseif ($step === 2): ?>
        <!-- ============================ PAGE 2: VERIFY ============================ -->
        <section class="hero">
            <article class="glass hero-card">
                <span class="eyebrow">Waiz Verification &middot; Page 2 ng 6</span>
                <h1>Verification <span class="grad">Step 2</span></h1>
                <p class="lead">Konting hakbang na lang bago makuha ang code.</p>
                <p class="lead-sub">Tap &ldquo;Click to Verify&rdquo;, wait for the short countdown, then follow the continue buttons.</p>

                <div class="cta-row">
                    <a class="btn btn-gold" href="<?= $e($earnUrl) ?>" target="_blank" rel="noopener">Earn Now</a>
                    <button class="btn btn-ghost" type="button" onclick="scrollToProof()">View Proof</button>
                </div>

                <div class="flow-note" id="flowNote"></div>
                <div class="popup-note" id="popupNote">May na-block na pop-up. I-allow ang pop-ups para sa page na ito, tapos ituloy lang ang button.</div>

                <div class="cta-row">
                    <button class="btn btn-primary btn-block" id="verifyBtn" type="button">Click to Verify</button>
                </div>
                <p class="micro" id="verifyHint">I-tap ang button sa taas para simulan ang short verification countdown.</p>
            </article>

            <aside class="glass neon collage" aria-label="Waiz earning proof collage">
                <?php foreach ($heroProofs as $i => $src) { $renderProof($src, $i); } ?>
            </aside>
        </section>

        <?php elseif ($step === 3): ?>
        <!-- ============================ PAGE 3: PROOF CHECK ============================ -->
        <article class="glass hero-card">
            <span class="eyebrow">Waiz Verification &middot; Page 3 ng 6</span>
            <h1>Huling <span class="grad">Proof Check</span></h1>
            <p class="lead">Malapit na! Tapusin ang huling hakbang para ma-unlock ang code.</p>
            <p class="lead-sub">Almost there &mdash; finish this final proof check to unlock your Waiz Code.</p>

            <div class="cta-row">
                <a class="btn btn-gold" href="<?= $e($earnUrl) ?>" target="_blank" rel="noopener">Earn Now</a>
            </div>

            <div class="flow-note" id="flowNote"></div>
            <div class="popup-note" id="popupNote">May na-block na pop-up. I-allow ang pop-ups para sa page na ito, tapos ituloy lang ang button.</div>

            <div class="cta-row">
                <button class="btn btn-primary btn-block" id="step3ContinueBtn" type="button">Continue</button>
            </div>
            <p class="micro">Pagkatapos mong mag-click, dadalhin ka pababa sa final button.</p>
        </article>

        <h2 class="sec-title">Fresh proof from Learnify users</h2>
        <section class="strip" aria-label="Waiz earning proof strip">
            <?php foreach ($stripProofs as $i => $src) { $renderProof($src, $i); } ?>
        </section>

        <?php elseif ($step === 4): ?>
        <!-- ============================ PAGE 4: COOLDOWN ============================ -->
        <article class="glass neon solo">
            <div class="icon-ring" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="38" height="38" fill="none" stroke="#67E8F9" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4" y="10.5" width="16" height="9.5" rx="2.4"/>
                    <path d="M8 10.5V7.8a4 4 0 0 1 8 0v2.7"/>
                    <circle cx="12" cy="15.3" r="1.3" fill="#67E8F9"/>
                </svg>
            </div>
            <span class="eyebrow">Cooldown &middot; Page 4 ng 6</span>
            <h1>Your code is <span class="grad">almost ready</span></h1>
            <p class="lead">Maghintay ng 5 segundo habang ini-secure namin ang code mo. Sandali na lang.</p>

            <div class="flow-note" id="flowNote"></div>

            <button class="btn btn-primary btn-block" id="finalGetBtn" type="button" disabled>Continue in 5s...</button>
            <a class="btn btn-ghost btn-block" href="<?= $e($earnUrl) ?>" target="_blank" rel="noopener">Earn Now</a>
            <p class="micro">I-click ang Continue pagkatapos ng countdown para sa huling hakbang.</p>
        </article>

        <?php elseif ($step === 5): ?>
        <!-- ============================ PAGE 5: BRAIN WARM-UP ============================ -->
        <article class="glass neon solo">
            <div class="icon-ring gold" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="38" height="38" fill="none" stroke="#FCD34D" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 18h6"/><path d="M10 22h4"/>
                    <path d="M12 2a7 7 0 0 0-4 12.7c.6.5 1 1.2 1 2v.3h6v-.3c0-.8.4-1.5 1-2A7 7 0 0 0 12 2z"/>
                </svg>
            </div>
            <span class="eyebrow">Brain Warm-up &middot; Page 5 ng 6</span>
            <h1>Quick <span class="grad">brain boost</span></h1>
            <p class="lead"><strong><?= $e($warmupTip['t']) ?>.</strong> <?= $e($warmupTip['b']) ?></p>
            <p class="lead-sub">Isa pang hakbang na lang &mdash; basahin ito habang inihahanda ang code mo.</p>

            <div class="flow-note" id="flowNote"></div>

            <button class="btn btn-primary btn-block" id="warmupContinueBtn" type="button">Continue to safety check</button>
            <a class="btn btn-ghost btn-block" href="<?= $e($earnUrl) ?>" target="_blank" rel="noopener">Earn Now</a>
            <p class="micro">I-click ang Continue para sa final safety check bago lumabas ang code.</p>
        </article>

        <?php elseif ($step === 6): ?>
        <!-- ============================ PAGE 6: SAFETY CHECK ============================ -->
        <article class="glass neon solo">
            <div class="icon-ring" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="38" height="38" fill="none" stroke="#67E8F9" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 2.5l7.5 3v5.4c0 4.2-3 8-7.5 9.6-4.5-1.6-7.5-5.4-7.5-9.6V5.5L12 2.5z"/>
                    <path d="M8.7 12.1l2.1 2.1 4.6-4.7"/>
                </svg>
            </div>
            <span class="eyebrow">Safety Check &middot; Page 6 ng 6</span>
            <h1>Final <span class="grad">code check</span></h1>
            <p class="lead">Keep this code private. Copy it only inside your Waiz account and never send it to anyone else.</p>
            <p class="lead-sub">Huwag i-share ang code. Para lang ito sa account mo at valid for a short time.</p>

            <div class="flow-note" id="flowNote"></div>

            <button class="btn btn-primary btn-block" id="safetyContinueBtn" type="button">Reveal my Waiz Code</button>
            <a class="btn btn-ghost btn-block" href="<?= $e($earnUrl) ?>" target="_blank" rel="noopener">Earn Now</a>
            <p class="micro">Last tap. Pagkatapos nito, lalabas na ang code mo.</p>
        </article>

        <?php else: ?>
        <!-- ============================ PAGE 7: CODE REVEAL ============================ -->
        <article class="glass neon solo">
            <?php if ($codeValue !== ''): ?>
                <div class="icon-ring gold" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="38" height="38" fill="none" stroke="#FCD34D" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="9.2"/>
                        <path d="M8 12.4l2.6 2.6L16 9.6"/>
                    </svg>
                </div>
                <span class="eyebrow">Code Ready</span>
                <h1>Your Waiz Code <span class="grad">is ready.</span></h1>
                <p class="lead">Copy your code and paste it inside Learnify.</p>
                <p class="lead-sub">I-copy ang code at i-paste sa Waiz Get Code box sa app.</p>

                <div class="code-box" id="waizCode"><?= $e($codeValue) ?></div>

                <button class="btn btn-primary btn-block" id="copyBtn" type="button">Copy Code</button>
                <a class="btn btn-ghost btn-block" href="<?= $e($returnUrl) ?>" data-ad="1">Go Back to Learnify Page</a>
                <p class="micro">Valid for 30 minutes. Huwag i-share ang code mo kahit kanino.</p>
            <?php else: ?>
                <span class="eyebrow">Session Expired</span>
                <h1>Code <span class="grad">unavailable</span></h1>
                <p class="lead">Nag-expire na ang Get Code session mo. Magsimula ulit mula sa Waiz app.</p>
                <a class="btn btn-primary btn-block" href="<?= $e($returnUrl) ?>" data-ad="1">Go Back to Learnify Page</a>
            <?php endif; ?>
        </article>
        <?php endif; ?>

        <?php if ($step <= 3): ?>
            <section class="glass cta-band">
                <div>
                    <span class="eyebrow">WaizEarnify</span>
                    <p>Habang nagve-verify ka, pwede ka ring kumita sa aming partner earning games. Legit at may proof.</p>
                </div>
                <a class="btn btn-gold" href="<?= $e($earnUrl) ?>" target="_blank" rel="noopener">Earn Now</a>
            </section>

            <h2 class="sec-title" id="gallery">Real earning &amp; withdrawal proof</h2>
            <section class="gallery" aria-label="Waiz earning proof gallery">
                <?php foreach ($galleryProofs as $i => $src) { $renderProof($src, $i); } ?>
            </section>

            <?php if ($step === 2): ?>
                <section class="glass neon gate" id="lowerGate">
                    <span class="eyebrow">Halos tapos na</span>
                    <h3>Continue to Page 3</h3>
                    <p id="lowerGateHint">Tapusin muna ang &ldquo;Click to Verify&rdquo; button sa taas para ma-enable ang continue na ito.</p>
                    <button class="btn btn-primary" id="lowerContinueBtn" type="button" disabled>Continue</button>
                </section>
            <?php elseif ($step === 3): ?>
                <section class="glass neon gate" id="finalGate">
                    <span class="eyebrow">Final na!</span>
                    <h3>Get Waiz Code Now</h3>
                    <p id="finalGateHint">I-click muna ang &ldquo;Continue&rdquo; button sa taas para ma-enable ito.</p>
                    <button class="btn btn-primary" id="getNowBtn" type="button" disabled>Get Waiz Code Now</button>
                </section>
            <?php endif; ?>

            <section class="end-cta">
                <a class="btn btn-gold" href="<?= $e($earnUrl) ?>" target="_blank" rel="noopener">Earn Now</a>
            </section>
        <?php endif; ?>
    </main>

    <div class="back-confirm" id="waizBackConfirm" role="dialog" aria-modal="true" aria-labelledby="waizBackTitle" onclick="if(event.target===this)waizCloseBackConfirm()">
        <div class="back-sheet">
            <h3 id="waizBackTitle">Go back?</h3>
            <p>Your verification is not finished yet. Do you want to return to the page you came from?</p>
            <div class="back-actions">
                <button type="button" class="btn btn-ghost" onclick="waizCloseBackConfirm()">No</button>
                <button type="button" class="btn btn-gold" onclick="waizConfirmBack()">Yes</button>
            </div>
        </div>
    </div>

    <script>
    (() => {
        'use strict';

        history.replaceState({ gcHome: true }, '');
        window.addEventListener('popstate', function () { window.location.replace('index.php'); });

        const CFG = {
            step: <?= (int) $step ?>,
            endpoint: <?= json_encode('get_code.php?access=' . rawurlencode($nonce)) ?>,
            adFree: <?= userIsAdFree($user) ? 'true' : 'false' ?>
        };

        const $ = (id) => document.getElementById(id);
        const flowNote = $('flowNote');
        const backConfirm = $('waizBackConfirm');

        window.waizAskBack = function () {
            if (backConfirm) backConfirm.classList.add('show');
        };
        window.waizCloseBackConfirm = function () {
            if (backConfirm) backConfirm.classList.remove('show');
        };
        window.waizConfirmBack = function () {
            if (backConfirm) backConfirm.classList.remove('show');
            window.location.replace(<?= json_encode($returnUrl) ?>);
        };
        document.addEventListener('keydown', (ev) => {
            if (ev.key === 'Escape') window.waizCloseBackConfirm();
        });
        window.scrollToProof = function () {
            const target = document.getElementById('gallery') || document.querySelector('.gallery') || document.querySelector('.collage');
            if (!target) return;
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        };

        // ------------------------------------------------------------------
        // Shared helpers
        // ------------------------------------------------------------------

        // Sponsor direct-link ads are now controlled by the dashboard Ads
        // Manager. When disabled, this remains a harmless no-op so the step
        // flow advances normally.
        function openSponsorAd() {
            if (typeof window.waizOpenDirectAd === 'function') {
                window.waizOpenDirectAd('get_code');
            }
            return true;
        }

        function runSponsorStep(times, done) {
            openSponsorAd();
            const delay = Math.max(1, Number(times || 1)) * 700;
            setTimeout(() => {
                if (typeof done === 'function') done(true);
            }, delay);
        }

        let miniRewardAdBusy = false;
        function waitForRewardAd(timeoutMs) {
            const started = Date.now();
            return new Promise((resolve) => {
                const check = () => {
                    const helperReady = !!(window.WaizAds && typeof window.WaizAds.showRewarded === 'function');
                    if (helperReady) {
                        resolve(true);
                        return;
                    }
                    if (Date.now() - started >= timeoutMs) {
                        resolve(false);
                        return;
                    }
                    setTimeout(check, 150);
                };
                check();
            });
        }
        async function showMiniAppStepAd(placement) {
            if (miniRewardAdBusy) return { filled: false, busy: true };
            miniRewardAdBusy = true;
            try {
                const ready = await waitForRewardAd(5000);
                if (!ready) return { filled: false, sdk_unavailable: true };
                const result = await window.WaizAds.showRewarded({
                    placement: placement || ('get_code_step_' + CFG.step),
                    requestVar: placement || ('get_code_step_' + CFG.step),
                    force: true
                });
                // One tap must produce at most one creative. A close/no-fill is
                // terminal; the funnel continues without stacking a popup retry.
                return result;
            } catch (_) {
                // No fill / closed early: continue the flow so the mini app never stalls.
                return { filled: false, error: true };
            } finally {
                miniRewardAdBusy = false;
            }
        }

        // Return links with data-ad open the sponsor ad alongside normal navigation.
        document.querySelectorAll('a[data-ad]').forEach((a) => {
            a.addEventListener('click', (ev) => {
                const href = String(a.getAttribute('href') || '');
                if (href.charAt(0) === '#') {
                    ev.preventDefault();
                    window.scrollToProof();
                    return;
                }
                openSponsorAd();
            });
        });

        function setLoading(btn, on, label) {
            if (!btn) return;
            if (on) {
                btn.dataset.label = btn.textContent;
                if (label) btn.textContent = label;
                btn.classList.add('is-loading');
                btn.disabled = true;
            } else {
                btn.classList.remove('is-loading');
                if (btn.dataset.label) btn.textContent = btn.dataset.label;
                btn.disabled = false;
            }
        }

        function showFlowError(msg) {
            if (!flowNote) return;
            flowNote.textContent = msg || 'May problema. Subukan ulit.';
            flowNote.classList.add('show');
        }

        async function post(action, data) {
            const body = new FormData();
            body.append('action', action);
            Object.entries(data || {}).forEach(([k, v]) => body.append(k, v));
            const res = await fetch(CFG.endpoint, { method: 'POST', body, credentials: 'same-origin' });
            return res.json();
        }

        // Every next-page button comes through here. Invoke Monetag directly
        // from the user's click, wait for the ad attempt, then ask the server
        // to advance. The server re-checks every requirement, so a forged call
        // can never skip ahead.
        async function advance(fromStep, btn) {
            setLoading(btn, true, 'Loading...');
            try {
                await showMiniAppStepAd('get_code_step_' + fromStep);
                const res = await post('advance', { from: fromStep });
                if (res && res.ok && res.next_url) {
                    window.location.href = res.next_url;
                    return;
                }
                setLoading(btn, false);
                showFlowError(res && res.msg);
            } catch (_) {
                setLoading(btn, false);
                showFlowError('Network error. Subukan ulit.');
            }
        }

        function countdown(btn, seconds, format, done) {
            let left = seconds;
            btn.disabled = true;
            btn.textContent = format(left);
            const timer = setInterval(() => {
                left -= 1;
                if (left <= 0) {
                    clearInterval(timer);
                    done();
                    return;
                }
                btn.textContent = format(left);
            }, 1000);
        }

        // ------------------------------------------------------------------
        // Image protection (deterrents — screenshots cannot be fully blocked)
        // ------------------------------------------------------------------
        document.addEventListener('contextmenu', (e) => e.preventDefault());
        document.addEventListener('dragstart', (e) => {
            if (e.target && e.target.tagName === 'IMG') e.preventDefault();
        });
        document.addEventListener('keydown', (e) => {
            const key = (e.key || '').toLowerCase();
            if (key === 'printscreen' || (e.ctrlKey && ['s', 'u', 'p'].includes(key))) e.preventDefault();
        });

        // ------------------------------------------------------------------
        // Page 1 — quiz (answers checked server-side only)
        // ------------------------------------------------------------------
        if (CFG.step === 1) {
            const quizCard = $('quizCard');
            const quizArea = $('quizArea');
            const quizStatus = $('quizStatus');
            const quizCategory = $('quizCategory');
            const quizQuestion = $('quizQuestion');
            const answerBtn = $('answerBtn');
            const answerAgainBtn = $('answerAgainBtn');
            const continueBtn = $('continueBtn');
            let selectedChoice = '';

            const setStatus = (msg, cls) => {
                quizStatus.textContent = msg;
                quizStatus.classList.remove('is-ok', 'is-err');
                if (cls) quizStatus.classList.add(cls);
            };

            const currentAnswer = () => {
                const input = $('answerInput');
                return input ? input.value : selectedChoice;
            };

            const bindChoices = () => {
                quizArea.querySelectorAll('.choice').forEach((choice) => {
                    choice.addEventListener('click', () => {
                        quizArea.querySelectorAll('.choice').forEach((c) => c.classList.remove('is-selected'));
                        choice.classList.add('is-selected');
                        selectedChoice = choice.dataset.choice || '';
                    });
                });
                const input = $('answerInput');
                if (input) {
                    input.addEventListener('keydown', (e) => {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            if (!answerBtn.classList.contains('hidden') && !answerBtn.disabled) answerBtn.click();
                        }
                    });
                }
            };

            const escapeHtml = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
            })[c]);

            const renderQuestion = (q) => {
                selectedChoice = '';
                quizCategory.textContent = q.category || 'Quick Check';
                quizQuestion.textContent = q.question || '';
                const choices = q.choices && typeof q.choices === 'object' ? q.choices : {};
                const keys = Object.keys(choices);
                if (q.type === 'multiple_choice' && keys.length) {
                    quizArea.innerHTML = '<div class="choice-grid">' + keys.map((k) =>
                        '<button class="choice" type="button" data-choice="' + escapeHtml(k) + '">' +
                        '<span class="choice-key">' + escapeHtml(k) + '</span><span>' + escapeHtml(choices[k]) + '</span></button>'
                    ).join('') + '</div>';
                } else {
                    quizArea.innerHTML = '<input class="answer-input" id="answerInput" type="text" autocomplete="off" placeholder="I-type ang sagot mo dito">';
                }
                bindChoices();
                setStatus('Bagong tanong! Sagutan para magpatuloy.', '');
                answerAgainBtn.classList.add('hidden');
                answerBtn.classList.remove('hidden');
            };

            answerBtn.addEventListener('click', async () => {
                const answer = String(currentAnswer() || '').trim();
                if (!answer) {
                    setStatus($('answerInput') ? 'I-type muna ang sagot mo.' : 'Pumili muna ng sagot.', 'is-err');
                    return;
                }
                openSponsorAd();
                setLoading(answerBtn, true, 'Checking...');
                try {
                    const res = await post('quiz_answer', { answer });
                    setLoading(answerBtn, false);
                    if (res && res.ok && res.correct) {
                        setStatus('Tama! Pwede ka nang magpatuloy.', 'is-ok');
                        quizArea.innerHTML = '<div class="quiz-passed">&#10004; Tama! Pwede ka nang magpatuloy.</div>';
                        answerBtn.classList.add('hidden');
                        answerAgainBtn.classList.add('hidden');
                        continueBtn.disabled = false;
                        continueBtn.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    } else {
                        setStatus((res && res.msg) || 'Mali ang sagot. Subukan ulit.', 'is-err');
                        answerBtn.classList.add('hidden');
                        answerAgainBtn.classList.remove('hidden');
                    }
                } catch (_) {
                    setLoading(answerBtn, false);
                    setStatus('Network error. Subukan ulit.', 'is-err');
                }
            });

            // Wrong answer loop: 1 ad, then a fresh server-picked question.
            answerAgainBtn.addEventListener('click', () => {
                setLoading(answerAgainBtn, true, 'Loading...');
                runSponsorStep(1, async () => {
                    try {
                        const res = await post('quiz_new', {});
                        setLoading(answerAgainBtn, false);
                        if (res && res.ok && res.question) renderQuestion(res.question);
                    } catch (_) {
                        setLoading(answerAgainBtn, false);
                        setStatus('Network error. Subukan ulit.', 'is-err');
                    }
                });
            });

            // Correct-answer Continue: Monetag, then server-side advance.
            continueBtn.addEventListener('click', () => {
                if (continueBtn.disabled) return;
                advance(1, continueBtn);
            });

            bindChoices();
            if (quizCard.dataset.passed === '1') continueBtn.disabled = false;
        }

        // ------------------------------------------------------------------
        // Page 2 — verify countdown + lower continue
        // ------------------------------------------------------------------
        if (CFG.step === 2) {
            const verifyBtn = $('verifyBtn');
            const verifyHint = $('verifyHint');
            const lowerContinueBtn = $('lowerContinueBtn');
            const lowerGateHint = $('lowerGateHint');
            let phase = 'verify';

            verifyBtn.addEventListener('click', () => {
                if (verifyBtn.disabled) return;
                if (phase === 'verify') {
                    phase = 'waiting';
                    runSponsorStep(1);
                    countdown(verifyBtn, 5, (s) => 'Please wait ' + s + 's...', () => {
                        verifyBtn.textContent = 'Continue';
                        verifyBtn.disabled = false;
                        phase = 'continue';
                        if (verifyHint) verifyHint.textContent = 'I-click ang Continue — dadalhin ka sa susunod na section sa baba.';
                    });
                } else if (phase === 'continue') {
                    phase = 'done';
                    verifyBtn.disabled = true;
                    verifyBtn.textContent = 'Continue below ↓';
                    runSponsorStep(1, () => {
                        const gate = $('lowerGate');
                        if (gate) gate.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        lowerContinueBtn.disabled = false;
                        if (lowerGateHint) lowerGateHint.textContent = 'Ready na! I-click ang Continue para pumunta sa Page 3.';
                    });
                }
            });

            lowerContinueBtn.addEventListener('click', () => {
                if (lowerContinueBtn.disabled) return;
                advance(2, lowerContinueBtn);
            });
        }

        // ------------------------------------------------------------------
        // Page 3 — continue + final Get Waiz Code Now (no ad on final)
        // ------------------------------------------------------------------
        if (CFG.step === 3) {
            const step3ContinueBtn = $('step3ContinueBtn');
            const getNowBtn = $('getNowBtn');
            const finalGateHint = $('finalGateHint');

            step3ContinueBtn.addEventListener('click', () => {
                if (step3ContinueBtn.disabled) return;
                step3ContinueBtn.disabled = true;
                step3ContinueBtn.textContent = 'Scroll down ↓';
                runSponsorStep(1, () => {
                    const gate = $('finalGate');
                    if (gate) gate.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    getNowBtn.disabled = false;
                    if (finalGateHint) finalGateHint.textContent = 'Ready na! I-click para pumunta sa unlock page.';
                });
            });

            getNowBtn.addEventListener('click', () => {
                if (getNowBtn.disabled) return;
                advance(3, getNowBtn);
            });
        }

        // ------------------------------------------------------------------
        // Page 4 — 5 second cooldown (also enforced server-side)
        // ------------------------------------------------------------------
        if (CFG.step === 4) {
            const finalGetBtn = $('finalGetBtn');
            countdown(finalGetBtn, 5, (s) => 'Continue in ' + s + 's...', () => {
                finalGetBtn.textContent = 'Continue';
                finalGetBtn.disabled = false;
            });
            finalGetBtn.addEventListener('click', () => {
                if (finalGetBtn.disabled) return;
                advance(4, finalGetBtn);
            });
        }

        // ------------------------------------------------------------------
        // Page 5 — Brain Warm-up bonus page (one quick read, then safety check)
        // ------------------------------------------------------------------
        if (CFG.step === 5) {
            const warmupContinueBtn = $('warmupContinueBtn');
            if (warmupContinueBtn) {
                warmupContinueBtn.addEventListener('click', () => {
                    if (warmupContinueBtn.disabled) return;
                    advance(5, warmupContinueBtn);
                });
            }
        }

        // ------------------------------------------------------------------
        // Page 6 — final safety check before code reveal
        // ------------------------------------------------------------------
        if (CFG.step === 6) {
            const safetyContinueBtn = $('safetyContinueBtn');
            if (safetyContinueBtn) {
                safetyContinueBtn.addEventListener('click', () => {
                    if (safetyContinueBtn.disabled) return;
                    advance(6, safetyContinueBtn);
                });
            }
        }

        // ------------------------------------------------------------------
        // Page 7 — code reveal + copy + handoff back to Learnify
        // ------------------------------------------------------------------
        if (CFG.step === 7) {
            const codeEl = $('waizCode');
            const copyBtn = $('copyBtn');
            const code = codeEl ? (codeEl.textContent || '').trim() : '';

            // Hand the code to index.php so the Get Code modal autofills.
            if (code) {
                try {
                    localStorage.setItem('waiz_pending_code', JSON.stringify({
                        code,
                        expires_at: Date.now() + 30 * 60 * 1000
                    }));
                } catch (_) {}
            }

            if (copyBtn && code) {
                copyBtn.addEventListener('click', async () => {
                    openSponsorAd();
                    let copied = false;
                    try {
                        await navigator.clipboard.writeText(code);
                        copied = true;
                    } catch (_) {
                        // Fallback for browsers without the async clipboard API.
                        const tmp = document.createElement('textarea');
                        tmp.value = code;
                        tmp.style.position = 'fixed';
                        tmp.style.opacity = '0';
                        document.body.appendChild(tmp);
                        tmp.select();
                        try { copied = document.execCommand('copy'); } catch (_) {}
                        tmp.remove();
                    }
                    copyBtn.textContent = copied ? 'Copied!' : 'Press & hold the code to copy';
                    if (copied) {
                        setTimeout(() => { copyBtn.textContent = 'Copy Code'; }, 2400);
                    }
                });
            }
        }
    })();
    </script>
<?php waizRenderDirectAdScript('get_code', $user); ?>
<!-- Ad blocker / ad-filtering DNS / Brave detector (shared) -->
<script>window.__waizAdGuard=<?= json_encode(waizSharedAdGuardClientConfig(),JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<script src="../shared/adblock-guard.php?js=1" async></script>
<script src="assets/js/waiz-sfx.js?v=<?= urlencode((string) (@filemtime(__DIR__ . '/assets/js/waiz-sfx.js') ?: time())) ?>"></script>
<script src="assets/js/waiz-textpass.js?v=<?= urlencode((string) (@filemtime(__DIR__ . '/assets/js/waiz-textpass.js') ?: time())) ?>" defer></script>
<script src="assets/js/cosmos.js?v=<?= $e((string) (@filemtime(__DIR__ . '/assets/js/cosmos.js') ?: time())) ?>" defer></script>
<?php include __DIR__ . '/protected/exam_popup.php'; ?>
<?php /* Easy Ticket widget intentionally NOT rendered here. The ticket only
         affects quizStartSession(); the Get Code funnel starts no quiz, so the
         pill was pure decoration competing with the funnel's own controls. */ ?>
<?php waizRenderStandaloneExtras($user); ?>
<script src="assets/js/waiz-peso-format.js?v=<?= (int) (@filemtime(__DIR__ . '/assets/js/waiz-peso-format.js') ?: time()) ?>" data-currency-symbol="<?= $e((string) (waizUserRegionInfo($uid)['symbol'] ?? '₱')) ?>"></script>
</body>
</html>

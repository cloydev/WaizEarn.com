<?php
/*
 * Get BrainPass — short multi-step funnel that grants +1 BrainPass on completion.
 * Mirrors the Get Code flow + ad flow. Steps (server-gated in the PHP session):
 *   1 Quiz warm-up -> 2 Brain Warm-up -> 3 Verify -> 4 Cooldown -> 5 Focus Boost
 *   -> 6 Claim (+1 BrainPass, max 25).
 * Quiz answers are validated server-side and never sent to the browser.
 */
date_default_timezone_set('Asia/Manila');
ini_set('default_charset', 'UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

require_once __DIR__ . '/functions.php';

$isAjax = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']);

// Sign in from a top-level POST carrying Telegram initData (boot form).
if (function_exists('waizDemoAuthIfLocal')) waizDemoAuthIfLocal();
waizMiniAppAuthFromRequest();

$uid  = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$user = $uid > 0 ? getUserById($uid) : null;
if (!$user || ($user['status'] ?? '') === 'suspended') {
    if ($isAjax) { header('Content-Type: application/json'); echo json_encode(['ok' => false, 'msg' => 'Please login first.']); exit; }
    // Telegram Mini App: restore the session from the Telegram identity and reload
    // before falling back to the login screen (one-shot tgboot guard avoids loops).
    if (!$user && ($_GET['tgboot'] ?? '') !== '1') {
        $reloadParams = $_GET;
        $reloadParams['tgboot'] = '1';
        waizRenderTelegramAuthBootPage('get_brainpass.php?' . http_build_query($reloadParams), 'index.php?web=1', 'Get BrainPass');
    }
    header('Location: index.php');
    exit;
}

// ---------------------------------------------------------------------------
// AJAX endpoint (same file). Validates the quiz + advances steps server-side.
// ---------------------------------------------------------------------------
if ($isAjax) {
    header('Content-Type: application/json; charset=UTF-8');
    $respond = static function (array $p): void { echo json_encode($p, JSON_UNESCAPED_UNICODE); exit; };
    $action = (string) $_POST['action'];

    if ($action === 'quiz_answer') {
        $correct = bpFlowSubmitAnswer((string) ($_POST['answer'] ?? ''));
        $respond(['ok' => true, 'correct' => $correct, 'msg' => $correct ? 'Correct! You can continue.' : 'Not quite — try another question.']);
    }
    if ($action === 'quiz_new') {
        $respond(['ok' => true, 'question' => waizQuizClientPayload(bpFlowNewQuestion())]);
    }
    if ($action === 'advance') {
        $res = bpFlowAdvance((int) ($_POST['from'] ?? 0));
        if (empty($res['ok'])) $respond(['ok' => false, 'msg' => (string) ($res['msg'] ?? 'Cannot continue yet.'), 'wait' => (int) ($res['wait'] ?? 0)]);
        $respond(['ok' => true, 'next_url' => 'get_brainpass.php?step=' . (int) $res['next']]);
    }
    if ($action === 'claim') {
        $res = bpFlowClaim($uid);
        if (empty($res['ok'])) $respond(['ok' => false, 'msg' => (string) ($res['msg'] ?? 'Could not claim.')]);
        $respond(['ok' => true, 'brainpass' => $res['brainpass'], 'max' => $res['max'], 'granted' => $res['granted']]);
    }
    $respond(['ok' => false, 'msg' => 'Unknown action.']);
}

header('Content-Type: text/html; charset=UTF-8');

// ---------------------------------------------------------------------------
// Step gating: ?step can never exceed the server-side unlocked step.
// ---------------------------------------------------------------------------
$unlocked = bpFlowUnlockedStep();
$step = max(1, min(brainpassFunnelSteps(), (int) ($_GET['step'] ?? 1)));
if ($step > $unlocked) { header('Location: get_brainpass.php?step=' . $unlocked); exit; }

$bp = getBrainPassState($uid);
$e  = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$siteIconVersion = (string) (@filemtime(__DIR__ . '/favicon.ico') ?: time());
$totalSteps = brainpassFunnelSteps();

$quizItem = $step === 1 ? waizQuizClientPayload(bpFlowCurrentQuestion()) : null;
$tip      = $step === 2 ? brainWarmupTip() : null;
$boostTip = $step === 5 ? brainWarmupTip() : null;

// Earn Now CTA + proof collage (album of real earning/withdrawal screenshots).
$earnUrl = 'https://linktr.ee/waizearnify';
$bpProofs = glob(__DIR__ . '/images/ssproof/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
natsort($bpProofs);
$bpProofs = array_values(array_map(static fn (string $p): string => 'images/ssproof/' . basename($p), $bpProofs));
if ($bpProofs) {
    $rot = (($step - 1) * 3) % max(1, count($bpProofs));
    $bpProofs = array_slice(array_merge(array_slice($bpProofs, $rot), array_slice($bpProofs, 0, $rot)), 0, 6);
}
?>
<!doctype html>
<html lang="en">
<head>
<?php waizRenderBaseTag(); ?>
<?php waizRenderAssetRescueScript(); ?>
<?php waizRenderAdRuntimeConfig('get_brainpass', $user); ?>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#070D1B">
    <title>Get BrainPass — Learnify</title>
    <link rel="icon" href="favicon.ico?v=<?= $e($siteIconVersion) ?>">
    <style>
        @font-face { font-family: Sakana; src: url('Sakana.ttf') format('truetype'); font-display: swap; }
        * { box-sizing: border-box; -webkit-tap-highlight-color: transparent; }
        :root { --bg:#070D1B; --panel:rgba(17,25,44,.66); --line:rgba(148,163,184,.14); --text:#EAF1FF; --muted:#97A6C4; --gold:#F59E0B; --green:#22C55E; }
        html, body { margin: 0; }
        body {
            background:
                radial-gradient(1100px 600px at 10% -8%, rgba(245,158,11,.12), transparent 60%),
                radial-gradient(1000px 600px at 110% 6%, rgba(56,189,248,.10), transparent 58%), var(--bg);
            color: var(--text); font-family: 'Segoe UI', system-ui, -apple-system, Roboto, sans-serif;
            min-height: 100vh; overflow-x: hidden; overscroll-behavior-y: contain; -webkit-font-smoothing: antialiased;
        }
        button, a, [onclick] { touch-action: manipulation; }
        img { pointer-events: none; -webkit-user-drag: none; }
        .wrap { width: 100%; max-width: 560px; margin: 0 auto; padding: calc(var(--waiz-standalone-top-bay, 86px) + 10px) 16px 48px; }
        .bp-header {
            position: sticky; top: var(--waiz-standalone-top-bay, 86px); z-index: 50;
            display: flex; flex-direction: column; gap: 0;
            margin: 0 -16px 14px; padding: 12px 14px 10px;
            background: rgba(7,13,27,.92);
            border-bottom: 1px solid rgba(148,163,184,.1);
            backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
        }
        .bp-header-top { display: flex; align-items: center; gap: 10px; }
        .bp-back {
            flex: 0 0 auto; width: 34px; height: 34px; border-radius: 10px;
            display: grid; place-items: center; border: none;
            background: rgba(255,255,255,.08); color: #fff; cursor: pointer;
        }
        .bp-back:active { background: rgba(255,255,255,.14); }
        .bp-back svg { width: 18px; height: 18px; }
        .bp-htitle { flex: 1; font-family: Sakana, 'Segoe UI', sans-serif; font-size: 16px; font-weight: 800; color: #fff; }
        .bp-hpill {
            flex-shrink: 0; display: inline-flex; align-items: center; gap: 5px; height: 28px; padding: 0 10px;
            border-radius: 8px; white-space: nowrap;
            background: rgba(245,158,11,.16); border: 1px solid rgba(245,158,11,.35);
            color: #FDE68A; font-size: 12px; font-weight: 900;
        }
        .bp-hpill svg { width: 13px; height: 13px; fill: var(--gold); }
        .bp-bar {
            display: grid; grid-template-columns: repeat(<?= (int) brainpassFunnelSteps() ?>, 1fr); gap: 4px;
            margin-top: 10px;
        }
        .bp-seg {
            height: 4px; border-radius: 99px; overflow: hidden;
            background: rgba(255,255,255,.1);
        }
        .bp-seg > i { display: block; height: 100%; width: 0; border-radius: inherit; }
        .bp-seg.done > i { width: 100%; background: linear-gradient(90deg, #F59E0B, #FBBF24); }
        .bp-seg.active > i { width: 55%; background: linear-gradient(90deg, #F59E0B, #FBBF24); }

        .card { background: var(--panel); border: 1px solid var(--line); border-radius: 18px; padding: 20px 16px; backdrop-filter: blur(10px); }
        .eyebrow { display: inline-block; font-size: 10px; font-weight: 800; letter-spacing: .6px; text-transform: uppercase; color: var(--gold);
            background: rgba(245,158,11,.12); border: 1px solid rgba(245,158,11,.28); padding: 4px 10px; border-radius: 99px; margin-bottom: 10px; }
        .title { margin: 0; font-size: 20px; font-weight: 900; letter-spacing: -.3px; line-height: 1.2; }
        .sub { margin: 6px 0 0; color: var(--muted); font-size: 13px; line-height: 1.5; }

        .q-cat { display: inline-block; font-size: 10px; font-weight: 800; letter-spacing: .5px; text-transform: uppercase; color: #38BDF8;
            background: rgba(56,189,248,.12); border: 1px solid rgba(56,189,248,.28); padding: 3px 9px; border-radius: 99px; margin: 12px 0 8px; }
        .q-text { font-size: 15px; font-weight: 700; line-height: 1.45; }
        .q-choices { display: flex; flex-direction: column; gap: 8px; margin-top: 14px; }
        .q-choice { display: flex; align-items: center; gap: 10px; text-align: left; cursor: pointer; background: rgba(255,255,255,.04);
            border: 1.5px solid var(--line); border-radius: 12px; padding: 11px 12px; color: var(--text); font-size: 13px; transition: .14s; }
        .q-choice:hover { border-color: rgba(245,158,11,.5); }
        .q-choice.selected { border-color: var(--gold); background: rgba(245,158,11,.13); }
        .q-choice.correct { border-color: var(--green); background: rgba(34,197,94,.16); }
        .q-choice.wrong { border-color: #F87171; background: rgba(248,113,113,.16); }
        .q-letter { width: 24px; height: 24px; border-radius: 7px; display: grid; place-items: center; flex: 0 0 auto; background: rgba(255,255,255,.08); font-weight: 800; font-size: 11px; }
        .q-input { width: 100%; margin-top: 14px; background: rgba(255,255,255,.05); border: 1.5px solid var(--line); border-radius: 12px; padding: 12px; color: var(--text); font-size: 14px; outline: none; }
        .q-input:focus { border-color: var(--gold); }
        .fb { margin-top: 12px; border-radius: 10px; padding: 10px 12px; font-size: 12px; font-weight: 700; display: none; }
        .fb.ok { background: rgba(34,197,94,.14); border: 1px solid rgba(34,197,94,.34); color: #BBF7D0; display: block; }
        .fb.no { background: rgba(248,113,113,.13); border: 1px solid rgba(248,113,113,.32); color: #FECACA; display: block; }

        .tip { display: flex; gap: 12px; align-items: flex-start; margin-top: 6px; }
        .tip-ic { width: 38px; height: 38px; border-radius: 11px; flex: 0 0 auto; display: grid; place-items: center;
            background: linear-gradient(135deg, rgba(245,158,11,.2), rgba(168,85,247,.18)); border: 1px solid rgba(245,158,11,.3); }
        .tip-ic svg { width: 20px; height: 20px; fill: var(--gold); }
        .tip h3 { margin: 1px 0 3px; font-size: 14px; font-weight: 800; }
        .tip p { margin: 0; color: var(--muted); font-size: 12.5px; line-height: 1.5; }

        .cooldown { text-align: center; padding: 8px 0 4px; }
        .ring { width: 100px; height: 100px; margin: 4px auto 12px; position: relative; }
        .ring svg { transform: rotate(-90deg); }
        .ring-num { position: absolute; inset: 0; display: grid; place-items: center; font-size: 26px; font-weight: 900; }

        .claim-ic { width: 72px; height: 72px; margin: 4px auto 12px; display: grid; place-items: center; border-radius: 50%;
            background: radial-gradient(circle at 50% 35%, rgba(245,158,11,.32), rgba(245,158,11,.08)); border: 1px solid rgba(245,158,11,.4); }
        .claim-ic svg { width: 36px; height: 36px; fill: var(--gold); filter: drop-shadow(0 0 10px rgba(245,158,11,.6)); }

        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; width: 100%; margin-top: 16px;
            border: none; border-radius: 13px; padding: 13px; font-size: 14px; font-weight: 800; cursor: pointer; transition: transform .1s, filter .15s; }
        .btn:active { transform: scale(.98); }
        .btn[disabled] { opacity: .5; cursor: not-allowed; }
        .btn-gold { background: linear-gradient(135deg,#F59E0B,#F97316); color: #1b1200; }
        .btn-gold:hover { filter: brightness(1.06); }
        .btn-ghost { background: rgba(255,255,255,.05); border: 1px solid var(--line); color: var(--text); }
        .btn svg { width: 16px; height: 16px; }
        .btn-gold svg { fill: #1b1200; }
        .secondary-link { display: block; text-align: center; margin-top: 10px; color: var(--muted); font-size: 12px; font-weight: 700; cursor: pointer; background: none; border: none; width: 100%; }
        .secondary-link:hover { color: var(--text); }
        .spinm { width: 16px; height: 16px; border: 2.5px solid rgba(27,18,0,.3); border-top-color: #1b1200; border-radius: 50%; animation: sp .7s linear infinite; }
        @keyframes sp { to { transform: rotate(360deg); } }

        .toast-wrap { position: fixed; left: 50%; bottom: 22px; transform: translateX(-50%); z-index: 90; display: flex; flex-direction: column; gap: 8px; align-items: center; pointer-events: none; }
        .toast { max-width: 90vw; padding: 12px 16px; border-radius: 13px; font-size: 13.5px; font-weight: 700; color: #fff; background: rgba(15,23,42,.96); border: 1px solid var(--line); animation: tin .25s ease; }
        .toast.success { border-color: rgba(34,197,94,.5); } .toast.error { border-color: rgba(248,113,113,.5); }
        @keyframes tin { from { opacity: 0; transform: translateY(10px); } }
        .bp-back-confirm { position: fixed; inset: 0; z-index: 120; display: none; align-items: center; justify-content: center; padding: 18px; background: rgba(2,6,23,.72); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); }
        .bp-back-confirm.show { display: flex; animation: tin .2s ease both; }
        .bp-back-sheet { width: min(380px, 100%); border-radius: 20px; padding: 20px; background: linear-gradient(180deg, rgba(17,25,44,.98), rgba(7,13,27,.98)); border: 1px solid rgba(148,163,184,.2); box-shadow: 0 24px 70px rgba(0,0,0,.55); }
        .bp-back-sheet h3 { margin: 0 0 6px; font-size: 20px; }
        .bp-back-sheet p { margin: 0; color: var(--muted); font-size: 13px; line-height: 1.55; }
        .bp-back-actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 16px; }

    </style>
<link rel="stylesheet" href="assets/css/cosmos.css?v=<?= $e((string) (@filemtime(__DIR__ . '/assets/css/cosmos.css') ?: time())) ?>">
</head>
<body>
<?php include __DIR__ . '/includes/background.php'; ?>
<?php waizRenderStandaloneMiniAppChrome(); ?>
<div class="wrap">
    <header class="bp-header">
        <div class="bp-header-top">
            <button type="button" class="bp-back" onclick="bpAskBack()" aria-label="Back">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg>
            </button>
            <div class="bp-htitle">Get BrainPass</div>
            <div class="bp-hpill"><svg viewBox="0 0 24 24"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg> Page <?= (int) $step ?> / <?= (int) $totalSteps ?></div>
        </div>
        <div class="bp-bar" aria-label="Page progress">
            <?php for ($i = 1; $i <= $totalSteps; $i++): ?>
                <div class="bp-seg <?= $i < $step ? 'done' : ($i === $step ? 'active' : '') ?>"><i></i></div>
            <?php endfor; ?>
        </div>
    </header>

    <div class="card">
    <?php if ($step >= $totalSteps): ?>
        <span class="eyebrow">Reward ready</span>
        <h1 class="title">Claim your BrainPass</h1>
        <div class="claim-ic"><svg viewBox="0 0 24 24"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg></div>
        <p class="sub" style="text-align:center;">You completed the steps. Claim <strong style="color:var(--gold)">+1 BrainPass</strong> (max <?= (int) $bp['max'] ?>).</p>
        <button class="btn btn-gold" id="claimBtn" onclick="bpClaim(this)">Claim +<?= (int) brainpassClaimAmount() ?> BrainPass</button>
        <button class="secondary-link" onclick="window.location.replace('quiz.php')">Back to Quiz</button>

    <?php elseif ($step === 1): ?>
        <span class="eyebrow">Quiz Warm-up</span>
        <h1 class="title">Answer 1 question</h1>
        <p class="sub">Get one correct to unlock the next step. Wrong answer? Just try a fresh question.</p>
        <div id="qBox">
            <div class="q-cat"><?= $e($quizItem['category'] ?: 'Quick Check') ?></div>
            <div class="q-text" id="qText"><?= $e($quizItem['question']) ?></div>
            <?php if (($quizItem['type'] ?? '') === 'multiple_choice' && !empty($quizItem['choices'])): ?>
                <div class="q-choices" id="qChoices">
                    <?php foreach ($quizItem['choices'] as $letter => $text): ?>
                        <button type="button" class="q-choice" data-letter="<?= $e($letter) ?>" onclick="bpQuizSelect('<?= $e($letter) ?>')">
                            <span class="q-letter"><?= $e($letter) ?></span><span><?= $e($text) ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <input type="text" class="q-input" id="qInput" placeholder="Type your answer..." autocomplete="off">
            <?php endif; ?>
            <div class="fb" id="qFb"></div>
        </div>
        <button class="btn btn-gold" id="qCheckBtn" onclick="bpQuizCheck()">Check Answer</button>
        <button class="btn btn-gold" id="qContinueBtn" style="display:none" onclick="bpAdvance(1, this)">Continue</button>
        <button class="secondary-link" id="qNewBtn" onclick="bpQuizNew()">Try a different question</button>
        <input type="hidden" id="qType" value="<?= $e($quizItem['type'] ?? 'identification') ?>">

    <?php elseif ($step === 2): ?>
        <span class="eyebrow">Brain Warm-up</span>
        <h1 class="title"><?= $e($tip['t']) ?></h1>
        <div class="tip">
            <div class="tip-ic"><svg viewBox="0 0 24 24"><path d="M9 21h6v-1H9v1zm3-19a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2z"/></svg></div>
            <div><p><?= $e($tip['b']) ?></p></div>
        </div>
        <p class="sub" style="margin-top:16px;">A quick brain boost before you collect your BrainPass.</p>
        <button class="btn btn-gold" onclick="bpAdvance(2, this)">Continue</button>

    <?php elseif ($step === 3): ?>
        <span class="eyebrow">Quick Verify</span>
        <h1 class="title">Confirm you're ready</h1>
        <p class="sub">One quick tap to verify, then continue to claim your reward.</p>
        <div class="tip" style="margin-top:8px;">
            <div class="tip-ic"><svg viewBox="0 0 24 24"><path d="M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z"/></svg></div>
            <div><p>You're almost there — verify below and your BrainPass is on the way.</p></div>
        </div>
        <button class="btn btn-gold" id="verifyBtn" onclick="bpVerify(this)">Click to Verify</button>

    <?php elseif ($step === 4): ?>
        <span class="eyebrow">Almost there</span>
        <h1 class="title">Preparing your reward</h1>
        <p class="sub">Hang tight for a moment while we get your BrainPass ready.</p>
        <div class="cooldown">
            <div class="ring">
                <svg width="116" height="116" viewBox="0 0 116 116">
                    <circle cx="58" cy="58" r="52" fill="none" stroke="rgba(255,255,255,.08)" stroke-width="10"/>
                    <circle id="ringArc" cx="58" cy="58" r="52" fill="none" stroke="#F59E0B" stroke-width="10" stroke-linecap="round"
                        stroke-dasharray="<?= (int) round(2 * 3.14159 * 52) ?>" stroke-dashoffset="0"/>
                </svg>
                <div class="ring-num" id="ringNum"><?= (int) BRAINPASS_FUNNEL_COOLDOWN ?></div>
            </div>
        </div>
        <button class="btn btn-gold" id="cdBtn" disabled onclick="bpAdvance(4, this)">Please wait...</button>

    <?php elseif ($step === 5): ?>
        <span class="eyebrow">Focus Boost</span>
        <h1 class="title">One last smart check</h1>
        <div class="claim-ic"><svg viewBox="0 0 24 24"><path d="M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2zm-3 19h6v-2H9v2z"/></svg></div>
        <p class="sub" style="text-align:center;"><strong style="color:var(--gold)"><?= $e($boostTip['t'] ?? 'Focus Boost') ?>:</strong> <?= $e($boostTip['b'] ?? 'Take a breath before your next quiz. A calm start helps accuracy.') ?></p>
        <div class="tip" style="margin-top:16px;">
            <div class="tip-ic"><svg viewBox="0 0 24 24"><path d="M12 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg></div>
            <div><h3>Reward ready next</h3><p>Your BrainPass is prepared. Continue once more to claim it.</p></div>
        </div>
        <button class="btn btn-gold" onclick="bpAdvance(5, this)">Continue to Claim</button>

    <?php endif; ?>
    </div>

</div>

<div class="bp-back-confirm" id="bpBackConfirm" role="dialog" aria-modal="true" aria-labelledby="bpBackTitle" onclick="if(event.target===this)bpCloseBackConfirm()">
    <div class="bp-back-sheet">
        <h3 id="bpBackTitle">Go back?</h3>
        <p>Your BrainPass progress is not finished yet. Do you want to return to the page you came from?</p>
        <div class="bp-back-actions">
            <button type="button" class="btn btn-ghost" onclick="bpCloseBackConfirm()">No</button>
            <button type="button" class="btn btn-gold" onclick="bpConfirmBack()">Yes</button>
        </div>
    </div>
</div>

<div class="toast-wrap" id="toastWrap"></div>

<script>
(function () {
'use strict';
const STEP = <?= (int) $step ?>;
const COOLDOWN = <?= (int) BRAINPASS_FUNNEL_COOLDOWN ?>;
let busy = false, selected = null;
const bpBackConfirm = document.getElementById('bpBackConfirm');

window.bpAskBack = function () {
    if (bpBackConfirm) bpBackConfirm.classList.add('show');
};
window.bpCloseBackConfirm = function () {
    if (bpBackConfirm) bpBackConfirm.classList.remove('show');
};
window.bpConfirmBack = function () {
    if (bpBackConfirm) bpBackConfirm.classList.remove('show');
    window.location.replace('quiz.php');
};
document.addEventListener('keydown', (ev) => {
    if (ev.key === 'Escape') window.bpCloseBackConfirm();
});

async function post(data) {
    const body = new URLSearchParams();
    Object.keys(data).forEach(k => body.append(k, data[k]));
    try {
        const r = await fetch('get_brainpass.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString(), credentials: 'same-origin' });
        return await r.json();
    } catch (e) { return { ok: false, msg: 'Network error. Please try again.' }; }
}
function toast(msg, kind) {
    const t = document.createElement('div'); t.className = 'toast ' + (kind || ''); t.textContent = msg;
    document.getElementById('toastWrap').appendChild(t); setTimeout(() => { try { t.remove(); } catch (e) {} }, 2800);
}
const esc = s => { const d = document.createElement('div'); d.textContent = String(s ?? ''); return d.innerHTML; };
let adBusy = false;
function waitForBrainPassAd(timeoutMs) {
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
async function showBrainPassStepAd(from) {
    if (adBusy) return { filled: false, busy: true };
    adBusy = true;
    try {
        const ready = await waitForBrainPassAd(5000);
        if (!ready) return { filled: false, sdk_unavailable: true };
        const placement = 'brainpass_step_' + from;
        const result = await window.WaizAds.showRewarded({ placement, requestVar: placement, force: true });
        // Do not turn a close/no-fill into another full-screen ad. The shared
        // helper deliberately allows only one Monetag lifecycle per tap.
        return result;
    } catch (e) {
        // No fill / closed early: continue the flow so BrainPass does not freeze.
        return { filled: false, error: true };
    } finally {
        adBusy = false;
    }
}

window.bpQuizSelect = function (letter) {
    selected = letter;
    document.querySelectorAll('#qChoices .q-choice').forEach(b => b.classList.toggle('selected', b.dataset.letter === letter));
};
window.bpQuizCheck = async function () {
    if (busy) return;
    const type = document.getElementById('qType').value;
    let answer = '';
    if (type === 'multiple_choice') { if (!selected) { toast('Pick an answer first.', 'error'); return; } answer = selected; }
    else { answer = (document.getElementById('qInput').value || '').trim(); if (!answer) { toast('Type your answer first.', 'error'); return; } }
    busy = true;
    const res = await post({ action: 'quiz_answer', answer });
    busy = false;
    const fb = document.getElementById('qFb');
    if (res.correct) {
        fb.className = 'fb ok'; fb.textContent = res.msg || 'Correct!';
        document.getElementById('qCheckBtn').style.display = 'none';
        document.getElementById('qNewBtn').style.display = 'none';
        document.getElementById('qContinueBtn').style.display = 'inline-flex';
        document.querySelectorAll('#qChoices .q-choice').forEach(b => { b.disabled = true; if (b.dataset.letter === selected) b.classList.add('correct'); });
        const inp = document.getElementById('qInput'); if (inp) inp.disabled = true;
    } else {
        fb.className = 'fb no'; fb.textContent = res.msg || 'Not quite — try a different question.';
        if (type === 'multiple_choice' && selected) { const b = document.querySelector('#qChoices .q-choice[data-letter="' + selected + '"]'); if (b) b.classList.add('wrong'); }
    }
};
window.bpQuizNew = async function () {
    if (busy) return; busy = true;
    const res = await post({ action: 'quiz_new' }); busy = false;
    if (!res.ok || !res.question) { toast('Could not load a new question.', 'error'); return; }
    const q = res.question; selected = null;
    document.getElementById('qText').textContent = q.question || '';
    document.querySelector('.q-cat').textContent = q.category || 'Quick Check';
    document.getElementById('qType').value = q.type || 'identification';
    const fb = document.getElementById('qFb'); fb.className = 'fb'; fb.textContent = '';
    const box = document.getElementById('qBox');
    const oldChoices = document.getElementById('qChoices'), oldInput = document.getElementById('qInput');
    if (oldChoices) oldChoices.remove(); if (oldInput) oldInput.remove();
    let node;
    if (q.type === 'multiple_choice' && q.choices) {
        node = document.createElement('div'); node.className = 'q-choices'; node.id = 'qChoices';
        node.innerHTML = Object.entries(q.choices).map(([l, t]) =>
            '<button type="button" class="q-choice" data-letter="' + esc(l) + '" onclick="bpQuizSelect(\'' + esc(l) + '\')"><span class="q-letter">' + esc(l) + '</span><span>' + esc(t) + '</span></button>').join('');
    } else {
        node = document.createElement('input'); node.type = 'text'; node.className = 'q-input'; node.id = 'qInput'; node.placeholder = 'Type your answer...'; node.autocomplete = 'off';
    }
    box.insertBefore(node, fb);
};
window.bpAdvance = async function (from, btn) {
    if (busy) return; busy = true;
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinm"></span>'; }
    await showBrainPassStepAd(from);
    const res = await post({ action: 'advance', from });
    busy = false;
    if (!res.ok) { if (btn) { btn.disabled = false; btn.textContent = 'Continue'; } toast(res.msg || 'Cannot continue yet.', 'error'); return; }
    window.location.href = res.next_url;
};
window.bpClaim = async function (btn) {
    if (busy) return; busy = true;
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinm"></span> Claiming...'; }
    const res = await post({ action: 'claim' });
    busy = false;
    if (!res.ok) { if (btn) { btn.disabled = false; btn.textContent = 'Claim +<?= (int) brainpassClaimAmount() ?> BrainPass'; } toast(res.msg || 'Could not claim.', 'error'); return; }
    // NOTE: there is no #bpMini element on this page — guard the lookup so a null
    // reference never throws AFTER a successful claim (that swallowed the success
    // toast + redirect and left the button stuck on "Claiming...").
    const bpMiniEl = document.getElementById('bpMini');
    if (bpMiniEl) bpMiniEl.textContent = res.brainpass;
    if (btn) { btn.disabled = true; btn.textContent = 'Claimed'; }
    try { if (window.WaizSFX) WaizSFX.play('reward'); } catch (e) {}
    if (res.granted > 0) toast('+' + res.granted + ' BrainPass claimed! (' + res.brainpass + '/' + res.max + ')', 'success');
    else toast('BrainPass already full (' + res.brainpass + '/' + res.max + ').', 'success');
    setTimeout(() => { window.location.replace('quiz.php'); }, 1100);
};

// Quick Verify (step 3): tap to verify -> short pause -> button becomes Continue.
let bpVerified = false;
window.bpVerify = function (btn) {
    if (busy) return;
    if (!bpVerified) {
        bpVerified = true; btn.disabled = true;
        let left = 3;
        const t = () => {
            if (left <= 0) { btn.disabled = false; btn.textContent = 'Continue'; return; }
            btn.textContent = 'Please wait ' + left + 's...'; left -= 1; setTimeout(t, 1000);
        };
        t();
    } else {
        bpAdvance(3, btn);
    }
};

// Cooldown ring countdown on step 4
if (STEP === 4) {
    const arc = document.getElementById('ringArc'), num = document.getElementById('ringNum'), btn = document.getElementById('cdBtn');
    const C = 2 * Math.PI * 52; let left = COOLDOWN;
    const tick = () => {
        num.textContent = left;
        arc.style.strokeDashoffset = (C * (1 - left / COOLDOWN)).toFixed(1);
        if (left <= 0) { btn.disabled = false; btn.textContent = 'Continue'; return; }
        left -= 1; setTimeout(tick, 1000);
    };
    tick();
}
})();
</script>
<!-- Ad blocker / ad-filtering DNS / Brave detector (shared) -->
<script>window.__waizAdGuard=<?= json_encode(waizSharedAdGuardClientConfig(),JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<script src="../shared/adblock-guard.php?js=1" async></script>
<script src="assets/js/waiz-sfx.js?v=<?= $e((string) (@filemtime(__DIR__ . '/assets/js/waiz-sfx.js') ?: time())) ?>"></script>
<script src="assets/js/waiz-textpass.js?v=<?= $e((string) (@filemtime(__DIR__ . '/assets/js/waiz-textpass.js') ?: time())) ?>" defer></script>
<script src="assets/js/cosmos.js?v=<?= $e((string) (@filemtime(__DIR__ . '/assets/js/cosmos.js') ?: time())) ?>" defer></script>
<?php include __DIR__ . '/protected/exam_popup.php'; ?>
<?php /* Easy Ticket widget intentionally NOT rendered here. The ticket only
         affects quizStartSession(); this funnel grants BrainPass and starts no
         quiz, so the pill boosted nothing the player could reach from here. */ ?>
<?php waizRenderStandaloneExtras($user); ?>
<script src="assets/js/waiz-peso-format.js?v=<?= (int) (@filemtime(__DIR__ . '/assets/js/waiz-peso-format.js') ?: time()) ?>" data-currency-symbol="<?= htmlspecialchars((string) (waizUserRegionInfo($uid)['symbol'] ?? '₱'), ENT_QUOTES, 'UTF-8') ?>"></script>
</body>
</html>

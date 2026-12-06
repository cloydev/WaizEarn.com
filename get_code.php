<?php
require_once 'functions.php';

if (!function_exists('waizCodeLinkHasPlaceholders')) {
    function waizCodeLinkHasPlaceholders(string $template): bool {
        $template = trim($template);
        if ($template === '') {
            return false;
        }

        return str_contains($template, '{access_nonce}')
            || str_contains($template, '{access_url}')
            || str_contains($template, '{destination_url}')
            || str_contains($template, '{destination_link}');
    }
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$user = $userId > 0 ? getUserById($userId) : null;
$settings = getWaizCodeSettings();
$appReturnUrl = rtrim(getBaseUrl(), '/') . '/index.php';
$requestedNonce = strtolower(normalizeWaizCodeAccessNonce((string) ($_GET['access'] ?? '')));
$shortenerLink = trim((string) ($settings['button_shortener_link'] ?? ''));
$usesTemplateShortener = waizCodeLinkHasPlaceholders($shortenerLink);
$status = 'ready';
$title = 'Your Waiz Code';
$message = 'Copy this code now. When the countdown ends, you will be sent back to Waiz and the code will be auto-filled.';
$claim = null;

if (!$user) {
    $status = 'login';
    $title = 'Login Required';
    $message = 'You need to be logged in to Waiz before opening this page.';
} else {
    $claim = $requestedNonce !== ''
        ? getWaizCodeClaimForPage((int) $user['id'])
        : revealWaizCodeForCurrentSession((int) $user['id']);

    if ($requestedNonce !== '' && $claim) {
        $sessionNonce = (string) ($_SESSION['waiz_code_access_nonce'] ?? '');
        $hasStartedShortener = hash_equals(
            (string) ($_SESSION['waiz_code_shortener_started_nonce'] ?? ''),
            $sessionNonce
        );

        if (!$usesTemplateShortener && $shortenerLink !== '' && !$hasStartedShortener) {
            $_SESSION['waiz_code_shortener_started_nonce'] = $sessionNonce;
            $_SESSION['waiz_code_shortener_started_at'] = time();
            header('Location: ' . $shortenerLink, true, 302);
            exit;
        }

        $claim = revealWaizCodeForCurrentSession((int) $user['id']);
    }

    if (!$claim) {
        $status = 'invalid';
        $title = 'Session Not Valid';
        $message = 'Open the Get Code button from the Waiz app first, then complete the shortener flow again.';
    }
}

$countdownSeconds = max(5, (int) ($claim['countdown_seconds'] ?? $settings['countdown_seconds'] ?? 10));
$cheatWarning = trim((string) ($claim['cheat_warning'] ?? $settings['cheat_warning'] ?? ''));
$sessionHint = substr((string) ($claim['access_nonce'] ?? ''), 0, 12);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Waiz Get Code</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: "Segoe UI", Tahoma, sans-serif;
            background:
                radial-gradient(circle at top, rgba(16,185,129,0.2), transparent 38%),
                linear-gradient(180deg, #07111c 0%, #0f172a 52%, #020617 100%);
            color: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .shell {
            width: 100%;
            max-width: 440px;
            background: rgba(15, 23, 42, 0.9);
            border: 1px solid rgba(148, 163, 184, 0.16);
            border-radius: 24px;
            padding: 22px;
            box-shadow: 0 22px 54px rgba(2, 6, 23, 0.4);
        }
        .eyebrow {
            color: #86efac;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: .14em;
            text-transform: uppercase;
        }
        h1 {
            margin: 8px 0;
            font-size: 28px;
            line-height: 1.1;
        }
        p {
            margin: 0;
            color: #94a3b8;
            line-height: 1.5;
            font-size: 14px;
        }
        .code-box {
            margin: 18px 0 14px;
            padding: 16px;
            border-radius: 18px;
            background: linear-gradient(135deg, rgba(16,185,129,0.18), rgba(56,189,248,0.14));
            border: 1px solid rgba(52,211,153,0.24);
            text-align: center;
        }
        .code-value {
            width: 100%;
            border: 1px solid rgba(255,255,255,0.12);
            background: rgba(7,17,28,0.42);
            color: #f8fafc;
            border-radius: 14px;
            padding: 12px 14px;
            font-size: 30px;
            font-weight: 800;
            letter-spacing: .16em;
            text-align: center;
            margin: 6px 0 10px;
        }
        .countdown {
            margin-top: 14px;
            padding: 12px 14px;
            border-radius: 16px;
            background: rgba(255,255,255,0.04);
            border: 1px solid rgba(255,255,255,0.08);
            text-align: center;
            font-size: 14px;
        }
        .countdown strong {
            display: block;
            font-size: 24px;
            color: #f8fafc;
            margin-top: 6px;
        }
        .warning {
            margin-top: 14px;
            padding: 12px 14px;
            border-radius: 16px;
            background: rgba(239,68,68,0.1);
            border: 1px solid rgba(239,68,68,0.18);
            color: #fda4af;
            font-size: 12px;
            line-height: 1.5;
        }
        .session-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.08);
            font-size: 11px;
            color: #cbd5e1;
        }
        .actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-top: 16px;
        }
        .single-action {
            grid-template-columns: 1fr;
        }
        button, a.btn {
            width: 100%;
            border: none;
            border-radius: 999px;
            padding: 12px 15px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
            font-size: 14px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #10b981, #38bdf8);
            color: #082f49;
        }
        .btn-secondary {
            background: rgba(255,255,255,0.06);
            color: #e2e8f0;
            border: 1px solid rgba(255,255,255,0.08);
        }
    </style>
</head>
<body>
    <div class="shell">
        <div class="eyebrow">Get Code</div>
        <h1><?= htmlspecialchars($title, ENT_QUOTES) ?></h1>
        <p><?= htmlspecialchars($message, ENT_QUOTES) ?></p>

        <?php if ($status === 'ready' && $claim): ?>
            <div class="code-box">
                <div style="font-size:12px; letter-spacing:.08em; text-transform:uppercase; color:#bbf7d0;">Random Code</div>
                <input class="code-value" id="waizCodeValue" value="<?= htmlspecialchars((string) $claim['code_value'], ENT_QUOTES) ?>" readonly>
                <button class="btn-primary" type="button" onclick="copyWaizCode()">Copy Code</button>
            </div>
            <div class="session-chip">Locked session: <?= htmlspecialchars($sessionHint, ENT_QUOTES) ?>...</div>
            <div class="countdown">
                Redirecting back to Waiz in
                <strong id="countdownValue"><?= $countdownSeconds ?></strong>
                <span>seconds</span>
            </div>
            <?php if ($cheatWarning !== ''): ?>
                <div class="warning"><?= htmlspecialchars($cheatWarning, ENT_QUOTES) ?></div>
            <?php endif; ?>
            <div class="actions">
                <button class="btn btn-secondary" type="button" onclick="returnToWaiz()">Return Now</button>
                <button class="btn-primary" type="button" onclick="copyWaizCode()">Copy Again</button>
            </div>
            <script>
                const waizCode = <?= json_encode((string) $claim['code_value']) ?>;
                const waizReturnUrl = <?= json_encode($appReturnUrl) ?>;
                let remaining = <?= (int) $countdownSeconds ?>;

                function persistWaizCode() {
                    const expiresAt = Date.now() + (30 * 60 * 1000);
                    localStorage.setItem('waiz_pending_code', JSON.stringify({
                        code: waizCode,
                        expires_at: expiresAt
                    }));
                }

                function copyWaizCode() {
                    persistWaizCode();
                    const codeField = document.getElementById('waizCodeValue');
                    if (codeField) {
                        codeField.focus();
                        codeField.select();
                        codeField.setSelectionRange(0, codeField.value.length);
                    }
                    navigator.clipboard.writeText(waizCode).then(() => {
                        const el = document.getElementById('countdownValue');
                        if (el) el.textContent = 'Copied';
                        setTimeout(() => {
                            if (el) el.textContent = String(remaining);
                        }, 900);
                    }).catch(() => {});
                }

                function returnToWaiz() {
                    persistWaizCode();
                    window.location.replace(waizReturnUrl);
                }

                persistWaizCode();
                const countdownEl = document.getElementById('countdownValue');
                const timer = setInterval(() => {
                    remaining -= 1;
                    if (countdownEl) countdownEl.textContent = String(Math.max(0, remaining));
                    if (remaining <= 0) {
                        clearInterval(timer);
                        persistWaizCode();
                        window.location.replace(waizReturnUrl);
                    }
                }, 1000);
            </script>
        <?php else: ?>
            <div class="actions single-action">
                <a class="btn btn-primary" href="<?= htmlspecialchars($appReturnUrl, ENT_QUOTES) ?>">Back to Waiz</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>

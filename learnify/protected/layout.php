<?php
/*
 * Shared layout for the Waiz Mini App "protected" pages (auth + wallet).
 *
 * Mirrors the main-site protected/layout.php but bootstraps the MINI APP's
 * functions.php (which configures the app session save path + ad no-ops). A
 * <base> tag is emitted so relative asset paths resolve correctly even when
 * Telegram opens the app at a URL without a trailing slash.
 */
require_once __DIR__ . '/../functions.php';
require_once __DIR__ . '/../lang.php';

// LOCAL-ONLY demo auto-login (dashboard Demo Mode on localhost), so wallet/auth
// pages built on this layout are reachable without Telegram — same as quiz.php /
// get_code.php. Hard-gated to local hosts inside the helper; no-op otherwise.
if (function_exists('waizDemoAuthIfLocal')) {
    waizDemoAuthIfLocal();
}

if (!function_exists('waizProtectedAdPageKey')) {
    function waizProtectedAdPageKey(): string {
        $scriptDir = basename(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))));
        if ($scriptDir === 'auth') {
            return 'auth_pages';
        }
        if ($scriptDir === 'wallet') {
            return 'wallet_pages';
        }
        return 'auth_pages';
    }
}

if (!function_exists('waizProtectedAdUser')) {
    function waizProtectedAdUser(): ?array {
        $uid = isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
        return $uid > 0 ? (getUserById($uid) ?: null) : null;
    }
}

if (!function_exists('waizProtectedHead')) {
    function waizProtectedHead(string $title, string $eyebrow = ''): void {
        $csrf = htmlspecialchars(waizCsrfToken(), ENT_QUOTES, 'UTF-8');
        $t = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $eb = htmlspecialchars($eyebrow, ENT_QUOTES, 'UTF-8');
        $adPageKey = waizProtectedAdPageKey();
        $adUser = waizProtectedAdUser();
        ?><!doctype html>
<html lang="en">
<head>
<?php waizRenderBaseTag(); ?>
<?php waizRenderAssetRescueScript(); ?>
<?php waizRenderHeadAds($adPageKey, $adUser, 'after_head'); ?>
<?php waizRenderAdRuntimeConfig($adPageKey, $adUser, ['adguard_endpoint' => '../index.php', 'base_path' => '..']); ?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#070D1B">
<meta name="waiz-csrf" content="<?= $csrf ?>">
<title><?= $t ?> · Learnify</title>
<link rel="icon" href="../favicon.ico">
<link rel="apple-touch-icon" href="../apple-touch-icon.png">
<style>
@font-face{font-family:Sakana;src:url('../Sakana.ttf') format('truetype');font-display:swap}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;min-height:100vh;min-height:100dvh;font-family:"Segoe UI",system-ui,Arial,sans-serif;color:#F1F5F9;background:#070D1B;-webkit-font-smoothing:antialiased;display:flex;flex-direction:column}
body::before{content:"";position:fixed;inset:0;z-index:-2;background:radial-gradient(820px 480px at 8% -6%,rgba(34,211,238,.13),transparent 60%),radial-gradient(720px 460px at 96% 4%,rgba(139,92,246,.14),transparent 60%),radial-gradient(900px 560px at 50% 112%,rgba(45,212,191,.10),transparent 60%),linear-gradient(180deg,#070D1B 0%,#0B1426 52%,#070D1B 100%)}
body::after{content:"Learnify";position:fixed;right:-9vw;bottom:8vh;z-index:-1;font-family:Sakana,"Segoe UI",sans-serif;font-size:clamp(70px,16vw,210px);color:rgba(96,165,250,.045);transform:rotate(-12deg);pointer-events:none}
.wp-main{flex:1;width:100%;display:flex;align-items:center;justify-content:center;padding:24px 16px}
.wp-card{position:relative;width:100%;max-width:430px;background:linear-gradient(168deg,rgba(23,34,63,.92),rgba(14,23,48,.92) 60%,rgba(11,18,38,.94));border:1px solid rgba(255,255,255,.10);border-radius:24px;padding:30px 26px 26px;box-shadow:0 26px 80px rgba(2,6,23,.6),inset 0 0 0 1px rgba(59,130,246,.06);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);animation:wpIn .5s cubic-bezier(.22,1.2,.36,1) both}
@keyframes wpIn{from{opacity:0;transform:translateY(22px) scale(.97)}to{opacity:1;transform:none}}
.wp-brand{display:flex;align-items:center;justify-content:center;gap:10px;margin-bottom:18px}
.wp-brand img{width:40px;height:40px;border-radius:11px}
.wp-brand-name{font-family:Sakana,"Segoe UI",sans-serif;font-size:24px;line-height:1}
.wp-eyebrow{display:block;text-align:center;color:#22D3EE;font-size:11.5px;font-weight:900;letter-spacing:.12em;text-transform:uppercase;margin-bottom:7px}
.wp-title{text-align:center;font-size:24px;font-weight:800;margin:0 0 7px;letter-spacing:.2px}
.wp-sub{text-align:center;font-size:13px;line-height:1.55;color:#9DACCB;margin:0 auto 22px;max-width:330px}
.wp-field{margin-bottom:14px}
.wp-label{display:block;font-size:12px;font-weight:700;color:#C9D6F2;margin-bottom:7px}
.wp-input-wrap{position:relative;display:flex;align-items:center;background:rgba(255,255,255,.05);border:1.5px solid rgba(255,255,255,.12);border-radius:13px;transition:border-color .18s,box-shadow .18s}
.wp-input-wrap:focus-within{border-color:#3B82F6;box-shadow:0 0 0 3px rgba(59,130,246,.16)}
.wp-input-wrap.ok{border-color:#10B981}
.wp-input-wrap.bad{border-color:#EF4444}
.wp-input-wrap .wp-ic{flex:none;display:flex;padding:0 4px 0 13px;color:#5E7193}
.wp-input-wrap input{flex:1;min-width:0;background:transparent;border:0;outline:0;color:#F4F7FF;font-size:15px;font-weight:600;padding:13px 12px;letter-spacing:.2px}
.wp-input-wrap input::placeholder{color:#51638A;font-weight:500}
.wp-eye{flex:none;background:none;border:0;cursor:pointer;color:#5E7193;padding:0 13px 0 4px;display:flex}
.wp-eye:hover{color:#93A3C4}
.wp-hint{font-size:11px;line-height:1.5;color:#7488AC;margin-top:6px;min-height:15px}
.wp-hint.ok{color:#34D399}.wp-hint.bad{color:#F87171}
.wp-row{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:4px 0 16px;font-size:12.5px}
.wp-check{display:inline-flex;align-items:center;gap:8px;color:#C9D6F2;cursor:pointer;user-select:none}
.wp-check input{width:16px;height:16px;accent-color:#3B82F6}
.wp-link{color:#7FB4FF;text-decoration:none;font-weight:700}
.wp-link:hover{text-decoration:underline}
.wp-error{min-height:18px;font-size:12.5px;color:#F87171;margin:2px 0 8px;text-align:center;font-weight:600}
.wp-btn{width:100%;border:0;cursor:pointer;border-radius:13px;padding:14px 18px;display:flex;align-items:center;justify-content:center;gap:9px;font-size:14.5px;font-weight:800;letter-spacing:.5px;color:#fff;text-transform:uppercase;background:linear-gradient(135deg,#3B82F6,#2563EB);box-shadow:0 12px 28px rgba(37,99,235,.42);transition:transform .15s,box-shadow .2s,opacity .2s}
.wp-btn:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 15px 34px rgba(37,99,235,.52)}
.wp-btn:active:not(:disabled){transform:translateY(1px)}
.wp-btn:disabled{opacity:.6;cursor:not-allowed;transform:none}
.wp-btn.gold{background:linear-gradient(135deg,#FCD34D,#F59E0B);color:#231503;box-shadow:0 12px 28px rgba(245,158,11,.42)}
.wp-btn.green{background:linear-gradient(135deg,#34D399,#059669);color:#04261B;box-shadow:0 12px 28px rgba(16,185,129,.4)}
.wp-btn.ghost{background:rgba(255,255,255,.06);border:1px solid rgba(148,163,184,.22);color:#E2E8F0;box-shadow:none}
.wp-btn .spin{width:15px;height:15px;border:2px solid rgba(255,255,255,.32);border-top-color:#fff;border-radius:50%;animation:wpSpin .7s linear infinite}
@keyframes wpSpin{to{transform:rotate(360deg)}}
.wp-foot{text-align:center;font-size:13px;color:#9DACCB;margin-top:18px}
.wp-divider{display:flex;align-items:center;gap:12px;margin:18px 0;color:#5E7193;font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase}
.wp-divider::before,.wp-divider::after{content:"";flex:1;height:1px;background:rgba(255,255,255,.1)}
.wp-back{position:absolute;top:16px;left:16px;width:34px;height:34px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.12);color:#93A3C4;text-decoration:none;transition:background .2s}
.wp-back:hover{background:rgba(255,255,255,.13);color:#fff}
.wp-steps{display:flex;gap:6px;justify-content:center;margin-bottom:18px}
.wp-step-dot{width:8px;height:8px;border-radius:50%;background:rgba(255,255,255,.16);transition:all .3s}
.wp-step-dot.active{background:#3B82F6;width:22px;border-radius:6px}
.wp-step-dot.done{background:#10B981}
.wp-toast{position:fixed;left:50%;bottom:26px;transform:translateX(-50%) translateY(20px);z-index:9999;background:rgba(15,23,42,.96);border:1px solid rgba(148,163,184,.2);color:#fff;padding:13px 20px;border-radius:13px;font-size:13.5px;font-weight:600;box-shadow:0 16px 40px rgba(2,6,23,.6);opacity:0;pointer-events:none;transition:opacity .3s,transform .3s;max-width:90vw}
.wp-toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
.wp-toast.ok{border-color:rgba(52,211,153,.4)}.wp-toast.err{border-color:rgba(248,113,113,.4)}
.wp-meter{display:flex;gap:5px;margin-top:8px}
.wp-meter i{flex:1;height:4px;border-radius:99px;background:rgba(255,255,255,.1);transition:background .25s}
.wp-success-ring{width:80px;height:80px;margin:6px auto 14px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:radial-gradient(circle at 35% 30%,rgba(52,211,153,.3),rgba(16,185,129,.08));border:1px solid rgba(52,211,153,.4);box-shadow:0 0 34px rgba(16,185,129,.3);animation:wpPop .5s cubic-bezier(.2,1.4,.4,1) both}
@keyframes wpPop{from{transform:scale(.6);opacity:0}to{transform:scale(1);opacity:1}}
.wp-wallet-card{display:flex;align-items:center;justify-content:space-between;gap:12px;background:rgba(255,255,255,.045);border:1px solid rgba(255,255,255,.12);border-radius:15px;padding:13px 14px}
.wp-wallet-main{display:flex;align-items:center;gap:11px;min-width:0}.wp-wallet-copy{min-width:0}.wp-wallet-icon{width:34px;height:34px;border-radius:10px;object-fit:contain;flex:none;background:rgba(255,255,255,.06);padding:4px}.wp-wallet-method{font-size:14px;font-weight:900;color:#fff}.wp-wallet-detail{margin-top:3px;font-size:12px;color:#9DACCB;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:210px}
.wp-wallet-change{flex:none;border:1px solid rgba(96,165,250,.4);background:rgba(59,130,246,.14);color:#BFDBFE;border-radius:10px;padding:9px 12px;font-size:12px;font-weight:900;cursor:pointer;text-transform:uppercase}
.wp-wallet-change:hover{background:rgba(59,130,246,.24)}
.wp-wallet-overlay{display:none;position:absolute;inset:0;z-index:20;background:rgba(7,13,27,.88);backdrop-filter:blur(8px);-webkit-backdrop-filter:blur(8px);border-radius:24px;padding:14px;align-items:center;justify-content:center}
.wp-wallet-panel{width:100%;max-width:340px;background:linear-gradient(168deg,rgba(23,34,63,.98),rgba(11,18,38,.98));border:1px solid rgba(255,255,255,.12);border-radius:18px;padding:14px;box-shadow:0 24px 70px rgba(2,6,23,.65)}
.wp-wallet-panel h3{margin:0 0 10px;text-align:center;font-size:16px}
.wp-wallet-options{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin-bottom:12px}
.wp-wallet-option{border:1px solid rgba(255,255,255,.12);background:rgba(255,255,255,.045);border-radius:12px;padding:9px;text-align:left;color:#fff;min-width:0}
.wp-wallet-option.active{border-color:#34D399;background:rgba(16,185,129,.10)}
.wp-wallet-option-head{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:5px}
.wp-wallet-option-name{display:flex;align-items:center;gap:7px;min-width:0}
.wp-wallet-option-name img{width:22px;height:22px;border-radius:7px;object-fit:contain;background:rgba(255,255,255,.06);padding:2px;flex:none}
.wp-wallet-option-title{font-size:12.5px;font-weight:900;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.wp-wallet-option-detail{min-height:30px;font-size:10.5px;color:#9DACCB;line-height:1.35;word-break:break-word;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.wp-wallet-option-actions{display:flex;gap:6px;margin-top:8px}
.wp-wallet-mini{flex:1;border:0;border-radius:8px;padding:7px 6px;font-size:10px;font-weight:900;cursor:pointer;text-transform:uppercase;color:#E2E8F0;background:rgba(255,255,255,.08)}
.wp-wallet-mini.primary{color:#04261B;background:linear-gradient(135deg,#34D399,#059669)}
.wp-wallet-mini:disabled{opacity:.45;cursor:not-allowed}
.wp-wallet-edit{display:none;margin-top:12px}
.wp-wallet-actions{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:10px}.wp-wallet-actions .wp-btn{min-height:42px;padding:11px 10px;font-size:12px}
@media (max-width:480px){.wp-card{padding:26px 18px 20px}.wp-title{font-size:21px}.wp-wallet-overlay{padding:10px}.wp-wallet-panel{max-width:100%;padding:13px}.wp-wallet-card{padding:11px 12px}.wp-wallet-icon{width:30px;height:30px}.wp-wallet-change{padding:8px 10px;font-size:11px}.wp-wallet-detail{max-width:170px;font-size:11px}}
</style>
<link rel="stylesheet" href="../assets/css/cosmos.css?v=<?= htmlspecialchars((string) (@filemtime(__DIR__ . '/../assets/css/cosmos.css') ?: time()), ENT_QUOTES, 'UTF-8') ?>">
<?php waizRenderHeadAds($adPageKey, $adUser, 'before_head'); ?>
</head>
<body>
<?php include __DIR__ . '/../includes/background.php'; ?>
<main class="wp-main">
<?php if ($eb !== '' || $t !== '') { /* eyebrow rendered by page in card */ } ?>
<?php
    }
}

if (!function_exists('waizProtectedFoot')) {
    function waizProtectedFoot(): void {
        $adPageKey = waizProtectedAdPageKey();
        $adUser = waizProtectedAdUser();
        ?>
</main>
<script src="../assets/js/waiz-peso-format.js?v=<?= (int) (@filemtime(__DIR__ . '/../assets/js/waiz-peso-format.js') ?: time()) ?>" data-currency-symbol="<?= htmlspecialchars((string) (($adUser && function_exists('waizUserRegionInfo')) ? (waizUserRegionInfo((int) $adUser['id'])['symbol'] ?? '₱') : '₱'), ENT_QUOTES, 'UTF-8') ?>"></script>
<div class="wp-toast" id="wpToast"></div>
<script>
const WAIZ_CSRF = document.querySelector('meta[name="waiz-csrf"]').getAttribute('content');
const WP_WALLET_CONFIG = <?= json_encode(function_exists('waizWalletMethods') ? waizWalletMethods() : [], JSON_UNESCAPED_SLASHES) ?>;
window.wpWalletMethods = window.wpWalletMethods || Object.keys(WP_WALLET_CONFIG);
window.wpWalletIcon = window.wpWalletIcon || function (method) {
    const cfg = WP_WALLET_CONFIG[method] || {};
    return '../images/icons/' + (cfg.icon || 'point.ico');
};
window.wpWalletValidate = window.wpWalletValidate || function (method, name, number) {
    const cfg = WP_WALLET_CONFIG[method] || {};
    const value = String(number || '').trim();
    if (!String(name || '').trim() || !value) return { error: 'Account name and account details are required.' };
    if (cfg.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) return { error: 'Enter a valid ' + (cfg.label || method) + ' email address.' };
    if (cfg.type === 'ph_mobile' && !/^\d{11}$/.test(value)) return { error: 'Enter a valid 11-digit ' + (cfg.label || method) + ' number.' };
    if (cfg.type === 'account' && !/^[A-Za-z0-9 -]{6,34}$/.test(value)) return { error: 'Enter a valid ' + (cfg.label || method) + ' account number.' };
    if (cfg.type === 'ton' && !/^[A-Za-z0-9:_-]{36,128}$/.test(value)) return { error: 'Enter a valid TON wallet address.' };
    if (cfg.type === 'crypto' && !/^[A-Za-z0-9:_-]{24,128}$/.test(value)) return { error: 'Enter a valid ' + (cfg.label || method) + ' wallet address.' };
    if (cfg.type === 'bank' && (value.length < 8 || value.length > 160)) return { error: 'Enter bank name and account number/IBAN.' };
    if (!['email', 'ph_mobile', 'account', 'ton', 'crypto', 'bank'].includes(cfg.type) && !/^[A-Za-z0-9@.+_$: -]{3,100}$/.test(value)) return { error: 'Enter valid ' + (cfg.label || method) + ' account details.' };
    return null;
};
// All protected pages reuse index.php's proven AJAX actions over same-origin
// fetch, carrying the CSRF token. index.php sits one directory up.
async function waizPost(action, data) {
    const fd = new FormData();
    fd.append('action', action);
    fd.append('csrf_token', WAIZ_CSRF);
    Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    try {
        const res = await fetch('../index.php', {
            method: 'POST', body: fd, credentials: 'same-origin',
            headers: { 'X-Waiz-CSRF': WAIZ_CSRF }
        });
        return await res.json();
    } catch (e) { return { ok: false, msg: 'Network error. Please try again.' }; }
}
function wpToast(msg, kind) {
    const t = document.getElementById('wpToast');
    if (!t) return;
    t.textContent = msg; t.className = 'wp-toast show' + (kind ? ' ' + kind : '');
    clearTimeout(t._h); t._h = setTimeout(function () { t.className = 'wp-toast'; }, 3200);
}
function wpToggleEye(btn) {
    const inp = btn.parentElement.querySelector('input');
    if (!inp) return;
    inp.type = inp.type === 'password' ? 'text' : 'password';
    btn.dataset.shown = inp.type === 'text' ? '1' : '0';
}
function wpLoad(btn, on, label) {
    if (!btn) return;
    if (on) { btn.dataset.txt = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="spin"></span> ' + (label || 'Please wait...'); }
    else { btn.disabled = false; if (btn.dataset.txt) btn.innerHTML = btn.dataset.txt; }
}
// Persist text inputs across accidental reloads so values never clear.
function wpPersist(formId) {
    const root = document.getElementById(formId);
    if (!root) return;
    root.querySelectorAll('input[data-persist]').forEach(function (inp) {
        const key = 'wp_' + formId + '_' + inp.id;
        if (inp.type !== 'password') {
            const saved = sessionStorage.getItem(key);
            if (saved !== null && !inp.value) inp.value = saved;
            inp.addEventListener('input', function () { sessionStorage.setItem(key, inp.value); });
        }
    });
}
function wpClearPersist(formId) {
    Object.keys(sessionStorage).forEach(function (k) { if (k.indexOf('wp_' + formId + '_') === 0) sessionStorage.removeItem(k); });
}
function wpWalletLabel(method) {
    const state = window.wpWalletState || {};
    const w = (state.wallets && state.wallets[method]) || {};
    if (w.name || w.number) return (w.name || method) + (w.number ? ' · ' + w.number : '');
    return method + ' · Empty';
}
function wpWalletRender() {
    const state = window.wpWalletState;
    if (!state) return;
    const method = state.selected || 'GCash';
    const selectedLabel = document.getElementById('wpWalletSelectedMethod');
    const detail = document.getElementById('wpWalletSelectedDetail');
    const icon = document.getElementById('wpWalletSelectedIcon');
    if (selectedLabel) selectedLabel.textContent = method;
    if (detail) detail.textContent = wpWalletLabel(method);
    if (icon) {
        icon.onerror = function () { this.onerror = null; this.src = '../images/learnify-logo-256.png'; };
        icon.src = window.wpWalletIcon ? window.wpWalletIcon(method) : ('../images/icons/' + (method === 'Maya' ? 'maya' : 'gcash') + '.ico');
    }
    (window.wpWalletMethods || ['GCash', 'Maya']).forEach(function (m) {
        const card = document.querySelector('.wp-wallet-option[data-method="' + m + '"]');
        const d = document.getElementById('wpWallet' + m + 'Detail');
        const select = document.getElementById('wpWallet' + m + 'Select');
        const w = (state.wallets && state.wallets[m]) || {};
        if (card) card.classList.toggle('active', method === m);
        if (d) d.textContent = wpWalletLabel(m);
        if (select) select.disabled = !(w.name && w.number);
    });
    if (typeof window.wpWalletChanged === 'function') window.wpWalletChanged(method, state.wallets[method] || {});
}
function wpWalletOpen() {
    const ov = document.getElementById('wpWalletOverlay');
    if (ov) { ov.style.display = 'flex'; wpWalletRender(); }
}
function wpWalletClose() {
    const ov = document.getElementById('wpWalletOverlay');
    const editOv = document.getElementById('wpWalletEditOverlay');
    const edit = document.getElementById('wpWalletEdit');
    const err = document.getElementById('wpWalletError');
    if (ov) ov.style.display = 'none';
    if (editOv) editOv.style.display = 'none';
    if (edit) edit.style.display = 'none';
    if (err) err.textContent = '';
}
function wpWalletEditClose() {
    const editOv = document.getElementById('wpWalletEditOverlay');
    const edit = document.getElementById('wpWalletEdit');
    const err = document.getElementById('wpWalletError');
    if (editOv) editOv.style.display = 'none';
    if (edit) edit.style.display = 'none';
    if (err) err.textContent = '';
    wpWalletOpen();
}
function wpWalletSelect(method) {
    const state = window.wpWalletState || {};
    const w = (state.wallets && state.wallets[method]) || {};
    if (!w.name || !w.number) { wpWalletEdit(method); return; }
    state.selected = method;
    window.wpWalletState = state;
    wpWalletRender();
    waizPost('update_wallet', { method: method, acc_name: w.name, acc_number: w.number }).then(function (res) {
        if (res && res.ok) {
            state.wallets = res.wallets || state.wallets || {};
            state.selected = method;
            window.wpWalletState = state;
            wpWalletRender();
            wpWalletClose();
            wpToast(method + ' selected.', 'ok');
            return;
        }
        const msg = (res && res.msg) || 'Failed to select wallet.';
        const err = document.getElementById('wpWalletError');
        if (err) err.textContent = msg;
        wpToast(msg, 'err');
    });
}
function wpWalletEdit(method) {
    const state = window.wpWalletState || {};
    const w = (state.wallets && state.wallets[method]) || {};
    state.editing = method;
    window.wpWalletState = state;
    const chooser = document.getElementById('wpWalletOverlay');
    const editOverlay = document.getElementById('wpWalletEditOverlay');
    if (chooser) chooser.style.display = 'none';
    if (editOverlay) editOverlay.style.display = 'flex';
    document.getElementById('wpWalletEditTitle').textContent = 'Edit ' + method + ' Wallet';
    document.getElementById('wpWalletName').value = w.name || '';
    document.getElementById('wpWalletNumber').value = w.number || '';
    const cfg = WP_WALLET_CONFIG[method] || {};
    document.getElementById('wpWalletName').placeholder = (cfg.label || method) + ' account name';
    document.getElementById('wpWalletNumber').placeholder = cfg.placeholder || ((cfg.label || method) + ' account details');
    document.getElementById('wpWalletNumber').type = cfg.type === 'email' ? 'email' : (cfg.type === 'ph_mobile' ? 'tel' : 'text');
    document.getElementById('wpWalletNumber').inputMode = cfg.type === 'email' ? 'email' : (cfg.type === 'ph_mobile' ? 'numeric' : 'text');
    document.getElementById('wpWalletNumber').maxLength = cfg.type === 'bank' ? 160 : (['ton', 'crypto'].includes(cfg.type) ? 128 : (cfg.type === 'ph_mobile' ? 11 : 100));
    document.getElementById('wpWalletError').textContent = '';
    document.getElementById('wpWalletEdit').style.display = 'block';
}
function wpWalletSave() {
    const state = window.wpWalletState || {};
    const method = state.editing || state.selected || 'GCash';
    const name = document.getElementById('wpWalletName').value.trim();
    const number = document.getElementById('wpWalletNumber').value.trim();
    const err = document.getElementById('wpWalletError');
    const btn = document.getElementById('wpWalletSaveBtn');
    err.textContent = '';
    const validator = (window.wpWalletValidate && window.wpWalletValidate(method, name, number)) || null;
    if (validator && validator.error) { err.textContent = validator.error; return; }
    if (!validator && (!name || !/^\d{11}$/.test(number))) { err.textContent = 'Enter a valid wallet name and 11-digit number.'; return; }
    wpLoad(btn, true, 'Saving...');
    waizPost('update_wallet', { method: method, acc_name: name, acc_number: number }).then(function (res) {
        wpLoad(btn, false);
        if (!res || !res.ok) { err.textContent = (res && res.msg) || 'Failed to save wallet.'; return; }
        state.wallets = res.wallets || state.wallets || {};
        state.wallets[method] = { name: name, number: number };
        state.selected = method;
        window.wpWalletState = state;
        wpWalletRender();
        document.getElementById('wpWalletEdit').style.display = 'none';
        const editOverlay = document.getElementById('wpWalletEditOverlay');
        if (editOverlay) editOverlay.style.display = 'none';
        wpToast((res && res.msg) || 'Wallet saved.', 'ok');
    });
}
function wpWalletInit(initial) {
    window.wpWalletState = {
        selected: (initial && initial.method) || 'GCash',
        wallets: (initial && initial.wallets) || (window.wpWalletMethods || ['GCash', 'Maya']).reduce(function (acc, method) {
            acc[method] = { name: method === 'GCash' ? ((initial && initial.name) || '') : '', number: method === 'GCash' ? ((initial && initial.number) || '') : '' };
            return acc;
        }, {})
    };
    wpWalletRender();
    waizPost('get_wallet', {}).then(function (res) {
        if (res && res.ok) {
            window.wpWalletState.selected = res.method || window.wpWalletState.selected;
            window.wpWalletState.wallets = res.wallets || window.wpWalletState.wallets;
            wpWalletRender();
        }
    });
}
async function wpGoogleLogin(btn) {
    const card = btn ? btn.closest('.wp-card') : document;
    const err = card ? card.querySelector('.wp-error') : null;
    if (err) err.textContent = '';
    if (typeof window.firebaseGoogleSignIn !== 'function') {
        if (err) err.textContent = 'Google sign-in is still loading. Please try again.';
        return;
    }
    wpLoad(btn, true, 'Opening Google...');
    try {
        const googleResult = await window.firebaseGoogleSignIn();
        const credential = String((googleResult && googleResult.credential) || '').trim();
        const photo = String((googleResult && googleResult.photo) || '');
        if (!credential) {
            throw new Error('Google sign-in did not return a valid token.');
        }
        wpLoad(btn, true, 'Signing in...');
        const res = await waizPost('google_login', { credential: credential, photo: photo });
        if (!res || !res.ok) {
            throw new Error((res && res.msg) || 'Google sign-in failed.');
        }
        wpToast('Signed in with Google. Redirecting...', 'ok');
        setTimeout(function () { window.location.href = '../index.php'; }, 550);
    } catch (error) {
        const code = String((error && error.code) || '');
        if (code !== 'auth/popup-closed-by-user' && code !== 'auth/cancelled-popup-request') {
            if (err) err.textContent = String((error && error.message) || 'Google sign-in failed.');
        }
        wpLoad(btn, false);
    }
}
</script>
<script type="module">
  import { initializeApp } from "https://www.gstatic.com/firebasejs/12.12.1/firebase-app.js";
  import { getAuth, GoogleAuthProvider, signInWithPopup } from "https://www.gstatic.com/firebasejs/12.12.1/firebase-auth.js";

  const firebaseConfig = {
    apiKey: "AIzaSyB8xQMc0OB4tC2SjcI7XQnEOAmc6Pd5Il0",
    authDomain: "waiz-support.firebaseapp.com",
    projectId: "waiz-support",
    storageBucket: "waiz-support.firebasestorage.app",
    messagingSenderId: "757219126931",
    appId: "1:757219126931:web:965ab528467ca697946766",
    measurementId: "G-8WKLCSTDW1"
  };

  const app = initializeApp(firebaseConfig);
  const auth = getAuth(app);
  const googleProvider = new GoogleAuthProvider();
  googleProvider.setCustomParameters({ prompt: "select_account" });
  googleProvider.addScope("email");
  googleProvider.addScope("profile");

  window.firebaseGoogleSignIn = async function firebaseGoogleSignIn() {
    const result = await signInWithPopup(auth, googleProvider);
    const credential = GoogleAuthProvider.credentialFromResult(result);
    const idToken = String((credential && credential.idToken) || "").trim();
    const email = String((result && result.user && result.user.email) || "").trim();
    const photo = String((result && result.user && result.user.photoURL) || "").trim();
    if (!idToken) {
      throw new Error("Google sign-in did not return an ID token.");
    }
    return { credential: idToken, email: email, photo: photo };
  };
</script>
<?php waizRenderDirectAdScript($adPageKey, $adUser); ?>
<script src="../assets/js/cosmos.js?v=<?= htmlspecialchars((string) (@filemtime(__DIR__ . '/../assets/js/cosmos.js') ?: time()), ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
<?php
    }
}

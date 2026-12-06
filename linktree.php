<?php
/**
 * Waiz Earn — public link pages (waizearn.com/<slug>, /linktree/<slug>).
 *
 * Pages and links are managed in the dashboard (Linktree manager); the data
 * logic below is unchanged: slug normalisation, active-only pages, active links
 * that have a URL, 404 for anything else.
 *
 * 2026-11-04 (Crystal Odyssey): same system as the main site — self-hosted
 * fonts instead of Google Fonts, a chamfered crystal card, slow light that stops
 * for reduced motion. The hard-coded "Direct download / Reward task" chips are
 * gone: they claimed things about links this page cannot verify. In their place
 * is a safety line that is always true. Empty fields fall back to neutral text.
 */
require_once __DIR__ . '/functions.php';

$slug = normalizeLinktreeSlug((string) ($_GET['slug'] ?? ''));
if ($slug === '') {
    http_response_code(404);
    exit('Page not found.');
}

$page = getLinktreePageBySlug($slug);
if (!is_array($page) || empty($page) || empty($page['active'])) {
    // Waiz Link Studio (2026-11-15): a page published to waizearn.com/<slug> in Dashboard › Company › Link Pages.
    // Linktree slugs above always win (Link Studio never publishes to one of them).
    if (is_file(__DIR__ . '/apps/lib/public.php')) {
        try {
            require_once __DIR__ . '/apps/lib/public.php';
            wlMaybeRunScheduled();
            if (wlServeLive('path', $slug, wlRouteUrl('path', $slug))) exit;
        } catch (Throwable $e) {
            error_log('Link Studio (path): ' . $e->getMessage());
        }
    }
    http_response_code(404);
    exit('Page not found.');
}

$title = trim((string) ($page['title'] ?? ''));
$heroText = trim((string) ($page['hero_text'] ?? ''));
$effectText = trim((string) ($page['effect_text'] ?? ''));
$appLink = trim((string) ($page['app_link'] ?? ''));
$imagePath = trim((string) ($page['image_path'] ?? ''));
$imageUrl = $imagePath !== '' ? buildLinktreeAssetUrl($imagePath) : '';
$links = getLinktreePageLinks((int) ($page['id'] ?? 0));

// Only links that are switched on AND actually have a URL ever reach the page.
$visibleLinks = array_values(array_filter($links, static function (array $link): bool {
    return trim((string) ($link['url'] ?? '')) !== ''
        && (!isset($link['active']) || (int) $link['active'] === 1);
}));

$pageTitle = $title !== '' ? $title : 'Waiz Earn link';
$pageDesc  = $effectText !== '' ? $effectText : ($heroText !== '' ? $heroText : 'A link page published by Waiz Earn.');
// Absolute URL for social cards — a landing page's whole job is to be shared.
$scheme = (($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['SERVER_PORT'] ?? '') == 443) ? 'https' : 'http';
$canonical = $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? '') . (string) ($_SERVER['REQUEST_URI'] ?? '');
$ogImage = $imageUrl !== '' ? $imageUrl : '';
if ($ogImage !== '' && !preg_match('#^https?://#i', $ogImage)) {
    $ogImage = $scheme . '://' . (string) ($_SERVER['HTTP_HOST'] ?? '') . '/' . ltrim($ogImage, '/');
}
// Pages are served from the site root or /linktree/<slug>, so assets use the site base, never a relative path.
$base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/linktree.php'))), '/') . '/';
$h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$ver = static function (string $rel): string {
    $abs = __DIR__ . '/' . $rel;
    return $rel . '?v=' . (is_file($abs) ? (string) filemtime($abs) : '1');
};
$host = static function (string $url): string {
    $hst = (string) (parse_url($url, PHP_URL_HOST) ?? '');
    return preg_replace('/^www\./i', '', $hst) ?: '';
};
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#050914">
<meta name="color-scheme" content="dark">
<title><?= $h($pageTitle) ?></title>
<meta name="description" content="<?= $h($pageDesc) ?>">
<link rel="canonical" href="<?= $h($canonical) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Waiz Earn">
<meta property="og:title" content="<?= $h($pageTitle) ?>">
<meta property="og:description" content="<?= $h($pageDesc) ?>">
<meta property="og:url" content="<?= $h($canonical) ?>">
<?php if ($ogImage !== ''): ?><meta property="og:image" content="<?= $h($ogImage) ?>"><?php endif; ?>
<meta name="twitter:card" content="<?= $ogImage !== '' ? 'summary_large_image' : 'summary' ?>">
<link rel="icon" href="<?= $h($base) ?>favicon.ico" sizes="any">
<link rel="preload" as="font" type="font/woff2" crossorigin href="<?= $h($base) ?>assets/waiz/fonts/manrope-latin.v1.woff2">
<style>
@font-face{font-family:"Manrope";font-weight:500 800;font-display:swap;src:url("<?= $h($base) ?>assets/waiz/fonts/manrope-latin.v1.woff2") format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2212}
@font-face{font-family:"Manrope";font-weight:500 800;font-display:swap;src:url("<?= $h($base) ?>assets/waiz/fonts/manrope-latin-ext.v1.woff2") format("woff2");unicode-range:U+0100-02BA,U+02BD-02C5,U+02C7-02CC,U+02CE-02D7,U+02DD-02FF,U+1E00-1E9F,U+20A0-20C4}
@font-face{font-family:"Inter";font-weight:400 700;font-display:swap;src:url("<?= $h($base) ?>assets/waiz/fonts/inter-latin.v1.woff2") format("woff2");unicode-range:U+0000-00FF,U+0131,U+0152-0153,U+02BB-02BC,U+02C6,U+02DA,U+02DC,U+2000-206F,U+20AC,U+2122,U+2212}
:root{color-scheme:dark;--bg:#050914;--text:#F5F7FC;--text-2:#C4D1DF;--text-3:#A3B2C4;--line:rgba(186,201,218,.16);--mint:#8AF2D7;--lilac:#D7A5FF;--iris:#8B6DFF;--cta-a:#4C55E0;--cta-b:#8B3FE0;--ease:cubic-bezier(.22,1,.36,1);
  --f-d:"Manrope","Inter",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--f-b:"Inter","Manrope",system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;background:var(--bg)}
body{font-family:var(--f-b);color:var(--text);line-height:1.55;-webkit-font-smoothing:antialiased;display:grid;grid-template-columns:minmax(0,1fr);place-items:center;min-height:100vh;min-height:100svh;padding:max(20px,env(safe-area-inset-top)) 16px max(24px,env(safe-area-inset-bottom));overflow-x:clip}
a{color:inherit}
:focus-visible{outline:2px solid #fff;outline-offset:3px;box-shadow:0 0 0 2px #050914,0 0 0 6px #050914}
.scene{position:fixed;inset:0;z-index:0;pointer-events:none;overflow:hidden;background:radial-gradient(70% 50% at 50% 30%,rgba(139,109,255,.22),transparent 70%),radial-gradient(90% 60% at 50% 100%,rgba(138,242,215,.14),transparent 65%),linear-gradient(180deg,#0A0F24,#04060D 85%)}
.veil{position:absolute;width:80vmax;height:80vmax;border-radius:50%;opacity:.55;mix-blend-mode:screen;will-change:transform}
.veil.a{left:-45vmax;top:-30vmax;background:radial-gradient(closest-side,rgba(138,242,215,.28),transparent 70%);animation:va 24s ease-in-out infinite alternate}
.veil.b{right:-45vmax;top:-20vmax;background:radial-gradient(closest-side,rgba(215,165,255,.26),transparent 70%);animation:vb 29s ease-in-out infinite alternate}
@keyframes va{to{transform:translate3d(8vmax,6vmax,0) scale(1.08)}}
@keyframes vb{to{transform:translate3d(-7vmax,5vmax,0) scale(.94)}}
.arch{position:absolute;left:50%;top:50%;width:min(560px,120vw);translate:-50% -54%;opacity:.5}
.arch path{fill:none;stroke-linecap:round}
.arch .g{stroke:url(#ltg);stroke-width:2;opacity:.6}
.arch .r{stroke:#fff;stroke-width:2.5;stroke-dasharray:60 940;animation:run 13s linear infinite;opacity:.75}
@keyframes run{from{stroke-dashoffset:1000}to{stroke-dashoffset:0}}
.water{position:absolute;left:-10%;right:-10%;bottom:0;height:34%;opacity:.12;mix-blend-mode:screen;background:repeating-linear-gradient(177deg,transparent 0 18px,rgba(138,242,215,.9) 19px 20px,transparent 21px 42px);-webkit-mask-image:linear-gradient(180deg,transparent,#000 40%,transparent);mask-image:linear-gradient(180deg,transparent,#000 40%,transparent);animation:wv 17s linear infinite alternate}
@keyframes wv{from{transform:translate3d(-3%,0,0) skewX(-5deg)}to{transform:translate3d(3%,6px,0) skewX(4deg)}}
.wrap{position:relative;z-index:1;width:min(100%,460px);display:grid;gap:16px}
.card{position:relative;--c:22px;animation:rise .7s var(--ease) both}
.ring,.in{clip-path:polygon(var(--c) 0,calc(100% - var(--c)) 0,100% var(--c),100% calc(100% - var(--c)),calc(100% - var(--c)) 100%,var(--c) 100%,0 calc(100% - var(--c)),0 var(--c))}
.ring{position:absolute;inset:0;background:linear-gradient(140deg,rgba(255,255,255,.9),rgba(138,242,215,.85) 28%,rgba(180,190,255,.35) 55%,rgba(215,165,255,.85) 85%,rgba(255,255,255,.65))}
.in{position:relative;margin:1.5px;--c:21.4px;padding:30px 22px 22px;background:linear-gradient(180deg,rgba(14,20,42,.97),rgba(7,11,24,.97));display:grid;gap:15px;text-align:center;overflow:hidden}
.in::before{content:"";position:absolute;inset:-40% -20% auto;height:70%;background:radial-gradient(closest-side,rgba(139,109,255,.22),transparent 72%);pointer-events:none}
.in::after{content:"";position:absolute;inset:0;pointer-events:none;background:linear-gradient(115deg,transparent 35%,rgba(255,255,255,.07) 48%,transparent 60%) 0 0/260% 100% no-repeat;animation:sheen 8s ease-in-out infinite}
@keyframes sheen{0%,55%{background-position:130% 0}100%{background-position:-130% 0}}
.logo{position:relative;width:104px;height:104px;margin:0 auto;border-radius:28px;display:grid;place-items:center;overflow:hidden;background:#0B1124;border:1px solid var(--line);box-shadow:0 18px 40px -16px rgba(0,0,0,.8),0 0 0 6px rgba(139,109,255,.08);animation:pop .7s var(--ease) .08s both}
.logo img{width:100%;height:100%;object-fit:contain}
.logo.fallback{background:radial-gradient(circle at 30% 25%,rgba(255,255,255,.18),transparent 45%),linear-gradient(140deg,#13203F,#0A1022)}
.logo.fallback img{width:62%;height:auto}
.eyebrow{margin:0;font:600 .75rem/1.4 ui-monospace,Consolas,monospace;letter-spacing:.08em;text-transform:uppercase;color:var(--mint)}
h1{margin:0;font-family:var(--f-d);font-weight:700;font-size:clamp(1.5rem,5.6vw,1.875rem);line-height:1.15;letter-spacing:-.025em;text-wrap:balance}
.hero{margin:0;color:var(--text-2);font-size:.96875rem;text-wrap:pretty}
.effect{position:relative;margin:0;padding:14px 16px 14px 18px;border-radius:16px;text-align:left;background:linear-gradient(135deg,rgba(138,242,215,.08),rgba(215,165,255,.08));border:1px solid var(--line);font-weight:600;font-size:.9375rem}
.effect::before{content:"";position:absolute;left:0;top:12px;bottom:12px;width:3px;border-radius:0 3px 3px 0;background:linear-gradient(180deg,var(--mint),var(--lilac))}
.actions{display:grid;gap:10px;margin-top:2px}
.btn{position:relative;isolation:isolate;overflow:hidden;display:flex;align-items:center;justify-content:center;gap:10px;min-height:54px;padding:12px 18px;border-radius:999px;text-decoration:none;font-family:var(--f-b);font-weight:650;font-size:1rem;border:1px solid rgba(186,201,218,.26);background:rgba(10,16,32,.7);color:var(--text);transition:transform .2s var(--ease),border-color .2s,box-shadow .3s}
.btn svg{width:20px;height:20px;flex:none}
.btn{flex-wrap:wrap;row-gap:2px}.btn .host{flex-basis:100%;text-align:center;font-weight:500;font-size:.8125rem;color:var(--text-3);overflow-wrap:anywhere}.btn.primary .host{color:rgba(255,255,255,.78)}
.btn::after{content:"";position:absolute;inset:-2px;z-index:-1;background:linear-gradient(105deg,transparent 38%,rgba(255,255,255,.3) 50%,transparent 62%);transform:translateX(-130%)}
.btn:hover::after,.btn:focus-visible::after{transform:translateX(130%);transition:transform .36s var(--ease)}
.btn:hover{transform:translateY(-2px);border-color:rgba(186,201,218,.45)}
.btn:active{transform:scale(.98)}
.btn.primary{border-color:rgba(255,255,255,.22);color:#fff;background:linear-gradient(100deg,var(--cta-a),var(--cta-b));box-shadow:inset 0 1px 0 rgba(255,255,255,.28),0 14px 34px -14px rgba(118,84,255,.9)}
.safe{display:flex;gap:10px;align-items:flex-start;margin:4px 0 0;padding-top:14px;border-top:1px solid var(--line);text-align:left;color:var(--text-3);font-size:.8125rem;line-height:1.5}
.safe svg{width:16px;height:16px;flex:none;margin-top:2px;color:var(--mint)}
.foot{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:6px 14px;color:var(--text-3);font-size:.8125rem}
.foot a{display:inline-flex;align-items:center;gap:8px;min-height:40px;text-decoration:none}
.foot a:hover{color:var(--text);text-decoration:underline}
.foot .brand{font-family:var(--f-d);font-weight:700;color:var(--text);font-size:.9375rem}
.foot .brand img{width:30px;height:auto}
@keyframes rise{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}
@keyframes pop{from{opacity:0;transform:scale(.86)}to{opacity:1;transform:none}}
@media (max-width:380px){.in{padding:24px 16px 18px}.logo{width:88px;height:88px;border-radius:24px}}
@media (prefers-reduced-motion:reduce){*,*::before,*::after{animation:none!important;transition:none!important}.arch .r{display:none}}
</style>
</head>
<body>
<div class="scene" aria-hidden="true">
  <div class="veil a"></div><div class="veil b"></div>
  <svg class="arch" viewBox="0 0 600 700"><defs><linearGradient id="ltg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#8AF2D7"/><stop offset="1" stop-color="#D7A5FF"/></linearGradient></defs><path class="g" pathLength="1000" d="M90 690V300A210 210 0 0 1 510 300V690"/><path class="r" pathLength="1000" d="M90 690V300A210 210 0 0 1 510 300V690"/></svg>
  <div class="water"></div>
</div>
<main class="wrap">
  <article class="card" aria-labelledby="ltTitle">
    <div class="ring" aria-hidden="true"></div>
    <div class="in">
      <div class="logo<?= $imageUrl === '' ? ' fallback' : '' ?>">
        <?php if ($imageUrl !== ''): ?>
          <img src="<?= $h($imageUrl) ?>" alt="" width="104" height="104" decoding="async"
               onerror="this.onerror=null;this.src='<?= $h($base . $ver('assets/waiz/img/brand/waiz-128.webp')) ?>';this.parentNode.classList.add('fallback')">
        <?php else: ?>
          <img src="<?= $h($base . $ver('assets/waiz/img/brand/waiz-128.webp')) ?>" alt="" width="128" height="79" decoding="async">
        <?php endif; ?>
      </div>
      <p class="eyebrow">Waiz Earn</p>
      <h1 id="ltTitle"><?= $h($title !== '' ? $title : 'Open link') ?></h1>
      <?php if ($heroText !== ''): ?><p class="hero"><?= $h($heroText) ?></p><?php endif; ?>
      <?php if ($effectText !== ''): ?><p class="effect"><?= $h($effectText) ?></p><?php endif; ?>
      <div class="actions">
        <?php if ($appLink !== ''): ?>
          <a class="btn primary" href="<?= $h($appLink) ?>" target="_blank" rel="noopener noreferrer">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>
            <span>Download now</span><span class="host"><?= $h($host($appLink)) ?></span><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">(opens in a new tab)</span>
          </a>
        <?php endif; ?>
        <?php foreach ($visibleLinks as $link): $label = trim((string) ($link['label'] ?? '')); $url = (string) $link['url']; ?>
          <a class="btn" href="<?= $h($url) ?>" target="_blank" rel="noopener noreferrer">
            <span><?= $h($label !== '' ? $label : 'Open link') ?></span><span class="host"><?= $h($host($url)) ?></span><span style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">(opens in a new tab)</span>
          </a>
        <?php endforeach; ?>
      </div>
      <p class="safe"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></svg><span>Follow only the instructions shown by the app or campaign owner. Waiz Earn never asks for your PIN, one-time codes or passwords, and never asks you to pay to receive a reward.</span></p>
    </div>
  </article>
  <footer class="foot">
    <a class="brand" href="<?= $h($base) ?>"><img src="<?= $h($base . $ver('assets/waiz/img/brand/waiz-128.webp')) ?>" alt="" width="128" height="79">Waiz Earn</a>
    <a href="<?= $h($base) ?>privacy.php">Privacy</a>
    <a href="<?= $h($base) ?>terms.php">Terms</a>
    <a href="<?= $h($base) ?>help.php">Help</a>
  </footer>
</main>
</body>
</html>

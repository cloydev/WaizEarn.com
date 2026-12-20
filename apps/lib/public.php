<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — answering public requests. Shared by apps/index.php (apps.waizearn.com) and linktree.php
 * (waizearn.com/<path>). A public request only ever reads the ACTIVE PUBLISHED VERSION of an address; drafts are shown
 * only through a signed, expiring preview link made in the dashboard. No session, no cookies.
 */
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/render.php';

function wlHeaders(bool $private): void
{
    if (headers_sent()) return;
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    // Only the dashboard (same site) may frame a link page — for the editor preview.
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'");
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    // Deployment marker: the dashboard's connection check looks for it to know apps.waizearn.com serves THIS app.
    header('X-Waiz-Link-Studio: 1');
    if ($private) {
        header('Cache-Control: no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
    } else {
        // Re-checked on every visit, so a new publication shows at once.
        header('Cache-Control: no-cache, max-age=0');
    }
}

/** The stats beacon next to the assets: ".../apps/assets/" → ".../apps/e.php" ("/assets/" → "/e.php" on the subdomain). */
function wlEventUrl(): string
{
    return substr(wlAssetBase(), 0, -strlen('assets/')) . 'e.php';
}

/** Serve the live page of an address. False when nothing is published there. */
function wlServeLive(string $kind, string $slug, string $canonical): bool
{
    $live = wlLive($kind, $slug);
    if (!$live) return false;
    [$doc, $pageId, $versionId] = $live;
    wlHeaders(false);
    echo wlRenderPage($doc, ['mode' => 'live', 'pageId' => $pageId, 'versionId' => $versionId, 'canonical' => $canonical, 'eventUrl' => wlEventUrl()]);
    return true;
}

/**
 * ?wl_preview=<token>. The token (made by the dashboard, 30 minutes) names "d<pageId>" — that page's current draft — or
 * "v<pageId>-<versionId>" — one published version. Never indexed, never cached, never counted.
 */
function wlServePreview(string $token): bool
{
    $p = wlVerify($token);
    if ($p === null) return false;
    $route = null;
    if (preg_match('/^d(\d{1,9})$/', $p, $m)) {
        $page = wlPage((int) $m[1]);
        if (!$page || $page['state'] === 'trash') return false;
        $doc = wlSnapshot($page['doc']);
        $route = wlRouteOf((int) $page['id']);
        $label = 'Draft preview · not public';
    } elseif (preg_match('/^v(\d{1,9})-(\d{1,9})$/', $p, $m)) {
        $doc = wlVersionDoc((int) $m[1], (int) $m[2]);
        if (!$doc) return false;
        $route = wlRouteOf((int) $m[1]);
        $label = 'Earlier version · preview';
    } else return false;
    wlHeaders(true);
    echo wlRenderPage($doc, ['mode' => 'preview', 'pageId' => 0, 'canonical' => $route ? wlRouteUrl($route['kind'], $route['slug']) : '', 'banner' => $label]);
    return true;
}

/** A small, branded "not available" page (404 by default, 503 when the database is down). */
function wlNotFound(int $code = 404, string $message = ''): void
{
    if (!headers_sent()) http_response_code($code);
    wlHeaders(true);
    $asset = wlAssetBase();
    $home = wlOnAppsHost() || !wlIsLocal() ? 'https://' . WL_MAIN_HOST . '/' : wlSiteBase();
    $msg = $message !== '' ? $message : ($code === 503 ? 'We’re updating this page. Please try again in a minute.' : 'The link may be old, or the page is being updated.');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<title>' . ($code === 503 ? 'Back soon' : 'Not available') . ' · Waiz</title><meta name="robots" content="noindex"><meta name="theme-color" content="#080D22">'
        . '<link rel="icon" href="' . wlH($asset . 'img/waiz-tile.webp') . '" type="image/webp">'
        . '<style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:radial-gradient(120% 60% at 50% -10%,rgba(138,70,255,.42),transparent 62%),radial-gradient(80% 50% at 100% 100%,rgba(66,216,255,.2),transparent 70%),#080D22;color:#EEF0FF;font:400 16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:center}'
        . 'main{max-width:360px}img{display:block;margin:0 auto 18px;border-radius:18px;box-shadow:0 14px 40px rgba(0,0,0,.45),0 0 40px rgba(138,70,255,.35)}h1{margin:0 0 8px;font-size:24px;line-height:1.2}p{margin:0 0 22px;color:#B6BCE0}'
        . 'a{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:0 22px;border-radius:999px;background:linear-gradient(135deg,#8A46FF,#42D8FF 160%);color:#fff;font-weight:700;text-decoration:none}</style></head>'
        . '<body><main><img src="' . wlH($asset . 'img/waiz-tile.webp') . '" width="72" height="72" alt="Waiz"><h1>' . ($code === 503 ? 'Back in a moment' : 'This page isn’t available') . '</h1>'
        . '<p>' . wlH($msg) . '</p><a href="' . wlH($home) . '">Go to waizearn.com</a></main></body></html>';
}

/**
 * A Waiz agent's copy of the published page (apps.waizearn.com/<link name>, Promoters 2026-11-19): every Telegram
 * Mini App link opens with the agent's invite (startapp=wpa_<code>) and a small line says who invited the visitor.
 * Only links that open a Mini App change (a startapp parameter or a t.me/<bot>/<app> address) — channels, groups and
 * other sites stay exactly as published.
 */
function wlAgentPage(string $html, array $agent): string
{
    $param = (string) ($agent['param'] ?? '');
    if (!preg_match('/^wpa_[a-z0-9]{6,16}$/', $param)) return $html;
    $html = (string) preg_replace_callback('~(href=")(https://t\.me/[^"]+)(")~i', static function (array $m) use ($param): string {
        $url = html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $p = parse_url($url);
        if (!is_array($p)) return $m[0];
        $path = trim((string) ($p['path'] ?? ''), '/');
        parse_str((string) ($p['query'] ?? ''), $q);
        $miniApp = array_key_exists('startapp', $q) || preg_match('~^[A-Za-z0-9_]{4,64}/[A-Za-z0-9_]{2,64}$~', $path);
        // A Waiz app's bot-chat link cannot carry an invite: open the app itself instead (main Mini App, or Learnify's
        // named one), so the friend lands in the app with the agent's invite.
        if (!$miniApp && preg_match('~^(?:hearnify_bot|paldearn_bot|waizearn_bot|choosewaizearn_bot|tracearn_bot)$~i', $path)) $miniApp = true;
        if (!$miniApp && strcasecmp($path, 'learnifyapp_bot') === 0) { $path = 'learnifyapp_bot/waizapp'; $miniApp = true; }
        if (!$miniApp || $path === '') return $m[0];
        $q['startapp'] = $param;
        return $m[1] . wlH('https://t.me/' . $path . '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986)) . $m[3];
    }, $html);
    $who = trim((string) ($agent['name'] ?? ''));
    $tt = (string) ($agent['tiktok'] ?? '');
    // The agent's invite link (2026-11-27): @waizearn_bot records the friend the moment they tap START. TikTok, Instagram and
    // Facebook open links in their own browser, which cannot always hand a t.me link to Telegram — so the code is shown
    // too: sent to @waizearn_bot, it counts the same (shared/promoter-agents.php waizAgentBotStart).
    // The hub's bot as it is now: @waizearn_bot, or @ChooseWaizEarn_Bot once the hub has moved (2026-12-19, shared/hub-bot.php).
    require_once dirname(__DIR__, 2) . '/shared/hub-bot.php';
    $bot = waizHubUsername();
    $code = strtoupper((string) ($agent['code'] ?? ''));
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $inApp = preg_match('~musical_ly|bytedance|tiktok~i', $ua) ? 'TikTok' : (preg_match('~instagram~i', $ua) ? 'Instagram' : (preg_match('~FBAN|FBAV|FB_IAB~', $ua) ? 'Facebook' : ''));
    $line = '<div class="wl-agent" role="note" style="position:relative;z-index:30;margin:0 auto;padding:10px 16px 12px;text-align:center;font:600 13px/1.4 system-ui,-apple-system,\'Segoe UI\',Roboto,sans-serif;'
        . 'color:#EEF0FF;background:linear-gradient(90deg,rgba(60,242,196,.18),rgba(139,124,255,.22));border-bottom:1px solid rgba(255,255,255,.08)">'
        // The page's own top bar (.wl-top, fixed, its round buttons in the corners) floats over the first line: keep it between them.
        . '<div style="padding:0 54px">Invited by <b>' . wlH($who !== '' ? $who : 'a Waiz agent') . '</b>' . ($tt !== '' ? ' · TikTok @' . wlH($tt) : '') . ' — start on Telegram, or open an app below.</div>'
        . '<a href="' . wlH('https://t.me/' . $bot . '?start=' . $param) . '" style="display:inline-flex;align-items:center;justify-content:center;min-height:42px;margin:10px 0 8px;padding:0 20px;'
        . 'border-radius:999px;background:linear-gradient(135deg,#2AABEE,#1E8FCB);color:#fff;font-weight:800;text-decoration:none">▶ Start @' . wlH($bot) . '</a>'
        . ($code !== '' ? '<div style="font-weight:500;font-size:12px;color:#C9CCE8">Telegram didn’t open? Search <b>@' . wlH($bot) . '</b>, tap Start and send the code <b style="color:#fff;letter-spacing:.06em">'
            . wlH($code) . '</b>' . ($inApp !== '' ? ' — or open this page in your phone’s browser (' . $inApp . ' menu › Open in browser).' : '.') . '</div>' : '')
        . '</div>';
    return (string) preg_replace('~(<body[^>]*>)~i', '$1' . $line, $html, 1);
}

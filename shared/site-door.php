<?php
declare(strict_types=1);
/**
 * The browser door of the Telegram Mini Apps (2026-11-14).
 *
 * waizearn.com/learnify/, /hearnify/ and /paldearn are Telegram Mini Apps. Inside Telegram they open exactly as before.
 * In an ordinary browser the same address now leads to the app's website on its own subdomain
 * (learnify.waizearn.com …), so the address bar shows the website and never waizearn.com/learnify.
 *
 *   waizSiteDoorRedirect($app, $trusted)  before any output — a visitor who followed a link from another website
 *                                         (a search result, a post) goes to the website at once: a 302 nobody caches.
 *   waizSiteDoorScript($app, $trusted)    first thing in <head> — the in-page check for everyone else.
 *
 * Telegram is never redirected:
 *  • every Mini App launch carries tgWebApp… parameters, and Telegram's WebViews expose TelegramWebviewProxy (Android,
 *    iOS, macOS), window.external.notify (Desktop) or a parent frame (Telegram Web) — the signals Telegram's own SDK
 *    relies on. Once seen they are remembered for the tab (sessionStorage), so reloads and in-app pages stay put;
 *  • a signed-in session ($trusted: only a Telegram launch creates one), a form post, a local or LAN copy and any host
 *    other than waizearn.com are never touched;
 *  • ?stay=app keeps a browser tab on the app, for the team checking something in a desktop browser.
 * Anything unexpected in the check — an error, a browser without sessionStorage — means: stay on the app.
 */

if (!function_exists('waizSiteDoorUrl')) {
    /** The app's website. */
    function waizSiteDoorUrl(string $app): string
    {
        return in_array($app, ['learnify', 'hearnify', 'paldearn'], true) ? 'https://' . $app . '.waizearn.com/' : 'https://waizearn.com/';
    }

    /** Only the live main domain, only plain page loads, never a signed-in or Telegram-launched request. */
    function waizSiteDoorApplies(bool $trusted): bool
    {
        if ($trusted) return false;
        $host = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if ($host !== 'waizearn.com' && $host !== 'www.waizearn.com') return false;
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method !== 'GET' && $method !== 'HEAD') return false;
        foreach (array_keys($_GET) as $k) {
            if (stripos((string) $k, 'tgWebApp') === 0) return false;
        }
        // Telegram for Android names itself on its WebView's requests.
        if (stripos((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''), 'telegram') !== false) return false;
        if (stripos((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'telegram') !== false) return false;
        return true;
    }

    /** A visitor who came from another website goes straight to the app's website. Call before any output. */
    function waizSiteDoorRedirect(string $app, bool $trusted = false): void
    {
        if (headers_sent() || isset($_GET['stay']) || !waizSiteDoorApplies($trusted)) return;
        $dest = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
        if ($dest !== '' && $dest !== 'document') return;          // a frame (Telegram Web) or anything but a page view
        $from = strtolower((string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST));
        if ($from === '') return;                                    // no referrer: the in-page check decides
        if (preg_match('/(^|\.)(waizearn\.com|telegram\.org|t\.me|telegram\.me)$/', $from)) return;
        header('Cache-Control: no-store, max-age=0');
        header('Vary: Referer, Sec-Fetch-Dest');
        header('Location: ' . waizSiteDoorUrl($app), true, 302);
        exit;
    }

    /** The in-page check: an inline <script> for the very top of <head> ('' when the door does not apply). */
    function waizSiteDoorScript(string $app, bool $trusted = false): string
    {
        if (!waizSiteDoorApplies($trusted)) return '';
        $to = json_encode(waizSiteDoorUrl($app), JSON_UNESCAPED_SLASHES);
        return '<script>/* Telegram opens the app; a browser goes to the app website (shared/site-door.php). */'
            . '(function(w,d,to){try{var s=null;try{s=w.sessionStorage}catch(e){}var l=w.location,n=w.navigator||{},r="";'
            . 'try{r=(d.referrer.split("/")[2]||"").toLowerCase()}catch(e){}'
            . 'if(/(^|[?&])stay=app(&|$)/.test(l.search)){if(s)s.setItem("waiz_stay","1");return}'
            . 'var tg=/tgWebApp/i.test((l.hash||"")+(l.search||""))||!!w.TelegramWebviewProxy||!!(w.external&&("notify" in w.external))'
            . '||w.parent!==w||/Telegram/i.test(n.userAgent||"")||/(^|\.)(telegram\.org|t\.me|telegram\.me)$/.test(r);'
            . 'if(!tg&&s)tg=!!(s.getItem("waiz_tg")||s.getItem("__telegram__initParams")||s.getItem("waiz_stay"));'
            . 'if(tg){if(s)try{s.setItem("waiz_tg","1")}catch(e){}return}'
            . 'if(s)l.replace(to)}catch(e){}})(window,document,' . $to . ');</script>';
    }
}

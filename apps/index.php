<?php
declare(strict_types=1);
/**
 * apps.waizearn.com — the public Waiz link page (Waiz Link Studio, address "apps").
 *
 * Shows the active published version of the page an admin published to apps.waizearn.com in Dashboard › Company ›
 * Link Pages. Signed draft previews (?wl_preview=…) are answered here too. The first visit after upload installs
 * Link Studio (tables, the three starter templates and the first published page).
 */
define('WAIZ_SKIP_AUTO_SESSION', true);
require_once __DIR__ . '/lib/public.php';

try {
    wlInstall();
    // Fallback for hosts without the minute cron: a publication that is due goes live on the next visit.
    wlMaybeRunScheduled();
    $preview = $_GET['wl_preview'] ?? null;
    if (is_string($preview) && $preview !== '') {
        if (!wlServePreview($preview)) wlNotFound(404, 'This preview link has expired. Open a new preview from Link Pages.');
    } elseif (isset($_GET['wl_404'])) {
        wlNotFound(404);
    } elseif (isset($_GET['wl_agent'])) {
        // A Waiz agent's link (Promoters, 2026-11-19): the published page, every app link opening with the agent's
        // invite (startapp=wpa_<code>), and a small "invited by" line. Unknown or paused agents get the 404 page.
        require_once WL_SITE_DIR . '/promoters/bootstrap.php';
        $agent = null;
        try { $agent = \Waiz\Promoters\App\Agents::resolve((string) $_GET['wl_agent']); } catch (Throwable $e) { error_log('Link Studio agent: ' . $e->getMessage()); }
        if (!$agent) { wlNotFound(404); exit; }
        header('X-Robots-Tag: noindex, follow');
        ob_start();
        $served = wlServeLive('apps', '', wlRouteUrl('apps', ''));
        $html = (string) ob_get_clean();
        if (!$served) { wlNotFound(404); exit; }
        echo wlAgentPage($html, $agent);
    } elseif (!wlServeLive('apps', '', wlRouteUrl('apps', ''))) {
        // Nothing published to the apps address yet: on the main site, /apps keeps showing the site's own app
        // directory instead of an error; the subdomain answers with the friendly "not available" page.
        if (!wlOnAppsHost() && is_file(WL_SITE_DIR . '/apps.php')) { require WL_SITE_DIR . '/apps.php'; exit; }
        wlNotFound(404);
    }
} catch (Throwable $e) {
    error_log('Link Studio (apps): ' . $e->getMessage());
    wlNotFound(503);
}

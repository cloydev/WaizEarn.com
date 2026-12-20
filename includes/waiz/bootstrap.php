<?php
declare(strict_types=1);
/**
 * Waiz Earn — full public page bootstrap.
 *
 * For pages that need live data: the app registry (wh_apps), the session-backed
 * forms and the unchanged POST contract in backend.php. Legal pages that need
 * no database use includes/waiz/ui.php instead.
 */

require_once __DIR__ . '/backend.php';
require_once __DIR__ . '/apps.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/seo.php';
require_once dirname(__DIR__, 2) . '/app/bootstrap.php';

/* ---------------------------------------------------------------------------
 * Language
 * ------------------------------------------------------------------------- */
$waizLang      = waizResolvePageLanguage($user ?? null);
$waizStrings   = waizLoadPageStrings($waizLang);
$waizLangs     = waizPageLanguages();
$waizHtmlLang  = waizHtmlLang($waizLang);
$waizCountry   = waizDetectCountryShared();
$waizLocale    = waizResolveLocale($waizLang, $waizCountry);

if (!function_exists('t')) {
    /**
     * Translate. Missing keys return the key itself, which is ugly on screen and
     * therefore impossible to miss in review — far better than silently blank.
     *
     * @param array<string,string> $vars ':name' style placeholders.
     */
    function t(string $key, array $vars = []): string
    {
        global $waizStrings;
        $s = $waizStrings[$key] ?? $key;
        foreach ($vars as $k => $v) $s = str_replace(':' . $k, (string) $v, $s);
        return $s;
    }
}
if (!function_exists('te')) {
    /** Translate and escape — the default for anything going into markup. */
    function te(string $key, array $vars = []): string
    {
        return htmlspecialchars(t($key, $vars), ENT_QUOTES, 'UTF-8');
    }
}

require_once __DIR__ . '/site.php';

/* ---------------------------------------------------------------------------
 * Page data
 * ------------------------------------------------------------------------- */
$waizApps       = waizPublicApps((int) ($waizAgentRef ?? 0));
$waizStatus     = waizPlatformStatus($waizApps);
$waizOpenable   = array_values(array_filter($waizApps, static fn($a) => $a['openable']));
$waizPrimaryApp = $waizOpenable[0] ?? null;

/* Community links. One place, so a dead link is fixed once. */
$waizChannelUrl = waizOfficialLinks()['channel'];
$waizSupportUrl = waizOfficialLinks()['support'];

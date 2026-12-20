<?php
declare(strict_types=1);
/**
 * Waiz Earn — public site settings.
 *
 * The app cards live in wh_apps and are managed in Mini App Hub > Applications.
 * Everything ELSE the public index shows — the headline, the trust chips, the
 * support links, how many activity rows to render — used to be hard-coded in a
 * template or a language file, so changing a sentence meant a deploy.
 *
 * The rule here is that a BLANK value means "use the translated default". That
 * is what keeps the site translatable: an operator who overrides the headline
 * gets their exact words in every language, and one who leaves it blank gets
 * the properly translated string. Overriding is opt-in, per field.
 */

if (!function_exists('waizSiteSettings')) {
    /** @return array<string,string> every stored setting, once per request. */
    function waizSiteSettings(): array
    {
        static $rows = null;
        if ($rows !== null) return $rows;
        $rows = [];
        try {
            if (function_exists('getDB') && ($db = getDB())) {
                foreach ($db->query('SELECT setting_key, setting_value FROM wh_site_settings') as $r) {
                    $rows[(string) $r['setting_key']] = (string) ($r['setting_value'] ?? '');
                }
            }
        } catch (Throwable $e) {
            // A missing settings table must never take the front door down.
            error_log('waizSiteSettings: ' . $e->getMessage());
        }
        return $rows;
    }
}

if (!function_exists('waizSetting')) {
    /** Raw setting with a fallback. Use waizCopy() for anything translatable. */
    function waizSetting(string $key, string $default = ''): string
    {
        $v = waizSiteSettings()[$key] ?? '';
        return $v !== '' ? $v : $default;
    }
}

if (!function_exists('waizSettingOn')) {
    /** A toggle. Absent means on, so a fresh install shows the full page. */
    function waizSettingOn(string $key): bool
    {
        $v = waizSiteSettings()[$key] ?? '1';
        return $v !== '0';
    }
}

if (!function_exists('waizSettingInt')) {
    function waizSettingInt(string $key, int $default, int $min, int $max): int
    {
        $v = waizSiteSettings()[$key] ?? '';
        if ($v === '' || !is_numeric($v)) return $default;
        return max($min, min($max, (int) $v));
    }
}

if (!function_exists('waizCopy')) {
    /**
     * Copy for the page: the operator's override when they set one, otherwise
     * the translated string.
     *
     * @param string $key     wh_site_settings key
     * @param string $langKey translation key used when no override exists
     */
    function waizCopy(string $key, string $langKey): string
    {
        $v = waizSiteSettings()[$key] ?? '';
        return $v !== '' ? $v : t($langKey);
    }
}

if (!function_exists('waizCopyE')) {
    /** waizCopy(), escaped — the default for anything going into markup. */
    function waizCopyE(string $key, string $langKey): string
    {
        return htmlspecialchars(waizCopy($key, $langKey), ENT_QUOTES, 'UTF-8');
    }
}

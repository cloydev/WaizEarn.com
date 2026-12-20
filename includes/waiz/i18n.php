<?php
declare(strict_types=1);
/**
 * Waiz Earn — public-site localisation.
 *
 * This is deliberately NOT a new locale engine. waiz-locale.php stays the
 * authority on which languages exist, which country maps to which language and
 * how money is formatted; all this adds is the dictionary of landing-page
 * strings, which the Mini App's lang.php has never carried.
 *
 * A language appears in the switcher only when includes/waiz/lang/<code>.php
 * exists. Offering ten options that silently render English is worse than
 * offering two that work.
 */

require_once __DIR__ . '/../../waiz-locale.php';

if (!function_exists('waizPageLanguages')) {
    /** Languages that actually have a dictionary, in menu order. */
    function waizPageLanguages(): array
    {
        static $found = null;
        if ($found !== null) return $found;

        $table = waizLanguageTable();
        $found = [];
        foreach ($table as $code => $meta) {
            if (is_file(__DIR__ . '/lang/' . $code . '.php')) {
                $found[$code] = [
                    'label' => (string) ($meta['label'] ?? $meta['name'] ?? $code),
                    'short' => strtoupper(substr($code === 'tagalog' ? 'fil' : $code, 0, 2)),
                ];
            }
        }
        if (!$found) $found = ['english' => ['label' => 'English', 'short' => 'EN']];
        return $found;
    }
}

if (!function_exists('waizResolvePageLanguage')) {
    /**
     * Pick the language for this request.
     *
     * Order: explicit ?lang= -> saved cookie -> signed-in account -> English.
     *
     * English is the floor, never a country's language forced by IP: a visitor
     * in Tokyo gets English copy and yen, not Japanese they never asked for.
     */
    function waizResolvePageLanguage(?array $user = null): string
    {
        $available = waizPageLanguages();
        $ok = static fn(string $c): bool => $c !== '' && isset($available[$c]);

        $q = strtolower(trim((string) ($_GET['lang'] ?? '')));
        if ($q !== '') {
            $q = waizNormalizeLanguage($q);
            if ($ok($q)) {
                // 1 year, lax: a language choice is not a cross-site concern.
                setcookie('waiz_language', $q, [
                    'expires'  => time() + 31536000, 'path' => '/',
                    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                    'httponly' => false, 'samesite' => 'Lax',
                ]);
                return $q;
            }
        }

        $saved = waizNormalizeLanguage((string) ($_COOKIE['waiz_language'] ?? ''));
        if ($ok($saved)) return $saved;

        $acct = waizNormalizeLanguage((string) ($user['language'] ?? ''));
        if ($ok($acct)) return $acct;

        // Geography and browser language never silently translate the page.
        // They affect currency only; text changes solely after a user choice.
        return 'english';
    }
}

if (!function_exists('waizLoadPageStrings')) {
    /** Dictionary for a language, with English filling any gap. */
    function waizLoadPageStrings(string $lang): array
    {
        $base = require __DIR__ . '/lang/english.php';
        if ($lang === 'english') return $base;
        $file = __DIR__ . '/lang/' . $lang . '.php';
        return is_file($file) ? array_merge($base, require $file) : $base;
    }
}

if (!function_exists('waizHtmlLang')) {
    /** BCP-47 tag for <html lang>, which is not the same as our internal slug. */
    function waizHtmlLang(string $lang): string
    {
        return [
            'english' => 'en', 'tagalog' => 'fil', 'khmer' => 'km', 'thai' => 'th',
            'vietnamese' => 'vi', 'indonesian' => 'id', 'japanese' => 'ja',
            'hindi' => 'hi', 'german' => 'de', 'turkish' => 'tr',
        ][$lang] ?? 'en';
    }
}

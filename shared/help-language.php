<?php
declare(strict_types=1);
/**
 * HELP LANGUAGE (operator, 2026-11-12)
 *
 * Learnify and Hearnify open in English everywhere, and money already follows the player's country (a player in
 * Vietnam sees ₫ amounts — waiz-locale.php). This adds the last piece the operator asked for: with an English
 * interface, the short instructions and "How it works" texts appear in the language of the player's COUNTRY, so they
 * are easy to understand while every button, label and amount stays English.
 *
 *  - Which country reads which language: waizHelpLanguageForCountry(). The Philippines (the home market) and every
 *    country without a written translation keep English.
 *  - The sentences: shared/translations/95-help.php — whole sentences written by a person, never word-by-word.
 *  - The client: shared/ui-i18n.js with a `scope`, so ONLY instruction blocks are translated.
 *  - A player who picked a language for the whole app gets that language everywhere instead (this layer is off).
 */

if (!function_exists('waizHelpLanguageForCountry')) {

    /** The dictionary columns, in order (the same as every UI dictionary). */
    function waizHelpLanguages(): array
    {
        return ['tagalog', 'khmer', 'thai', 'vietnamese', 'indonesian', 'japanese', 'hindi', 'german', 'turkish'];
    }

    /** The instruction language for a country (ISO-3166 alpha-2), or '' to keep English. */
    function waizHelpLanguageForCountry(string $cc): string
    {
        static $map = [
            // PH: instructions in Filipino under an English interface (owner, 2026-11-13: local-language instructions).
            'PH' => 'tagalog', 'KH' => 'khmer', 'TH' => 'thai', 'VN' => 'vietnamese', 'ID' => 'indonesian', 'JP' => 'japanese', 'IN' => 'hindi',
            'DE' => 'german', 'AT' => 'german', 'CH' => 'german', 'LI' => 'german', 'LU' => 'german', 'TR' => 'turkish',
        ];
        return $map[strtoupper(trim($cc))] ?? '';
    }

    /** The help phrases for one language: ['x' => exact map, 'p' => [[template, translation], …]] (the ui-i18n.js shape). */
    function waizHelpDictionary(string $lang): array
    {
        static $cache = [];
        if (isset($cache[$lang])) return $cache[$lang];
        $i = array_search($lang, waizHelpLanguages(), true);
        $file = __DIR__ . '/translations/95-help.php';
        if ($i === false || !is_file($file)) return $cache[$lang] = ['x' => (object) [], 'p' => []];
        $part = require $file;
        $x = [];
        $p = [];
        foreach ((array) ($part['x'] ?? []) as $en => $tr) if (is_array($tr) && ($tr[$i] ?? '') !== '') $x[(string) $en] = (string) $tr[$i];
        foreach ((array) ($part['p'] ?? []) as $en => $tr) if (is_array($tr) && ($tr[$i] ?? '') !== '') $p[] = [(string) $en, (string) $tr[$i]];
        // A template with a free-text {s} slot goes last, so a more specific template wins.
        usort($p, static fn(array $a, array $b): int => (int) str_contains($a[0], '{s}') <=> (int) str_contains($b[0], '{s}'));
        return $cache[$lang] = ['x' => $x ?: (object) [], 'p' => $p];
    }

    /**
     * What the app sends the client: null when the interface is not English (the player chose a language for the
     * whole app) or the country keeps English.
     * $chosen (2026-11-26): the player picked their language themselves — then instructions and "How it works" follow
     * that choice too ("if user change the language … it will change the instructions"), so English stays English.
     * 'flag' is the country's flag emoji and 'name' the language's own name, shown with the instructions.
     */
    function waizHelpPayload(string $country, string $uiLanguage, bool $chosen = false): ?array
    {
        if ($chosen) return null;
        $ui = strtolower(trim($uiLanguage));
        if ($ui !== '' && $ui !== 'english' && $ui !== 'en') return null;
        $lang = waizHelpLanguageForCountry($country);
        if ($lang === '') return null;
        $codes = ['tagalog' => 'fil', 'khmer' => 'km', 'thai' => 'th', 'vietnamese' => 'vi', 'indonesian' => 'id',
                  'japanese' => 'ja', 'hindi' => 'hi', 'german' => 'de', 'turkish' => 'tr'];
        $names = ['tagalog' => 'Tagalog', 'khmer' => 'ភាសាខ្មែរ', 'thai' => 'ไทย', 'vietnamese' => 'Tiếng Việt', 'indonesian' => 'Bahasa Indonesia',
                  'japanese' => '日本語', 'hindi' => 'हिन्दी', 'german' => 'Deutsch', 'turkish' => 'Türkçe'];
        $d = waizHelpDictionary($lang);
        if (!$d['p'] && !(array) $d['x']) return null;
        $cc = strtoupper(trim($country));
        $flag = preg_match('/^[A-Z]{2}$/', $cc) ? mb_chr(0x1F1E6 + ord($cc[0]) - 65, 'UTF-8') . mb_chr(0x1F1E6 + ord($cc[1]) - 65, 'UTF-8') : '';
        return ['lang' => $lang, 'code' => $codes[$lang] ?? '', 'country' => $cc, 'flag' => $flag, 'name' => $names[$lang] ?? '', 'ui' => $d];
    }
}

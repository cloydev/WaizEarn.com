<?php
/**
 * Learnify — interface translation for EVERY app language.
 *
 * lib/i18n.php translates the server-rendered keys (nlT / nlTe) and only had a
 * Tagalog table, so every other language showed English. This layer covers the
 * whole interface — server-rendered text AND text the client builds — for all
 * nine non-English languages.
 *
 * WHOLE PHRASES ONLY. A dictionary entry is a complete English string mapped to a
 * complete human-written sentence. The client replaces a text node only when its
 * ENTIRE text matches an entry (or a slot pattern such as "Ends in {s}"), so it
 * can never produce the half-translated pidgin the old word-by-word regex did.
 * Anything without an entry stays English.
 *
 * Dictionary parts live in lib/i18n/*.php. Each returns:
 *   ['x' => [english => [tagalog, khmer, thai, vietnamese, indonesian, japanese, hindi, german, turkish]],
 *    'p' => [english template => [ … same order … ]]]
 * Templates use {n} for a number and {s} for any text; a translation may use
 * {1} {2} … to place the captured values in a different order.
 */
declare(strict_types=1);

const NL_UI_LANGS = ['tagalog', 'khmer', 'thai', 'vietnamese', 'indonesian', 'japanese', 'hindi', 'german', 'turkish'];

/** The dictionary for one language: ['x' => exact map, 'p' => [[template, translation], …]]. */
function nlUiDictionary(string $lang): array
{
    static $cache = [];
    if (isset($cache[$lang])) return $cache[$lang];
    $i = array_search($lang, NL_UI_LANGS, true);
    if ($i === false) return $cache[$lang] = ['x' => (object) [], 'p' => []];
    $x = [];
    $p = [];
    $parts = glob(__DIR__ . '/i18n/*.php') ?: [];
    $parts = array_merge($parts, glob(dirname(__DIR__, 2) . '/shared/translations/*.php') ?: []);
    sort($parts);
    foreach ($parts as $file) {
        $part = require $file;
        if (!is_array($part)) continue;
        foreach (($part['x'] ?? []) as $en => $tr) {
            if (is_array($tr) && isset($tr[$i]) && $tr[$i] !== '') $x[(string) $en] = (string) $tr[$i];
        }
        foreach (($part['p'] ?? []) as $en => $tr) {
            if (is_array($tr) && isset($tr[$i]) && $tr[$i] !== '') $p[] = [(string) $en, (string) $tr[$i]];
        }
    }
    // Templates with a free-text {s} slot go last, so a more specific template wins.
    usort($p, static fn(array $a, array $b): int => (int) str_contains($a[0], '{s}') <=> (int) str_contains($b[0], '{s}'));
    return $cache[$lang] = ['x' => $x ?: (object) [], 'p' => $p];
}


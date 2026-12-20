<?php
declare(strict_types=1);
/**
 * Waiz Earn — the light UI layer for pages that need no database session.
 *
 * Legal and information pages get language, theme, icons and the shared shell
 * without starting a session or loading the 850 KB functions.php, which is why
 * they render in single-digit milliseconds. Data they show (payout rules and
 * figures, reviews) comes from shared/*.php, which opens its own connections.
 */

if (!defined('WAIZ_ROOT')) define('WAIZ_ROOT', dirname(__DIR__, 2));

require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/seo.php';

$waizLang     = waizResolvePageLanguage(null);
$waizStrings  = waizLoadPageStrings($waizLang);
$waizLangs    = waizPageLanguages();
$waizHtmlLang = waizHtmlLang($waizLang);

if (!function_exists('t')) {
    function t(string $key, array $vars = []): string
    {
        global $waizStrings;
        $s = $waizStrings[$key] ?? $key;
        foreach ($vars as $k => $v) $s = str_replace(':' . $k, (string) $v, $s);
        return $s;
    }
}
if (!function_exists('te')) {
    function te(string $key, array $vars = []): string
    {
        return htmlspecialchars(t($key, $vars), ENT_QUOTES, 'UTF-8');
    }
}

require_once __DIR__ . '/site.php';

if (!function_exists('waizLegalOpen')) {
    /**
     * Open a document page (legal, trust, help) with its hero.
     *
     * $updated is a HARD-CODED date bumped by hand when the content changes. A
     * revision date that moves on its own claims a review that never happened.
     */
    function waizLegalOpen(string $file, string $title, string $updated, string $lede, array $extra = []): void
    {
        $canonical = waizSearchUrl($file);
        $crumbs = [['Waiz Earn', './', ''], [$title, null, $file]];
        waizPageOpen($extra + [
            'title' => $title . ' | Waiz Earn',
            'description' => mb_substr(strip_tags($lede), 0, 158),
            'canonical' => $canonical,
            'nav' => $extra['nav'] ?? '',
            'modules' => array_merge(['doc'], (array) ($extra['modules'] ?? [])),
            'graph' => array_merge([
                ['@type' => 'WebPage', '@id' => $canonical . '#webpage', 'url' => $canonical, 'name' => $title . ' | Waiz Earn',
                 'description' => mb_substr(strip_tags($lede), 0, 158), 'inLanguage' => 'en', 'dateModified' => $extra['iso'] ?? null,
                 'isPartOf' => ['@id' => waizSearchUrl() . '#website'], 'breadcrumb' => ['@id' => $canonical . '#breadcrumb']],
                waizBreadcrumbGraph($canonical, $crumbs),
            ], (array) ($extra['graph'] ?? [])),
        ]);
        waizPageHero([
            'crumbs' => $crumbs,
            'eyebrow' => $extra['eyebrow'] ?? t('foot.trust'),
            'title' => $title,
            'lede_html' => $lede,
            'meta' => array_merge([['clock', t('doc.reviewed', ['date' => $updated])]], (array) ($extra['meta'] ?? [])),
            'actions' => $extra['actions'] ?? '',
        ]);
    }
}

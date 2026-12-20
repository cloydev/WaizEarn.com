<?php
declare(strict_types=1);
/**
 * Tiny global helpers. The rebuilt programme (2026-11-19) renders its pages in promoters/src (Site, Shell) and needs
 * only the escape helper; the old template helpers (translations, money pairs, the bundle check) were retired with
 * the old views.
 */

if (!function_exists('wpr_e')) {
    /** Escape for HTML text and attribute context. */
    function wpr_e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

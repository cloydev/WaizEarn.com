<?php
declare(strict_types=1);

/** Demo access requires both the local address and the actual TCP peer. */
function waizLocalDemoRequest(?array $server = null): bool
{
    $server ??= $_SERVER;
    $host = strtolower(trim((string) ($server['HTTP_HOST'] ?? '')));
    return in_array((string) ($server['REMOTE_ADDR'] ?? ''), ['127.0.0.1', '::1'], true)
        && (bool) preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\]|::1)(?::\d+)?$/D', $host);
}

/** A local browser must never create test identities in a hosted database. */
function waizLocalDemoDatabase(PDO $db): bool
{
    try {
        return (bool) preg_match('/^(?:localhost|127\.0\.0\.1|\[?::1\]?)(?:\s|:|$)/i',
            (string) $db->getAttribute(PDO::ATTR_CONNECTION_STATUS));
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Local demo ads (2026-10-06). On this computer no real ad network may serve:
 * impressions and clicks from the operator's own machine are invalid traffic,
 * and a real rewarded ad never completes outside Telegram, so no ad-gated
 * reward could be tested in Demo Center. Locally the apps load
 * shared/demo-ads.js instead — a labelled 3-second stand-in for Monetag's
 * show_<zone>() and RichAds' controller. The servers still issue and consume
 * their single-use ad tokens as on live. ?real_ads=1 loads the real networks
 * (to check an SDK integration itself). Never true on the live site.
 */
function waizDemoAdsActive(): bool
{
    static $active = null;
    return $active ??= waizLocalDemoRequest() && (string) ($_GET['real_ads'] ?? '') !== '1';
}

/**
 * The stand-in's script tag, printed once per page and BEFORE any ad code.
 * $sharedUrl is how the page reaches shared/. Every Monetag zone in Ad
 * Management is covered as well as $zones, so ad_runtime.php never finds a
 * missing show_<zone> and fetches the real SDK.
 */
function waizDemoAdsTag(string $sharedUrl, array $zones = []): string
{
    static $printed = false;
    if ($printed || !waizDemoAdsActive()) return '';
    $printed = true;
    if (function_exists('waizAdSettings')) {
        try {
            foreach (waizAdSettings() as $row) $zones[] = (string) ($row['monetag_zone'] ?? '');
        } catch (Throwable $e) { /* the zones passed in still get stand-ins */ }
    }
    $zones = array_values(array_unique(array_filter(array_map('strval', $zones),
        static fn(string $z): bool => (bool) preg_match('/^\d{4,12}$/D', $z))));
    $file = __DIR__ . '/demo-ads.js';
    $src = rtrim($sharedUrl, '/') . '/demo-ads.js?v=' . (is_file($file) ? filemtime($file) : 1);
    return '<script src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" data-zones="'
        . htmlspecialchars(implode(',', $zones), ENT_QUOTES, 'UTF-8') . "\"></script>\n";
}

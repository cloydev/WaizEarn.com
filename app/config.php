<?php
declare(strict_types=1);
/**
 * Waiz Prism configuration.
 *
 * The hub shares the platform's database and bot credentials rather than
 * keeping a second copy that could drift. Anything genuinely hub-only is
 * declared here; everything else is read from the constants the rest of the
 * platform already defines.
 */

/**
 * Where the hub is served from, used to build absolute asset URLs.
 *
 * Derived from this file's own location rather than hard-coded. On the live
 * host the site root IS the waiz folder, so a fixed '/waiz/...' would 404 —
 * which is exactly what made the dashboard preview iframe render as
 * "This content is blocked".
 */
if (!defined('WH_BASE_PATH')) {
    $whDocRoot = str_replace('\\', '/', rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/'));
    $whDir     = str_replace('\\', '/', __DIR__);
    $whPath    = ($whDocRoot !== '' && str_starts_with($whDir, $whDocRoot))
        ? substr($whDir, strlen($whDocRoot))
        : '/app';
    define('WH_BASE_PATH', '/' . trim($whPath, '/'));
}

/** The bot this Mini App is attached to: @waizearn_bot, or @ChooseWaizEarn_Bot once the hub has moved (2026-12-19,
 *  shared/hub-bot.php). initData is verified against every bot of the registry, so either bot's launch is accepted. */
require_once dirname(__DIR__) . '/shared/hub-bot.php';
if (!defined('WH_BOT_USERNAME')) define('WH_BOT_USERNAME', waizHubUsername());

/** initData older than this is rejected outright. */
if (!defined('WH_INITDATA_MAX_AGE')) define('WH_INITDATA_MAX_AGE', 86400);

/** api/launch.php rate limit, per IP, per minute. */
if (!defined('WH_LAUNCH_RATE_LIMIT')) define('WH_LAUNCH_RATE_LIMIT', 30);

/** Daily FX source. Failure keeps the last good rows — never blanks them. */
if (!defined('WH_FX_ENDPOINT')) define('WH_FX_ENDPOINT', 'https://open.er-api.com/v6/latest/PHP');

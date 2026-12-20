<?php
declare(strict_types=1);
/**
 * Hub bootstrap: database, session, and the shared helpers.
 *
 * The platform's functions.php owns the PDO connection and the bot registry, so
 * this reuses them instead of opening a second pool. If it is ever moved to its
 * own host, only whDb() has to change.
 */
error_reporting(E_ALL);
ini_set('display_errors', '0');

require_once __DIR__ . '/config.php';

/**
 * Sessions: only for somebody who already has one.
 *
 * The hub reads its identity from the signed Telegram initData on every single
 * request (whVerifyInitData) and never out of $_SESSION, so a session here buys
 * nothing — and it was costing one inode per app open plus one per cookieless
 * leaderboard poll, on a thirty-day lifetime. That is the growth the operator
 * saw: nodes climbing whenever people used the apps.
 *
 * `false` says this entry point's POSTs do NOT need a session: /api/launch.php
 * and friends authenticate with the Telegram payload, not a session CSRF token.
 *
 * This is declared BEFORE functions.php, because functions.php starts a session
 * of its own unless told not to.
 */
require_once dirname(__DIR__) . '/shared/session-policy.php';
$whWantsSession = waizSessionWanted(false);
if (!$whWantsSession && !defined('WAIZ_SKIP_AUTO_SESSION')) {
    define('WAIZ_SKIP_AUTO_SESSION', true);
}

require_once dirname(__DIR__) . '/functions.php';

if ($whWantsSession && session_status() !== PHP_SESSION_ACTIVE) {
    waizSessionEnsure();
}
unset($whWantsSession);

require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/settings.php';
require_once __DIR__ . '/lib/cardstyle.php';
require_once dirname(__DIR__) . '/shared/app-links.php';
require_once __DIR__ . '/lib/currency.php';
require_once __DIR__ . '/lib/earnings.php';
require_once __DIR__ . '/lib/telegram.php';
require_once __DIR__ . '/lib/layout.php';
require_once __DIR__ . '/lib/hub.php';
require_once __DIR__ . '/lib/me.php';
require_once __DIR__ . '/lib/orbit.php';   // Orbit Command design layer (2026-11-04)

/** JSON response with the headers §14 requires. */
function whJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function whEsc(?string $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

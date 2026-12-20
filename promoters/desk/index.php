<?php
declare(strict_types=1);
/**
 * Waiz Earn Promoters — the manager desk API (owner, 2026-11-27). Routes ?r=state | pin | unlock | lock | summary | queue |
 * reveal | decide | users | user | log, signed in with the member session (X-Pm-Session) and, after the PIN, the desk token
 * (X-Desk-Token). It loads the platform — functions.php, the dashboard's services and Hearnify's runtime — because every
 * decision runs through the same settle functions as Dashboard › Redeem Requests.
 * Code: promoters/src/Desk.php (who, PIN, earnings) and dashboard/services/ManagerDeskService.php (the three apps).
 */
if (!defined('WAIZ_SKIP_AUTO_SESSION')) define('WAIZ_SKIP_AUTO_SESSION', true);
require dirname(__DIR__, 2) . '/dashboard/bootstrap.php';
dashLoadHearnifyRuntime();
require_once dirname(__DIR__, 2) . '/dashboard/services/ManagerDeskService.php';
// The dashboard's activity log names the role that acted: a Promoters manager, not the admin. No session is started.
$_SESSION['dashboard_role'] = 'manager';
require dirname(__DIR__) . '/bootstrap.php';
\Waiz\Promoters\App\Desk::run();

<?php
/**
 * Per-app maintenance mode.
 *
 * Writes protected/maintenance.json, which Learnify, Hearnify and PaldEarn all
 * read at the top of their shells. Deliberately file-backed — see the header in
 * shared/maintenance.php for why a database row is the wrong home for a flag
 * whose whole job is to cover a database being down.
 */

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/shared/maintenance.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);

// Taking an app offline is an outward-facing action, so it is admin-only —
// a manager account should not be able to close the doors.
if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can change maintenance mode.'], 403);

$app = strtolower(trim((string) ($input['app'] ?? '')));
if (!in_array($app, explode(',', WAIZ_MAINTENANCE_APPS), true)) {
    dashJson(['success' => false, 'message' => 'Unknown app.'], 422);
}

$on = !empty($input['on']) && $input['on'] !== '0' && $input['on'] !== 'false';

// The form sends a local wall-clock value from <input type="datetime-local">.
// strtotime reads it in the server's timezone, which is what the admin meant.
$until = 0;
$rawUntil = trim((string) ($input['until'] ?? ''));
if ($on && $rawUntil !== '') {
    $parsedUntil = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $rawUntil, new DateTimeZone('Asia/Manila'));
    $ts = $parsedUntil ? $parsedUntil->getTimestamp() : false;
    if ($ts === false) dashJson(['success' => false, 'message' => 'That reopen time could not be read.'], 422);
    if ($ts <= time()) dashJson(['success' => false, 'message' => 'The reopen time is already in the past.'], 422);
    $until = $ts;
}

$startsAt = 0;
$rawStart = trim((string) ($input['starts_at'] ?? ''));
if ($on && $rawStart !== '') {
    $start = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $rawStart, new DateTimeZone('Asia/Manila'));
    if (!$start) dashJson(['success' => false, 'message' => 'That maintenance start time could not be read.'], 422);
    $startsAt = $start->getTimestamp();
}
if ($until > 0 && $startsAt > 0 && $until <= $startsAt) {
    dashJson(['success' => false, 'message' => 'Reopen time must be after the maintenance start.'], 422);
}

$message = mb_substr(trim((string) ($input['message'] ?? '')), 0, 200);

if (!waizMaintenanceSet($app, $on, $until, $message, $startsAt)) {
    dashJson(['success' => false,
        'message' => 'Could not write protected/maintenance.json — check that the folder is writable.'], 500);
}

// Worth an audit line: this one takes real money-earning traffic offline.
// logDashboardActivity is already best-effort internally, but the flag is
// written by this point and a logging failure must never undo it.
try {
    logDashboardActivity(
        'maintenance_mode',
        'app',
        null,
        ucfirst($app) . ' ' . ($on ? 'closed for maintenance' : 'reopened')
            . ($on && $until > 0 ? ' until ' . date('Y-m-d H:i', $until) : ''),
        ['app' => $app, 'on' => $on, 'starts_at' => $startsAt, 'until' => $until, 'message' => $message]
    );
} catch (Throwable $e) { /* never undo a written flag over a log line */ }

dashJson([
    'success' => true,
    'message' => $on
        ? ucfirst($app) . ' is now under maintenance.'
        : ucfirst($app) . ' is open again.',
    'state'   => waizMaintenanceAll()[$app] ?? null,
]);

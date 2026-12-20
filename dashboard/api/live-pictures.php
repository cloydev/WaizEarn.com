<?php
declare(strict_types=1);
/**
 * Live ranking pictures for the bot editors (owner, 2026-11-29: "the live images should actual ranking page image like
 * the ranking page 4:3"). The editors show the REAL picture of each app's ranking — the same design a send draws —
 * instead of a stand-in card.
 *
 *   GET               the newest picture of each app, nothing drawn: {pictures: {app: {path, at, age} | null}, engine}
 *   POST app=<app>    that app's ranking as it stands now: drawn unless one was drawn in the last 10 minutes
 *                     (fresh=1 always draws)
 *
 * A send never takes these as they are: every send draws its own when it goes out (shared/live-media.php).
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/shared/live-media.php';
require_once dirname(__DIR__, 2) . '/shared/rank-images.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);

/** The newest picture of one app in uploads/auto-updates, or null. */
function livePicLatest(string $app): ?array
{
    $best = ''; $at = 0;
    foreach (glob(dirname(__DIR__, 2) . '/uploads/auto-updates/rank-' . $app . '-*.jpg') ?: [] as $f) {
        $t = (int) @filemtime($f);
        if ($t > $at) { $at = $t; $best = $f; }
    }
    return $best === '' ? null : ['path' => 'uploads/auto-updates/' . basename($best), 'at' => $at, 'age' => max(0, time() - $at)];
}

$engine = wzriEngine();
$engine = ['ok' => (bool) $engine['ok'], 'why' => (string) ($engine['why'] ?? '')];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $pictures = [];
    foreach (array_keys(WAIZ_LIVE_RANKS) as $app) $pictures[$app] = livePicLatest($app);
    dashJson(['success' => true, 'pictures' => $pictures, 'engine' => $engine]);
}

$in = dashInput();
dashRequireCsrf($in);
$app = (string) ($in['app'] ?? '');
if (!isset(WAIZ_LIVE_RANKS[$app])) dashJson(['success' => false, 'message' => 'Choose Pald Earn, Learnify or Hearnify.'], 422);
$current = livePicLatest($app);
if ($current && $current['age'] < 600 && empty($in['fresh'])) dashJson(['success' => true, 'picture' => $current, 'engine' => $engine, 'drawn' => false]);
if (!$engine['ok']) dashJson(['success' => false, 'message' => $engine['why'], 'picture' => $current, 'engine' => $engine], 422);
@set_time_limit(90);
try {
    $made = wzriMakeRankings([$app]);
} catch (Throwable $e) {
    $made = ['ok' => false, 'images' => [], 'errors' => [$app => $e->getMessage()]];
}
if (empty($made['images'][0]['rel'])) {
    $why = (string) ($made['errors'][$app] ?? $made['errors']['engine'] ?? 'The picture could not be made.');
    dashJson(['success' => false, 'message' => WAIZ_LIVE_RANKS[$app] . ': ' . $why, 'picture' => $current, 'engine' => $engine], 422);
}
dashJson(['success' => true, 'picture' => livePicLatest($app), 'engine' => $engine, 'drawn' => true]);

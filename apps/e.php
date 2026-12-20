<?php
declare(strict_types=1);
/**
 * Waiz Link Studio — stats beacon. Counts views and taps of LIVE link pages as daily totals per block (no visitor
 * ids, no cookies, no IP stored). Best effort: anything unexpected is ignored with 204 so a page never waits on it.
 */
define('WAIZ_SKIP_AUTO_SESSION', true);
require_once __DIR__ . '/lib/store.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); header('Allow: POST'); exit; }
http_response_code(204);

$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless|lighthouse|pingdom|monitor|curl|wget|python|java\//i', $ua)) exit;

$page = (int) ($_POST['p'] ?? 0);
$ver = (int) ($_POST['v'] ?? 0);
$kind = (string) ($_POST['k'] ?? '');
$block = (string) ($_POST['b'] ?? '');
$item = (string) ($_POST['i'] ?? '');
if ($page <= 0 || $ver <= 0 || !in_array($kind, WL_STAT_KINDS, true)) exit;
if (!preg_match('/^[a-z0-9_-]{0,24}$/', $block) || !preg_match('/^[a-z0-9_-]{0,40}$/', $item)) exit;

try {
    $db = wlDb();
    // Only the version an address is serving right now is counted.
    $q = $db->prepare("SELECT 1 FROM wl_pages p JOIN wl_routes r ON r.page_id = p.id WHERE p.id = ? AND p.state = 'published' AND p.active_version_id = ? LIMIT 1");
    $q->execute([$page, $ver]);
    if (!$q->fetchColumn()) exit;
    // At most 1,500 distinct counters per page per day: made-up block names cannot grow the table without limit.
    $day = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    $q = $db->prepare('SELECT 1 FROM wl_stats WHERE page_id = ? AND day = ? AND kind = ? AND block = ? AND item = ?');
    $q->execute([$page, $day, $kind, $block, $item]);
    if (!$q->fetchColumn()) {
        $c = $db->prepare('SELECT COUNT(*) FROM wl_stats WHERE page_id = ? AND day = ?');
        $c->execute([$page, $day]);
        if ((int) $c->fetchColumn() >= 1500) exit;
    }
    wlStatHit($page, $kind, $block, $item);
} catch (Throwable $e) {
    error_log('Link Studio stats: ' . $e->getMessage());
}

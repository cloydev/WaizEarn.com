<?php
declare(strict_types=1);
/**
 * Live ranking pictures and date words for every bot editor (owner, 2026-11-29: "in every bot layout like edit or post …
 * inside the dashboard announcement add button in Upload Image/Video that {PaldEarn Global Ranking Image Live},
 * {Learnify Ranking Page Image Live} then add a keyword in title and description {date} which is the compose date … in
 * scheduled post when admin set aug 17 2026 … show aug 17 2026, for the ranking auto update in selected group or channel
 * it should show in description 'Aug 20 to Aug 27'").
 *
 *  · A live ranking picture is saved as the media item "live:rank:<app>" (paldearn = Pald Earn Global, learnify,
 *    hearnify). Nothing is drawn when it is saved. When the message goes out, the sender swaps the marker for a picture
 *    of that ranking as it stands then (shared/rank-images.php — the same design as Sunday's pictures). A picture drawn
 *    in the last WAIZ_LIVE_FRESH seconds is used again, so a test and the real send, or one post to many chats, show the
 *    same board. A server that cannot draw (no GD) leaves the picture out — the words still go — and logs why.
 *  · {date} — the day the message goes out, Philippine time: "Aug 17, 2026". A scheduled post shows its scheduled day.
 *  · {week} — the week it goes out, Monday to Sunday (the weekly rankings' week): "Nov 23 to Nov 29".
 */

if (!defined('WAIZ_LIVE_RANKS')) define('WAIZ_LIVE_RANKS', ['paldearn' => 'PaldEarn Global Ranking', 'learnify' => 'Learnify Ranking Page', 'hearnify' => 'Hearnify Ranking Page']);
// Seconds a drawn picture is used again by the next send (one broadcast to many chats shows one board). Owner,
// 2026-11-29: "it should the current image created by the system" — 2 minutes, not 10.
if (!defined('WAIZ_LIVE_FRESH')) define('WAIZ_LIVE_FRESH', 120);

if (!function_exists('waizLiveMediaIs')) {

/** The app of a live ranking marker ("live:rank:learnify" → "learnify"); '' when the value is not one. */
function waizLiveMediaApp(string $value): string
{
    return preg_match('/^live:rank:(paldearn|learnify|hearnify)$/D', trim($value), $m) ? $m[1] : '';
}

function waizLiveMediaIs(string $value): bool
{
    return waizLiveMediaApp($value) !== '';
}

/**
 * The picture for a live marker, drawn now or in the last WAIZ_LIVE_FRESH seconds: its path from the site root
 * ("uploads/auto-updates/rank-learnify-….jpg"), or null when it cannot be drawn. One drawing per app at a time (a file
 * lock — whoever comes second waits and takes that picture), and within one PHP run every send gets the same picture.
 */
function waizLiveMediaPath(string $marker, int $fresh = WAIZ_LIVE_FRESH): ?string
{
    static $done = [];
    $app = waizLiveMediaApp($marker);
    if ($app === '') return null;
    if (array_key_exists($app, $done)) return $done[$app];
    $dir = dirname(__DIR__) . '/uploads/auto-updates';
    $newest = static function () use ($dir, $app): array {
        clearstatcache();
        $best = ''; $at = 0;
        foreach (glob($dir . '/rank-' . $app . '-*.jpg') ?: [] as $f) { $t = (int) @filemtime($f); if ($t > $at) { $at = $t; $best = $f; } }
        return [$best, $at];
    };
    $rel = static fn(string $file): string => 'uploads/auto-updates/' . basename($file);
    [$file, $at] = $newest();
    if ($file !== '' && $at >= time() - $fresh) return $done[$app] = $rel($file);
    $lock = @fopen(rtrim(sys_get_temp_dir(), '/\\') . '/waiz-live-rank-' . $app . '.lock', 'c');
    try {
        if ($lock) @flock($lock, LOCK_EX);
        [$file, $at] = $newest();
        if ($file !== '' && $at >= time() - $fresh) return $done[$app] = $rel($file);
        require_once __DIR__ . '/rank-images.php';
        $made = wzriMakeRankings([$app]);
        if (!empty($made['images'][0]['rel'])) return $done[$app] = (string) $made['images'][0]['rel'];
        error_log('Live ranking picture (' . $app . '): ' . implode(' ', array_map('strval', (array) ($made['errors'] ?? []))));
    } catch (Throwable $e) {
        error_log('Live ranking picture (' . $app . '): ' . $e->getMessage());
    } finally {
        if ($lock) { @flock($lock, LOCK_UN); @fclose($lock); }
    }
    // Not drawn now: a picture from the last hour still shows this week's board; an older one is not "live" any more.
    return $done[$app] = ($file !== '' && $at >= time() - 3600) ? $rel($file) : null;
}

/** The full https:// address of a site path (the URL Telegram fetches when a sender does not upload the file itself). */
function waizLiveMediaUrl(string $rel): string
{
    $origin = defined('WAIZ_PUBLIC_ORIGIN') ? (string) WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com';
    return rtrim($origin, '/') . '/' . ltrim($rel, '/');
}

/**
 * A media list with every live marker swapped for its picture. $key names the address field — 'url' for posts and the
 * update queue ({url, kind, mime}), 'path' for reply cards ({path, type}); $absolute gives the https:// address instead
 * of the site path. Swapped items carry 'live' => true; a marker that cannot be drawn is left out.
 */
function waizLiveMediaApply(array $items, string $key = 'url', bool $absolute = true): array
{
    $out = [];
    foreach ($items as $item) {
        if (!is_array($item) || !waizLiveMediaIs((string) ($item[$key] ?? ''))) { $out[] = $item; continue; }
        $rel = waizLiveMediaPath((string) $item[$key]);
        if ($rel === null) continue;
        $item[$key] = $absolute ? waizLiveMediaUrl($rel) : $rel;
        if ($key === 'url') { $item['kind'] = 'image'; $item['mime'] = 'image/jpeg'; }
        else $item['type'] = 'image';
        $item['live'] = true;
        $out[] = $item;
    }
    return $out;
}

/** "Aug 17, 2026" — the day $at falls on in the Philippines (today when null). */
function waizTokenDate(?DateTimeInterface $at = null): string
{
    $tz = new DateTimeZone('Asia/Manila');
    $day = $at ? DateTimeImmutable::createFromInterface($at)->setTimezone($tz) : new DateTimeImmutable('now', $tz);
    return $day->format('M j, Y');
}

/** "Nov 23 to Nov 29" — the Monday-to-Sunday week $at falls in, Philippine time (this week when null). */
function waizTokenWeek(?DateTimeInterface $at = null): string
{
    $tz = new DateTimeZone('Asia/Manila');
    $day = ($at ? DateTimeImmutable::createFromInterface($at)->setTimezone($tz) : new DateTimeImmutable('now', $tz))->setTime(0, 0);
    $monday = $day->modify('-' . ((int) $day->format('N') - 1) . ' days');
    return $monday->format('M j') . ' to ' . $monday->modify('+6 days')->format('M j');
}

/** {date} and {week} in a title or message (any letter case), for the day $at (now when null). */
function waizDateTokens(string $text, ?DateTimeInterface $at = null): string
{
    if (stripos($text, '{date}') === false && stripos($text, '{week}') === false) return $text;
    return str_ireplace(['{date}', '{week}'], [waizTokenDate($at), waizTokenWeek($at)], $text);
}

}

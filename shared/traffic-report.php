<?php
declare(strict_types=1);
/**
 * WEEKLY TRAFFIC REPORT (owner, 2026-12-08: "every week, post a image of traffic in our waizearn like it show analysis every
 * week so that user can see why the earning too low or sometime big, it because of traffic it post by our @waizearn_bot to
 * our waizearn channel").
 *
 * One 4:3 picture for the last full Manila week (Monday–Sunday), posted every Monday by the company bot (@waizearn_bot) in
 * its groups & channels — Bot Autopilot update 'traffic_report' (shared/bot-autopilot.php, images 'traffic'). Drawn with the
 * engine of the Sunday ranking pictures (shared/rank-images.php: GD, the same fonts, uploads/auto-updates/).
 *
 * What it shows — real counts only, nothing estimated, no money figures:
 *   - ads watched in the three apps that week (canonical: a Monetag + AdsGram pair counts once — the same count that funds
 *     the ranking pools, shared/global-ad-funding.php), and the change against the week before;
 *   - players active per day (players who watched at least one rewarded ad that day, each app counted on its own);
 *   - new players who joined that week;
 *   - each day's ads beside the same day of the week before;
 *   - each app's share of the ads;
 *   - why that matters: every ranking pool and reward is paid from these ads, so a busy week fills the pools and a quiet
 *     week makes them smaller — and inviting friends is what makes a week busier.
 */

require_once __DIR__ . '/rank-images.php';
require_once __DIR__ . '/global-ad-funding.php';

if (!function_exists('wztrData')) {

    /** The last full Manila week: [Monday 00:00, the next Monday 00:00] as Unix times. */
    function wztrWeek(?int $now = null): array
    {
        $tz = new DateTimeZone('Asia/Manila');
        $d = (new DateTimeImmutable('@' . ($now ?? time())))->setTimezone($tz)->setTime(0, 0);
        $thisMonday = $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
        return [$thisMonday->modify('-7 days')->getTimestamp(), $thisMonday->getTimestamp()];
    }

    /**
     * Per app, for [$from, $to): ads, the sum of each day's active players, and new players. Each database speaks its own
     * clock (Learnify and Hearnify the database's NOW(), Pald Earn UTC), read the way global-ad-funding.php reads them.
     */
    function wztrApps(int $from, int $to): array
    {
        require_once __DIR__ . '/app-dbs.php';
        require_once __DIR__ . '/autobot-clock.php';
        $tz = new DateTimeZone('Asia/Manila');
        $a = (new DateTimeImmutable('@' . $from))->setTimezone($tz);
        $b = (new DateTimeImmutable('@' . $to))->setTimezone($tz);
        $out = [];
        $read = static function (?PDO $db, string $app, callable $f) use (&$out): void {
            $out[$app] = ['ads' => 0, 'active' => 0, 'new' => 0, 'ok' => false];
            if (!$db) return;
            try { $out[$app] = $f($db) + ['ok' => true]; } catch (Throwable $e) { error_log('Traffic report (' . $app . '): ' . $e->getMessage()); }
        };
        $read(waizMainPdo(), 'learnify', static function (PDO $db) use ($a, $b): array {
            $off = WaizAutobotClock::offset($db); $shift = 28800 - $off;
            $p = [WaizAutobotClock::toDb($a, $off), WaizAutobotClock::toDb($b, $off)];
            $q = $db->prepare("SELECT COALESCE(SUM(n),0) n, COALESCE(SUM(u),0) u FROM (SELECT DATE(COALESCE(consumed_at,created_at) + INTERVAL {$shift} SECOND) d, COUNT(*) n, COUNT(DISTINCT user_id) u
                                 FROM monetag_app_claims WHERE status='consumed' AND COALESCE(consumed_at,created_at)>=? AND COALESCE(consumed_at,created_at)<? GROUP BY d) x");
            $q->execute($p); $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
            $n = $db->prepare('SELECT COUNT(*) FROM users WHERE created_at>=? AND created_at<?'); $n->execute($p);
            return ['ads' => (int) ($r['n'] ?? 0), 'active' => (int) ($r['u'] ?? 0), 'new' => (int) $n->fetchColumn()];
        });
        $read(waizHearnifyPdo(), 'hearnify', static function (PDO $db) use ($a, $b): array {
            $off = WaizAutobotClock::offset($db); $shift = 28800 - $off;
            $p = [WaizAutobotClock::toDb($a, $off), WaizAutobotClock::toDb($b, $off)];
            $q = $db->prepare("SELECT COALESCE(SUM(n),0) n, COALESCE(SUM(u),0) u FROM (SELECT DATE(created_at + INTERVAL {$shift} SECOND) d, COUNT(*) n, COUNT(DISTINCT user_id) u
                                 FROM hf_ad_events WHERE verified=1 AND created_at>=? AND created_at<? GROUP BY d) x");
            $q->execute($p); $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
            $n = $db->prepare('SELECT COUNT(*) FROM hf_users WHERE created_at>=? AND created_at<?'); $n->execute($p);
            return ['ads' => (int) ($r['n'] ?? 0), 'active' => (int) ($r['u'] ?? 0), 'new' => (int) $n->fetchColumn()];
        });
        $read(waizPaldearnPdo(), 'paldearn', static function (PDO $db) use ($a, $b): array {
            $utc = new DateTimeZone('UTC');
            $p = [$a->setTimezone($utc)->format('Y-m-d H:i:s'), $b->setTimezone($utc)->format('Y-m-d H:i:s')];
            $q = $db->prepare("SELECT COALESCE(SUM(n),0) n, COALESCE(SUM(u),0) u FROM (SELECT DATE(DATE_ADD(valued_at, INTERVAL 8 HOUR)) d, COUNT(*) n, COUNT(DISTINCT user_id) u
                                 FROM pe_ad_attempts_v2 WHERE status='credited' AND ad_unit=1 AND valued_at>=? AND valued_at<? GROUP BY d) x");
            $q->execute($p); $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
            $n = $db->prepare('SELECT COUNT(*) FROM pe_users WHERE created_at>=? AND created_at<?'); $n->execute($p);
            return ['ads' => (int) ($r['n'] ?? 0), 'active' => (int) ($r['u'] ?? 0), 'new' => (int) $n->fetchColumn()];
        });
        return $out;
    }

    /** Everything the picture needs for the last full week and the week before it. */
    function wztrData(?int $now = null): array
    {
        [$from, $to] = wztrWeek($now);
        $prevFrom = $from - 7 * 86400;
        $tz = new DateTimeZone('Asia/Manila');
        $day = static fn(int $ts): string => (new DateTimeImmutable('@' . $ts))->setTimezone($tz)->format('Y-m-d');
        $counts = waizGlobalAdDailyCounts($day($prevFrom), $day($to - 86400));
        if ($counts === null) throw new RuntimeException('The ad counts of the apps could not be read.');
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $ts = $from + $i * 86400 + 43200;   // noon: safe from any hour shift
            $d = (new DateTimeImmutable('@' . $ts))->setTimezone($tz);
            $days[] = ['dow' => $d->format('D'), 'date' => $d->format('M j'),
                       'ads' => (int) ($counts[$d->format('Y-m-d')] ?? 0),
                       'prev' => (int) ($counts[$d->modify('-7 days')->format('Y-m-d')] ?? 0)];
        }
        $apps = wztrApps($from, $to);
        $prev = wztrApps($prevFrom, $from);
        $sum = static fn(array $x, string $k): int => array_sum(array_map(static fn($r) => (int) $r[$k], $x));
        return [
            'week'   => wzriWeekLabel($from, $to),
            'from'   => $from, 'to' => $to,
            'days'   => $days,
            'ads'    => array_sum(array_column($days, 'ads')),
            'ads_prev' => array_sum(array_column($days, 'prev')),
            'active' => (int) round($sum($apps, 'active') / 7),
            'active_prev' => (int) round($sum($prev, 'active') / 7),
            'new'    => $sum($apps, 'new'),
            'new_prev' => $sum($prev, 'new'),
            'apps'   => ['learnify' => (int) $apps['learnify']['ads'], 'hearnify' => (int) $apps['hearnify']['ads'], 'paldearn' => (int) $apps['paldearn']['ads']],
        ];
    }

    /** "+12%" / "−8%" / "same" — the change from $before to $now (null when there was nothing before). */
    function wztrDelta(int $now, int $before): ?array
    {
        if ($before <= 0) return $now > 0 ? ['text' => 'new', 'up' => true] : null;
        $p = (int) round(($now - $before) / $before * 100);
        if ($p === 0) return ['text' => 'same as last week', 'up' => null];
        return ['text' => ($p > 0 ? '+' : '−') . abs($p) . '% vs last week', 'up' => $p > 0];
    }

    /** The picture (1600 × 1200). */
    function wztrRender(array $d, string $file): void
    {
        $c = new WzriCanvas();
        $W = WZRI_W; $H = WZRI_H; $P = 64;
        $F = static fn(string $w): string => wzriFont('inter', $w);
        $ink = '#F3F5FF'; $mute = '#A9B1D6'; $cyan = '#38E1F5'; $violet = '#8B6CFF'; $pink = '#F472B6'; $green = '#34D399'; $red = '#FB7185';

        // Night sky: deep navy, violet and cyan light, a fine dot grid.
        $c->background('#0C0B2E', '#03040E');
        $c->glow(260, 120, 640, 360, $violet, 0.30);
        $c->glow(1420, 300, 560, 340, $cyan, 0.16);
        $c->glow(900, 1180, 700, 300, $pink, 0.10);
        for ($y = 24; $y < $H; $y += 32) for ($x = 24; $x < $W; $x += 32) $c->circle($x, $y, 1.1, '#FFFFFF', 0.04);

        /* ---- header */
        $logo = WzriCanvas::file(wzriRoot() . '/apple-touch-icon.png');
        $c->rect($P - 2, 42, 92, 92, 26, '#FFFFFF', 0.10);
        $c->rect($P, 44, 88, 88, 24, '#1B1650', 1.0, '#0A0920');
        if ($logo) $c->image($logo, $P + 10, 54, 68, 68);
        $c->stroke($P, 44, 88, 88, 24, 1.5, '#FFFFFF', 0.18);
        $c->text('WAIZ EARN · WEEKLY TRAFFIC', $F('bold'), 20, $P + 116, 78, $cyan, 1.0, 'left', 2.4);
        $c->text($d['week'], $F('black'), 52, $P + 114, 128, $ink);
        $pill = 'Why rewards go up and down';
        $pw = $c->width($pill, $F('bold'), 19) + 44;
        $c->rect($W - $P - $pw, 62, $pw, 48, 24, $violet, 0.22);
        $c->stroke($W - $P - $pw, 62, $pw, 48, 24, 1.5, $violet, 0.65);
        $c->text($pill, $F('bold'), 19, $W - $P - $pw / 2, 93, $ink, 1.0, 'center');

        /* ---- three numbers */
        $cards = [
            ['ADS WATCHED', wzriNum($d['ads']), wztrDelta($d['ads'], $d['ads_prev']), $cyan],
            ['PLAYERS A DAY', wzriNum($d['active']), wztrDelta($d['active'], $d['active_prev']), $violet],
            ['NEW PLAYERS', wzriNum($d['new']), wztrDelta($d['new'], $d['new_prev']), $pink],
        ];
        $cw = ($W - 2 * $P - 2 * 28) / 3; $cy = 172; $ch = 168;
        foreach ($cards as $i => [$label, $value, $delta, $tone]) {
            $x = $P + $i * ($cw + 28);
            $c->rect($x, $cy, $cw, $ch, 28, '#FFFFFF', 0.07, '#FFFFFF', 0.03);
            $c->stroke($x, $cy, $cw, $ch, 28, 1.5, '#FFFFFF', 0.12);
            $c->rect($x + 24, $cy + 26, 8, 30, 4, $tone, 1.0);
            $c->text($label, $F('bold'), 18, $x + 44, $cy + 49, $mute, 1.0, 'left', 1.6);
            [$v, $vs] = $c->fit($value, $F('black'), 60, $cw - 48, 30);
            $c->text($v, $F('black'), $vs, $x + 24, $cy + 118, $ink);
            if ($delta) {
                $col = $delta['up'] === null ? $mute : ($delta['up'] ? $green : $red);
                $arrow = $delta['up'] === null ? '' : ($delta['up'] ? '▲ ' : '▼ ');
                $c->text($arrow . $delta['text'], $F('bold'), 18, $x + 24, $cy + 150, $col);
            }
        }

        /* ---- each day, this week against the week before */
        $gx = $P; $gy = 388; $gw = $W - 2 * $P; $gh = 410;
        $c->rect($gx, $gy, $gw, $gh, 30, '#FFFFFF', 0.06, '#FFFFFF', 0.02);
        $c->stroke($gx, $gy, $gw, $gh, 30, 1.5, '#FFFFFF', 0.10);
        $c->text('ADS WATCHED EACH DAY', $F('bold'), 18, $gx + 32, $gy + 46, $mute, 1.0, 'left', 1.6);
        $lx = $gx + $gw - 32;
        $lx -= $c->text('last week', $F('semi'), 17, $lx, $gy + 46, $mute, 1.0, 'right') + 12;
        $c->rect($lx - 16, $gy + 32, 16, 16, 4, '#FFFFFF', 0.22); $lx -= 34;
        $lx -= $c->text('this week', $F('semi'), 17, $lx, $gy + 46, $ink, 1.0, 'right') + 12;
        $c->rect($lx - 16, $gy + 32, 16, 16, 4, $cyan, 1.0, $violet);
        $max = max(1, max(array_map(static fn($x) => max($x['ads'], $x['prev']), $d['days'])));
        $top = $gy + 92; $base = $gy + $gh - 70; $span = $base - $top;
        foreach ([0.5, 1.0] as $f) {
            $yy = $base - $span * $f;
            $c->line($gx + 32, $yy, $gx + $gw - 32, $yy, 1.2, '#FFFFFF', 0.08);
            $c->text(wzriCompact($max * $f), $F('semi'), 15, $gx + 32, $yy - 8, $mute, 0.8);
        }
        $c->line($gx + 32, $base, $gx + $gw - 32, $base, 1.6, '#FFFFFF', 0.18);
        $slot = ($gw - 64) / 7; $bw = min(64, $slot * 0.34);
        $best = 0; foreach ($d['days'] as $i => $x) if ($x['ads'] > $d['days'][$best]['ads']) $best = $i;
        foreach ($d['days'] as $i => $x) {
            $mx = $gx + 32 + $slot * ($i + 0.5);
            $hp = $span * $x['prev'] / $max; $hn = $span * $x['ads'] / $max;
            if ($hp > 0) $c->rect($mx - $bw - 4, $base - $hp, $bw, $hp, min(12, $bw / 2), '#FFFFFF', 0.16);
            if ($hn > 0) $c->rect($mx + 4, $base - $hn, $bw, $hn, min(12, $bw / 2), $cyan, 1.0, $violet);
            if ($x['ads'] > 0) $c->text(wzriCompact($x['ads']), $F('bold'), 17, $mx + 4 + $bw / 2, $base - $hn - 12, $i === $best ? $cyan : $ink, 1.0, 'center');
            $c->text($x['dow'], $F('bold'), 19, $mx, $base + 34, $i === $best ? $cyan : $ink, 1.0, 'center');
            $c->text($x['date'], $F('semi'), 14, $mx, $base + 56, $mute, 0.9, 'center');
        }

        /* ---- each app's share */
        $ay = 830; $total = max(1, array_sum($d['apps']));
        $apps = [['learnify', 'Learnify', '#4FB3FF', '/learnify/images/learnify-logo-t.png'],
                 ['hearnify', 'Hearnify', '#D99BFF', '/hearnify/images/hearnify-logo-t.png'],
                 ['paldearn', 'Pald Earn', '#8B8CF8', '/paldearn/images/logo-mark.png']];
        $aw = ($W - 2 * $P - 2 * 24) / 3;
        foreach ($apps as $i => [$key, $name, $tone, $mark]) {
            $x = $P + $i * ($aw + 24); $n = (int) ($d['apps'][$key] ?? 0); $share = $n / $total;
            $c->rect($x, $ay, $aw, 116, 24, '#FFFFFF', 0.06);
            $c->stroke($x, $ay, $aw, 116, 24, 1.2, '#FFFFFF', 0.10);
            $img = WzriCanvas::file(wzriRoot() . $mark);
            if ($img) $c->image($img, $x + 20, $ay + 20, 44, 44);
            $c->text($name, $F('xbold'), 22, $x + 78, $ay + 46, $ink);
            $c->text(wzriNum($n) . ' ads', $F('semi'), 16, $x + 78, $ay + 70, $mute);
            $c->text((int) round($share * 100) . '%', $F('black'), 30, $x + $aw - 22, $ay + 56, $tone, 1.0, 'right');
            $c->rect($x + 20, $ay + 88, $aw - 40, 10, 5, '#FFFFFF', 0.10);
            if ($share > 0) $c->rect($x + 20, $ay + 88, max(10, ($aw - 40) * $share), 10, 5, $tone, 1.0);
        }

        /* ---- why it matters */
        $why = 'Every ranking pool and reward is paid from the ads watched in our apps. A busy week fills the pools; a quiet week makes them smaller. Invite friends — new players make the next week bigger for everyone.';
        $lines = $c->wrap($why, $F('semi'), 21, $W - 2 * $P - 80);
        $by = 984; $bh = 40 + 30 * count($lines) + 20;
        $c->rect($P, $by, $W - 2 * $P, $bh, 24, $violet, 0.14, $cyan, 0.08);
        $c->stroke($P, $by, $W - 2 * $P, $bh, 24, 1.2, $violet, 0.40);
        foreach ($lines as $k => $line) $c->text($line, $F('semi'), 21, $P + 40, $by + 48 + $k * 30, $ink, 0.95);
        $c->text('@waizearn_bot · waizearn.com', $F('bold'), 17, $P, $H - 34, $mute);
        $c->text('Made ' . (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('D, M j · g:i A') . ' (Manila)', $F('semi'), 16, $W - $P, $H - 34, $mute, 0.85, 'right');

        $c->save($file);
    }

    /** The Monday picture, in the shape wzriMakeRankings() returns. $data (tests only): ready numbers instead of the apps'. */
    function wzriMakeTraffic(array $data = []): array
    {
        $engine = wzriEngine();
        if (!$engine['ok']) return ['ok' => false, 'images' => [], 'errors' => ['engine' => $engine['why']]];
        @set_time_limit(max(60, (int) ini_get('max_execution_time')));
        try {
            [$dir, $rel] = wzriFolder();
            $d = $data ?: wztrData();
            $name = 'traffic-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.jpg';
            wztrRender($d, $dir . '/' . $name);
            wzriPrune($dir, 'traffic-*.jpg');
            return ['ok' => true, 'images' => [['app' => 'company', 'file' => $dir . '/' . $name, 'rel' => $rel . '/' . $name,
                'url' => wzriUrl($rel . '/' . $name), 'bytes' => (int) @filesize($dir . '/' . $name)]], 'errors' => [], 'data' => $d];
        } catch (Throwable $e) {
            error_log('Traffic picture: ' . $e->getMessage());
            return ['ok' => false, 'images' => [], 'errors' => ['traffic' => $e->getMessage()]];
        }
    }
}

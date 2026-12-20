<?php
declare(strict_types=1);

/**
 * Canonical rewarded-ad totals shared by Learnify, Hearnify and PaldEarn.
 * Counts one completed user reward per app action: Learnify claims plus unmatched valued Monetag callbacks,
 * Hearnify's verified completion rows and PaldEarn's ad_unit=1 rows (the second half of a pair).
 */
if (!function_exists('waizGlobalAdDailyCounts')) {
    /**
     * The combined canonical ads of each Manila day from $fromDay to $toDay, or null when a database cannot be read.
     *
     * Cached per day (performance, 2026-11-30): every ranking view, prize widget and settlement counted the whole week again
     * across all three app databases — on live several of those tables have no index on their time column, so each view
     * read them in full. A finished day never changes, so days before yesterday are kept for good, yesterday for 10 minutes
     * (late ad callbacks) and today for 60 seconds; days still to come are 0 and never stored. A burst of ranking views now
     * costs one count a minute per server instead of one per view.
     */
    function waizGlobalAdDailyCounts(string $fromDay, string $toDay): ?array
    {
        static $memo = [];
        $tz = new DateTimeZone('Asia/Manila');
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $fromDay, $tz);
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $toDay, $tz);
        if (!$from || !$to || $from->format('Y-m-d') !== $fromDay || $to->format('Y-m-d') !== $toDay || $to < $from) return null;
        $key = $fromDay . '|' . $toDay;
        if (array_key_exists($key, $memo)) return $memo[$key];
        $today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $yesterday = (new DateTimeImmutable('now -1 day', $tz))->format('Y-m-d');
        $file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'waiz_global_ads_days_' . md5(__DIR__) . '.json';
        $cache = json_decode((string) @file_get_contents($file), true);
        if (!is_array($cache)) $cache = [];
        $counts = [];
        $missing = [];
        for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
            $day = $d->format('Y-m-d');
            $counts[$day] = 0;
            if ($day > $today) continue;                                     // a day still to come: 0, never stored
            $ttl = $day === $today ? 60 : ($day === $yesterday ? 600 : PHP_INT_MAX);
            $c = $cache[$day] ?? null;
            if (is_array($c) && isset($c['n'], $c['at']) && time() - (int) $c['at'] < $ttl) $counts[$day] = (int) $c['n'];
            else $missing[] = $day;
        }
        if (!$missing) return $memo[$key] = $counts;
        $fresh = waizGlobalAdDailyCountsQuery(min($missing), max($missing));
        if ($fresh === null) return $memo[$key] = null;
        $now = time();
        foreach ($fresh as $day => $n) {
            if (array_key_exists($day, $counts)) $counts[$day] = (int) $n;
            $cache[$day] = ['n' => (int) $n, 'at' => $now];
        }
        $oldest = (new DateTimeImmutable('now -70 days', $tz))->format('Y-m-d');
        foreach (array_keys($cache) as $day) if (!is_string($day) || $day < $oldest || $day > $today) unset($cache[$day]);
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode($cache)) !== false) @rename($tmp, $file); else @unlink($tmp);
        return $memo[$key] = $counts;
    }

    /** The counting queries themselves (uncached): canonical ads of each Manila day from $fromDay to $toDay. */
    function waizGlobalAdDailyCountsQuery(string $fromDay, string $toDay): ?array
    {
        static $memo = [];
        $tz = new DateTimeZone('Asia/Manila');
        $from = DateTimeImmutable::createFromFormat('!Y-m-d', $fromDay, $tz);
        $to = DateTimeImmutable::createFromFormat('!Y-m-d', $toDay, $tz);
        if (!$from || !$to || $from->format('Y-m-d') !== $fromDay || $to->format('Y-m-d') !== $toDay || $to < $from) return null;
        $key = $fromDay . '|' . $toDay;
        if (array_key_exists($key, $memo)) return $memo[$key];

        require_once __DIR__ . '/app-dbs.php';
        require_once __DIR__ . '/autobot-clock.php';
        $counts = [];
        for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) $counts[$d->format('Y-m-d')] = 0;
        $end = $to->modify('+1 day');

        try {
            $main = waizMainPdo();
            $hf = waizHearnifyPdo();
            $pe = waizPaldearnPdo();
            if (!$main || !$hf || !$pe) return $memo[$key] = null;

            // Learnify: one consumed claim per rewarded action, then only valued Monetag impressions without a
            // matching consumed claim. This mirrors Company analytics and avoids counting Monetag + AdsGram twice.
            $off = WaizAutobotClock::offset($main); $shift = 28800 - $off;
            $mainFrom = WaizAutobotClock::toDb($from, $off); $mainTo = WaizAutobotClock::toDb($end, $off);
            $q = $main->prepare("SELECT DATE(COALESCE(consumed_at,created_at) + INTERVAL {$shift} SECOND) d, COUNT(*) n
                                   FROM monetag_app_claims
                                  WHERE status='consumed' AND COALESCE(consumed_at,created_at)>=? AND COALESCE(consumed_at,created_at)<?
                               GROUP BY d");
            $q->execute([$mainFrom, $mainTo]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset($counts[$r['d']])) $counts[$r['d']] += (int) $r['n'];
            $q = $main->prepare("SELECT DATE(p.created_at + INTERVAL {$shift} SECOND) d, COUNT(DISTINCT p.ymid) n
                                   FROM monetag_postbacks p
                                  WHERE p.event_type='impression' AND p.reward_event_type='valued' AND p.created_at>=? AND p.created_at<?
                                    AND NOT EXISTS (SELECT 1 FROM monetag_app_claims c WHERE c.token=p.ymid AND c.status='consumed' LIMIT 1)
                               GROUP BY d");
            $q->execute([$mainFrom, $mainTo]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset($counts[$r['d']])) $counts[$r['d']] += (int) $r['n'];

            // Hearnify writes one verified event after a rewarded claim finishes; provider pairs are not separate rows.
            $off = WaizAutobotClock::offset($hf); $shift = 28800 - $off;
            $hfFrom = WaizAutobotClock::toDb($from, $off); $hfTo = WaizAutobotClock::toDb($end, $off);
            $q = $hf->prepare("SELECT DATE(created_at + INTERVAL {$shift} SECOND) d, COUNT(*) n
                                 FROM hf_ad_events WHERE verified=1 AND created_at>=? AND created_at<? GROUP BY d");
            $q->execute([$hfFrom, $hfTo]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset($counts[$r['d']])) $counts[$r['d']] += (int) $r['n'];

            // PaldEarn stores two provider attempts for a pair but sets ad_unit=1 only on its canonical completion.
            $peFrom = $from->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $peTo = $end->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $q = $pe->prepare("SELECT DATE(DATE_ADD(valued_at, INTERVAL 8 HOUR)) d, COUNT(*) n
                                 FROM pe_ad_attempts_v2
                                WHERE status='credited' AND ad_unit=1 AND valued_at>=? AND valued_at<? GROUP BY d");
            $q->execute([$peFrom, $peTo]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) if (isset($counts[$r['d']])) $counts[$r['d']] += (int) $r['n'];


            return $memo[$key] = $counts;
        } catch (Throwable $e) {
            error_log('Global ad funding count: ' . $e->getMessage());
            return $memo[$key] = null;
        }
    }

    /** Global daily multiplier for one ad contribution (the busy-day tiers of the Watch Value page; pass the app's copy).
     *  A null count means the data sources could not be read: the lowest tier applies (fail closed). */
    function waizGlobalAdFundingRate(?int $dailyAds, ?array $tiers = null): float
    {
        require_once __DIR__ . '/watch-value.php';
        return $dailyAds === null ? waizGlobalFloor($tiers) : waizGlobalFundingShare(max(0, $dailyAds), $tiers);
    }

    /** Current Manila-day total across the three apps, or null if any source is unavailable. */
    function waizGlobalAdCountToday(): ?int
    {
        $day = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
        /* Shared 60-second cache (2026-11-24). Every ad credit, cash earning and ranking read asked all three app
           databases for this number, so each request held a connection to Learnify, Hearnify AND Pald Earn — the
           connection pressure behind "Hearnify cannot reach its database". The count only picks a busy-day tier
           (1,500 / 3,000 / 5,000 ads), so a minute-old value changes nothing; an unreadable count is never cached. */
        static $memo = null;
        if (is_array($memo) && $memo['day'] === $day && $memo['at'] > time() - 60) return $memo['n'];
        $file = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'waiz_global_ads_' . md5(__DIR__) . '.json';
        $c = @json_decode((string) @file_get_contents($file), true);
        if (is_array($c) && ($c['day'] ?? '') === $day && (int) ($c['at'] ?? 0) > time() - 60 && is_int($c['n'] ?? null)) {
            $memo = $c;
            return $c['n'];
        }
        $counts = waizGlobalAdDailyCounts($day, $day);
        if ($counts === null) return null;
        $memo = ['day' => $day, 'n' => (int) ($counts[$day] ?? 0), 'at' => time()];
        @file_put_contents($file . '.' . getmypid(), json_encode($memo)) && @rename($file . '.' . getmypid(), $file);
        return $memo['n'];
    }
}

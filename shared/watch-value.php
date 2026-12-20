<?php
declare(strict_types=1);
/**
 * WATCH VALUE & FUNDING (operator, 2026-11-12)
 *
 * What one confirmed rewarded video is worth to the platform, and how much of it a player's own
 * viewing may feed into shared prize pools and into their own conversion / withdrawal.
 *
 *  usd_per_1000   US dollars per 1,000 confirmed videos. $0.60 for every app (was $1). Ranking pools,
 *                 Pald Earn's budgets and the funding meter of a conversion / withdrawal all read it.
 *
 *  Daily funding curve — per player, per app, per Manila day:
 *                 the first `full` videos (50) fund at 100%. Each later block of `step` videos (50)
 *                 funds a share that halves block after block: videos 51–100 fund 33–50% (Learnify's
 *                 +60 becomes +20…+30), 101–150 fund 17–25%, 151–200 fund 8–12.5%, …
 *                 Only the FUNDING shrinks. Scores, stars, keys and every player reward stay exactly
 *                 as before.
 *                 The share inside a block looks random but is a hash of (app, player, day, position):
 *                 a reload, a retried request and the Monday settlement all land on the same number.
 *
 * Ranking-pool guard — marginal rate by combined canonical ads across Learnify, Hearnify and Pald Earn, per Manila
 * day: ads 1–1,000 at 100%, 1,001–1,500 at 80%, 1,501–2,500 at 50%, and every later ad at 25%. Historical daily
 * pool totals use the weighted average of those marginal rates. Watched-ad counts, player scores and per-ad player
 * bonuses stay unchanged. PaldEarn Monetag + AdsGram pairs count once through their canonical ad_unit marker.
 *
 *  target_pct     A payout is fully funded when the videos watched for it are worth this share of it
 *                 (120%: a US$10 payout needs US$12 of videos — 20,000 videos at $0.60). What a player
 *                 has funded so far can be taken at once ("redeem now"); the rest is the platform's
 *                 margin, which keeps the apps solvent.
 *
 *  Invite fast-track (optional): `invites_per_1000wc` qualified new friends release a whole 1,000 Waiz
 *                 Cash conversion at once (350, inside the operator's 300–400); `invites_per_10usd`
 *                 does the same for each US$10 of a Hearn Cash withdrawal.
 *
 *  confirm_seconds  The redeem-now confirmation runs a countdown this long before it can be accepted;
 *                 the server refuses a confirmation that arrives sooner than that after its quote.
 *
 * The apps do not share a database, so each keeps its own copy (Learnify: reward setting 'watch_value',
 * Hearnify: hf_reward_settings 'watch_value', Pald Earn: pe setting 'watch_value'). The dashboard's
 * Watch Value page writes them all at once; a missing copy means the defaults below.
 *
 * Real income (owner, 2026-11-30: "our daily income for 3000+ watched ads = 1$+"): 1,000 ads = US$0.3333, both the value
 * and the nominal value (value_rev 3). Copies saved before revision 3 are lowered once, never raised; the ads counted up to
 * the day of the change keep the value they had ('rate_before'), so a running week's prize pool never shrinks — only ads
 * from the next Manila day on fund at the new value. waizWatchRateFor() is the value of one day.
 *
 * Revision 4 (owner, 2026-12-08: "our income daily is only 1000 ads = $0.1 … the income in our Monetag, Adsgram, Richads
 * is too small 0.1 for 1000 watched ads"): 1,000 ads = US$0.10, the value and the nominal value (value_rev 4), lowered
 * once exactly like revision 3 — counted ads keep their value, the next Manila day funds at the new one. With the users'
 * share of 30 % every player-facing pool now gets US$0.03 per 1,000 ads.
 *
 * Pure functions only — no database access in this file.
 */

if (!function_exists('waizWatchValueDefaults')) {

    /** US$ per 1,000 ads from 2026-11-30 to 2026-12-08 (3,000 ads ≈ $1). */
    if (!defined('WAIZ_WATCH_V3_USD')) define('WAIZ_WATCH_V3_USD', 0.3333);
    /** US$ per 1,000 ads since 2026-12-08 (10,000 ads ≈ $1): the value and the nominal value both start here. */
    if (!defined('WAIZ_WATCH_V4_USD')) define('WAIZ_WATCH_V4_USD', 0.10);
    /** The newest ad value revision. */
    if (!defined('WAIZ_WATCH_VALUE_REV')) define('WAIZ_WATCH_VALUE_REV', 4);

    function waizWatchValueDefaults(): array
    {
        return [
            'usd_per_1000'      => WAIZ_WATCH_V4_USD,
            'full'              => 30,
            'step'              => 30,
            'low_pct'           => 33.34,
            'high_pct'          => 50.0,
            'target_pct'        => 120,
            'invites_per_1000wc'=> 350,
            'invites_per_10usd' => 350,
            'confirm_seconds'   => 10,
            'redeem_now'        => 1,
            // Release check (owner, 2026-11-13: "user cannot get his withdraw or conversion amount if his activities
            // are not enough to fund it"): the FULL amount of a progress request is released only when the player's
            // own rewarded ads during the request are worth at least this % of the payout — by default the funding target
            // (120%), so it is the same moment the meter shows 100% and "X more for the full amount" reaches 0; 0 = off.
            // Until then the last step is "Funding"; Convert / Withdraw now still pays the funded part. The invite
            // fast-track is the owner's one exception.
            'release_pct'       => 120,
            // Money guard (owner, 2026-11-13: "aggressively protect … the system only earns from ads"): a friend counts
            // toward the invite fast-track (the one release that skips the funding check) only after watching this many
            // rewarded ads of their own — real, paid ads — so a farm of empty accounts cannot unlock a payout.
            'friend_min_ads'    => 10,
            // Withdraw now / Convert now in small steps (owner, 2026-11-14): once the funded part of a request reaches
            // this many pesos it can be taken at once — exactly this much, whatever the request's amount (Waiz Cash and
            // Hearn Cash alike). Taking it starts the funding meter again from zero and the request carries on for the
            // rest; nothing is forfeited. 0 = no cap (the whole funded part, the old rule).
            'now_max_php'       => 20,
            // Users' share (owner, 2026-11-18: "1,000 watched ads = $1 … 70% for users, 30% for developers; do not count
            // the ad networks' actual income"). The nominal value of 1,000 canonical ads (a Monetag + AdsGram pair = 1)
            // and the most of it any player-facing value may use. usd_per_1000 above is capped at nominal × share, so
            // no setting can give players more than this share; the rest is the developers' margin.
            'nominal_usd_per_1000' => WAIZ_WATCH_V4_USD,
            // Owner, 2026-11-24: "make more profit than the users, like 30% for users and 70% for the developers".
            'user_share_pct'       => 30,
            // Revision of the users' share. Copies saved before revision 2 are lowered to 30% once, automatically
            // (no dashboard step); a value saved on the Watch Value page after that is kept as the operator set it.
            'share_rev'            => 2,
            // Revision of the ad value (3: 2026-11-30, $0.3333 per 1,000; 4: 2026-12-08, $0.10): older copies are lowered once (never raised).
            'value_rev'            => WAIZ_WATCH_VALUE_REV,
            // Earlier values still owed to counted ads: [[last Manila day, US$ per 1,000], …] oldest first.
            'rate_before'          => [],
            // Busy-day guard (owner, 2026-11-18: "when the total of watch ad is 1500 or huge impressions a day, the
            // funding is decreasing"): marginal funding rate by the combined canonical ads of every app in the Manila
            // day — [up to N ads, %]; the last row (0) is "every ad after that".
            'global_tiers'         => [[1500, 100], [3000, 70], [5000, 50], [0, 30]],
        ];
    }

    /** The busy-day tiers made safe: ascending thresholds, 0–100 %, a closing "and above" row. */
    function waizGlobalTiersNormalize($raw): array
    {
        $out = [];
        $prev = 0;
        foreach (is_array($raw) ? $raw : [] as $row) {
            if (!is_array($row) || count($row) < 2 || !is_numeric($row[0]) || !is_numeric($row[1])) continue;
            $upTo = max(0, (int) $row[0]);
            $pct = max(0, min(100, (int) round((float) $row[1])));
            if ($upTo === 0) { $out[] = [0, $pct]; break; }
            if ($upTo <= $prev) continue;
            $out[] = [$upTo, $pct];
            $prev = $upTo;
            if (count($out) >= 8) break;
        }
        if (!$out) return waizWatchValueDefaults()['global_tiers'];
        if ($out[count($out) - 1][0] !== 0) $out[] = [0, $out[count($out) - 1][1]];
        return $out;
    }

    /** The peso size of one Withdraw now / Convert now step (0 = no cap). */
    function waizNowMaxPhp(array $cfg): float
    {
        return max(0.0, (float) ($cfg['now_max_php'] ?? 20));
    }

    /** Whether a finished progress request is funded enough for its full release. $payoutUsd = what it pays. */
    function waizReleaseCheck(array $cfg, int $videos, float $payoutUsd): array
    {
        $per = (float) $cfg['usd_per_1000'] / 1000;
        $pct = max(0, (int) ($cfg['release_pct'] ?? 120));
        $need = $per > 0 ? (int) ceil(round(max(0.0, $payoutUsd) * $pct / 100 / $per, 6)) : 0;
        $have = max(0, $videos);
        return ['ok' => $pct === 0 || $have >= $need, 'release_pct' => $pct, 'videos' => $have, 'need' => $need,
                'left' => max(0, $need - $have), 'percent' => $need > 0 ? round(min(1, $have / $need) * 100, 1) : 100.0];
    }

    /** A stored copy (array or JSON) made safe: every field present and inside its range. */
    function waizWatchValueNormalize($raw): array
    {
        if (is_string($raw)) $raw = json_decode($raw, true);
        $c = is_array($raw) ? $raw : [];
        $d = waizWatchValueDefaults();
        $num = static fn(string $k, float $lo, float $hi): float =>
            is_numeric($c[$k] ?? null) ? max($lo, min($hi, (float) $c[$k])) : (float) $d[$k];
        $out = [
            'usd_per_1000'       => round($num('usd_per_1000', 0.0, 100.0), 4),
            'full'               => (int) $num('full', 0, 10000),
            'step'               => max(1, (int) $num('step', 1, 10000)),
            'low_pct'            => round($num('low_pct', 0.0, 100.0), 2),
            'high_pct'           => round($num('high_pct', 0.0, 100.0), 2),
            'target_pct'         => (int) $num('target_pct', 100, 1000),
            'invites_per_1000wc' => (int) $num('invites_per_1000wc', 0, 100000),
            'invites_per_10usd'  => (int) $num('invites_per_10usd', 0, 100000),
            'confirm_seconds'    => (int) $num('confirm_seconds', 3, 120),
            'redeem_now'         => (int) $num('redeem_now', 0, 1),
            'release_pct'        => (int) $num('release_pct', 0, 200),
            'friend_min_ads'     => max(1, (int) $num('friend_min_ads', 1, 1000)),
            'now_max_php'        => round($num('now_max_php', 0.0, 100000.0), 2),
            'nominal_usd_per_1000' => round($num('nominal_usd_per_1000', 0.01, 100.0), 4),
            'user_share_pct'     => round($num('user_share_pct', 0.0, 100.0), 2),
            'global_tiers'       => waizGlobalTiersNormalize($c['global_tiers'] ?? null),
            'share_rev'          => 2,
            'value_rev'          => WAIZ_WATCH_VALUE_REV,
        ];
        if ((int) ($c['share_rev'] ?? 0) < 2) $out['user_share_pct'] = min($out['user_share_pct'], (float) $d['user_share_pct']);
        if ($out['high_pct'] < $out['low_pct']) $out['high_pct'] = $out['low_pct'];
        $rates = waizWatchRatesNormalize($c['rate_before'] ?? null);
        $rev = (int) ($c['value_rev'] ?? 0);
        if ($rev < WAIZ_WATCH_VALUE_REV) {
            // Revisions 3 (owner, 2026-11-30: 3,000 ads ≈ $1) and 4 (2026-12-08: 10,000 ads ≈ $1). What this copy paid until
            // now — for a field it never stored, the defaults of its own revision ($0.60 / nominal $1.00 before 3, $0.3333 in
            // 3) — stays the value of the ads counted up to today; from tomorrow (Manila) the new value applies. Both numbers
            // only ever go down here.
            $oldSet = is_numeric($c['usd_per_1000'] ?? null) ? max(0.0, min(100.0, (float) $c['usd_per_1000'])) : ($rev >= 3 ? WAIZ_WATCH_V3_USD : 0.60);
            $oldNominal = is_numeric($c['nominal_usd_per_1000'] ?? null) ? max(0.01, min(100.0, (float) $c['nominal_usd_per_1000'])) : ($rev >= 3 ? WAIZ_WATCH_V3_USD : 1.00);
            $oldRate = round(min($oldSet, $oldNominal * $out['user_share_pct'] / 100), 4);
            $out['usd_per_1000'] = round(min($out['usd_per_1000'], WAIZ_WATCH_V4_USD), 4);
            $out['nominal_usd_per_1000'] = round(min($out['nominal_usd_per_1000'], WAIZ_WATCH_V4_USD), 4);
            $newRate = round(min($out['usd_per_1000'], $out['nominal_usd_per_1000'] * $out['user_share_pct'] / 100), 4);
            $today = waizWatchToday();
            if ($oldRate > $newRate + 0.00001 && !in_array($today, array_column($rates, 0), true)) $rates = waizWatchRatesNormalize(array_merge($rates, [[$today, $oldRate]]));
            // Revision 4's daily curve (owner, 2026-12-08: "the earning is decreasing when user too many watch ads a day"): a
            // player's ads fund the pools in full up to 30 a day (was 50), then the share halves every 30.
            if ($rev < 4) { $out['full'] = min($out['full'], 30); $out['step'] = max(1, min($out['step'], 30)); }
        }
        $out['rate_before'] = $rates;
        // What the operator typed, and what players may actually get: never more than the users' share of the nominal value.
        $out['usd_per_1000_set'] = $out['usd_per_1000'];
        $out['usd_per_1000'] = round(min($out['usd_per_1000'], $out['nominal_usd_per_1000'] * $out['user_share_pct'] / 100), 4);
        return $out;
    }

    /** Today's Manila date (the day every funding curve and rate change is counted in). */
    function waizWatchToday(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    }

    /**
     * Earlier ad values still owed to the ads they counted: [[last Manila day, US$ per 1,000], …] oldest first. Entries older
     * than 75 days are dropped (every board that could still read them has closed by then); at most 6 are kept.
     */
    function waizWatchRatesNormalize($raw): array
    {
        $out = [];
        $oldest = (new DateTimeImmutable('now -75 days', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
        foreach (is_array($raw) ? $raw : [] as $r) {
            $day = is_array($r) ? (string) ($r[0] ?? $r['until'] ?? '') : '';
            $usd = is_array($r) ? ($r[1] ?? $r['usd'] ?? null) : null;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || !is_numeric($usd) || $day < $oldest) continue;
            $out[$day] = [$day, round(max(0.0, min(100.0, (float) $usd)), 4)];
        }
        ksort($out);
        return array_slice(array_values($out), -6);
    }

    /** US$ per 1,000 ads for the ads of one Manila day ('Y-m-d'): an earlier value for days up to its change, else today's. */
    function waizWatchRateFor(array $cfg, string $day): float
    {
        if ($day !== '') foreach ($cfg['rate_before'] ?? [] as $r) if (is_array($r) && strcmp($day, (string) $r[0]) <= 0) return (float) $r[1];
        return (float) ($cfg['usd_per_1000'] ?? 0);
    }

    /** The value an ad watched right now funds (US$ per 1,000). */
    function waizWatchRateToday(array $cfg): float
    {
        return waizWatchRateFor($cfg, waizWatchToday());
    }

    /**
     * The copy to store once after revision 3 (null = nothing to store): the normalized copy with the operator's typed value
     * kept as typed. Each app saves it the first time it reads an older copy outside a transaction, which fixes the day
     * of the change for good.
     */
    function waizWatchValueUpgrade($raw): ?array
    {
        if (is_string($raw)) $raw = json_decode($raw, true);
        if (is_array($raw) && (int) ($raw['value_rev'] ?? 0) >= WAIZ_WATCH_VALUE_REV) return null;
        $n = waizWatchValueNormalize($raw);
        $n['usd_per_1000'] = $n['usd_per_1000_set'];
        unset($n['usd_per_1000_set']);
        return $n;
    }

    /** One player's day as a seed: app, player key (Telegram ID or user ID) and Manila date. */
    function waizWatchSeed(string $app, $player, string $day): string
    {
        return $app . '|' . (string) $player . '|' . $day;
    }

    /**
     * What the $n-th confirmed video of a player's Manila day adds to a shared pool, as a share of a full
     * video (1.0). Deterministic for the same seed and position.
     */
    function waizFundingShare(array $cfg, int $n, string $seed): float
    {
        if ($n <= (int) $cfg['full']) return 1.0;
        $block = intdiv($n - (int) $cfg['full'] - 1, max(1, (int) $cfg['step']));   // 0 for videos 51–100
        $div = 2 ** min($block, 30);
        $lo = (float) $cfg['low_pct'] / 100 / $div;
        $hi = (float) $cfg['high_pct'] / 100 / $div;
        $h = (crc32($seed . '#' . $n) % 10001) / 10000;
        return $lo + ($hi - $lo) * $h;
    }

    /** The shares of videos 1…$count of one player's day, added up (what that day funds, in whole videos). */
    function waizFundingUnits(array $cfg, int $count, string $seed): float
    {
        $full = (int) $cfg['full'];
        if ($count <= $full) return (float) max(0, $count);
        $u = (float) $full;
        for ($i = $full + 1; $i <= $count; $i++) $u += waizFundingShare($cfg, $i, $seed);
        return $u;
    }

    /**
     * Whole-period funding from per-player-day counts: [[player, day, count], …] → videos, funded units and what they are
     * worth ('usd': each day's funded units at that day's value — waizWatchRateFor(), so a value change never re-prices the
     * ads counted before it). A row whose player is unknown ('' / 0) funds in full (it cannot be attributed to anyone's day).
     */
    function waizFundingFromCounts(array $cfg, string $app, array $rows, ?array $globalDailyCounts = null): array
    {
        $byKey = [];
        $ads = 0;
        foreach ($rows as $r) {
            $n = (int) ($r[2] ?? 0);
            if ($n <= 0) continue;
            $ads += $n;
            $player = (string) ($r[0] ?? '');
            $key = ($player === '' || $player === '0') ? '' : $player . '|' . (string) ($r[1] ?? '');
            if ($key === '') { $byKey['#' . count($byKey)] = [null, null, $n, (string) ($r[1] ?? '')]; continue; }
            if (!isset($byKey[$key])) $byKey[$key] = [$player, (string) $r[1], 0, (string) $r[1]];
            $byKey[$key][2] += $n;
        }
        $units = 0.0;
        $usd = 0.0;
        $reduced = 0;
        foreach ($byKey as [$player, $day, $n, $rateDay]) {
            $funded = ($player === null || $n <= (int) $cfg['full'])
                ? (float) $n
                : waizFundingUnits($cfg, $n, waizWatchSeed($app, $player, $day));
            if ($player !== null && $n > (int) $cfg['full']) $reduced += $n - (int) $cfg['full'];
            // A shared, cross-app daily average is applied after the existing per-player curve. The raw watched-ad
            // count stays untouched; only ranking pool funding shrinks. Missing global data fails closed at 25%.
            if ($globalDailyCounts !== null) {
                $globalAds = $globalDailyCounts[$day] ?? null;
                $tiers = waizGlobalTiersNormalize($cfg['global_tiers'] ?? null);
                $funded *= $globalAds === null ? waizGlobalFloor($tiers) : waizGlobalFundingAverage((int) $globalAds, $tiers);
            }
            $units += $funded;
            $usd += $funded * ($rateDay === '' ? (float) $cfg['usd_per_1000'] : waizWatchRateFor($cfg, $rateDay)) / 1000;
        }
        return ['ads' => $ads, 'units' => round($units, 4), 'reduced_ads' => $reduced, 'usd' => round($usd, 6)];
    }

    /** Cross-app funding rate of the $dailyAds-th canonical ad of the Manila day (the busy-day tiers). */
    function waizGlobalFundingShare(int $dailyAds, ?array $tiers = null): float
    {
        $tiers = waizGlobalTiersNormalize($tiers ?? waizWatchValueDefaults()['global_tiers']);
        foreach ($tiers as [$upTo, $pct]) if ($upTo === 0 || $dailyAds <= $upTo) return $pct / 100;
        return waizGlobalFloor($tiers);
    }

    /** The lowest tier rate: used when the combined count cannot be read (fail closed). */
    function waizGlobalFloor(?array $tiers = null): float
    {
        $tiers = waizGlobalTiersNormalize($tiers ?? waizWatchValueDefaults()['global_tiers']);
        $min = 100;
        foreach ($tiers as [, $pct]) $min = min($min, $pct);
        return $min / 100;
    }

    /** Average of the marginal tiers over a whole day of $dailyAds ads (a completed day's historical pool total). */
    function waizGlobalFundingAverage(int $dailyAds, ?array $tiers = null): float
    {
        $n = max(0, $dailyAds);
        if ($n === 0) return 1.0;
        $tiers = waizGlobalTiersNormalize($tiers ?? waizWatchValueDefaults()['global_tiers']);
        $funded = 0.0;
        $from = 0;
        foreach ($tiers as [$upTo, $pct]) {
            $to = $upTo === 0 ? $n : min($n, $upTo);
            if ($to > $from) $funded += ($to - $from) * $pct / 100;
            if ($upTo === 0 || $to >= $n) break;
            $from = $upTo;
        }
        return $funded / $n;
    }

    /** US dollars a number of confirmed videos is worth. */
    function waizWatchUsd(array $cfg, float $videos): float
    {
        return max(0.0, $videos) * (float) $cfg['usd_per_1000'] / 1000;
    }

    /**
     * The funding meter of one conversion / withdrawal.
     *   $videos      confirmed videos the player watched since it started
     *   $payoutUsd   what the whole payout is worth in US dollars
     * Returns the funded fraction (0–1, after the target margin) and the videos still needed for 100%.
     */
    function waizFundingMeter(array $cfg, int $videos, float $payoutUsd): array
    {
        $per = (float) $cfg['usd_per_1000'] / 1000;
        $targetUsd = max(0.0, $payoutUsd) * (int) $cfg['target_pct'] / 100;
        $fundedUsd = max(0, $videos) * $per;
        $fraction = $targetUsd > 0 ? min(1.0, $fundedUsd / $targetUsd) : 0.0;
        $need = $per > 0 ? (int) ceil(round($targetUsd / $per, 6)) : 0;
        return [
            'videos'      => max(0, $videos),
            'videos_need' => $need,
            'videos_left' => max(0, $need - max(0, $videos)),
            'usd_value'   => round($fundedUsd, 4),
            'target_usd'  => round($targetUsd, 4),
            'fraction'    => $fraction,
            'percent'     => round($fraction * 100, 2),
        ];
    }

    /** Qualified new friends that release a payout at once (0 = the fast-track is off). */
    function waizInvitesForWc(array $cfg, float $wc): int
    {
        $per = (int) $cfg['invites_per_1000wc'];
        return $per > 0 ? max(1, (int) ceil(round($per * $wc / 1000, 6))) : 0;
    }

    function waizInvitesForUsd(array $cfg, float $usd): int
    {
        $per = (int) $cfg['invites_per_10usd'];
        return $per > 0 ? max(1, (int) ceil(round($per * $usd / 10, 6))) : 0;
    }

    /**
     * A signed, short-lived redeem-now quote. The confirmation must come back with the same numbers, no
     * sooner than confirm_seconds after the quote and within 5 minutes of it, or it is refused.
     */
    function waizRedeemQuoteSign(string $secret, array $q): string
    {
        ksort($q);
        return hash_hmac('sha256', json_encode($q, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $secret);
    }

    function waizRedeemQuoteCheck(string $secret, array $q, string $sig, int $confirmSeconds, ?int $now = null): ?string
    {
        $now ??= time();
        $at = (int) ($q['at'] ?? 0);
        if ($sig === '' || !hash_equals(waizRedeemQuoteSign($secret, $q), $sig)) return 'QUOTE_INVALID';
        if ($now - $at < max(0, $confirmSeconds - 1)) return 'QUOTE_TOO_SOON';
        if ($now - $at > 300) return 'QUOTE_EXPIRED';
        return null;
    }
}

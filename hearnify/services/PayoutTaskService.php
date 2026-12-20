<?php
declare(strict_types=1);

/**
 * HEARN CASH BY PROGRESS LEVELS (operator 2026-10-24; ten levels 2026-11-12; the owner's levels 2026-11-13)
 *
 * A withdrawal request reaches payout review after ten progress levels of real
 * Hearnify activity, instead of waiting for the ad-funded payout line
 * (QueueService). For ₱600 / $10 — the dashboard edits every number, and a
 * bigger amount multiplies them (₱1,200 = ×2, ₱4,800 = ×8):
 *
 *   level 1   complete the Daily mission on 5 days + 30 bonus tasks       boost: 20 new friends
 *   level 2   finish the Weekly Tasks 3 times + the Weekly Ranking Top 30 in each of those weeks   boost: 50 new friends
 *   level 1 is the same for every amount; levels 2–10 grow with the amount (scale()).
 *   levels 3–10 take turns between those two kinds, each asking more than the last of its kind (defaults()).
 *
 * The player sees one level at a time, as "Finish this progress to withdraw full", never its number. The boost is
 * optional and friends only: it finishes the level at once and the next starts. A friend counts after joining with the
 * player's link DURING the level, qualifying the way invites always have (3 verified listens — the invite guard never
 * qualifies a friend on the inviter's phone or a second account on one phone) and watching a rewarded ad. Finishing
 * every level still waits for the release check (Watch Value); Withdraw now pays the funded share and the rest of the
 * request is not returned.
 *
 * What keeps it honest:
 *  - the first level's tasks and boost are on screen for the chosen amount before the request is made;
 *  - the numbers are copied into the request when it is made, so a later
 *    dashboard edit never changes a request that is already running (the one exception: upgrade() moves requests
 *    made before 2026-11-13 onto the owner's levels, once — the level the listener is on keeps its old tasks, and
 *    only the levels after it are new);
 *  - a level counts only what happens after it starts;
 *  - nothing is debited until the request reaches payout review — or until Withdraw now, which takes the whole
 *    request (the funded share is paid, the rest is not returned) after a confirmation that says so; a request can be
 *    cancelled at any level without a charge.
 */
final class PayoutTaskService
{
    /** Progress levels of a NEW request (2026-11-12: 10, like Learnify's conversion). A request keeps the levels it was made with. */
    public const STAGES = 10;
    /**
     * The task kinds a stage can require, in the order they are listed. The first four are the owner's 2026-11-13
     * levels; song days, Get Codes and Pulse rounds stay so requests made before then keep working (and the dashboard
     * may still ask for them).
     */
    public const KINDS = ['daily_days', 'bonus_tasks', 'weekly', 'rank30', 'song_days', 'get_codes', 'pulse'];
    /** The stages are written for this amount ($10 in the Philippines); other amounts scale them. */
    public const BASE_PHP = 600;
    /** The plan version this code writes (4 = owner 2026-11-13, second message); a stored plan below it uses defaults(). */
    public const PLAN_VERSION = 4;

    /**
     * Ten levels for ₱600 / $10 (owner, 2026-11-13 — the same ten as Learnify's 1,000 Waiz Cash conversion):
     *   level 1   complete the Daily mission on 5 days + 30 bonus tasks              boost (optional): 20 new friends
     *             — the SAME for every amount (scale() leaves it alone)
     *   level 2   finish the Weekly Tasks 3 times + the Weekly Ranking Top 30 in each of those weeks
     *                                                                                boost (optional): 50 new friends
     *   then the two kinds of level take turns, each asking more than the last of its kind, with a bigger boost.
     * A boost is friends only: it finishes the level at once and the next one starts. The player only ever sees the
     * level they are on, as "Finish this progress to withdraw full" — never its number.
     */
    public static function defaults(): array
    {
        $row = static fn(int $daily, int $bonus, int $weekly, int $rank30, int $inv): array =>
            ['daily_days' => $daily, 'bonus_tasks' => $bonus, 'weekly' => $weekly, 'rank30' => $rank30,
             'song_days' => 0, 'songs_per_day' => 30, 'get_codes' => 0, 'pulse' => 0,
             'invites' => $inv, 'friend_songs' => 0, 'friend_pulse' => 0];
        return [
            1  => $row(5,  30,  0, 0, 20),
            2  => $row(0,  0,   3, 3, 50),
            3  => $row(7,  50,  0, 0, 70),
            4  => $row(0,  0,   4, 4, 90),
            5  => $row(10, 80,  0, 0, 110),
            6  => $row(0,  0,   5, 5, 130),
            7  => $row(14, 120, 0, 0, 150),
            8  => $row(0,  0,   6, 6, 170),
            9  => $row(20, 160, 0, 0, 200),
            10 => $row(0,  0,   8, 8, 250),
        ];
    }

    /**
     * A request made before the owner's 2026-11-13 levels moves onto them (plan version 4), once (owner: "we transform their
     * progress into a progress 1 to 10"; and, 2026-11-13: "the users started a progress, they can continue that progress
     * when we upload this new update, but on their next progress is our new progress update"). So the level the listener
     * is on KEEPS its old tasks and boost and its start time — nothing done so far is lost and that level asks nothing
     * new — and every level AFTER it is the new plan's, for the request's amount. A ten-level request keeps its level
     * number, a four-stage one goes the same share of the way (carryLevel: stage 1 → 1, 2 → 3, 3 → 6, 4 → 8), and one
     * that finished every stage stays finished. The old numbers stay in plan_json.previous; plan_json.carried = the
     * level kept (0 = none). Only the requirements change — no balance is touched. A request in the old payout line
     * ('fund') is not a level: it stays in the line exactly as before.
     */
    public static function upgrade(PDO $db, array $row): array
    {
        if ((string) ($row['model'] ?? '') !== 'tasks' || (string) ($row['status'] ?? '') !== 'queued' || $db->inTransaction()) return $row;
        $plan = json_decode((string) ($row['plan_json'] ?? ''), true);
        if (!is_array($plan) || empty($plan['stages']) || isset($plan['carried'])) return $row;
        $cur = max(1, (int) $row['stage']);
        if ((int) ($plan['v'] ?? 0) >= self::PLAN_VERSION) {
            // Already on the new levels. Moved by this upgrade's first version (earlier on 2026-11-13, which also gave the
            // current level the new numbers)? Then a listener still on that level gets its old tasks back. Runs once.
            $prev = is_array($plan['previous'] ?? null) ? $plan['previous'] : null;
            if (!$prev || empty($prev['stages']) || !is_array($prev['stages'])) return $row;   // made on the new plan
            $pCur = max(1, (int) ($prev['stage'] ?? 1));
            $at = $pCur > count($prev['stages']) ? self::STAGES + 1 : self::carryLevel($pCur, count($prev['stages']));
            $keep = $at === $cur && $cur <= self::STAGES ? self::carryStage($prev['stages'][$pCur] ?? null) : null;
            $next = $plan;
            if ($keep) $next['stages'][$cur] = $keep;
            $next['carried'] = $keep ? $cur : 0;
            try {
                $db->prepare("UPDATE hf_cash_queue SET plan_json = ?, checked_at = NULL WHERE id = ? AND status = 'queued' AND stage = ?")
                   ->execute([json_encode($next, JSON_UNESCAPED_UNICODE), (int) $row['id'], $cur]);
                $q = $db->prepare('SELECT * FROM hf_cash_queue WHERE id = ?');
                $q->execute([(int) $row['id']]);
                return $q->fetch(PDO::FETCH_ASSOC) ?: $row;
            } catch (Throwable $e) {
                error_log('Payout plan upgrade (keep level): ' . $e->getMessage());
                return $row;
            }
        }
        $old = count($plan['stages']);
        $new = $cur > $old ? self::STAGES + 1 : self::carryLevel($cur, $old);
        $stages = self::scale(self::stages(), (float) $row['tier_php']);
        // The level the listener is on continues exactly as it was; the next one is the new plan's.
        $keep = $new <= self::STAGES ? self::carryStage($plan['stages'][$cur] ?? null) : null;
        if ($keep) $stages[$new] = $keep;
        $next = ['v' => self::PLAN_VERSION, 'stages' => $stages, 'carried' => $keep ? $new : 0]
              + array_diff_key($plan, ['v' => 1, 'stages' => 1, 'previous' => 1, 'carried' => 1])
              + ['previous' => ['stages' => $plan['stages'], 'stage' => $cur, 'moved_at' => date('Y-m-d H:i:s')]];
        try {
            $db->prepare("UPDATE hf_cash_queue SET plan_json = ?, stage = ?, checked_at = NULL WHERE id = ? AND status = 'queued' AND stage = ?")
               ->execute([json_encode($next, JSON_UNESCAPED_UNICODE), $new, (int) $row['id'], $cur]);
            $q = $db->prepare('SELECT * FROM hf_cash_queue WHERE id = ?');
            $q->execute([(int) $row['id']]);
            return $q->fetch(PDO::FETCH_ASSOC) ?: $row;
        } catch (Throwable $e) {
            error_log('Payout plan upgrade: ' . $e->getMessage());
            return $row;
        }
    }

    /** Where a level of an older plan (of $old levels) sits on the ten: the same share of the way (4 stages: 1→1, 2→3, 3→6, 4→8). */
    public static function carryLevel(int $cur, int $old): int
    {
        $old = max(1, $old);
        return $old === self::STAGES ? max(1, $cur) : intdiv((max(1, $cur) - 1) * self::STAGES, $old) + 1;
    }

    /**
     * The level being kept, as today's code reads it: every key present and the old numbers unchanged (tasks and boost).
     * Null when it asks for nothing — such a level could never finish, so the new level is used instead.
     */
    public static function carryStage($s): ?array
    {
        if (!is_array($s)) return null;
        $out = [];
        foreach (self::defaults()[1] as $k => $v) $out[$k] = isset($s[$k]) && is_numeric($s[$k]) ? max(0, (int) $s[$k]) : ($k === 'songs_per_day' ? 30 : 0);
        $out['songs_per_day'] = max(1, $out['songs_per_day']);
        $any = false;
        foreach (self::KINDS as $k) $any = $any || $out[$k] > 0;
        if (!$any) return null;
        if (!$out['invites']) { $out['friend_songs'] = 0; $out['friend_pulse'] = 0; }
        return $out;
    }

    /** How many levels a request has: the ones copied into it (upgrade() moves older ones onto the ten levels). */
    public static function total(array $row): int
    {
        $plan = json_decode((string) ($row['plan_json'] ?? ''), true);
        return max(1, is_array($plan) && !empty($plan['stages']) ? count($plan['stages']) : self::STAGES);
    }

    /** The rule NEW requests use: 'tasks' (default) or 'fund' (the payout line). A request keeps the rule it was made with. */
    public static function model(): string
    {
        return (string) (hfSettings()['hearn_payout_model'] ?? 'tasks') === 'fund' ? 'fund' : 'tasks';
    }

    /** The stored stages (hf_reward_settings.hearn_task_plan, JSON), cleaned: [1 => [...], …, 4 => [...]]. */
    public static function stages($raw = null): array
    {
        if ($raw === null) $raw = hfSettings()['hearn_task_plan'] ?? '';
        $cfg = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        // A plan saved before the owner's 2026-11-13 levels (no "v": 3) is replaced by them; save the dashboard again to edit them.
        if ((int) ($cfg['v'] ?? 0) < self::PLAN_VERSION) $cfg = [];
        $int = static fn($v, int $max): int => is_numeric($v) ? max(0, min($max, (int) round((float) $v))) : 0;
        $out = [];
        foreach (self::defaults() as $n => $def) {
            $src = is_array($cfg['s' . $n] ?? null) ? $cfg['s' . $n] : (is_array($cfg[$n] ?? null) ? $cfg[$n] : $def);
            $s = [];
            foreach ($def as $k => $v) $s[$k] = $int($src[$k] ?? $v, $k === 'songs_per_day' ? 200 : 10000000);
            $s['songs_per_day'] = max(1, $s['songs_per_day']);
            foreach (['song_days', 'daily_days'] as $k) $s[$k] = min($s[$k], 3650);
            $s['rank30'] = min($s['rank30'], 520);
            $any = false;
            foreach (self::KINDS as $k) $any = $any || $s[$k] > 0;
            if (!$any) foreach (self::KINDS as $k) $s[$k] = $def[$k];
            // The boost is the new friends (2026-11-13: friends alone are enough); their songs / Pulse rounds together
            // are optional extras the dashboard may still ask for. No friends = no boost.
            if (!$s['invites']) { $s['friend_songs'] = 0; $s['friend_pulse'] = 0; }
            $out[$n] = $s;
        }
        return $out;
    }

    /**
     * The levels for one amount (owner, 2026-11-13): level 1 is the same for EVERY amount; levels 2–10 grow with it —
     * ₱600 uses them as set, ₱1,200 doubles every count, ₱4,800 multiplies by 8 (songs a day stay as set).
     */
    public static function scale(array $stages, float $tierPhp): array
    {
        $m = max(0.001, $tierPhp / self::BASE_PHP);
        $out = [];
        foreach ($stages as $n => $s) {
            $k = (int) $n === 1 ? 1.0 : $m;
            foreach ($s as $key => $v) $s[$key] = $key === 'songs_per_day' || (int) $v <= 0 ? (int) $v : (int) ceil((int) $v * $k - 1e-9);
            $out[(int) $n] = $s;
        }
        return $out;
    }

    public static function taskLabel(string $kind, array $s): string
    {
        $n = (int) ($s[$kind] ?? 0);
        $f = number_format($n);
        return match ($kind) {
            'daily_days'  => 'Complete the Daily mission on ' . $f . ' day' . ($n === 1 ? '' : 's'),
            'bonus_tasks' => 'Complete ' . $f . ' bonus task' . ($n === 1 ? '' : 's'),
            'weekly'      => 'Complete the Weekly Tasks ' . ($n === 1 ? 'once' : $f . ' times'),
            'rank30'      => 'Finish in the Weekly Ranking Top 30 ' . ($n === 1 ? 'once' : $f . ' times'),
            'song_days'   => 'Claim ' . number_format((int) $s['songs_per_day']) . ' songs a day on ' . $f . ' day' . ($n === 1 ? '' : 's'),
            'get_codes'   => 'Complete ' . $f . ' Get Code' . ($n === 1 ? '' : 's'),
            'pulse'       => 'Play ' . $f . ' Pulse round' . ($n === 1 ? '' : 's'),
            default       => $kind,
        };
    }

    public static function boostLabel(array $s): string
    {
        if (empty($s['invites'])) return '';
        $parts = [];
        if (!empty($s['friend_songs'])) $parts[] = 'claim ' . number_format((int) $s['friend_songs']) . ' songs';
        if (!empty($s['friend_pulse'])) $parts[] = 'play ' . number_format((int) $s['friend_pulse']) . ' Pulse rounds';
        return 'Invite ' . number_format((int) $s['invites']) . ' new friends' . ($parts ? ' who together ' . implode(' and ', $parts) : '');
    }

    /** Today's daily limits, for the "at least N days" floor. */
    private static function limits(): array
    {
        static $l = null;
        if ($l !== null && PHP_SAPI !== 'cli') return $l;
        $codes = 3; $runs = 10;
        try { if (class_exists('GetCodeService')) $codes = (int) (GetCodeService::config()['daily_limit'] ?? 3); } catch (Throwable $e) {}
        $s = hfSettings();
        if (isset($s['pulse_daily_runs']) && is_numeric($s['pulse_daily_runs'])) $runs = (int) $s['pulse_daily_runs'];
        return $l = ['get_codes' => max(1, $codes), 'pulse' => max(1, $runs)];
    }

    /** The shortest time a stage can take under today's daily limits — a floor, never a promise. */
    public static function fastestDays(array $s): int
    {
        $lim = self::limits();
        $d = 0;
        if (!empty($s['daily_days'])) $d = max($d, (int) $s['daily_days']);
        if (!empty($s['rank30']))     $d = max($d, 7 * ((int) $s['rank30'] - 1) + 1);
        if (!empty($s['song_days'])) $d = max($d, (int) $s['song_days']);
        if (!empty($s['weekly']))    $d = max($d, 7 * ((int) $s['weekly'] - 1) + 1);
        if (!empty($s['get_codes'])) $d = max($d, (int) ceil((int) $s['get_codes'] / $lim['get_codes']));
        if (!empty($s['pulse']))     $d = max($d, (int) ceil((int) $s['pulse'] / $lim['pulse']));
        return max(1, $d);
    }

    /** The stages as the player reads them. */
    public static function describe(array $stages): array
    {
        $out = [];
        foreach ($stages as $n => $s) {
            $tasks = [];
            foreach (self::KINDS as $k) if (!empty($s[$k])) $tasks[] = ['kind' => $k, 'need' => (int) $s[$k], 'label' => self::taskLabel($k, $s)]
                + ($k === 'song_days' ? ['per_day' => (int) $s['songs_per_day']] : []);
            $out[] = [
                'n'     => (int) $n,
                'tasks' => $tasks,
                'boost' => empty($s['invites']) ? null : [
                    'invites' => (int) $s['invites'], 'songs' => (int) $s['friend_songs'], 'pulse' => (int) $s['friend_pulse'],
                    'label'   => self::boostLabel($s),
                    'note'    => 'A friend counts after joining with your link during this progress, on their own phone, finishing 3 verified listens and watching a rewarded ad.',
                ],
                'fastest_days' => self::fastestDays($s),
            ];
        }
        return $out;
    }

    /** For the amount picker: every amount's levels and their shortest total time. */
    public static function preview(array $tiersPhp, bool $firstOnly = false): array
    {
        $base = self::stages();
        $out = [];
        foreach ($tiersPhp as $php) {
            $d = self::describe(self::scale($base, (float) $php));
            if($firstOnly)$d=array_slice($d,0,1);
            $out[] = ['tier_php' => (float) $php, 'stages' => $d, 'fastest_days' => array_sum(array_column($d, 'fastest_days'))];
        }
        return $out;
    }

    /* ===================================================================== */
    /*  MEASURING                                                             */
    /* ===================================================================== */

    /**
     * What the listener (and their new friends) did since the stage began, from the same records the
     * rest of Hearnify pays on: Daily mission days (the day's 100% reward claimed), bonus tasks (AdsGram Task completions
     * bonus visits), Weekly Tasks completions, settled Weekly Ranking Top 30 places, claimed listening
     * rewards, Get Codes and Pulse rounds. All times are compared on the database clock. Each kind is read
     * on its own, so one unavailable table never zeroes the others.
     */
    public static function progress(PDO $db, int $uid, array $req, string $startedAt): array
    {
        $p = ['daily_days' => 0, 'bonus_tasks' => 0, 'rank30' => 0, 'song_days' => 0, 'songs_today' => 0, 'weekly' => 0,
              'get_codes' => 0, 'pulse' => 0, 'friends' => 0, 'friend_songs' => 0, 'friend_pulse' => 0];
        if ($uid <= 0 || $startedAt === '') return $p;
        $read = static function (string $kind, callable $fn): void {
            try { $fn(); } catch (Throwable $e) { error_log('PayoutTaskService progress ' . $kind . ': ' . $e->getMessage()); }
        };
        if (!empty($req['daily_days'])) $read('daily_days', static function () use ($db, $uid, $startedAt, &$p): void {
            // One per day: the Daily mission's 100% reward ('daily-progress-<uid>-<date>-100'), in whichever ledger its
            // reward type writes to (EngagementService::claimDaily / pay).
            $like = 'daily-progress-' . $uid . '-%-100';
            $parts = [];
            $args = [];
            foreach (['hf_streak_ledger', 'hf_point_ledger', 'hf_ticket_ledger', 'hf_cash_ledger'] as $t) {
                $parts[] = "SELECT reference_id FROM {$t} WHERE user_id = ? AND reference_id LIKE ? AND created_at >= ?";
                array_push($args, $uid, $like, $startedAt);
            }
            $q = $db->prepare('SELECT COUNT(DISTINCT reference_id) FROM (' . implode(' UNION ALL ', $parts) . ') x');
            $q->execute($args);
            $p['daily_days'] = (int) $q->fetchColumn();
        });
        if (!empty($req['bonus_tasks'])) $read('bonus_tasks', static function () use ($db, $uid, $startedAt, &$p): void {
            require_once dirname(__DIR__, 2) . '/shared/bonus-popup.php';
            $p['bonus_tasks'] = waizBonusTaskCount($db, $uid, $startedAt, null, false, 'hearnify');
        });
        if (!empty($req['rank30'])) $read('rank30', static function () use ($db, $uid, $startedAt, &$p): void {
            // Weeks settled since the stage began in which the listener held a Top 30 place (the weekly boards).
            $q = $db->prepare("SELECT COUNT(DISTINCT period_key) FROM hf_rank_payouts
                                WHERE user_id = ? AND board IN ('weekly', 'pulsew') AND rank_position BETWEEN 1 AND 30 AND score_a > 0 AND created_at >= ?");
            $q->execute([$uid, $startedAt]);
            $p['rank30'] = (int) $q->fetchColumn();
        });
        try {
            if (!empty($req['song_days'])) {
                $q = $db->prepare("SELECT COUNT(*) FROM (SELECT DATE(claimed_at) d FROM hf_listen_cycles
                                     WHERE user_id = ? AND status = 'claimed' AND claimed_at >= ?
                                  GROUP BY DATE(claimed_at) HAVING COUNT(*) >= ?) x");
                $q->execute([$uid, $startedAt, max(1, (int) ($req['songs_per_day'] ?? 30))]);
                $p['song_days'] = (int) $q->fetchColumn();
                $q = $db->prepare("SELECT COUNT(*) FROM hf_listen_cycles WHERE user_id = ? AND status = 'claimed' AND claimed_at >= GREATEST(?, CURDATE())");
                $q->execute([$uid, $startedAt]);
                $p['songs_today'] = (int) $q->fetchColumn();
            }
            if (!empty($req['weekly'])) {
                $q = $db->prepare('SELECT COUNT(DISTINCT week_key) FROM hf_weekly_progress_claims WHERE user_id = ? AND percent = 100 AND claimed_at >= ?');
                $q->execute([$uid, $startedAt]);
                $p['weekly'] = (int) $q->fetchColumn();
            }
            if (!empty($req['get_codes'])) {
                $q = $db->prepare("SELECT COUNT(*) FROM hf_code_runs WHERE user_id = ? AND status = 'claimed' AND claimed_at >= ?");
                $q->execute([$uid, $startedAt]);
                $p['get_codes'] = (int) $q->fetchColumn();
            }
            if (!empty($req['pulse'])) {
                $q = $db->prepare("SELECT COUNT(*) FROM hf_pulse_runs WHERE user_id = ? AND status = 'claimed' AND claimed_at >= ?");
                $q->execute([$uid, $startedAt]);
                $p['pulse'] = (int) $q->fetchColumn();
            }
            if (!empty($req['invites'])) {
                // New friends only: invited during this stage, qualified (3 verified listens — the invite guard never
                // qualifies a friend on the inviter's phone or a second account on one phone), real accounts, and each
                // with a rewarded ad of their own since the stage began (2026-11-13).
                $q = $db->prepare("SELECT
                        (SELECT COUNT(*) FROM hf_listen_cycles c WHERE c.user_id = r.invited_user_id AND c.status = 'claimed' AND c.claimed_at >= ?) AS songs,
                        (SELECT COUNT(*) FROM hf_pulse_runs p WHERE p.user_id = r.invited_user_id AND p.status = 'claimed' AND p.claimed_at >= ?) AS pulse
                      FROM hf_referrals r JOIN hf_users u ON u.id = r.invited_user_id
                     WHERE r.inviter_user_id = ? AND r.created_at >= ? AND r.qualified_at IS NOT NULL AND COALESCE(u.is_dummy, 0) < 1
                       AND EXISTS (SELECT 1 FROM hf_ad_claims a WHERE a.user_id = u.id AND a.status = 'consumed' AND a.consumed_at >= ?
                                     AND COALESCE(a.ad_value, '') <> 'non_valued')");
                $q->execute([$startedAt, $startedAt, $uid, $startedAt, $startedAt]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $f) {
                    $p['friends']++;
                    $p['friend_songs'] += (int) $f['songs'];
                    $p['friend_pulse'] += (int) $f['pulse'];
                }
            }
        } catch (Throwable $e) { error_log('PayoutTaskService progress: ' . $e->getMessage()); }
        return $p;
    }

    /* ===================================================================== */
    /*  FUNDING, WITHDRAW NOW AND THE INVITE FAST-TRACK (2026-11-12)          */
    /* ===================================================================== */

    /** The smallest Withdraw now payout, in pesos (a smaller transfer costs more to send than it is worth). */
    public const NOW_MIN_PHP = 20.0;

    /**
     * Rewarded ads the listener watched (any placement, any network — one claim = one ad) since the request was made,
     * on the DB clock. Money guard (owner, 2026-11-13): an ad the network reported as 'non_valued' (it paid nothing)
     * never counts, and no Manila day counts more ads than the app's daily ad limit (Ad Management, 200) — so a bug or a
     * script that slips extra claims through can never inflate the funding behind a payout.
     */
    public static function videosSince(PDO $db, int $uid, string $since): int
    {
        if ($uid <= 0 || $since === '') return 0;
        try {
            require_once dirname(__DIR__, 2) . '/shared/ad-management.php';
            $cap = waizAdUserDayCap('hearnify');
            $q = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE user_id = ? AND status = 'consumed'
                                  AND created_at >= ? - INTERVAL 20 MINUTE AND consumed_at >= ? AND COALESCE(ad_value, '') <> 'non_valued'
                                GROUP BY DATE(consumed_at)");
            $q->execute([$uid, $since, $since]);
            $total = 0;
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $n) $total += $cap > 0 ? min($cap, (int) $n) : (int) $n;
            return $total;
        } catch (Throwable $e) { return 0; }
    }

    /** Rewarded ads each invite fast-track friend must have watched (Watch Value 'friend_min_ads', default 10). */
    public static function friendMinAds(): int
    {
        try { return max(1, (int) (PulseService::watchValue()['friend_min_ads'] ?? 10)); } catch (Throwable $e) { return 10; }
    }

    /**
     * New friends invited since $since who qualified (3 verified listens — the invite guard never qualifies a friend on
     * the inviter's phone or a second account on one phone), are real, and watched friend_min_ads PAID rewarded ads of
     * their own since then (money guard, 2026-11-13: the fast-track is the one release that skips the funding check).
     */
    public static function activeFriendsSince(PDO $db, int $uid, string $since): int
    {
        if ($uid <= 0 || $since === '') return 0;
        try {
            $q = $db->prepare("SELECT COUNT(*) FROM hf_referrals r JOIN hf_users u ON u.id = r.invited_user_id
                                WHERE r.inviter_user_id = ? AND r.created_at >= ? AND r.qualified_at IS NOT NULL AND COALESCE(u.is_dummy, 0) < 1
                                  AND (SELECT COUNT(*) FROM hf_ad_claims a WHERE a.user_id = u.id AND a.status = 'consumed' AND a.consumed_at >= ?
                                         AND COALESCE(a.ad_value, '') <> 'non_valued') >= ?");
            $q->execute([$uid, $since, $since, self::friendMinAds()]);
            return (int) $q->fetchColumn();
        } catch (Throwable $e) { return 0; }
    }

    /**
     * A task request's funding meter (shared/watch-value.php): the listener's own rewarded ads since the request,
     * at the Watch Value, against target% of its value — ₱600 ($10) needs $12 = 20,000 ads at $0.60. Withdraw now
     * pays the funded part (to a TON wallet); 350 new active friends per $10 send the whole request to review.
     */
    /**
     * When funding began to be counted (operator, 2026-11-12: recording starts when this update is uploaded): fixed by
     * the first request after the upload on the database clock, never moved. Earlier ads and friends never count.
     */
    public static function fundingStart(PDO $db): string
    {
        static $at = null;
        if ($at !== null) return $at;
        try {
            $q = $db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'watch_funding_start'");
            $v = $q ? (string) $q->fetchColumn() : '';
            if ($v === '') {
                $db->exec("INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at)
                           VALUES('watch_funding_start', DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s'), 'string', NOW())");
                $v = (string) $db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'watch_funding_start'")->fetchColumn();
            }
            return $at = $v !== '' ? $v : (string) $db->query('SELECT NOW()')->fetchColumn();
        } catch (Throwable $e) {
            return (string) $db->query('SELECT NOW()')->fetchColumn();
        }
    }

    /**
     * A request counts activity from the later of its own creation and the funding start — and, since 2026-11-14, of its
     * last Withdraw now step: taking a ₱20 step starts the funding meter again from zero (owner: "it will reset the
     * funding recording when the user immediately withdraws or converts").
     */
    public static function fundingSince(PDO $db, array $row): string
    {
        $start = self::fundingStart($db);
        $created = (string) ($row['created_at'] ?? '');
        $since = ($created !== '' && strcmp($created, $start) > 0) ? $created : $start;
        $reset = (string) ($row['funding_reset_at'] ?? '');
        return ($reset !== '' && strcmp($reset, $since) > 0) ? $reset : $since;
    }

    /** What a task request still owes after its Withdraw now steps (₱). */
    public static function remainingPhp(array $row): float
    {
        return round(max(0.0, (float) $row['tier_php'] - (float) ($row['now_paid_php'] ?? 0)), 2);
    }

    /**
     * Record how a request was funded (inside the caller's transaction). $paidPhp = what left the balance this time.
     * Each Withdraw now step and the final release add their own window (the meter restarts after every step), so the
     * totals are the whole request's.
     */
    public static function fundingRecord(PDO $db, array $row, float $paidPhp): void
    {
        try {
            require_once dirname(__DIR__, 2) . '/shared/watch-value.php';
            $videos = self::videosSince($db, (int) $row['user_id'], self::fundingSince($db, $row));
            $funded = waizWatchUsd(PulseService::watchValue(), $videos);
            $payout = $paidPhp / max(1.0, (float) PulseService::adPoolSettings()['php_per_usd']);
            $db->prepare('UPDATE hf_cash_queue SET funded_videos = COALESCE(funded_videos, 0) + ?, funded_usd = COALESCE(funded_usd, 0) + ?,
                                 payout_usd = COALESCE(payout_usd, 0) + ?, contribution_usd = COALESCE(contribution_usd, 0) + ? WHERE id = ?')
               ->execute([$videos, round($funded, 4), round($payout, 4), round($funded - $payout, 4), (int) $row['id']]);
        } catch (Throwable $e) { error_log('Payout funding record: ' . $e->getMessage()); }
    }

    /**
     * The funding meter of a task request.
     *
     * Withdraw now (owner, 2026-11-14): "the user can immediately withdraw only ₱20, when the funded part reaches ₱20 —
     * maximum ₱20 for every amount of Waiz Cash and Hearn Cash". Once the funded part of what the request still owes
     * reaches one step (Watch Value now_max_php, ₱20; less only for the very last bit of a request), exactly that step
     * can be taken. The meter then starts again from zero and the request carries on for the rest — nothing is forfeited.
     * now_max_php = 0 brings back the old rule: the whole funded part, from ₱20 up.
     */
    public static function funding(PDO $db, array $row): array
    {
        require_once dirname(__DIR__, 2) . '/shared/watch-value.php';
        $wv = PulseService::watchValue();
        $php = self::remainingPhp($row);
        $usd = $php / max(1.0, (float) PulseService::adPoolSettings()['php_per_usd']);
        $uid = (int) $row['user_id'];
        $since = self::fundingSince($db, $row);
        $m = waizFundingMeter($wv, self::videosSince($db, $uid, $since), $usd);
        // round(…, 6) before floor: 0.6 / 12 is 0.0499999… in floating point, which floored ₱30 down to ₱29.99.
        $funded = $m['fraction'] >= 1 ? $php : floor(round($php * $m['fraction'] * 100, 6)) / 100;
        $cap = waizNowMaxPhp($wv);
        $step = $cap > 0 ? round(min($cap, $php), 2) : $funded;
        $nowPhp = $cap > 0 ? ($step > 0 && $funded + 0.004 >= $step ? $step : 0.0) : $funded;
        $minPhp = $cap > 0 ? $step : self::NOW_MIN_PHP;
        $need = waizInvitesForUsd($wv, $usd);
        $friends = $need > 0 ? self::activeFriendsSince($db, $uid, $since) : 0;
        return [
            'counting_since'   => $since,
            'contribution_pct' => max(0, (int) $wv['target_pct'] - 100),
            'percent'         => (float) $m['percent'],
            'videos'          => (int) $m['videos'],
            'videos_need'     => (int) $m['videos_need'],
            'videos_left'     => (int) $m['videos_left'],
            'funded_php'      => $funded,
            'now_php'         => $nowPhp,
            'step_php'        => $step,
            'cap_php'         => $cap,
            // How far the meter is toward the next step (the button: "Withdraw now · ₱20").
            'step_pct'        => $step > 0 ? min(100.0, floor(round($funded / $step * 1000, 6)) / 10) : 0.0,
            'now_pct'         => $php > 0 ? floor(round($nowPhp / $php * 1000, 6)) / 10 : 0.0,
            'paid_php'        => round((float) ($row['now_paid_php'] ?? 0), 2),
            'remaining_php'   => $php,
            // What the request still owes after this step — it is NOT lost: the progress continues for it.
            'rest_php'        => round(max(0.0, $php - $nowPhp), 2),
            'min_php'         => $minPhp,
            'redeem_now'      => (int) $wv['redeem_now'] === 1 && $nowPhp > 0 && ($cap > 0 || $nowPhp >= self::NOW_MIN_PHP),
            'confirm_seconds' => (int) $wv['confirm_seconds'],
            'friends'         => min($friends, $need),
            'friends_need'    => $need,
            'friend_min_ads'  => self::friendMinAds(),
        ];
    }

    /** Whether the listener's own rewarded ads fund the FULL release of what the request still owes (shared/watch-value.php). */
    public static function releaseCheck(PDO $db, array $row): array
    {
        require_once dirname(__DIR__, 2) . '/shared/watch-value.php';
        $usd = self::remainingPhp($row) / max(1.0, (float) PulseService::adPoolSettings()['php_per_usd']);
        return waizReleaseCheck(PulseService::watchValue(), self::videosSince($db, (int) $row['user_id'], self::fundingSince($db, $row)), $usd);
    }

    public static function met(array $req, array $p): bool
    {
        $any = false;
        foreach (self::KINDS as $k) {
            if (empty($req[$k])) continue;
            $any = true;
            if ((int) ($p[$k] ?? 0) < (int) $req[$k]) return false;
        }
        return $any;
    }

    public static function boosted(array $req, array $p): bool
    {
        return !empty($req['invites']) && (int) $p['friends'] >= (int) $req['invites']
            && (int) $p['friend_songs'] >= (int) ($req['friend_songs'] ?? 0) && (int) $p['friend_pulse'] >= (int) ($req['friend_pulse'] ?? 0);
    }

    /** How far a stage is (0–1): its tasks on average, or the boost if that is further along. */
    public static function fraction(array $req, array $p): float
    {
        $parts = [];
        foreach (self::KINDS as $k) if (!empty($req[$k])) $parts[] = min(1, (int) ($p[$k] ?? 0) / (int) $req[$k]);
        $t = $parts ? array_sum($parts) / count($parts) : 0.0;
        $b = 0.0;
        if (!empty($req['invites'])) {
            $b = min(1, (int) $p['friends'] / (int) $req['invites']);
            if (!empty($req['friend_songs'])) $b = min($b, (int) $p['friend_songs'] / (int) $req['friend_songs']);
            if (!empty($req['friend_pulse'])) $b = min($b, (int) $p['friend_pulse'] / (int) $req['friend_pulse']);
        }
        return (float) max($t, min(1, $b));
    }

    /* ===================================================================== */
    /*  MOVING A REQUEST FORWARD                                              */
    /* ===================================================================== */

    /**
     * While the request's current stage is met (its tasks, or its boost): record how, start the next
     * stage from zero — or, after stage 4, send the request to payout review (HearnCashService::
     * releaseQueued, which debits the balance then). The queue row is locked and only advanced from the
     * stage just measured, so two requests at once can never skip a stage or release twice.
     * Returns ['row' => fresh row, 'advanced' => n, 'released' => payout|null, 'short' => bool].
     */
    public static function evaluate(PDO $db, array $row): array
    {
        $out = ['row' => $row, 'advanced' => 0, 'released' => null, 'short' => false];
        if ((string) ($row['model'] ?? 'fund') !== 'tasks' || (string) ($row['status'] ?? '') !== 'queued' || $db->inTransaction()) return $out;
        $row = self::upgrade($db, $row);
        $out['row'] = $row;
        $plan = json_decode((string) ($row['plan_json'] ?? ''), true);
        if (!is_array($plan) || empty($plan['stages'])) return $out;
        $uid = (int) $row['user_id'];
        $total = self::total($row);
        // Invite fast-track (2026-11-12): enough new active friends send the whole request to payout review at once.
        $f = self::funding($db, $row);
        if ($f['friends_need'] > 0 && $f['friends'] >= $f['friends_need']) {
            try {
                $out['released'] = HearnCashService::releaseQueued(['id' => $uid], $row, 'friends');
                self::notifyReleased($db, $row);
            } catch (DomainException $e) {
                if ($e->getMessage() === 'TIER_NOT_REACHED') $out['short'] = true;
                elseif ($e->getMessage() === 'BALANCE_REVIEW') $out['review'] = true;   // money guard: held for support
                elseif ($e->getMessage() !== 'NO_OPEN_QUEUE') error_log('Payout fast-track: ' . $e->getMessage());
            }
            $q = $db->prepare('SELECT * FROM hf_cash_queue WHERE id = ?');
            $q->execute([(int) $row['id']]);
            $out['row'] = $q->fetch(PDO::FETCH_ASSOC) ?: $row;
            if ($out['released'] !== null) return $out;
        }
        for ($guard = 0; $guard <= $total; $guard++) {
            $stage = (int) $row['stage'];
            if ($stage > $total) {
                // Every stage is done. The full amount goes to payout review only when the listener's own ads during the
                // request have funded it (Watch Value release check, owner 2026-11-13); until then the last step is
                // "Funding" and Withdraw now still pays the funded part.
                $gate = self::releaseCheck($db, $row);
                if (!$gate['ok']) {
                    $out['funding'] = $gate;
                    try { $db->prepare('UPDATE hf_cash_queue SET checked_at = NOW() WHERE id = ?')->execute([(int) $row['id']]); } catch (Throwable $e) {}
                    break;
                }
                // Funded: payout review. A balance below the amount keeps it waiting here.
                try {
                    $out['released'] = HearnCashService::releaseQueued(['id' => $uid], $row, 'tasks');
                    self::notifyReleased($db, $row);
                } catch (DomainException $e) {
                    if ($e->getMessage() === 'TIER_NOT_REACHED') $out['short'] = true;
                elseif ($e->getMessage() === 'BALANCE_REVIEW') $out['review'] = true;   // money guard: held for support
                    elseif ($e->getMessage() !== 'NO_OPEN_QUEUE') error_log('Payout stages release: ' . $e->getMessage());
                }
                break;
            }
            $req = (array) ($plan['stages'][$stage] ?? []);
            $p = self::progress($db, $uid, $req, (string) ($row['stage_started_at'] ?? ''));
            $via = self::met($req, $p) ? 'tasks' : (self::boosted($req, $p) ? 'boost' : '');
            if ($via === '') {
                try { $db->prepare('UPDATE hf_cash_queue SET checked_at = NOW() WHERE id = ?')->execute([(int) $row['id']]); } catch (Throwable $e) {}
                break;
            }
            try {
                $db->beginTransaction();
                $q = $db->prepare("SELECT * FROM hf_cash_queue WHERE id = ? AND status = 'queued' FOR UPDATE");
                $q->execute([(int) $row['id']]);
                $locked = $q->fetch(PDO::FETCH_ASSOC);
                if (!$locked || (int) $locked['stage'] !== $stage) { $db->commit(); if ($locked) $row = $locked; break; }
                $hist = json_decode((string) ($locked['stages_json'] ?? ''), true) ?: [];
                $hist[] = ['n' => $stage, 'via' => $via, 'at' => (string) $db->query('SELECT NOW()')->fetchColumn(), 'progress' => $p];
                $db->prepare('UPDATE hf_cash_queue SET stage = ?, stages_json = ?, stage_started_at = NOW(), checked_at = NOW() WHERE id = ?')
                   ->execute([$stage + 1, json_encode($hist, JSON_UNESCAPED_UNICODE), (int) $locked['id']]);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                error_log('Payout stages: ' . $e->getMessage());
                break;
            }
            $out['advanced']++;
            $q = $db->prepare('SELECT * FROM hf_cash_queue WHERE id = ?');
            $q->execute([(int) $row['id']]);
            $row = $q->fetch(PDO::FETCH_ASSOC) ?: $row;
        }
        $q = $db->prepare('SELECT * FROM hf_cash_queue WHERE id = ?');
        $q->execute([(int) $row['id']]);
        $out['row'] = $q->fetch(PDO::FETCH_ASSOC) ?: $row;
        return $out;
    }

    private static function notifyReleased(PDO $db, array $row): void
    {
        try {
            $q = $db->prepare('SELECT telegram_id, first_name, username FROM hf_users WHERE id = ?');
            $q->execute([(int) $row['user_id']]);
            $u = $q->fetch(PDO::FETCH_ASSOC) ?: [];
            $name = trim((string) (($u['first_name'] ?? '') ?: ($u['username'] ?? '') ?: 'Listener'));
            $amount = HearnCashService::money((float) $row['cash_amount'], (string) $row['currency_code']);
            StreakService::notify((int) ($u['telegram_id'] ?? 0), (int) $row['user_id'], 'queuerelease',
                '✅ <b>' . hfEscape($name) . ", you finished every progress level</b>\n\n"
                . hfEscape($amount) . ' is now in payout review. The transfer is complete only after it is marked paid.' . "\n\nOpen Hearnify to see its status.");
        } catch (Throwable $e) { error_log('Payout stages notice: ' . $e->getMessage()); }
    }

    /** After a counted action (a claimed song, Pulse round, Get Code or Weekly Tasks reward): move the request on. */
    public static function touch(int $uid): void
    {
        static $seen = [];
        if ($uid <= 0 || isset($seen[$uid]) || !hfHasDatabase()) return;
        try {
            $db = getHearnifyDB();
            if ($db->inTransaction()) return;
            $seen[$uid] = true;
            $q = $db->prepare("SELECT * FROM hf_cash_queue WHERE user_id = ? AND status = 'queued' AND model = 'tasks'
                                  AND (checked_at IS NULL OR checked_at < NOW() - INTERVAL 30 SECOND) ORDER BY id DESC LIMIT 1");
            $q->execute([$uid]);
            if ($row = $q->fetch(PDO::FETCH_ASSOC)) self::evaluate($db, $row);
        } catch (Throwable $e) { /* best-effort; the columns appear with the first payout screen */ }
    }

    /** The scheduler's pass: requests nobody opened for ten minutes (friends' activity counts for them too). */
    public static function sweep(int $limit = 40): int
    {
        if (!hfHasDatabase()) return 0;
        $n = 0;
        try {
            QueueService::ensureSchema();
            $db = getHearnifyDB();
            $rows = $db->query("SELECT * FROM hf_cash_queue WHERE status = 'queued' AND model = 'tasks'
                                  AND (checked_at IS NULL OR checked_at < NOW() - INTERVAL 10 MINUTE)
                                ORDER BY checked_at IS NOT NULL, checked_at LIMIT " . max(1, min(200, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as $row) {
                $ev = self::evaluate($db, $row);
                if ($ev['released'] !== null) $n++;
            }
        } catch (Throwable $e) { error_log('Payout stages sweep: ' . $e->getMessage()); }
        return $n;
    }

    /* ===================================================================== */
    /*  WHAT THE PLAYER SEES                                                  */
    /* ===================================================================== */

    /** A task request's stages (done / current / upcoming) with their counts, for the app. */
    public static function present(PDO $db, array $row, bool $currentOnly = false): array
    {
        $plan = json_decode((string) ($row['plan_json'] ?? ''), true) ?: [];
        $stages = (array) ($plan['stages'] ?? []);
        $cur = (int) ($row['stage'] ?? 1);
        $queued = (string) ($row['status'] ?? '') === 'queued';
        $hist = [];
        foreach ((json_decode((string) ($row['stages_json'] ?? ''), true) ?: []) as $h) $hist[(int) ($h['n'] ?? 0)] = $h;
        $total = self::total($row);
        $live = ($queued && $cur >= 1 && $cur <= $total)
            ? self::progress($db, (int) $row['user_id'], (array) ($stages[$cur] ?? []), (string) ($row['stage_started_at'] ?? '')) : null;
        $list = [];
        $done = 0;
        $frac = 0.0;
        foreach (self::describe($stages) as $d) {
            $n = $d['n'];
            $state = (!$queued || isset($hist[$n]) || $n < $cur) ? 'done' : ($n === $cur ? 'current' : 'upcoming');
            $src = $state === 'current' ? $live : ($state === 'done' ? ($hist[$n]['progress'] ?? null) : null);
            foreach ($d['tasks'] as &$t) {
                $have = $state === 'done' && !isset($hist[$n]['progress']) ? $t['need'] : (int) ($src[$t['kind']] ?? 0);
                $t['have'] = min($t['need'], $have);
                $t['done'] = $have >= $t['need'];
                if ($t['kind'] === 'song_days' && $state === 'current') $t['today'] = min((int) $t['per_day'], (int) ($live['songs_today'] ?? 0));
            }
            unset($t);
            if ($d['boost']) {
                $d['boost']['friends_have'] = min($d['boost']['invites'], (int) ($src['friends'] ?? 0));
                $d['boost']['songs_have'] = min($d['boost']['songs'], (int) ($src['friend_songs'] ?? 0));
                $d['boost']['pulse_have'] = min($d['boost']['pulse'], (int) ($src['friend_pulse'] ?? 0));
            }
            if ($state === 'done') $done++;
            if ($state === 'current') $frac = self::fraction((array) ($stages[$n] ?? []), $live ?: []);
            $list[] = $d + ['state' => $state, 'via' => $hist[$n]['via'] ?? null, 'done_at' => $hist[$n]['at'] ?? null];
        }
        return [
            'stage'            => max(1, min($cur, $total)),
            'stages_total'     => $total,
            'all_done'         => $cur > $total,
            // Every level done but the full release still waits for funding (release check, 2026-11-13).
            'funding_gate'     => $queued && $cur > $total ? self::releaseCheck($db, $row) : null,
            'stage_started_at' => (string) ($row['stage_started_at'] ?? ''),
            'percent'          => !$queued || $cur > $total ? 100.0 : round(min(1, ($done + $frac) / $total) * 100, 1),
            'stage_percent'    => !$queued || $cur > $total ? 100.0 : round($frac * 100, 1),
            'stages'           => $currentOnly ? array_values(array_filter($list, static fn($s) => $s['state'] === 'current')) : $list,
        ];
    }

    /** The rule in words, for HearnCashService::rules() and the public payout page. */
    public static function rulesText(): array
    {
        return [
            'Complete the progress to withdraw the full amount. Each progress appears when it becomes available, and only activity after it starts counts. The boost (new friends) is optional and finishes a progress at once.',
            'While your request runs, the rewarded ads you watch fund part of it. Withdraw now sends that funded part — to a TON wallet only — and the rest of the requested amount is not returned.',
            'Invite fast-track (optional): enough new active friends send the whole request to payout review at once.',
            'The requirements are saved when you request; later changes never apply to it. Your Hearn Cash is debited only when a payout reaches review. You can cancel before review without a charge.',
        ];
    }
}

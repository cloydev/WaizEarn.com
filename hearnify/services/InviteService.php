<?php
declare(strict_types=1);

/**
 * Invites and new-user gift.
 *
 *  - WELCOME_POINTS: one-time gift for a brand-new listener (claim once, ever).
 *  - FRIEND_POINTS : paid PER FRIEND once that friend reaches FRIEND_MINUTES of
 *                    verified listening. Each friend can be claimed exactly once.
 *
 * Both use the point ledger's unique reference for idempotency, so no extra
 * tables and no chance of a double payout.
 */
final class InviteService
{
    public const WELCOME_POINTS = 1000;
    public const FRIEND_POINTS  = 5000;
    public const FRIEND_MINUTES = 500;

    /**
     * Rungs are the invited friend's own listening minutes. Each one pays
     * once, and rung 3 is the original 500-minute milestone, so nothing a
     * player already earned changes value.
     */
    public const LADDER = [
        ['rung'=>1, 'minutes'=>100,  'coin'=>1000,  'cash'=>10],
        ['rung'=>2, 'minutes'=>250,  'coin'=>2500,  'cash'=>10],
        ['rung'=>3, 'minutes'=>500,  'coin'=>5000,  'cash'=>10],
        ['rung'=>4, 'minutes'=>1000, 'coin'=>10000, 'cash'=>10],
        ['rung'=>5, 'minutes'=>5000, 'coin'=>30000, 'cash'=>30],
    ];
    /**
     * The friend ladder as it pays now. Hearn Cash v2 (owner, 2026-11-20): the cash half of each rung is running minutes
     * (5 a rung, 15 at the last, at the default "other" minutes), never the old ₱10 / ₱30 — Hearn Cash is earned by
     * running and the system lives on ad income. The Hearn Coin half is unchanged.
     */
    public static function ladder(): array
    {
        $v2 = class_exists('HearnRunService') && HearnRunService::on();
        $m = $v2 ? max(1, HearnRunService::minutesFor('other')) : 0;
        $coins = self::coins();
        return array_map(static function (array $s) use ($v2, $m, $coins): array {
            $s['coin'] = $coins[$s['rung'] - 1] ?? $s['coin'];
            return $v2 ? ['cash' => 0, 'hc_minutes' => $s['rung'] >= 5 ? 3 * $m : $m] + $s : $s + ['hc_minutes' => 0];
        }, self::LADDER);
    }

    /**
     * Hearn Coin each rung pays (owner, 2026-11-30: rewards that fit 3,000 ads ≈ $1). A tenth of the original rungs by
     * default — a friend's listening minutes show no ads, so 48,500 coins a friend cost far more than the friend brings.
     * Dashboard: Hearnify › Economy › Reward amounts (setting invite_ladder_coins, five numbers). Rung minutes and their
     * claim references never change.
     */
    public static function coins(): array
    {
        $def = [100, 250, 500, 1000, 3000];
        $raw = function_exists('hfSettings') ? (string) (hfSettings()['invite_ladder_coins'] ?? '') : '';
        $parts = array_values(array_filter(array_map('trim', explode(',', $raw)), static fn($v) => is_numeric($v)));
        $out = [];
        foreach ($def as $i => $d) $out[$i] = isset($parts[$i]) ? max(0, min(1000000, (int) $parts[$i])) : $d;
        return $out;
    }

    public const ACTIVE_DAYS    = 7;
    /** A friend is ACTIVE once they reach this many verified listening minutes. */
    public const ACTIVE_MINUTES = 1;

    private static function welcomeRef(int $uid): string { return 'welcome-gift-' . $uid; }
    private static function friendRef(int $uid, int $friendId): string { return 'invite-friend-' . $uid . '-' . $friendId; }
    /** Rung 3 keeps the ORIGINAL reference so past claims stay claimed. */
    private static function rungRef(int $uid, int $friendId, int $rung): string {
        return $rung === 3 ? self::friendRef($uid, $friendId)
                           : 'invite-friend-' . $uid . '-' . $friendId . '-r' . $rung;
    }

    /** All ledger references this user already holds, as a lookup set. */
    private static function claimedRefs(int $uid): array
    {
        if (!hfHasDatabase()) return (array) ($_SESSION['hf_demo_invite_claims'] ?? []);
        $q = getHearnifyDB()->prepare("SELECT reference_id FROM hf_point_ledger WHERE user_id = ? AND (reference_id = ? OR reference_id LIKE ?)");
        $q->execute([$uid, self::welcomeRef($uid), 'invite-friend-' . $uid . '-%']);
        return array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN) ?: [], true);
    }

    private static function demoFriends(): array
    {
        $seed = $_SESSION['hf_demo_friends'] ??= [
            ['id' => 9001, 'name' => '@rjmusic',    'avatar' => null, 'minutes' => 612],
            ['id' => 9002, 'name' => '@kaye.beats', 'avatar' => null, 'minutes' => 505],
            ['id' => 9003, 'name' => '@noelplays',  'avatar' => null, 'minutes' => 188],
            ['id' => 9004, 'name' => '@mikatunes',  'avatar' => null, 'minutes' => 0],
        ];
        foreach ($seed as &$row) $row['active'] = (int) $row['minutes'] >= self::ACTIVE_MINUTES;
        return $seed;
    }

    /** Raw friend rows: every invited user, with verified minutes and activity. */
    private static function friendRows(array $user): array
    {
        if (!hfHasDatabase()) return self::demoFriends();
        $q = getHearnifyDB()->prepare("SELECT f.id, f.username, f.first_name, f.photo_url,
                   (f.last_seen_at IS NOT NULL AND f.last_seen_at >= NOW() - INTERVAL ? DAY) AS is_active,
                   COALESCE((SELECT SUM(c.cycle_seconds) FROM hf_listen_cycles c WHERE c.user_id = f.id AND c.status IN ('ready','claimed')), 0) AS listen_seconds
            FROM hf_referrals r JOIN hf_users f ON f.id = r.invited_user_id
            WHERE r.inviter_user_id = ?
            ORDER BY listen_seconds DESC, f.id ASC LIMIT 200");
        $q->execute([self::ACTIVE_DAYS, (int) $user['id']]);
        $rows = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $minutes = (int) floor(((int) $row['listen_seconds']) / 60);
            $rows[] = ['id' => (int) $row['id'],
                // A friend is another member: masked like every public name.
                'name' => (static function (array $r): string { require_once dirname(__DIR__, 2) . '/shared/public-names.php'; return waizPublicRowName($r, false, 'Listener'); })($row),
                'avatar' => $row['photo_url'] ?: null,
                'minutes' => $minutes,
                // ACTIVE is now decided by real listening, not by last_seen.
                'active' => $minutes >= self::ACTIVE_MINUTES];
        }
        return $rows;
    }

    public static function status(array $user): array
    {
        $uid = (int) ($user['id'] ?? 0);
        $claimed = self::claimedRefs($uid);
        $friends = []; $activeCount = 0; $readyCount = 0; $totalMinutes = 0;
        foreach (self::friendRows($user) as $row) {
            $isClaimed = isset($claimed[self::friendRef($uid, $row['id'])]);
            $reached = $row['minutes'] >= self::FRIEND_MINUTES;
            if ($row['active']) $activeCount++;

            $totalMinutes += $row['minutes'];
            // Every rung the friend has passed, and whether it is still owed.
            $rungs = []; $earned = 0; $cashEarned = 0.0; $nextRung = null;
            foreach (self::ladder() as $step) {
                $hit  = $row['minutes'] >= $step['minutes'];
                $done = isset($claimed[self::rungRef($uid, $row['id'], $step['rung'])]);
                if ($done) { $earned += $step['coin']; $cashEarned += $step['cash']; }
                if (!$hit && $nextRung === null) $nextRung = $step;
                $rungs[] = $step + [
                    'reached'   => $hit,
                    'claimed'   => $done,
                    'claimable' => $hit && !$done,
                    'percent'   => min(100, (int) floor($row['minutes'] / max(1, $step['minutes']) * 100)),
                ];
                if ($hit && !$done) $readyCount++;
            }
            $target = $nextRung['minutes'] ?? (int) self::LADDER[count(self::LADDER) - 1]['minutes'];
            $friends[] = $row + [
                'percent' => min(100, (int) floor($row['minutes'] / max(1, $target) * 100)),
                'reached' => $reached, 'claimed' => $isClaimed,
                'claimable' => (bool) array_filter($rungs, static fn($r) => $r['claimable']),
                'points_earned' => $earned, 'cash_earned' => $cashEarned,
                'rungs' => $rungs, 'next_rung' => $nextRung,
            ];
        }
        // Ready-to-claim first, then active, then by progress.
        usort($friends, static fn($a, $b) => [$b['claimable'], $b['active'], $b['minutes']] <=> [$a['claimable'], $a['active'], $a['minutes']]);
        return [
            'welcome' => ['points' => self::WELCOME_POINTS, 'claimed' => isset($claimed[self::welcomeRef($uid)])],
            'friend_minutes' => self::FRIEND_MINUTES, 'friend_points' => self::FRIEND_POINTS,
            'ladder' => self::ladder(),
            'total_friends' => count($friends), 'active_friends' => $activeCount,
            'inactive_friends' => max(0, count($friends) - $activeCount),
            'ready_rewards' => $readyCount, 'total_minutes' => $totalMinutes,
            'active_minutes' => self::ACTIVE_MINUTES,
            'points_from_friends' => array_sum(array_column($friends, 'points_earned')),
            'friends' => $friends,
        ];
    }

    private static function credit(array $user, int $points, string $type, string $reference): int
    {
        $uid = (int) $user['id'];
        if (!hfHasDatabase()) {
            $claims = (array) ($_SESSION['hf_demo_invite_claims'] ?? []);
            if (isset($claims[$reference])) throw new DomainException('INVITE_ALREADY_CLAIMED');
            $claims[$reference] = true; $_SESSION['hf_demo_invite_claims'] = $claims;
            return $_SESSION['hf_demo']['points'] = (int) ($_SESSION['hf_demo']['points'] ?? 0) + $points;
        }
        try {
            $balance = (new PointService())->credit($uid, $points, $type, $reference);
            $_SESSION['hf_user']['points'] = $balance;
            return $balance;
        } catch (DomainException $e) {
            if ($e->getMessage() === 'DUPLICATE_REFERENCE') throw new DomainException('INVITE_ALREADY_CLAIMED');
            throw $e;
        }
    }

    public static function claimWelcome(array $user): array
    {
        $points = self::WELCOME_POINTS;
        self::credit($user, $points, 'welcome_gift', self::welcomeRef((int) $user['id']));
        return ['points_awarded' => $points, 'status' => self::status($user)];
    }

    public static function claimFriend(array $user, int $friendId): array
    {
        if ($friendId <= 0) throw new DomainException('INVITE_FRIEND_INVALID');
        $match = null;
        foreach (self::friendRows($user) as $row) if ($row['id'] === $friendId) $match = $row;
        if (!$match) throw new DomainException('INVITE_FRIEND_INVALID');
        $uid = (int) $user['id'];
        $claimedRefs = self::claimedRefs($uid);
        $coin = 0; $cash = 0.0; $minutes = 0; $paidRungs = [];
        foreach (self::ladder() as $step) {
            if ($match['minutes'] < $step['minutes']) break;          // the ladder is ordered
            $ref = self::rungRef($uid, $friendId, $step['rung']);
            if (isset($claimedRefs[$ref])) continue;
            // Coin first: if it throws as already-claimed the cash must not follow.
            self::credit($user, (int) $step['coin'], 'invite_friend_reward', $ref);
            $coin += (int) $step['coin'];
            if ((int) ($step['hc_minutes'] ?? 0) > 0) {
                try { $minutes += HearnRunService::rewardMinutes(getHearnifyDB(), $uid, $ref . '-hc', (int) $step['hc_minutes']); }
                catch (Throwable $e) { error_log('invite rung minutes: ' . $e->getMessage()); }
            } elseif ($step['cash'] > 0 && class_exists('HearnCashService')) {
                try { HearnCashService::credit($user, (float) $step['cash'], 'invite_rung_' . $step['rung']); $cash += (float) $step['cash']; }
                catch (Throwable $e) { error_log('invite rung cash: ' . $e->getMessage()); }
            }
            $paidRungs[] = (int) $step['rung'];
        }
        if (!$paidRungs) throw new DomainException('INVITE_FRIEND_NOT_READY');
        return ['points_awarded' => $coin, 'cash_awarded' => $cash, 'hc_minutes' => $minutes, 'rungs' => $paidRungs,
                'friend' => $match['name'], 'status' => self::status($user)];
    }
}

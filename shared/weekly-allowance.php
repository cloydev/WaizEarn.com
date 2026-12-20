<?php
declare(strict_types=1);

/**
 * WEEKLY ALLOWANCE — Economy v4 (owner, 2026-12-08: "we are now bankrupt … every week single user earn $10 but our ad
 * networks earn only $2 … user can earn weekly maximum of 60 pesos or $1 for no invited friends but has participate
 * ranking … when user invite our system gain a high cpm because of first timer user invited").
 *
 * What one player may withdraw from one app in a Manila week (Monday 00:00 – Sunday 24:00), whatever the balance came
 * from — activities, rankings, bonuses, mining:
 *   base_php        ₱60 (US$1) for every player;
 *   per_friend_php  + ₱20 for each qualified friend the player invited in the last `friend_days` days (the friend passed
 *                   the invite guard and watched rewarded ads of their own: a new player's first ads pay the most, so
 *                   bringing one raises the limit);
 *   max_php         never more than ₱600 in a week.
 *
 * Every withdrawal path of an app checks it under the player's row lock, after its own checks. A request larger than
 * what is left this week is refused with the amount still open, so the player always sees the real number — nothing
 * is promised that is not paid, and nothing already earned is taken away (a balance stays and can be withdrawn next
 * week). Declined, rejected, cancelled, failed and refunded requests do not count. base_php 0 = no weekly limit.
 *
 * Each app keeps its own copy (Learnify: reward setting 'weekly_allowance'; Hearnify: hf_reward_settings
 * 'weekly_allowance'; Pald Earn: pe setting 'weekly_allowance'); a missing copy means the defaults below.
 * The amounts counted are what the player receives (after payout fees), converted to pesos (₱60 = $1).
 */

if (!class_exists('WaizWeeklyLimitException')) {
    /** Thrown by apps whose errors are codes (Hearnify): the code is WEEKLY_LIMIT, `text` the sentence for the player. */
    final class WaizWeeklyLimitException extends DomainException
    {
        public string $text;
        public function __construct(string $text)
        {
            parent::__construct('WEEKLY_LIMIT');
            $this->text = $text;
        }
    }
}

if (!function_exists('waizAllowanceDefaults')) {

    function waizAllowanceDefaults(): array
    {
        return ['base_php' => 60, 'per_friend_php' => 20, 'max_php' => 600, 'friend_days' => 30];
    }

    /** A stored copy (array or JSON) made safe: every field present and inside its range. */
    function waizAllowanceNormalize($raw): array
    {
        if (is_string($raw)) $raw = json_decode($raw, true);
        $c = is_array($raw) ? $raw : [];
        $d = waizAllowanceDefaults();
        $n = static fn(string $k, float $lo, float $hi): float => is_numeric($c[$k] ?? null) ? max($lo, min($hi, (float) $c[$k])) : (float) $d[$k];
        $out = [
            'base_php'       => round($n('base_php', 0, 100000), 2),
            'per_friend_php' => round($n('per_friend_php', 0, 100000), 2),
            'max_php'        => round($n('max_php', 0, 1000000), 2),
            'friend_days'    => (int) $n('friend_days', 1, 365),
        ];
        if ($out['max_php'] > 0 && $out['max_php'] < $out['base_php']) $out['max_php'] = $out['base_php'];
        return $out;
    }

    /** Monday 00:00 of this Manila week, as a Unix time. */
    function waizAllowanceWeekStart(?int $now = null): int
    {
        $mnl = new DateTimeZone('Asia/Manila');
        $d = (new DateTimeImmutable('@' . ($now ?? time())))->setTimezone($mnl)->setTime(0, 0);
        return $d->modify('-' . ((int) $d->format('N') - 1) . ' days')->getTimestamp();
    }

    /** A Unix time written the way a column stores it: 'manila' (PHP date() in Manila), 'utc', or 'db' (left to SQL). */
    function waizAllowanceStamp(int $ts, string $tz): string
    {
        $zone = new DateTimeZone($tz === 'utc' ? 'UTC' : 'Asia/Manila');
        return (new DateTimeImmutable('@' . $ts))->setTimezone($zone)->format('Y-m-d H:i:s');
    }

    /** This week's limit in pesos for a player with $friends qualified friends (0 = no limit). */
    function waizAllowanceLimitPhp(array $cfg, int $friends): float
    {
        if ((float) $cfg['base_php'] <= 0) return 0.0;
        $limit = (float) $cfg['base_php'] + max(0, $friends) * (float) $cfg['per_friend_php'];
        if ((float) $cfg['max_php'] > 0) $limit = min($limit, (float) $cfg['max_php']);
        return round($limit, 2);
    }

    /** Pesos for an amount in a payout currency (PHP as is, USD × 60, others through the locale engine when loaded). */
    function waizAllowancePhp(float $amount, string $currency): float
    {
        $currency = strtoupper(trim($currency)) ?: 'PHP';
        if ($currency === 'PHP') return $amount;
        if ($currency === 'USD') return $amount * (defined('WAIZ_CASH_PHP_PER_USD') ? WAIZ_CASH_PHP_PER_USD : 60);
        if (function_exists('waizConvertToPhp')) {
            try { return (float) waizConvertToPhp($amount, $currency); } catch (Throwable $e) {}
        }
        return $amount;
    }

    /**
     * The verdict for one request: $usedPhp already taken this week, $requestPhp asked now (both what the player receives).
     * 'left_php' is what may still be withdrawn this week after the requests already made.
     */
    function waizAllowanceCheck(array $cfg, float $usedPhp, int $friends, float $requestPhp): array
    {
        $limit = waizAllowanceLimitPhp($cfg, $friends);
        $left = $limit > 0 ? max(0.0, round($limit - $usedPhp, 2)) : INF;
        return ['ok' => $limit <= 0 || $requestPhp <= $left + 0.004, 'limit_php' => $limit, 'used_php' => round($usedPhp, 2),
                'left_php' => $limit > 0 ? $left : null, 'friends' => $friends, 'request_php' => round($requestPhp, 2),
                'per_friend_php' => (float) $cfg['per_friend_php']];
    }

    /** The sentence a player sees when a request is over this week's limit, in the player's currency. */
    function waizAllowanceMessage(array $check, string $currency): string
    {
        require_once __DIR__ . '/cash-v2.php';
        $money = static fn(float $php): string => waizCashMoneyLabel($php, $currency, 'payout')['label'];
        $left = (float) ($check['left_php'] ?? 0);
        $head = $left >= 0.01
            ? 'This week you can still withdraw ' . $money($left) . '.'
            : 'You have reached this week\'s withdrawal limit of ' . $money((float) $check['limit_php']) . '.';
        $tail = (float) ($check['per_friend_php'] ?? 0) > 0
            ? ' It opens again on Monday. Each friend you invite who starts playing adds ' . $money((float) $check['per_friend_php']) . ' to your weekly limit.'
            : ' It opens again on Monday.';
        return $head . $tail;
    }

    /* ---------------------------------------------------------------------------------------------------------------- */
    /*  What each app has paid out this week, and its qualified friends (one query each, the app's own conventions)    */
    /* ---------------------------------------------------------------------------------------------------------------- */

    /** Pesos the player has requested from $app since $weekStart (declined / rejected / cancelled / refunded left out). */
    function waizAllowanceUsedPhp(PDO $db, string $app, int $uid, int $weekStart): float
    {
        $sum = 0.0;
        if ($app === 'learnify') {
            // redeem_transactions.created_at is PHP date() in Manila; `pesos` is what is sent, in `currency` (PHP / USD).
            $q = $db->prepare("SELECT pesos, currency FROM redeem_transactions WHERE user_id = ? AND created_at >= ? AND status <> 'declined'");
            $q->execute([$uid, waizAllowanceStamp($weekStart, 'manila')]);
            foreach ($q->fetchAll(PDO::FETCH_NUM) as [$amount, $cur]) $sum += waizAllowancePhp((float) $amount, (string) ($cur ?: 'PHP'));
        } elseif ($app === 'hearnify') {
            // hf_redemptions.created_at is the database's NOW(): FROM_UNIXTIME() speaks the same time zone.
            $q = $db->prepare("SELECT net_amount, currency_code FROM hf_redemptions WHERE user_id = ? AND created_at >= FROM_UNIXTIME(?)
                                  AND status NOT IN ('rejected','declined','cancelled','failed','refunded')");
            $q->execute([$uid, $weekStart]);
            foreach ($q->fetchAll(PDO::FETCH_NUM) as [$amount, $cur]) $sum += waizAllowancePhp((float) $amount, (string) ($cur ?: 'PHP'));
        } elseif ($app === 'paldearn') {
            // Pald Earn's session runs in UTC. Blue withdrawals carry their US$ value (nano); Obsidian payouts USDT micro-units.
            $from = waizAllowanceStamp($weekStart, 'utc');
            $q = $db->prepare("SELECT COALESCE(SUM(usd_nano),0) FROM pe_withdrawals_v2 WHERE user_id = ? AND created_at >= ?
                                  AND status NOT IN ('rejected','cancelled','refunded','failed')");
            $q->execute([$uid, $from]);
            $usd = (float) $q->fetchColumn() / 1e9;
            // Legacy points withdrawals live only in pe_redeem (1,000 points = ₱1); every newer one also has a pe_withdrawals_v2 row.
            $l = $db->prepare("SELECT COALESCE(SUM(r.pesos),0) FROM pe_redeem r WHERE r.user_id = ? AND r.created_at >= ?
                                  AND r.status NOT IN ('declined','rejected','cancelled','refunded','failed')
                                  AND NOT EXISTS (SELECT 1 FROM pe_withdrawals_v2 w WHERE w.redeem_id = r.id)");
            $l->execute([$uid, $from]);
            $legacyPhp = (float) $l->fetchColumn();
            try {
                $o = $db->prepare("SELECT COALESCE(SUM(net_micro),0) FROM pe_obs_payouts WHERE user_id = ? AND created_at >= ?
                                      AND status NOT IN ('rejected','cancelled','refunded','failed','returned','declined')");
                $o->execute([$uid, $from]);
                $usd += (float) $o->fetchColumn() / 1e6;
            } catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; }
            $sum = waizAllowancePhp($usd, 'USD') + $legacyPhp;
        }
        return round($sum, 2);
    }

    /** Qualified friends the player invited in the last $days days (the invite guard counted them). */
    function waizAllowanceFriends(PDO $db, string $app, int $uid, int $days, int $minAds = 5): int
    {
        $from = time() - max(1, $days) * 86400;
        try {
            if ($app === 'learnify') {
                $sql = "SELECT COUNT(*) FROM referrals r JOIN users f ON f.id = r.referred_id
                         WHERE r.referrer_id = ? AND r.created_at >= FROM_UNIXTIME(?) AND f.ref_guard = 'ok'"
                     . ($minAds > 0 ? " AND (SELECT COUNT(*) FROM monetag_app_claims a WHERE a.user_id = f.id AND a.status = 'consumed') >= " . (int) $minAds : '');
                $q = $db->prepare($sql);
                $q->execute([$uid, $from]);
            } elseif ($app === 'hearnify') {
                $q = $db->prepare("SELECT COUNT(*) FROM hf_referrals WHERE inviter_user_id = ? AND qualified_at IS NOT NULL
                                      AND created_at >= FROM_UNIXTIME(?) AND guard = 'ok'");
                $q->execute([$uid, $from]);
            } elseif ($app === 'paldearn') {
                $q = $db->prepare("SELECT COUNT(*) FROM pe_referrals WHERE inviter_id = ? AND qualified = 1 AND created_at >= ? AND guard = 'ok'");
                $q->execute([$uid, waizAllowanceStamp($from, 'utc')]);
            } else {
                return 0;
            }
            return (int) $q->fetchColumn();
        } catch (Throwable $e) {
            error_log('waizAllowanceFriends(' . $app . '): ' . $e->getMessage());
            return 0;   // fail closed: the base limit still applies
        }
    }

    /**
     * Everything one request needs: call it inside the withdrawal's transaction, after the player's row is locked.
     * Returns the verdict (see waizAllowanceCheck); 'message' is set when it is refused.
     */
    function waizAllowanceFor(PDO $db, string $app, int $uid, array $cfg, float $requestPhp, string $currency, int $minAds = 5): array
    {
        if ((float) $cfg['base_php'] <= 0) return ['ok' => true, 'limit_php' => 0.0, 'left_php' => null];
        $used = waizAllowanceUsedPhp($db, $app, $uid, waizAllowanceWeekStart());
        $friends = waizAllowanceFriends($db, $app, $uid, (int) $cfg['friend_days'], $minAds);
        $check = waizAllowanceCheck($cfg, $used, $friends, $requestPhp);
        if (!$check['ok']) $check['message'] = waizAllowanceMessage($check, $currency);
        return $check;
    }
}

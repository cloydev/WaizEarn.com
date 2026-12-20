<?php
declare(strict_types=1);

/**
 * GIFT DROP — a gift box that appears when a listener has gone a while
 * without a reward ad (2026-10-02).
 *
 *   WHEN    the app asks status() every so often; the SERVER decides. A gift is
 *           offered only when the listener has had no rewarded ad for
 *           `gift_idle_seconds` (2 min), the last offer was `gift_interval_seconds`
 *           ago (5 min), the last "Give up" was `gift_decline_cooldown` ago
 *           (10 min), today's offers and claims are under their limits, and the
 *           ad pace would actually allow an ad right now — so "Watch ad to claim"
 *           never answers "wait".
 *   WHAT    rolled when OFFERED and frozen on the row (a reload cannot re-roll):
 *           `gift_points_min`–`gift_points_max` points (25–50), and — rarely —
 *           `gift_cash_php` Hearn Cash (₱5) with `gift_cash_chance` percent,
 *           at most `gift_cash_daily_max` a day per listener and inside a global
 *           daily cash budget `gift_cash_budget_day`. Hearn Cash is real money
 *           now (09-28: plain review, no hidden gate), which is why it is rare.
 *   CLAIM   one rewarded ad (AdGateService 'gift_claim').
 *   GIVE UP the offer closes; the next one waits out the decline cool-down.
 */
final class GiftService
{
    public static function settings(): array
    {
        $s = hfSettings();
        $i = static fn(string $k, int $d, int $lo, int $hi): int => max($lo, min($hi, (int) ($s[$k] ?? $d)));
        $min = $i('gift_points_min', 25, 0, 100000);
        return [
            'enabled'          => (int) ($s['gift_enabled'] ?? 1) === 1,
            'idle_seconds'     => $i('gift_idle_seconds', 120, 30, 86400),
            'interval_seconds' => $i('gift_interval_seconds', 300, 60, 86400),
            'decline_cooldown' => $i('gift_decline_cooldown', 600, 60, 86400),
            'first_delay'      => $i('gift_first_delay', 90, 0, 3600),
            'daily_offers'     => $i('gift_daily_offers', 8, 0, 200),
            'daily_claims'     => $i('gift_daily_claims', 6, 0, 200),
            'points_min'       => $min,
            'points_max'       => max($min, $i('gift_points_max', 50, 0, 100000)),
            'cash_php'         => max(0.0, min(1000.0, (float) ($s['gift_cash_php'] ?? 5))),
            'cash_chance'      => max(0.0, min(100.0, (float) ($s['gift_cash_chance'] ?? 2))),
            'cash_daily_max'   => $i('gift_cash_daily_max', 1, 0, 50),
            'cash_budget_day'  => max(0.0, (float) ($s['gift_cash_budget_day'] ?? 150)),
            'offer_ttl'        => $i('gift_offer_ttl', 600, 60, 3600),
        ];
    }

    /** What the app needs to schedule its checks. */
    public static function clientConfig(): array
    {
        $c = self::settings();
        return ['enabled' => $c['enabled'] && hfHasDatabase(), 'idle_seconds' => $c['idle_seconds'], 'first_delay' => $c['first_delay'],
                'points_min' => $c['points_min'], 'points_max' => $c['points_max'],
                'cash_php' => $c['cash_daily_max'] > 0 && $c['cash_chance'] > 0 ? $c['cash_php'] : 0];
    }

    private static function db(): PDO
    {
        PulseService::ensureSchema();
        $db = getHearnifyDB();
        AdGateService::ensureSchema($db);
        return $db;
    }

    /** Close offers left open past their time. */
    private static function expire(PDO $db, int $uid, int $ttl): void
    {
        $db->prepare("UPDATE hf_gift_offers SET status = 'expired', resolved_at = NOW()
                       WHERE user_id = ? AND status = 'offered' AND created_at < NOW() - INTERVAL {$ttl} SECOND")->execute([$uid]);
    }

    /**
     * Whether a gift may be offered now, and if not, in how many seconds to ask
     * again. Never throws: a gift that cannot be checked is simply not offered.
     */
    public static function status(array $user): array
    {
        $c = self::settings();
        $out = ['eligible' => false, 'retry_in' => 300, 'reason' => 'off', 'offer' => null];
        if (!$c['enabled'] || !hfHasDatabase()) return $out;
        try {
            $db = self::db();
            $uid = (int) $user['id'];
            self::expire($db, $uid, $c['offer_ttl']);
            $open = $db->prepare("SELECT * FROM hf_gift_offers WHERE user_id = ? AND status = 'offered' ORDER BY id DESC LIMIT 1");
            $open->execute([$uid]);
            if ($row = $open->fetch(PDO::FETCH_ASSOC)) return ['eligible' => true, 'retry_in' => 0, 'reason' => 'open', 'offer' => self::present($row, $c)];

            $t = $db->prepare("SELECT COUNT(*) offers, COALESCE(SUM(status='claimed'),0) claims,
                                      MAX(created_at) last_offer, MAX(IF(status='declined', resolved_at, NULL)) last_decline,
                                      TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) since_offer,
                                      TIMESTAMPDIFF(SECOND, MAX(IF(status='declined', resolved_at, NULL)), NOW()) since_decline
                                 FROM hf_gift_offers WHERE user_id = ? AND created_at >= CURDATE()");
            $t->execute([$uid]);
            $today = $t->fetch(PDO::FETCH_ASSOC) ?: [];
            if ((int) ($today['offers'] ?? 0) >= $c['daily_offers'] || (int) ($today['claims'] ?? 0) >= $c['daily_claims']) {
                return ['eligible' => false, 'retry_in' => max(600, strtotime('tomorrow') - time()), 'reason' => 'day', 'offer' => null];
            }
            $waits = [];
            if ($today['since_offer'] !== null) $waits[] = $c['interval_seconds'] - (int) $today['since_offer'];
            if ($today['since_decline'] !== null) $waits[] = $c['decline_cooldown'] - (int) $today['since_decline'];
            $ad = $db->prepare("SELECT TIMESTAMPDIFF(SECOND, MAX(consumed_at), NOW()) FROM hf_ad_claims WHERE user_id = ? AND status = 'consumed'");
            $ad->execute([$uid]);
            $sinceAd = $ad->fetchColumn();
            if ($sinceAd !== null && $sinceAd !== false) $waits[] = $c['idle_seconds'] - (int) $sinceAd;
            $wait = max(0, ...($waits ?: [0]));
            if ($wait > 0) return ['eligible' => false, 'retry_in' => $wait + 2, 'reason' => 'wait', 'offer' => null];
            // The ad must actually be allowed now: daily cap and pace.
            $limits = AdGateService::limits('gift_claim');
            if (!$limits['enabled']) return ['eligible' => false, 'retry_in' => 1800, 'reason' => 'ads_off', 'offer' => null];
            $used = AdGateService::usedToday($db, $uid);
            if ($limits['daily_cap'] > 0 && $used >= $limits['daily_cap']) return ['eligible' => false, 'retry_in' => max(600, strtotime('tomorrow') - time()), 'reason' => 'ad_cap', 'offer' => null];
            $pace = AdGateService::pace($db, $uid, $used);
            if ($pace['wait'] > 0) return ['eligible' => false, 'retry_in' => min(3600, $pace['wait'] + 2), 'reason' => 'pace', 'offer' => null];
            return ['eligible' => true, 'retry_in' => 0, 'reason' => '', 'offer' => null];
        } catch (Throwable $e) {
            error_log('GiftService::status ' . $e->getMessage());
            return $out;
        }
    }

    /** Make (or return the open) offer. The reward is rolled here and frozen. */
    public static function offer(array $user): array
    {
        $st = self::status($user);
        if ($st['offer']) return $st;
        if (!$st['eligible']) return $st;
        $c = self::settings();
        $db = self::db();
        $uid = (int) $user['id'];
        $points = random_int($c['points_min'], $c['points_max']);
        $cash = 0.0;
        if ($c['cash_php'] > 0 && $c['cash_chance'] > 0 && random_int(1, 10000) <= (int) round($c['cash_chance'] * 100)) {
            $mine = $db->prepare("SELECT COUNT(*) FROM hf_gift_offers WHERE user_id = ? AND cash > 0 AND status IN ('offered','claimed') AND created_at >= CURDATE()");
            $mine->execute([$uid]);
            $budget = (float) $db->query("SELECT COALESCE(SUM(cash),0) FROM hf_gift_offers WHERE cash > 0 AND status IN ('offered','claimed') AND created_at >= CURDATE()")->fetchColumn();
            if ((int) $mine->fetchColumn() < $c['cash_daily_max'] && $budget + $c['cash_php'] <= $c['cash_budget_day']) $cash = $c['cash_php'];
        }
        $uuid = bin2hex(random_bytes(16));
        $db->prepare("INSERT INTO hf_gift_offers(offer_uuid, user_id, points, cash, status, created_at) VALUES(?,?,?,?,'offered',NOW())")
           ->execute([$uuid, $uid, $points, $cash]);
        $q = $db->prepare('SELECT * FROM hf_gift_offers WHERE offer_uuid = ?');
        $q->execute([$uuid]);
        return ['eligible' => true, 'retry_in' => 0, 'reason' => 'new', 'offer' => self::present($q->fetch(PDO::FETCH_ASSOC) ?: [], $c)];
    }

    private static function present(array $row, array $c): array
    {
        // What is inside stays a surprise until it is opened; the box shows the range.
        $age = max(0, time() - (strtotime((string) ($row['created_at'] ?? 'now')) ?: time()));
        return ['offer_id' => (string) ($row['offer_uuid'] ?? ''), 'points_min' => $c['points_min'], 'points_max' => $c['points_max'],
                'cash_php' => $c['cash_daily_max'] > 0 && $c['cash_chance'] > 0 ? $c['cash_php'] : 0,
                'expires_in' => max(0, $c['offer_ttl'] - $age)];
    }

    /** Throws before the ad when the offer could not be paid anyway. */
    public static function assertClaimable(array $user, string $offerId): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $offerId)) throw new DomainException('GIFT_GONE');
        $db = self::db();
        $c = self::settings();
        self::expire($db, (int) $user['id'], $c['offer_ttl']);
        $q = $db->prepare("SELECT status FROM hf_gift_offers WHERE offer_uuid = ? AND user_id = ?");
        $q->execute([$offerId, (int) $user['id']]);
        $st = (string) ($q->fetchColumn() ?: '');
        if ($st === 'claimed') throw new DomainException('GIFT_CLAIMED');
        if ($st !== 'offered') throw new DomainException('GIFT_GONE');
    }

    /** Open the gift. The caller has cleared the ad gate. */
    public static function claim(array $user, string $offerId): array
    {
        self::assertClaimable($user, $offerId);
        $db = self::db();
        $uid = (int) $user['id'];
        $db->beginTransaction();
        try {
            $q = $db->prepare("SELECT * FROM hf_gift_offers WHERE offer_uuid = ? AND user_id = ? AND status = 'offered' FOR UPDATE");
            $q->execute([$offerId, $uid]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('GIFT_GONE');
            $points = (int) $row['points'];
            $cash = (float) $row['cash'];
            if ($points > 0) RankingService::credit($db, $uid, 'points', (float) $points, 'gift_drop', 'gift-' . $offerId);
            if ($cash > 0) RankingService::credit($db, $uid, 'cash', $cash, 'gift_drop', 'gift-' . $offerId . '-cash');
            $db->prepare("UPDATE hf_gift_offers SET status = 'claimed', resolved_at = NOW() WHERE id = ?")->execute([(int) $row['id']]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['points_awarded' => $points, 'cash_awarded' => $cash,
                'cash_label' => $cash > 0 && class_exists('HearnCashService') ? HearnCashService::money($cash, 'PHP') : ''];
    }

    public static function decline(array $user, string $offerId): array
    {
        if (!hfHasDatabase() || !preg_match('/^[a-f0-9]{32}$/', $offerId)) return ['declined' => false];
        $db = self::db();
        $q = $db->prepare("UPDATE hf_gift_offers SET status = 'declined', resolved_at = NOW() WHERE offer_uuid = ? AND user_id = ? AND status = 'offered'");
        $q->execute([$offerId, (int) $user['id']]);
        return ['declined' => $q->rowCount() === 1, 'retry_in' => self::settings()['decline_cooldown']];
    }

    /** The dashboard's day: offers, claims, give-ups, points and cash paid. */
    public static function stats(int $days = 7): array
    {
        if (!hfHasDatabase()) return [];
        try {
            $db = self::db();
            $days = max(1, min(90, $days));
            $q = $db->query("SELECT DATE(created_at) d, COUNT(*) offers, SUM(status='claimed') claims, SUM(status='declined') declined,
                                    SUM(IF(status='claimed', points, 0)) points, SUM(IF(status='claimed', cash, 0)) cash
                               FROM hf_gift_offers WHERE created_at >= CURDATE() - INTERVAL {$days} DAY GROUP BY DATE(created_at) ORDER BY d DESC");
            return $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) { return []; }
    }
}

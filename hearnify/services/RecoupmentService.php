<?php
declare(strict_types=1);

/**
 * Compatibility support for old open Hearn Cash requests.
 * Their release no longer depends on ad views or invited users: each can be
 * sent to the same manual payout review as a current request.
 */
final class RecoupmentService
{
    /* ===================================================================== */
    /*  THE COUNT                                                             */
    /* ===================================================================== */

    /**
     * Verified rewarded ads this player has watched, ever.
     *
     * `verified = 1` is the only thing counted. An unverified impression is a
     * claim, not revenue, and a gate built on claims would be a gate built on
     * something a client can assert.
     */
    public static function ownAds(PDO $db, int $uid): int
    {
        $q = $db->prepare("SELECT COUNT(*) FROM hf_ad_events
                            WHERE user_id = ? AND event_type = 'completed' AND verified = 1");
        $q->execute([$uid]);
        return (int) $q->fetchColumn();
    }

    /**
     * Verified rewarded ads watched by everybody this player invited.
     *
     * One query across the roster rather than one per member: a player with
     * forty invitees must not cost forty round trips on a shared host (§57 in
     * spirit — the same rule applies here).
     */
    public static function rosterAds(PDO $db, int $uid): int
    {
        $q = $db->prepare("SELECT COUNT(*)
                             FROM hf_ad_events e
                             JOIN hf_referrals r ON r.invited_user_id = e.user_id
                            WHERE r.inviter_user_id = ?
                              AND e.event_type = 'completed' AND e.verified = 1");
        $q->execute([$uid]);
        return (int) $q->fetchColumn();
    }

    /** How many verified ads a payout of this size has to earn back. */
    public static function required(float $tierPhp): int
    {
        $s = hfSettings();
        $per = max(0.0, (float) ($s['recoup_ads_per_php'] ?? 17));
        return max(0, (int) ceil($tierPhp * $per));
    }

    /** Roster ads are worth this much of a real one (100 = the same). */
    private static function rosterWeight(): float
    {
        return max(0.0, min(500.0, (float) (hfSettings()['recoup_roster_weight'] ?? 100))) / 100;
    }

    public static function enabled(): bool
    {
        return (int) (hfSettings()['recoup_enabled'] ?? 1) === 1;
    }

    /* ===================================================================== */
    /*  THE OPEN ADVANCE                                                      */
    /* ===================================================================== */

    /** The player's open advance, or null. */
    public static function open(PDO $db, int $uid): ?array
    {
        $q = $db->prepare("SELECT * FROM hf_recoupment WHERE user_id = ? AND status = 'open' LIMIT 1");
        $q->execute([$uid]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Progress on an open advance.
     *
     * Both lines are reported separately because the split is the point: a
     * player who can see that their roster is out-earning them has worked out
     * the mechanic for themselves, which is a far better teacher than a banner
     * telling them to invite.
     */
    public static function progress(PDO $db, array $row, ?array $viewer = null): array
    {
        // Legacy open advances are converted to ordinary payout review. No
        // listener or invitee needs to watch ads to release an existing request.
        $need = 0;
        $own = 0;
        $roster = 0;
        $credit = 0;
        hfLocaleEngine();
        $displayCurrency = $viewer !== null ? hfLocalePayload($viewer)['currency'] : (string) $row['currency_code'];
        $display = waizMoneyDisplay((float) $row['cash_amount'], (string) $row['currency_code'], $displayCurrency);

        return [
            'id'          => (int) $row['id'],
            'tier_php'    => (float) $row['tier_php'],
            'amount'      => (float) $row['cash_amount'],
            'amount_label'=> $display['label'],
            'display_currency'=> $display['currency'],
            'source_amount_label'=> $display['source_label'],
            'currency'    => (string) $row['currency_code'],
            'method'      => (string) $row['method'],
            'masked'      => (string) $row['payout_masked'],
            'required'    => $need,
            'own'         => $own,
            'roster'      => $roster,
            'roster_worth'=> 0,
            'credited'    => min($credit, $need),
            'remaining'   => max(0, $need - $credit),
            'percent'     => 100,
            'ready'       => true,
            'opened_at'   => (string) $row['created_at'],
            'roster_size' => 0,
        ];
    }

    private static function rosterSize(PDO $db, int $uid): int
    {
        $q = $db->prepare('SELECT COUNT(*) FROM hf_referrals WHERE inviter_user_id = ?');
        $q->execute([$uid]);
        return (int) $q->fetchColumn();
    }

    /**
     * Open an advance.
     *
     * NOTHING is debited here and no redemption row is created. The player's
     * balance stays theirs until the advance actually releases, which is what
     * makes cancelling free and what stops a request appearing in the payout
     * queue before it is owed.
     */
    public static function openAdvance(
        PDO $db, int $uid, float $tierPhp, string $currency, float $cash,
        string $method, string $account, string $masked
    ): array {
        if (self::open($db, $uid)) throw new DomainException('ADVANCE_ALREADY_OPEN');

        $stmt = $db->prepare(
            'INSERT INTO hf_recoupment
               (user_id,tier_php,currency_code,cash_amount,ads_required,
                own_at_start,roster_at_start,method,payout_encrypted,payout_masked,
                status,created_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,"open",NOW())'
        );
        $stmt->execute([
            $uid, $tierPhp, $currency, $cash, self::required($tierPhp),
            // The freeze. Everything already watched stays on the other side of
            // this line.
            self::ownAds($db, $uid), self::rosterAds($db, $uid),
            $method, hfEncryptPayout($account), $masked,
        ]);

        $row = self::open($db, $uid);
        return self::progress($db, $row);
    }

    /**
     * Give it back.
     *
     * Cancelling costs nothing because nothing was taken. A gate that punished
     * a player for changing their mind would be a different kind of thing.
     */
    public static function cancel(PDO $db, int $uid): bool
    {
        $q = $db->prepare("UPDATE hf_recoupment SET status = 'cancelled' WHERE user_id = ? AND status = 'open'");
        $q->execute([$uid]);
        return $q->rowCount() > 0;
    }
}

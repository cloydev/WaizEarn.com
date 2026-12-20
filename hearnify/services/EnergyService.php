<?php
declare(strict_types=1);

/**
 * LISTENING-MINUTE ENERGY — the pool that paces rewarded listening.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  THE MECHANIC
 * ─────────────────────────────────────────────────────────────────────────────
 *   • You hold up to 15 listening minutes.
 *   • One verified 60-second cycle spends 1 minute — charged the moment the
 *     sixtieth verified second lands OR the moment the points are claimed,
 *     whichever happens first, and never twice for the same play.
 *   • One free minute returns every 120 minutes.
 *   • An optional rewarded ad adds one minute, up to 10 top-ups a day.
 *   • Nothing ever pushes the pool above the maximum.
 *
 * Listening is available without ads: energy replenishes on its own and the
 * ad option only speeds up that recovery.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  WHY REGENERATION IS LAZY
 * ─────────────────────────────────────────────────────────────────────────────
 * There is no cron. `last_regen_at` is an anchor; the value now is derived from
 * it on every read, and each point handed out advances the anchor by exactly
 * one interval — so the progress toward the next point is never lost and never
 * counted twice. A scheduled job would drift, would cost a worker this shared
 * host does not have, and would tick for accounts nobody is using.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  ECONOMICS
 * ─────────────────────────────────────────────────────────────────────────────
 * Economic values come from live reward settings; this service only meters
 * verified minutes and never treats a track change as spendable energy.
 */
final class EnergyService
{
    /* ===================================================================== */
    /*  SETTINGS                                                              */
    /* ===================================================================== */

    public static function max(): int
    {
        return min(15, max(1, (int) (hfSettings()['energy_max'] ?? 15)));
    }

    private static function regenMinutes(): int
    {
        return 120;
    }

    private static function regenAmount(): int
    {
        return 1;
    }

    private static function adReward(): int
    {
        return 1;
    }

    private static function adCooldown(): int
    {
        return 0; // Back-to-back rewarded top-ups.
    }

    private static function adDailyMax(): int
    {
        return min(10, max(0, (int) (hfSettings()['energy_ad_daily_max'] ?? 10)));
    }

    /* ===================================================================== */
    /*  READING THE POOL                                                      */
    /* ===================================================================== */

    /**
     * Settle regeneration and return the row.
     *
     * Runs inside the caller's transaction when there is one, so the value a
     * spend is checked against is the value that gets written.
     */
    private static function settle(PDO $db, int $uid, bool $lock = false): array
    {
        $max = self::max();
        $mins = self::regenMinutes();

        $q = $db->prepare('SELECT * FROM hf_energy WHERE user_id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $q->execute([$uid]);
        $row = $q->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            // A new listener starts full.
            $db->prepare('INSERT IGNORE INTO hf_energy(user_id,energy,last_regen_at) VALUES(?,?,NOW())')
               ->execute([$uid, $max]);
            $q->execute([$uid]);
            $row = $q->fetch(PDO::FETCH_ASSOC) ?: ['user_id'=>$uid,'energy'=>$max,'last_regen_at'=>date('Y-m-d H:i:s'),'last_ad_at'=>null,'ads_today'=>0,'ads_date'=>null];
        }

        $energy = (int) $row['energy'];
        if ($energy >= $max) {
            // Full: hold the anchor at now, or the first spend would instantly
            // refund every interval that passed while the pool was full.
            if (strtotime((string) $row['last_regen_at']) < time() - 60) {
                $db->prepare('UPDATE hf_energy SET last_regen_at = NOW() WHERE user_id = ?')->execute([$uid]);
                $row['last_regen_at'] = date('Y-m-d H:i:s');
            }
            $row['energy'] = $max;
            return $row;
        }

        // How many whole intervals have elapsed since the anchor?
        $anchor  = strtotime((string) $row['last_regen_at']) ?: time();
        $elapsed = max(0, time() - $anchor);
        // Each completed two-hour interval restores one listening minute.
        $bundles = intdiv($elapsed, $mins * 60);
        $gained  = $bundles * self::regenAmount();
        if ($gained > 0) {
            $room    = $max - $energy;
            $applied = min($gained, $room);
            $energy += $applied;
            // Advance by exactly what was APPLIED, so leftover time toward the
            // next point survives — and when the pool fills, the anchor moves
            // to now rather than banking intervals nobody can hold.
            $anchor  = $energy >= $max ? time() : $anchor + $bundles * $mins * 60;
            $db->prepare('UPDATE hf_energy SET energy = ?, last_regen_at = FROM_UNIXTIME(?) WHERE user_id = ?')
               ->execute([$energy, $anchor, $uid]);
            $row['energy'] = $energy;
            $row['last_regen_at'] = date('Y-m-d H:i:s', $anchor);
        }
        return $row;
    }

    /** Everything the meter and the energy sheet need, in one read. */
    public static function state(array $user): array
    {
        $max  = self::max();
        $mins = self::regenMinutes();

        if (!hfHasDatabase() || (int) ($user['id'] ?? 0) <= 0) {
            $demo = (int) ($_SESSION['hf_demo']['energy'] ?? $max);
            $state = self::shape(min($max, $demo), time(), null, 0);
            $state['ad_ready'] = false;
            return $state;
        }

        try {
            $db = getHearnifyDB();
            $ownsTransaction = !$db->inTransaction();
            if ($ownsTransaction) $db->beginTransaction();
            $row = self::settle($db, (int) $user['id'], true);
            if ($ownsTransaction) $db->commit();
            $adsToday = ((string) ($row['ads_date'] ?? '')) === date('Y-m-d') ? (int) $row['ads_today'] : 0;
            return self::shape((int) $row['energy'],
                               strtotime((string) $row['last_regen_at']) ?: time(),
                               $row['last_ad_at'] ? strtotime((string) $row['last_ad_at']) : null,
                               $adsToday);
        } catch (Throwable $e) {
            if (!empty($ownsTransaction) && isset($db) && $db->inTransaction()) $db->rollBack();
            error_log('Energy state: ' . $e->getMessage());
            throw new RuntimeException('ENERGY_UNAVAILABLE', 0, $e);
        }
    }

    private static function shape(int $energy, int $anchor, ?int $lastAd, int $adsToday): array
    {
        $max  = self::max();
        $mins = self::regenMinutes();
        $energy = max(0, min($max, $energy));

        // Seconds until the next free point (0 when full).
        $nextIn = $energy >= $max ? 0 : max(0, ($anchor + $mins * 60) - time());
        $cool   = self::adCooldown() * 60;
        $adIn   = $lastAd === null ? 0 : max(0, ($lastAd + $cool) - time());
        $adsLeft = max(0, self::adDailyMax() - $adsToday);

        return [
            'energy'        => $energy,
            'max'           => $max,
            'full'          => $energy >= $max,
            'regen_minutes' => $mins,
            'regen_amount'  => self::regenAmount(),
            'next_in'       => $nextIn,
            'next_label'    => $nextIn > 0 ? self::human($nextIn) : '',
            // Only useful when the pool has room for it.
            'ad_reward'     => self::adReward(),
            'ad_added'      => min(self::adReward(), $max - $energy),
            'ad_cooldown_seconds' => self::adCooldown() * 60,
            'ad_ready'      => (int) (hfSettings()['ad_gate_enabled'] ?? 1) === 1
                               && $adIn === 0 && $adsLeft > 0 && $energy < $max,
            'ad_in'         => $adIn,
            'ad_in_label'   => $adIn > 0 ? self::human($adIn) : '',
            'ads_left'      => $adsLeft,
            'ads_cap'       => self::adDailyMax(),
            'points_each'   => (int) (hfSettings()['points_per_listen_cycle'] ?? 25),
        ];
    }

    private static function human(int $seconds): string
    {
        if ($seconds < 60) return $seconds . 's';
        $m = intdiv($seconds, 60);
        if ($m < 60) return $m . 'm';
        $h = intdiv($m, 60);
        $r = $m % 60;
        return $r > 0 ? $h . 'h ' . $r . 'm' : $h . 'h';
    }

    /* ===================================================================== */
    /*  SPENDING                                                              */
    /* ===================================================================== */

    /**
     * Spend verified listening minutes. Called from inside
     * ListeningService::claim()'s
     * transaction, so the check and the decrement cannot come apart.
     */
    public static function spend(PDO $db, int $uid, int $cost = 1): void
    {
        if ($cost < 1) throw new InvalidArgumentException('Energy cost must be positive.');
        $row = self::settle($db, $uid, true);
        if ((int) $row['energy'] < $cost) throw new DomainException('NO_ENERGY');
        if ((int) $row['energy'] >= self::max()) {
            $db->prepare('UPDATE hf_energy SET energy = ?, last_regen_at = NOW() WHERE user_id = ?')->execute([self::max(), $uid]);
        }
        $db->prepare('UPDATE hf_energy SET energy = energy - ? WHERE user_id = ? AND energy >= ?')
           ->execute([$cost, $uid, $cost]);
    }

    /* ===================================================================== */
    /*  ONE CHARGE PER TRACK PLAY                                             */
    /* ===================================================================== */

    /**
     * The `energy_charged` marker on hf_listen_cycles.
     *
     * The charge has two possible moments — the sixtieth verified second, and
     * the claim — so "have we already charged for this play?" has to be a fact
     * the SERVER owns, not a flag in a session the player controls. One column
     * on the cycle row is that fact, and the conditional UPDATE below is what
     * makes it a lock rather than a note.
     */
    public static function ensureCycleSchema(PDO $db): void
    {
        static $done = false;
        if ($done) return;
        // DDL implicit-commits in MySQL, which would silently commit a caller's
        // half-finished transaction. Never inside one; never latched unless the
        // work actually ran, so a skipped call retries on the next request.
        if ($db->inTransaction()) return;
        try {
            $cols = $db->query('SHOW COLUMNS FROM hf_listen_cycles')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if (!in_array('energy_charged', $cols, true)) {
                $db->exec('ALTER TABLE hf_listen_cycles ADD COLUMN energy_charged TINYINT(1) NOT NULL DEFAULT 0 AFTER status');
            }
            if (!in_array('rush_multiplier', $cols, true)) {
                $db->exec('ALTER TABLE hf_listen_cycles ADD COLUMN rush_multiplier DECIMAL(4,2) NOT NULL DEFAULT 1.00 AFTER boost_bonus');
            }
            $done = true;
        } catch (Throwable $e) {
            error_log('Energy cycle schema: ' . $e->getMessage());
        }
    }

    /**
     * Charge one listening minute for this track play, exactly once.
     *
     * Returns TRUE when the charge landed on this call and FALSE when an
     * earlier call already paid for the same play — so the heartbeat can charge
     * at sixty seconds and the claim can call the same function a moment later
     * without the listener paying twice.
     *
     * Throws NO_ENERGY when the pool is empty AND this play has not been paid
     * for yet. The claim path surfaces that to the listener; the heartbeat path
     * swallows it, because a pool that refills in two hours should not end a
     * song that is already playing.
     *
     * The marker is claimed with a conditional UPDATE, so two tabs racing the
     * same cycle produce one charge: the loser changes zero rows.
     */
    public static function chargeForCycle(PDO $db, int $uid, string $cycleUuid, int $cost = 1): bool
    {
        if ($cycleUuid === '') throw new InvalidArgumentException('A cycle id is required.');
        $owns = !$db->inTransaction();
        if ($owns) $db->beginTransaction();
        try {
            $claim = $db->prepare('UPDATE hf_listen_cycles SET energy_charged = 1
                                    WHERE cycle_uuid = ? AND user_id = ? AND energy_charged = 0');
            $claim->execute([$cycleUuid, $uid]);
            if ($claim->rowCount() < 1) {
                // Already paid for — or the row is gone, which the caller's own
                // status check handles. Either way nothing more is owed.
                if ($owns) $db->commit();
                return false;
            }
            self::spend($db, $uid, $cost);
            if ($owns) $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($owns && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /* ===================================================================== */
    /*  TOPPING UP WITH AN AD                                                 */
    /* ===================================================================== */

    /**
     * Add one listening minute after a verified, optional rewarded ad.
     *
     * The caller must have cleared AdGateService first. The daily limit and
     * available capacity are checked again here under a row lock.
     */
    public static function topUp(array $user): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if (!hfHasDatabase()) {
            $max = self::max();
            $now = (int) ($_SESSION['hf_demo']['energy'] ?? $max);
            $_SESSION['hf_demo']['energy'] = min($max, $now + self::adReward());
            return ['added' => min(self::adReward(), $max - $now)] + ['state' => self::state($user)];
        }
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');

        $db = getHearnifyDB();
        $db->beginTransaction();
        try {
            $row = self::settle($db, $uid, true);
            $max = self::max();
            $energy = (int) $row['energy'];
            if ($energy >= $max) throw new DomainException('ENERGY_FULL');

            $lastAd = $row['last_ad_at'] ? strtotime((string) $row['last_ad_at']) : null;
            if ($lastAd !== null && $lastAd + self::adCooldown() * 60 > time()) {
                throw new DomainException('ENERGY_COOLDOWN');
            }
            $adsToday = ((string) ($row['ads_date'] ?? '')) === date('Y-m-d') ? (int) $row['ads_today'] : 0;
            if ($adsToday >= self::adDailyMax()) throw new DomainException('ENERGY_AD_LIMIT');

            // Never above the maximum — a top-up near the cap adds only the room
            // that is actually there.
            $added = min(self::adReward(), $max - $energy);
            $db->prepare('UPDATE hf_energy
                             SET energy = LEAST(?, energy + ?),
                                 last_ad_at = NOW(),
                                 ads_today = ?, ads_date = CURDATE()
                           WHERE user_id = ?')
               ->execute([$max, $added, $adsToday + 1, $uid]);
            $db->commit();

            return ['added' => $added, 'state' => self::state($user)];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}

<?php
declare(strict_types=1);

/**
 * STREAK AS A CURRENCY.
 *
 * Hearnify already had a streak: hf_streaks.current_days / hf_users.login_streak,
 * a consecutive-day COUNTER that the daily check-in advances and a missed day
 * resets. That counter is untouched here — badges, the rank tier and the grace
 * rule all still read it.
 *
 * What this adds is a second, separate thing that happens to be earned by the
 * same act: a streak BALANCE. A counter can only be looked at; a balance can be
 * spent. The balance is what pays for a queue jump on the Hearn Cash screen and
 * what converts into Hearn Cash, and keeping it apart from the day counter is
 * the whole point — spending five streak must not roll a 40-day streak back to
 * 35, and missing a Tuesday must not delete money.
 *
 * Three ways in:
 *   1. the daily check-in (one claim, one streak — the counter and the balance
 *      move together on that one act);
 *   2. the daily-mission invite ladder (5 invites = +1, then 20 = +2, rising);
 *   3. anything the operator wires to credit() later.
 *
 * Two ways out:
 *   1. queue jumps (QueueService spends exactly one per jump);
 *   2. the converter in the Hearn Cash modal (5 streak → ₱110, per region).
 *
 * And one eraser: ABSENCE. Come back inside the warning window and nothing
 * happens; stay away and the balance is zeroed. See absenceWarnDue() /
 * absenceResetDue() — a scheduler drives both, this class only does the work.
 *
 * Every credit and debit is idempotent through hf_streak_ledger.reference_id,
 * which is UNIQUE, so a double-tapped claim cannot pay twice even in a race.
 */
final class StreakService
{
    /** Private bot messages to one listener (owner, 2026-11-29: "only the reciept will on"): the TON payout receipts —
     *  paid, or could not be sent (HearnTonPayout) — and nothing else; no automatic streak warning. */
    private const RECEIPT_KINDS = ['tonpaid', 'tonreturn'];
    private const PRIVATE_WARNINGS = false;

    /** Swallowed DDL, same as EngagementService: a missing ALTER must not 500 a request. */
    private static function ddl(PDO $db, string $sql): void { try { $db->exec($sql); } catch (Throwable $e) {} }

    public static function ensureSchema(): void
    {
        static $done = false;
        if ($done || !hfHasDatabase()) return;
        $done = true;
        $db = getHearnifyDB();

        try {
            $q=$db->query("SELECT
              EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='hf_users' AND column_name='streak_balance')+
              EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='hf_streak_ledger')+
              EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='hf_streak_invite_ladder')+
              EXISTS(SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='hf_streak_absence')");
            if ((int)$q->fetchColumn() === 4) return;
        } catch (Throwable $e) { /* repair below */ }

        // The balance rides on hf_users so it is read in the same row as points
        // and cash — one SELECT for the whole wallet, not three.
        self::ddl($db, 'ALTER TABLE hf_users ADD COLUMN streak_balance INT NOT NULL DEFAULT 0');

        self::ddl($db, "CREATE TABLE IF NOT EXISTS hf_streak_ledger (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            direction ENUM('credit','debit') NOT NULL,
            amount INT NOT NULL DEFAULT 0,
            balance_after INT NOT NULL DEFAULT 0,
            event_type VARCHAR(40) NOT NULL DEFAULT '',
            reference_id VARCHAR(120) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_hfsl_ref (reference_id),
            KEY idx_hfsl_user (user_id, created_at)) ENGINE=InnoDB");

        // The invite ladder. One editable table, so a rung is a row the operator
        // changes rather than a literal somebody has to find in PHP.
        self::ddl($db, "CREATE TABLE IF NOT EXISTS hf_streak_invite_ladder (
            rung TINYINT UNSIGNED PRIMARY KEY,
            invites INT UNSIGNED NOT NULL DEFAULT 0,
            streak_reward INT UNSIGNED NOT NULL DEFAULT 0,
            beats INT UNSIGNED NOT NULL DEFAULT 30,
            active TINYINT(1) NOT NULL DEFAULT 1) ENGINE=InnoDB");
        self::ddl($db, "INSERT IGNORE INTO hf_streak_invite_ladder(rung,invites,streak_reward,beats) VALUES
            (1,5,1,30),(2,20,2,30),(3,50,3,30),(4,100,5,30),(5,200,8,30),
            (6,350,12,30),(7,500,18,30),(8,800,25,30),(9,1200,40,30),(10,2000,60,30)");

        // One row per listener, so the absence warning is sent once per spell
        // rather than every time the scheduler ticks.
        self::ddl($db, "CREATE TABLE IF NOT EXISTS hf_streak_absence (
            user_id BIGINT UNSIGNED PRIMARY KEY,
            warned_on DATE NULL DEFAULT NULL,
            reset_on DATE NULL DEFAULT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB");
    }

    /* ===================================================================== */
    /*  TUNABLES  (all dashboard-editable through hf_reward_settings)         */
    /* ===================================================================== */

    /** How many streak one conversion costs. */
    public static function convertCost(): int
    {
        // Hearn Cash v2 (owner, 2026-11-20): "5 streak = 100 Hearn Cash" — both numbers on the dashboard's Hearn Cash page.
        if (class_exists('HearnRunService')) return HearnRunService::settings()['streak_cost'];
        return max(1, (int) (hfSettings()['streak_convert_cost'] ?? 5));
    }

    /** What one conversion pays, in PESOS, before the per-region conversion. */
    public static function convertPhp(): float
    {
        if (class_exists('HearnRunService')) return round(HearnRunService::phpForHc((float) HearnRunService::settings()['streak_hc']), 4);
        return max(0.0, (float) (hfSettings()['streak_convert_php'] ?? 110));
    }

    /** Consecutive days absent before the warning DM goes out. */
    public static function absenceWarnDays(): int
    {
        return max(1, (int) (hfSettings()['streak_absence_warn_days'] ?? 3));
    }

    /**
     * Consecutive days absent before the BALANCE is zeroed.
     *
     * The operator wrote "absent for 3 to 5 days ... streak balance will reset",
     * which names a window rather than a single day. Read as: warn on day 3,
     * reset on day 5, so there are two full days to come back after the warning
     * lands. Both ends are settings because that reading is an assumption.
     */
    public static function absenceResetDays(): int
    {
        return max(self::absenceWarnDays() + 1, (int) (hfSettings()['streak_absence_reset_days'] ?? 5));
    }

    /* ===================================================================== */
    /*  BALANCE                                                               */
    /* ===================================================================== */

    public static function balance(int $uid): int
    {
        if ($uid <= 0) return 0;
        if (!hfHasDatabase()) return (int) ($_SESSION['hf_demo']['streak_balance'] ?? 0);
        self::ensureSchema();
        try {
            $q = getHearnifyDB()->prepare('SELECT streak_balance FROM hf_users WHERE id = ?');
            $q->execute([$uid]);
            return max(0, (int) ($q->fetchColumn() ?: 0));
        } catch (Throwable $e) { return 0; }
    }

    /**
     * Every streak this listener has ever been credited, spending included.
     *
     * The badge ladder hangs off this rather than the balance: a badge earned by
     * 300 days of checking in must not disappear because they spent five streak
     * jumping a queue.
     */
    public static function lifetimeEarned(int $uid): int
    {
        if ($uid <= 0) return 0;
        if (!hfHasDatabase()) return (int) ($_SESSION['hf_demo']['streak_lifetime'] ?? 0);
        self::ensureSchema();
        try {
            $q = getHearnifyDB()->prepare("SELECT COALESCE(SUM(amount),0) FROM hf_streak_ledger WHERE user_id = ? AND direction = 'credit'");
            $q->execute([$uid]);
            return max(0, (int) $q->fetchColumn());
        } catch (Throwable $e) { return 0; }
    }

    /**
     * Add streak, idempotent by reference.
     *
     * Opens its own transaction, so callers that already hold one must use
     * creditIn() instead — a nested beginTransaction() on PDO is not a
     * savepoint, it throws, and it would take the caller's work down with it.
     */
    public static function credit(int $uid, int $amount, string $event, string $reference): int
    {
        if ($uid <= 0 || $amount <= 0) return self::balance($uid);
        if (!hfHasDatabase()) {
            $seen = (array) ($_SESSION['hf_demo_streak_refs'] ?? []);
            if (isset($seen[$reference])) throw new DomainException('REWARD_ALREADY_CLAIMED');
            $seen[$reference] = true; $_SESSION['hf_demo_streak_refs'] = $seen;
            return $_SESSION['hf_demo']['streak_balance'] = self::balance($uid) + $amount;
        }
        self::ensureSchema();
        $db = getHearnifyDB();
        $db->beginTransaction();
        try {
            $out = self::creditIn($db, $uid, $amount, $event, $reference);
            $db->commit();
            return $out;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if (str_contains($e->getMessage(), 'Duplicate')) throw new DomainException('REWARD_ALREADY_CLAIMED');
            throw $e;
        }
    }

    /** Add streak inside a transaction the caller already owns. */
    public static function creditIn(PDO $db, int $uid, int $amount, string $event, string $reference): int
    {
        if ($uid <= 0 || $amount <= 0) return 0;
        $db->prepare('UPDATE hf_users SET streak_balance = streak_balance + ? WHERE id = ?')->execute([$amount, $uid]);
        $after = (int) $db->query('SELECT streak_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
        // The UNIQUE reference is the guard, not the SELECT above it: two tabs
        // can both read the same balance, only one can write this row.
        $db->prepare("INSERT INTO hf_streak_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
                      VALUES(?,'credit',?,?,?,?,NOW())")->execute([$uid, $amount, $after, $event, $reference]);
        $_SESSION['hf_user']['streak_balance'] = $after;
        return $after;
    }

    /**
     * Spend streak inside a transaction the caller already owns.
     *
     * The balance is decremented with `streak_balance >= ?` in the WHERE, and
     * rowCount() decides — so two concurrent jumps cannot both spend the last
     * streak, which a read-then-write could.
     */
    public static function spendIn(PDO $db, int $uid, int $amount, string $event, string $reference): int
    {
        if ($uid <= 0 || $amount <= 0) throw new DomainException('STREAK_INVALID');
        $cut = $db->prepare('UPDATE hf_users SET streak_balance = streak_balance - ? WHERE id = ? AND streak_balance >= ?');
        $cut->execute([$amount, $uid, $amount]);
        if ($cut->rowCount() < 1) throw new DomainException('NOT_ENOUGH_STREAK');
        $after = (int) $db->query('SELECT streak_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
        $db->prepare("INSERT INTO hf_streak_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
                      VALUES(?,'debit',?,?,?,?,NOW())")->execute([$uid, $amount, $after, $event, $reference]);
        $_SESSION['hf_user']['streak_balance'] = $after;
        return $after;
    }

    /* ===================================================================== */
    /*  THE CONVERTER  (the clickable row under the Hearn Cash balance)       */
    /* ===================================================================== */

    /**
     * What one tap of the converter costs and pays, already formatted.
     *
     * The peso figure is authored once, here, and converted per region exactly
     * like a withdrawal tier — so ₱110 on the PH server is the same real offer
     * as the dollar figure a US listener sees, and the client never does money
     * maths of its own.
     */
    public static function converter(array $user): array
    {
        $uid  = (int) ($user['id'] ?? 0);
        $cost = self::convertCost();
        $php  = self::convertPhp();
        $loc  = hfLocalePayload($user);
        $currency = (string) ($loc['currency'] ?? 'PHP');
        $local = function_exists('waizConvertFromPhp') ? (float) waizConvertFromPhp($php, $currency, 'payout') : $php;
        $held  = self::balance($uid);
        // Hearn Cash v2: the offer reads in Hearn Cash, never as a rounded peso / dollar figure.
        $hcLabel = class_exists('HearnRunService') ? waizCashFormat(HearnRunService::hcForPhp($php), 0) . ' Hearn Cash' : '';
        return [
            'cost'      => $cost,
            'php'       => $php,
            'hc'        => class_exists('HearnRunService') ? round(HearnRunService::hcForPhp($php), 2) : null,
            'amount'    => round($local, 2),
            'label'     => $hcLabel !== '' ? $hcLabel : HearnCashService::money(round($local, 2), $currency),
            'balance'   => $held,
            'available' => $held >= $cost && $php > 0,
            'times'     => $cost > 0 ? intdiv($held, $cost) : 0,
        ];
    }

    /** Spend `convertCost()` streak, credit `convertPhp()` pesos of Hearn Cash. */
    public static function convert(array $user): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        self::ensureSchema();

        $cost = self::convertCost();
        $php  = self::convertPhp();
        if ($php <= 0) throw new DomainException('CONVERT_UNAVAILABLE');

        $db = getHearnifyDB();
        $db->beginTransaction();
        try {
            $ref = 'streak-convert-' . $uid . '-' . bin2hex(random_bytes(8));
            self::spendIn($db, $uid, $cost, 'streak_convert', $ref);

            /*
             * The converter pays the flat authored amount. The offer on the
             * button reads "5 = ₱110", and a printed price is a promise.
             */
            $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$php, $uid]);
            $after = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
            $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
                          VALUES(?,'credit',?,?,'streak_convert',?,NOW())")->execute([$uid, $php, $after, $ref]);
            $db->commit();
            $_SESSION['hf_user']['cash_balance'] = $after;
            return ['spent' => $cost, 'cash_php' => $php, 'converter' => self::converter($user)];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /* ===================================================================== */
    /*  THE DAILY-MISSION INVITE LADDER                                       */
    /* ===================================================================== */

    /** The ladder, from the editable table, falling back to the seeded rungs. */
    public static function ladder(): array
    {
        if (hfHasDatabase()) {
            self::ensureSchema();
            try {
                $rows = getHearnifyDB()->query('SELECT rung,invites,streak_reward,beats FROM hf_streak_invite_ladder WHERE active=1 ORDER BY invites, rung')->fetchAll(PDO::FETCH_ASSOC);
                if ($rows) return array_map(static fn(array $r): array => [
                    'rung' => (int) $r['rung'], 'invites' => (int) $r['invites'],
                    'streak' => (int) $r['streak_reward'], 'beats' => (int) $r['beats'],
                ], $rows);
            } catch (Throwable $e) {}
        }
        return [
            ['rung'=>1,'invites'=>5,'streak'=>1,'beats'=>30],
            ['rung'=>2,'invites'=>20,'streak'=>2,'beats'=>30],
            ['rung'=>3,'invites'=>50,'streak'=>3,'beats'=>30],
            ['rung'=>4,'invites'=>100,'streak'=>5,'beats'=>30],
            ['rung'=>5,'invites'=>200,'streak'=>8,'beats'=>30],
            ['rung'=>6,'invites'=>350,'streak'=>12,'beats'=>30],
            ['rung'=>7,'invites'=>500,'streak'=>18,'beats'=>30],
            ['rung'=>8,'invites'=>800,'streak'=>25,'beats'=>30],
            ['rung'=>9,'invites'=>1200,'streak'=>40,'beats'=>30],
            ['rung'=>10,'invites'=>2000,'streak'=>60,'beats'=>30],
        ];
    }

    public static function rungRef(int $uid, int $rung): string { return 'streak-invite-rung-' . $uid . '-' . $rung; }

    /** Every rung this listener has already banked, as a lookup set. */
    private static function claimedRungs(int $uid): array
    {
        if (!hfHasDatabase()) return (array) ($_SESSION['hf_demo_streak_refs'] ?? []);
        self::ensureSchema();
        try {
            $q = getHearnifyDB()->prepare('SELECT reference_id, created_at FROM hf_streak_ledger WHERE user_id = ? AND reference_id LIKE ?');
            $q->execute([$uid, 'streak-invite-rung-' . $uid . '-%']);
            $out = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $out[(string) $r['reference_id']] = (string) $r['created_at'];
            return $out;
        } catch (Throwable $e) { return []; }
    }

    /**
     * Lifetime invited friends. The ladder counts QUALIFIED referrals — a friend
     * who has actually listened — because a rung that pays for a signup is a
     * rung that pays for a throwaway account.
     */
    public static function inviteCount(int $uid): int
    {
        if ($uid <= 0) return 0;
        if (!hfHasDatabase()) return (int) ($_SESSION['hf_demo']['beat_invites_total'] ?? 0);
        try {
            $q = getHearnifyDB()->prepare('SELECT COUNT(*) FROM hf_referrals WHERE inviter_user_id = ? AND qualified_at IS NOT NULL');
            $q->execute([$uid]);
            return (int) $q->fetchColumn();
        } catch (Throwable $e) { return 0; }
    }

    /**
     * The one live rung: the lowest one not yet claimed. The task re-arms after
     * every claim and shows the NEXT target, which is what makes "5 invites"
     * become "20 invites" on the same card instead of a list of ten rows.
     */
    public static function inviteRungState(array $user): array
    {
        $uid     = (int) ($user['id'] ?? 0);
        $have    = self::inviteCount($uid);
        $claimed = self::claimedRungs($uid);
        $today   = date('Y-m-d');
        $claimedToday = 0; $banked = 0;

        $live = null;
        foreach (self::ladder() as $step) {
            $ref = self::rungRef($uid, (int) $step['rung']);
            if (isset($claimed[$ref])) {
                $banked++;
                if (str_starts_with((string) $claimed[$ref], $today)) $claimedToday++;
                continue;
            }
            if ($live === null) $live = $step;
        }
        $beats = (int) ($live['beats'] ?? 30);

        return [
            'invites'       => $have,
            'rung'          => (int) ($live['rung'] ?? 0),
            'target'        => (int) ($live['invites'] ?? 0),
            'streak_reward' => (int) ($live['streak'] ?? 0),
            'beats'         => $beats,
            'claimable'     => $live !== null && $have >= (int) $live['invites'],
            'complete'      => $live === null,
            'rungs_claimed' => $banked,
            // Beats already banked today from this task — the daily ring adds
            // `beats` per claim, so a listener who clears two rungs in one day
            // gets sixty.
            'beats_today'   => $claimedToday * $beats,
            'percent'       => $live === null ? 100 : min(100, (int) floor($have / max(1, (int) $live['invites']) * 100)),
        ];
    }

    /** Claim the live rung: streak in, beats on the day's ring. */
    public static function claimInviteRung(array $user): array
    {
        $uid   = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');
        $state = self::inviteRungState($user);
        if ($state['complete'])    throw new DomainException('REWARD_ALREADY_CLAIMED');
        if (!$state['claimable'])  throw new DomainException('REWARD_NOT_READY');

        self::credit($uid, (int) $state['streak_reward'], 'streak_invite_rung', self::rungRef($uid, (int) $state['rung']));
        return [
            'rung'            => (int) $state['rung'],
            'streak_awarded'  => (int) $state['streak_reward'],
            'beats_awarded'   => (int) $state['beats'],
            'balance'         => self::balance($uid),
            'next'            => self::inviteRungState($user),
        ];
    }

    /* ===================================================================== */
    /*  ABSENCE                                                               */
    /* ===================================================================== */

    /**
     * Warn everyone who has been away long enough, once per absence spell.
     *
     * A scheduler calls this; nothing in a request path does. Returns the number
     * of warnings queued so the caller can log it.
     */
    public static function absenceWarnDue(int $limit = 200): int
    {
        // Off since 2026-11-29 — owner: "please minimal only auto update for subscriber because it frustrate the users by
        // the auto update individually … only the reciept will on". The balance still resets on the reset day
        // (absenceResetDue); the app shows the countdown itself.
        if (!self::PRIVATE_WARNINGS) return 0;
        if (!hfHasDatabase()) return 0;
        self::ensureSchema();
        $warn  = self::absenceWarnDays();
        $reset = self::absenceResetDays();
        $sent  = 0;
        try {
            $db = getHearnifyDB();
            $q = $db->prepare('SELECT u.id, u.telegram_id, u.first_name, u.username, u.streak_balance,
                                      DATEDIFF(CURDATE(), DATE(u.last_seen_at)) AS away
                                 FROM hf_users u
                            LEFT JOIN hf_streak_absence a ON a.user_id = u.id
                                WHERE u.streak_balance > 0
                                  AND u.telegram_id > 0
                                  AND u.last_seen_at IS NOT NULL
                                  AND DATEDIFF(CURDATE(), DATE(u.last_seen_at)) >= ?
                                  AND DATEDIFF(CURDATE(), DATE(u.last_seen_at)) < ?
                                  AND (a.warned_on IS NULL OR a.warned_on < DATE_SUB(CURDATE(), INTERVAL ? DAY))
                                ORDER BY u.id LIMIT ' . max(1, min(1000, $limit)));
            $q->execute([$warn, $reset, $reset]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $days = max(0, $reset - (int) $row['away']);
                $name = trim((string) ($row['first_name'] ?: $row['username'] ?: 'Listener'));
                $text = '🔥 <b>' . hfEscape($name) . ", your streak is about to reset</b>\n\n"
                      . 'You have ' . (int) $row['streak_balance'] . ' streak saved and you have been away for '
                      . (int) $row['away'] . ' days. Open Hearnify within ' . $days . ' day'
                      . ($days === 1 ? '' : 's') . " and you keep all of it.\n\nCheck in today to keep your streak.";
                if (self::queueDirectMessage((int) $row['telegram_id'], (int) $row['id'], 'streakwarn', $text)) $sent++;
                $db->prepare('INSERT INTO hf_streak_absence(user_id,warned_on) VALUES(?,CURDATE())
                              ON DUPLICATE KEY UPDATE warned_on=CURDATE()')->execute([(int) $row['id']]);
            }
        } catch (Throwable $e) { error_log('Streak absence warn: ' . $e->getMessage()); }
        return $sent;
    }

    /**
     * Zero the BALANCE of everyone past the reset threshold.
     *
     * Only the balance. hf_streaks.current_days keeps its own rule (the grace
     * window in EngagementService::claimCheckin) — two different things that
     * happen to share a word, and merging them here would silently change the
     * badge ladder as well.
     */
    public static function absenceResetDue(int $limit = 500): int
    {
        if (!hfHasDatabase()) return 0;
        self::ensureSchema();
        $reset = self::absenceResetDays();
        $done  = 0;
        try {
            $db = getHearnifyDB();
            $q = $db->prepare('SELECT id, streak_balance FROM hf_users
                                WHERE streak_balance > 0 AND last_seen_at IS NOT NULL
                                  AND DATEDIFF(CURDATE(), DATE(last_seen_at)) >= ?
                                ORDER BY id LIMIT ' . max(1, min(2000, $limit)));
            $q->execute([$reset]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $uid = (int) $row['id'];
                $db->beginTransaction();
                try {
                    self::spendIn($db, $uid, (int) $row['streak_balance'], 'streak_absence_reset',
                        'streak-absence-' . $uid . '-' . date('Ymd'));
                    $db->prepare('INSERT INTO hf_streak_absence(user_id,reset_on) VALUES(?,CURDATE())
                                  ON DUPLICATE KEY UPDATE reset_on=CURDATE()')->execute([$uid]);
                    $db->commit();
                    $done++;
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                }
            }
        } catch (Throwable $e) { error_log('Streak absence reset: ' . $e->getMessage()); }
        return $done;
    }

    /**
     * Put one message on the existing per-user Telegram queue, tagged for the
     * HEARNIFY bot. Never a broadcast and never another app's bot.
     *
     * The queue table lives in the MAIN database (waiz_telegram_user_notifications)
     * because that is where the worker runs. Its uniqueness key is
     * (event_key, user_id) and its user_id column means a LEARNIFY user — so the
     * event_key is namespaced with "hf" and the Hearnify user id, which makes a
     * collision with a Learnify row of the same numeric id impossible.
     */
    /** A one-off Hearnify bot message to one listener. Since 2026-11-29 only payment receipts go (RECEIPT_KINDS): the
     *  "reached the front of the line / now in payout review" notices stay in the app (owner: "update only users when
     *  its user redeem request approve or not like only the reciept will on"). */
    public static function notify(int $telegramId, int $uid, string $kind, string $text): bool
    {
        if (!in_array($kind, self::RECEIPT_KINDS, true)) return false;
        return self::queueDirectMessage($telegramId, $uid, $kind, $text);
    }

    private static function queueDirectMessage(int $telegramId, int $uid, string $kind, string $text): bool
    {
        if ($telegramId <= 0) return false;
        $shared = dirname(__DIR__, 2) . '/shared/app-dbs.php';
        if (!is_file($shared)) return false;
        require_once $shared;
        if (!function_exists('waizMainPdo')) return false;
        try {
            $main = waizMainPdo();
            if (!$main instanceof PDO) return false;
            $event = 'hf_' . $kind . '_' . $uid . '_' . date('Ymd');
            $st = $main->prepare("INSERT IGNORE INTO waiz_telegram_user_notifications
                    (event_key,user_id,telegram_id,message,bot,status,created_at,updated_at)
                 VALUES (?,?,?,?, 'hearnify', 'pending', NOW(), NOW())");
            $st->execute([$event, $uid, $telegramId, $text]);
            return $st->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('Streak warn queue: ' . $e->getMessage());
            return false;
        }
    }
}

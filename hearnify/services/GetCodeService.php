<?php
declare(strict_types=1);

/**
 * GET CODE — "Sound Code", Hearnify's own funnel.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  WHY IT IS NOT LEARNIFY'S
 * ─────────────────────────────────────────────────────────────────────────────
 * Learnify's Get Code sends a player out through a link shortener N times and
 * counts the returns. That works there because Learnify has nothing else the
 * player is already doing — the funnel IS the activity. Hearnify has music
 * playing the whole time, and bolting a shortener carousel onto a listening app
 * asks somebody to stop listening in order to earn. It also earns nothing for
 * us that a rewarded ad does not earn better.
 *
 * So the Hearnify code is ASSEMBLED OUT OF LISTENING. A code is cut into
 * fragments. Each fragment is buried in one track, and it surfaces only when
 * that track has been genuinely listened to. No
 * two fragments can come from the same track, so a code is always a small
 * listening SESSION rather than one song on repeat. Collect every fragment and
 * the code assembles itself and pays.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  WHAT COUNTS AS A LISTEN
 * ─────────────────────────────────────────────────────────────────────────────
 * The same verified-listening signal the rest of the app pays on:
 * hf_listen_cycles rows that reached 'ready' or 'claimed', joined to the
 * session that recorded which track it was. Nothing here trusts a client timer
 * — this service never sees one. It asks the database which tracks this player
 * has actually finished since the run opened, and a track already spent on an
 * earlier fragment is not offered again.
 *
 * That also means Get Code costs the operator nothing extra: the listening was
 * already happening and it was already metered. The operator can also require
 * one rewarded ad per reveal, using the shared server-issued claim gate.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 *  WHAT THE OPERATOR CONTROLS
 * ─────────────────────────────────────────────────────────────────────────────
 * Every number: how many fragments, what the finished code pays in points and
 * in pesos, how long a run may stay open, how long to wait between codes, and
 * how many codes a day. All in hf_reward_settings through hfSettings(), so the
 * dashboard edits them where it edits everything else.
 */
// A claimed code can pay spendable streak, so this file owns that dependency
// rather than relying on bootstrap's ordering — a test or a cron that loads
// only this service must still be able to pay one.
require_once __DIR__ . '/StreakService.php';

final class GetCodeService
{
    /** No I, O, 0 or 1 — a code is read off a screen and typed by a person. */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /* ===================================================================== */
    /*  SETTINGS                                                              */
    /* ===================================================================== */

    /** Every dial, clamped. One reader so nothing downstream re-derives them. */
    public static function config(): array
    {
        $s = hfSettings();
        return [
            'enabled'          => (int) ($s['getcode_enabled'] ?? 1) === 1,
            'fragments'        => max(2, min(8, (int) ($s['getcode_fragments'] ?? 4))),
            'fragment_length'  => max(2, min(6, (int) ($s['getcode_fragment_length'] ?? 3))),
            'reward_points'    => max(0, min(5000000, (int) ($s['getcode_reward_points'] ?? 50))),
            'reward_php'       => max(0.0, min(5000.0, (float) ($s['getcode_reward_php'] ?? 0))),
            // A finished code may award streak only when explicitly configured.
            'reward_streak'    => max(0, min(100, (int) ($s['getcode_reward_streak'] ?? 0))),
            'expiry_minutes'   => max(10, min(1440, (int) ($s['getcode_expiry_minutes'] ?? 180))),
            'cooldown_minutes' => max(0, min(1440, (int) ($s['getcode_cooldown_minutes'] ?? 60))),
            'daily_limit'      => max(1, min(50, (int) ($s['getcode_daily_limit'] ?? 3))),
            // The operator can turn this slot off for Get Code alone.
            'require_ad'       => (int) ($s['getcode_require_ad'] ?? 1) === 1,
        ];
    }

    /* ===================================================================== */
    /*  SCHEMA                                                                */
    /* ===================================================================== */

    public static function ensureSchema(PDO $db): void
    {
        static $done = false;
        if ($done) return;
        // DDL implicit-commits; never inside a caller's transaction, and never
        // latched unless it actually ran.
        if ($db->inTransaction()) return;
        try {
            $ready = (int) $db->query("SELECT
                (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('hf_code_runs','hf_code_fragments'))=2
                AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hf_code_runs' AND COLUMN_NAME IN ('available_cycle_after','reward_streak'))=2")->fetchColumn();
            if ($ready === 1) { $done = true; return; }
            $db->exec("CREATE TABLE IF NOT EXISTS hf_code_runs (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                run_uuid CHAR(32) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                code_value VARCHAR(64) NOT NULL DEFAULT '',
                fragments_total TINYINT UNSIGNED NOT NULL DEFAULT 4,
                fragments_done TINYINT UNSIGNED NOT NULL DEFAULT 0,
                reward_points INT UNSIGNED NOT NULL DEFAULT 0,
                reward_php DECIMAL(10,2) NOT NULL DEFAULT 0,
                reward_streak INT UNSIGNED NOT NULL DEFAULT 0,
                available_cycle_after BIGINT UNSIGNED NOT NULL DEFAULT 0,
                status ENUM('open','ready','claimed','expired') NOT NULL DEFAULT 'open',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NULL DEFAULT NULL,
                claimed_at DATETIME NULL DEFAULT NULL,
                UNIQUE KEY uq_hfcr_uuid (run_uuid),
                KEY idx_hfcr_user (user_id, status, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $columns = $db->query('SHOW COLUMNS FROM hf_code_runs')->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if (!in_array('available_cycle_after', $columns, true)) {
                $db->exec('ALTER TABLE hf_code_runs ADD COLUMN available_cycle_after BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER reward_php');
            }
            if (!in_array('reward_streak', $columns, true)) {
                $db->exec('ALTER TABLE hf_code_runs ADD COLUMN reward_streak INT UNSIGNED NOT NULL DEFAULT 0 AFTER reward_php');
            }
            $db->exec("CREATE TABLE IF NOT EXISTS hf_code_fragments (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                run_id BIGINT UNSIGNED NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                position TINYINT UNSIGNED NOT NULL,
                fragment VARCHAR(16) NOT NULL DEFAULT '',
                provider VARCHAR(30) NOT NULL DEFAULT '',
                track_id VARCHAR(191) NOT NULL DEFAULT '',
                cycle_uuid CHAR(32) NOT NULL DEFAULT '',
                revealed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_hfcf_slot (run_id, position),
                /* One fragment per track: this is what makes a code a listening
                   session instead of one song played four times. */
                UNIQUE KEY uq_hfcf_track (run_id, track_id),
                KEY idx_hfcf_user (user_id, revealed_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $done = true;
        } catch (Throwable $e) {
            error_log('Get Code schema: ' . $e->getMessage());
        }
    }

    /* ===================================================================== */
    /*  READING                                                               */
    /* ===================================================================== */

    /** The whole screen, in one call. Never throws — this feeds the home card. */
    public static function state(array $user): array
    {
        $cfg = self::config();
        $uid = (int) ($user['id'] ?? 0);
        $base = [
            'enabled'      => $cfg['enabled'],
            'fragments'    => $cfg['fragments'],
            'reward'       => self::rewardPayload($user, $cfg),
            'run'          => null,
            'next_track'   => null,
            'eligible'     => 0,
            'cooldown'     => 0,
            'daily_used'   => 0,
            'daily_limit'  => $cfg['daily_limit'],
            'can_start'    => false,
            'listen_seconds' => (int) (hfSettings()['listen_cycle_seconds'] ?? 60),
        ];
        if (!$cfg['enabled'] || $uid <= 0 || !hfHasDatabase()) return $base;

        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            self::expireStale($db, $uid);

            $run = self::openRun($db, $uid);
            $base['daily_used'] = self::claimedToday($db, $uid);
            $base['cooldown'] = self::cooldownRemaining($db, $uid, $cfg);
            if ($run) {
                $base['run'] = self::runPayload($db, $run, $cfg);
                $base['eligible'] = count(self::eligibleCycles(
                    $db,
                    $uid,
                    (int) $run['id'],
                    (string) $run['created_at'],
                    (int) ($run['available_cycle_after'] ?? 0)
                ));
            }
            $base['can_start'] = $run === null
                && $base['cooldown'] === 0
                && $base['daily_used'] < $cfg['daily_limit'];
            return $base;
        } catch (Throwable $e) {
            error_log('Get Code state: ' . $e->getMessage());
            return $base;
        }
    }

    /**
     * Fragments this listener can reveal right now (0 without an open run).
     * Cheap enough for the heartbeat and the notification dots, which is how a
     * finished song now tells the listener their Sound Key moved.
     */
    public static function pendingFragments(int $uid): int
    {
        if ($uid <= 0 || !hfHasDatabase() || !self::config()['enabled']) return 0;
        try {
            $db = getHearnifyDB();
            $run = self::openRun($db, $uid);
            if (!$run || (string) $run['status'] !== 'open') return 0;
            $left = max(0, (int) $run['fragments_total'] - (int) $run['fragments_done']);
            if ($left === 0) return 0;
            return min($left, count(self::eligibleCycles($db, $uid, (int) $run['id'], (string) $run['created_at'], (int) ($run['available_cycle_after'] ?? 0))));
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** Points and, when the operator set one, real money in the player's currency. */
    private static function rewardPayload(array $user, array $cfg): array
    {
        $out = ['points' => $cfg['reward_points'], 'php' => $cfg['reward_php'],
                // Spendable streak is part of the prize, so it belongs on the
                // card next to the coin and the cash rather than being a
                // surprise at the end of a four-song run.
                'streak' => $cfg['reward_streak'],
                'amount' => 0.0, 'amount_label' => '', 'currency' => 'PHP'];
        if ($cfg['reward_php'] <= 0) return $out;
        // Hearn Cash v2 (owner, 2026-11-20): a Get Code cash prize is running minutes, never pesos.
        if (class_exists('HearnRunService') && HearnRunService::on()) {
            $m = HearnRunService::minutesFor('other');
            return ['php' => 0.0, 'hc_minutes' => $m, 'amount_label' => $m > 0 ? '+' . $m . ' min Hearn Cash' : ''] + $out;
        }
        hfLocaleEngine();
        $locale = hfLocalePayload($user);
        $out['currency'] = (string) $locale['currency'];
        $amount = function_exists('waizConvertFromPhp')
            ? (float) waizConvertFromPhp($cfg['reward_php'], $out['currency'], 'payout')
            : $cfg['reward_php'];
        $out['amount'] = $amount;
        $out['amount_label'] = function_exists('waizFormatMoney')
            ? (string) waizFormatMoney($amount, $out['currency'])
            : number_format($amount, 2);
        return $out;
    }

    private static function openRun(PDO $db, int $uid): ?array
    {
        $st = $db->prepare("SELECT * FROM hf_code_runs
                             WHERE user_id = ? AND status IN ('open','ready')
                             ORDER BY id DESC LIMIT 1");
        $st->execute([$uid]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * What the client renders.
     *
     * `code` is only ever present once the run is complete. Sending the full
     * value with the first fragment would make every later fragment theatre.
     */
    private static function runPayload(PDO $db, array $run, array $cfg): array
    {
        $st = $db->prepare('SELECT position, fragment, provider, track_id, revealed_at
                              FROM hf_code_fragments WHERE run_id = ? ORDER BY position ASC');
        $st->execute([(int) $run['id']]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $total = max(1, (int) $run['fragments_total']);
        $slots = [];
        for ($i = 1; $i <= $total; $i++) {
            $row = null;
            foreach ($rows as $candidate) {
                if ((int) $candidate['position'] === $i) { $row = $candidate; break; }
            }
            $slots[] = [
                'position' => $i,
                'revealed' => $row !== null,
                'fragment' => $row !== null ? (string) $row['fragment'] : '',
                'track_id' => $row !== null ? (string) $row['track_id'] : '',
            ];
        }
        $done = count($rows);
        $ready = $done >= $total;
        $expires = strtotime((string) ($run['expires_at'] ?? '')) ?: 0;
        return [
            'id'         => (string) $run['run_uuid'],
            'status'     => $ready ? 'ready' : 'open',
            'total'      => $total,
            'done'       => $done,
            'percent'    => (int) floor($done / $total * 100),
            'slots'      => $slots,
            'code'       => $ready ? (string) $run['code_value'] : '',
            'expires_at' => $expires,
            'expires_in' => $expires > 0 ? max(0, $expires - time()) : 0,
            'reward_points' => (int) $run['reward_points'],
            'reward_streak' => (int) ($run['reward_streak'] ?? 0),
            'ad_required'   => $cfg['require_ad'],
        ];
    }

    /**
     * Verified listens this run may still spend.
     *
     * A cycle counts when it reached 'ready' or 'claimed' after the run opened
     * and its track has not already produced a fragment for this run. The join
     * to hf_listen_sessions is where the track comes from — the cycle row only
     * knows how long it ran.
     */
    private static function eligibleCycles(PDO $db, int $uid, int $runId, string $since, int $afterCycleId = 0): array
    {
        $st = $db->prepare("SELECT c.cycle_uuid, s.provider, s.track_id
                              FROM hf_listen_cycles c
                              JOIN hf_listen_sessions s ON s.id = c.session_id
                             WHERE c.user_id = ?
                               AND c.status IN ('ready','claimed')
                               AND c.id > ?
                               AND COALESCE(c.claimed_at, c.ready_at) >= ?
                               AND s.track_id <> ''
                               AND s.track_id NOT IN (SELECT track_id FROM hf_code_fragments WHERE run_id = ?)
                               AND c.cycle_uuid NOT IN (SELECT cycle_uuid FROM hf_code_fragments WHERE run_id = ?)
                          ORDER BY COALESCE(c.claimed_at, c.ready_at) ASC");
        $st->execute([$uid, $afterCycleId, $since, $runId, $runId]);
        return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    private static function claimedToday(PDO $db, int $uid): int
    {
        $st = $db->prepare("SELECT COUNT(*) FROM hf_code_runs
                             WHERE user_id = ? AND status = 'claimed' AND claimed_at >= CURDATE()");
        $st->execute([$uid]);
        return (int) $st->fetchColumn();
    }

    private static function cooldownRemaining(PDO $db, int $uid, array $cfg): int
    {
        if ($cfg['cooldown_minutes'] <= 0) return 0;
        $st = $db->prepare("SELECT UNIX_TIMESTAMP(claimed_at) FROM hf_code_runs
                             WHERE user_id = ? AND status = 'claimed'
                             ORDER BY claimed_at DESC LIMIT 1");
        $st->execute([$uid]);
        $last = (int) $st->fetchColumn();
        if ($last <= 0) return 0;
        return max(0, ($last + $cfg['cooldown_minutes'] * 60) - time());
    }

    /** A run whose window closed is finished, not paused — say so before anything else. */
    private static function expireStale(PDO $db, int $uid): void
    {
        $db->prepare("UPDATE hf_code_runs SET status = 'expired'
                       WHERE user_id = ? AND status IN ('open','ready')
                         AND expires_at IS NOT NULL AND expires_at <= NOW()")
           ->execute([$uid]);
    }

    /* ===================================================================== */
    /*  WRITING                                                               */
    /* ===================================================================== */

    /** Open a run. The code is generated now and hidden until it is assembled. */
    public static function start(array $user): array
    {
        $cfg = self::config();
        if (!$cfg['enabled']) throw new DomainException('GETCODE_DISABLED');
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0 || !hfHasDatabase()) throw new DomainException('GETCODE_UNAVAILABLE');

        $db = getHearnifyDB();
        self::ensureSchema($db);
        self::expireStale($db, $uid);
        if (self::openRun($db, $uid) !== null) throw new DomainException('GETCODE_ALREADY_OPEN');
        if (self::claimedToday($db, $uid) >= $cfg['daily_limit']) throw new DomainException('GETCODE_DAILY_LIMIT');
        if (self::cooldownRemaining($db, $uid, $cfg) > 0) throw new DomainException('GETCODE_COOLDOWN');

        // Capture an ID watermark as part of opening the run. DATETIME columns
        // are only precise to one second on older installs, so timestamps alone
        // can make a cycle completed just before this request look new.
        $lastCycleId = (int) ($db->query('SELECT COALESCE(MAX(id),0) FROM hf_listen_cycles WHERE user_id = ' . $uid)->fetchColumn() ?: 0);
        $pieces = [];
        for ($i = 0; $i < $cfg['fragments']; $i++) $pieces[] = self::randomPiece($cfg['fragment_length']);
        $db->prepare('INSERT INTO hf_code_runs(run_uuid,user_id,code_value,fragments_total,fragments_done,
                                               reward_points,reward_php,reward_streak,available_cycle_after,status,created_at,expires_at)
                      VALUES(?,?,?,?,0,?,?,?,?,\'open\',NOW(),DATE_ADD(NOW(), INTERVAL ? MINUTE))')
           ->execute([bin2hex(random_bytes(16)), $uid, implode('-', $pieces), $cfg['fragments'],
                      $cfg['reward_points'], $cfg['reward_php'], $cfg['reward_streak'],
                      $lastCycleId, $cfg['expiry_minutes']]);
        return self::state($user);
    }

    /**
     * Surface the next fragment.
     *
     * What is checked here is the thing the client cannot fake: that a verified
     * listen on a track this run has not used yet actually exists. No ad is
     * required to reveal a fragment.
     */
    public static function reveal(array $user): array
    {
        $cfg = self::config();
        if (!$cfg['enabled']) throw new DomainException('GETCODE_DISABLED');
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0 || !hfHasDatabase()) throw new DomainException('GETCODE_UNAVAILABLE');

        $db = getHearnifyDB();
        self::ensureSchema($db);
        self::expireStale($db, $uid);

        $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT * FROM hf_code_runs
                                 WHERE user_id = ? AND status IN ('open','ready')
                                 ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $st->execute([$uid]);
            $run = $st->fetch(PDO::FETCH_ASSOC);
            if (!$run) throw new DomainException('GETCODE_NO_RUN');

            $total = max(1, (int) $run['fragments_total']);
            $done = (int) $db->query('SELECT COUNT(*) FROM hf_code_fragments WHERE run_id = ' . (int) $run['id'])->fetchColumn();
            if ($done >= $total) throw new DomainException('GETCODE_COMPLETE');

            $eligible = self::eligibleCycles(
                $db,
                $uid,
                (int) $run['id'],
                (string) $run['created_at'],
                (int) ($run['available_cycle_after'] ?? 0)
            );
            if (!$eligible) throw new DomainException('GETCODE_NEED_LISTEN');
            $cycle = $eligible[0];

            $pieces = explode('-', (string) $run['code_value']);
            $position = $done + 1;
            $fragment = (string) ($pieces[$position - 1] ?? self::randomPiece($cfg['fragment_length']));

            $db->prepare('INSERT INTO hf_code_fragments(run_id,user_id,position,fragment,provider,track_id,cycle_uuid,revealed_at)
                          VALUES(?,?,?,?,?,?,?,NOW())')
               ->execute([(int) $run['id'], $uid, $position, $fragment,
                          (string) $cycle['provider'], (string) $cycle['track_id'], (string) $cycle['cycle_uuid']]);

            $status = ($position >= $total) ? 'ready' : 'open';
            $db->prepare('UPDATE hf_code_runs SET fragments_done = ?, status = ? WHERE id = ?')
               ->execute([$position, $status, (int) $run['id']]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return self::state($user) + ['revealed' => $fragment, 'position' => $position];
    }

    /**
     * Assemble and pay.
     *
     * The submitted code must match, which is what makes the fragments worth
     * collecting rather than decoration — but the server holds the answer, so
     * nothing is guessable: an unfinished run has no full code to compare
     * against and is refused before the comparison happens.
     */
    public static function claim(array $user, string $submitted = ''): array
    {
        $cfg = self::config();
        if (!$cfg['enabled']) throw new DomainException('GETCODE_DISABLED');
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0 || !hfHasDatabase()) throw new DomainException('GETCODE_UNAVAILABLE');

        $db = getHearnifyDB();
        self::ensureSchema($db);
        self::expireStale($db, $uid);

        $paidPoints = 0;
        $paidPhp = 0.0;
        $paidStreak = 0;
        $code = '';
        $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT * FROM hf_code_runs
                                 WHERE user_id = ? AND status = 'ready'
                                 ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $st->execute([$uid]);
            $run = $st->fetch(PDO::FETCH_ASSOC);
            if (!$run) throw new DomainException('GETCODE_NOT_READY');

            $done = (int) $db->query('SELECT COUNT(*) FROM hf_code_fragments WHERE run_id = ' . (int) $run['id'])->fetchColumn();
            if ($done < (int) $run['fragments_total']) throw new DomainException('GETCODE_NOT_READY');

            $code = (string) $run['code_value'];
            $typed = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $submitted) ?? '');
            // Blank means "the client is showing the assembled code and the
            // player pressed claim" — the fragments already proved the work.
            if ($typed !== '' && !hash_equals($code, $typed)) throw new DomainException('GETCODE_WRONG_CODE');

            $paidPoints = (int) $run['reward_points'];
            $paidPhp = (float) $run['reward_php'];
            // Hearn Cash v2: the cash half is running minutes (same run = once).
            if ($paidPhp > 0 && class_exists('HearnRunService') && HearnRunService::on()) {
                HearnRunService::rewardMinutes($db, $uid, 'getcode-' . (string) $run['run_uuid']);
                $paidPhp = 0.0;
            }
            $paidStreak = (int) ($run['reward_streak'] ?? 0);

            // Conditional on 'ready': a replayed request changes zero rows and
            // therefore pays nothing, without needing a second lock.
            $mark = $db->prepare("UPDATE hf_code_runs SET status = 'claimed', claimed_at = NOW()
                                   WHERE id = ? AND status = 'ready'");
            $mark->execute([(int) $run['id']]);
            if ($mark->rowCount() < 1) throw new DomainException('GETCODE_NOT_READY');

            if ($paidPoints > 0) {
                $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?')
                   ->execute([$paidPoints, $uid]);
                $balance = (int) $db->query('SELECT points_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
                $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'credit',?,?,'get_code',?,NOW())")
                   ->execute([$uid, $paidPoints, $balance, (string) $run['run_uuid']]);
                $_SESSION['hf_user']['points'] = $balance;
            }
            if ($paidPhp > 0) {
                $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')
                   ->execute([$paidPhp, $uid]);
                $cash = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
                $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'credit',?,?,'get_code',?,NOW())")
                   ->execute([$uid, $paidPhp, $cash, (string) $run['run_uuid']]);
                $_SESSION['hf_user']['cash_balance'] = $cash;
            }
            if ($paidStreak > 0) {
                /* Spendable streak, in the SAME transaction as the claim and
                   under the run's own uuid — StreakService's unique reference
                   is what makes a replayed claim pay nothing, exactly as the
                   conditional UPDATE above does for points and cash. */
                StreakService::creditIn($db, $uid, $paidStreak, 'get_code', 'getcode-' . (string) $run['run_uuid']);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        // A completed Get Code can finish a stage of the listener's Hearn Cash request.
        if (class_exists('PayoutTaskService', false)) PayoutTaskService::touch($uid);
        return self::state($user) + ['claimed' => true, 'code' => $code,
                                     'points_awarded' => $paidPoints, 'php_awarded' => $paidPhp,
                                     'streak_awarded' => $paidStreak];
    }

    /** Abandon a run. Nothing was debited to open it, so nothing is refunded. */
    public static function cancel(array $user): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid > 0 && hfHasDatabase()) {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            $db->prepare("UPDATE hf_code_runs SET status = 'expired'
                           WHERE user_id = ? AND status IN ('open','ready')")
               ->execute([$uid]);
        }
        return self::state($user);
    }

    private static function randomPiece(int $length): string
    {
        $out = '';
        $max = strlen(self::ALPHABET) - 1;
        for ($i = 0; $i < $length; $i++) $out .= self::ALPHABET[random_int(0, $max)];
        return $out;
    }
}

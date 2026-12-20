<?php
declare(strict_types=1);

require_once __DIR__ . '/StreakService.php';
require_once __DIR__ . '/QueueService.php';
require_once dirname(__DIR__, 2) . '/shared/payout-limits.php';

/**
 * HEARN CASH
 *
 * A Hearn Cash request reaches manual payout review by one of two rules, chosen
 * in the dashboard and kept by the request for its whole life:
 *  - 'tasks' (default since 2026-10-24) — four stages of Hearnify activity, each
 *    with an optional friends boost (PayoutTaskService);
 *  - 'fund' — ONE public line, first come, first served, paid from a payout fund
 *    that every confirmed rewarded ad in Hearnify grows (QueueService, 2026-10-23).
 * The app reveals one task step at a time. A transfer is complete only after
 * it is recorded with a provider reference.
 */
final class HearnCashService
{
    /**
     * Withdrawal amounts, authored in PESOS and converted per region.
     *
     * The first entry is the MINIMUM withdrawal (the operator's "₱600/$10").
     * The dashboard reads this constant directly, so it stays the canonical
     * default; tiers() below lets an operator override the list from settings
     * without a deploy.
     */
    public const TIERS_PHP = [600, 1200, 4800, 9600, 12000, WaizWithdrawalLimits::PHP];

    /** The amounts actually in force: the constant, or the operator's list. */
    public static function tiers(string $currency = 'PHP'): array
    {
        $raw = trim((string) (hfSettings()['hearn_tiers_php'] ?? ''));
        $out = [];
        foreach (preg_split('/[^0-9.]+/', $raw) ?: [] as $piece) {
            $v = (int) round((float) $piece);
            if ($v > 0) $out[] = $v;
        }
        if (!$out) $out = self::TIERS_PHP;
        $maximum = (int) floor(WaizWithdrawalLimits::maximumPhp($currency));
        $out = array_filter($out, static fn(int $v): bool => $v <= $maximum);
        $out[] = $maximum;
        $out = array_values(array_unique($out));
        sort($out);
        return $out;
    }

    /** Return the authored reward amount without hidden payout multipliers. */
    public static function configuredAmount(float $basePhp): float
    {
        return round(max(0, $basePhp), 2);
    }

    /* ===================================================================== */
    /*  CREDITING                                                             */
    /* ===================================================================== */

    /**
     * Credit the configured Hearn Cash amount for an activity.
     * Returns what was credited, in pesos.
     */
    public static function credit(array $user, float $basePhp, string $reason = 'listen'): float
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0 || $basePhp <= 0 || !hfHasDatabase()) return 0.0;
        $db = getHearnifyDB();
        try {
            $amount = round($basePhp, 2);
            if ($amount <= 0) return 0.0;

            $db->beginTransaction();
            $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$amount, $uid]);
            $db->prepare('INSERT INTO hf_cash_ledger (user_id, direction, amount, balance_after, event_type, reference_id, created_at)
                          VALUES (?, "credit", ?, (SELECT cash_balance FROM hf_users WHERE id = ?), ?, ?, NOW())')
               ->execute([$uid, $amount, $uid, 'hearn_' . $reason, 'hearn-' . bin2hex(random_bytes(8))]);
            $db->commit();
            return $amount;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('HearnCash credit: ' . $e->getMessage());
            return 0.0;
        }
    }

    /* ===================================================================== */
    /*  STATE  (what the client is allowed to know)                           */
    /* ===================================================================== */

    public static function state(array $user): array
    {
        $uid     = (int) ($user['id'] ?? 0);
        // A Withdraw now sent automatically on TON (2026-11-13): settle it from the system sender before showing anything.
        if ($uid > 0) HearnTonPayout::sync($uid);
        $balance = (float) ($user['cash_balance'] ?? 0);
        if (hfHasDatabase() && $uid > 0) {
            try {
                $st = getHearnifyDB()->prepare('SELECT cash_balance FROM hf_users WHERE id = ?');
                $st->execute([$uid]);
                $balance = (float) ($st->fetchColumn() ?: 0);
            } catch (Throwable $e) { /* fall back to the session copy */ }
        }

        $loc      = hfLocalePayload($user);
        $currency = (string) ($loc['currency'] ?? 'PHP');

        // Tiers are authored in pesos and converted, so ₱720 is the same goal
        // everywhere and every region sees a round number in its own money.
        $tiers = [];
        foreach (self::tiers($currency) as $php) {
            $local = function_exists('waizConvertFromPhp')
                ? (float) waizConvertFromPhp((float) $php, $currency, 'payout')
                : (float) $php;
            $shortPhp = max(0, round($php - $balance, 2));
            $shortLocal = function_exists('waizMoneyDisplay') ? waizMoneyDisplay($shortPhp, 'PHP', $currency)['amount'] : $shortPhp;
            $tiers[] = [
                'php'        => $php,
                'amount'     => $local,
                'label'      => self::money($local, $currency),
                'unlocked'   => $balance >= $php,
                'short_by'   => $shortPhp,
                // Pre-formatted so the client never re-derives money.
                'short_by_label' => $shortPhp > 0
                    ? (self::money($shortLocal, $currency) . ' to go')
                    : '',
            ];
        }

        // Active request: its place in the payout line and what the fund still needs (QueueService::standing).
        $queue = QueueService::state($user);

        // A royalty advance opened BEFORE the queue replaced it. New requests
        // never create one; this only drains the rows that already exist, so
        // nobody who was mid-meter at deploy is stranded. Once hf_recoupment has
        // no open rows this whole block, and RecoupmentService with it, is dead.
        $advance = null;
        if (hfHasDatabase() && $uid > 0) {
            try {
                $db  = getHearnifyDB();
                $row = RecoupmentService::open($db, $uid);
                if ($row) $advance = RecoupmentService::progress($db, $row, $user);
            } catch (Throwable $e) { error_log('Hearn advance: ' . $e->getMessage()); }
        }

        // Fees, priced per method so the modal can show the real number the
        // moment a wallet is picked rather than after the request is made.
        $fees = [];
        // Priced per METHOD and per TIER. The client does no money maths at
        // all — it looks up a label. Sending only a fee would force it to
        // subtract and format, which is how a rounding difference becomes a
        // number the player sees but the server never agreed to.
        foreach (['GCash', 'Maya', 'PayPal', 'TON'] as $m) {   // GoTyme removed (owner, 2026-11-24)
            $nets = [];
            foreach ($tiers as $tier) {
                $gross = (float) $tier['amount'];
                $fee   = self::feeFor($m, $currency, $gross);
                $nets[(string) $tier['php']] = [
                    'fee'       => $fee,
                    'fee_label' => self::money($fee, $currency),
                    'net_label' => self::money(max(0.0, round($gross - $fee, 2)), $currency),
                ];
            }
            $fees[$m] = $nets;
        }

        // New requests preview only the first step; saved plans retain all requirements.
        $model = PayoutTaskService::model();
        $taskPlan = null;
        if ($model === 'tasks') {
            try { $taskPlan = PayoutTaskService::preview(array_map(static fn($t) => (float) $t['php'], $tiers), true); }
            catch (Throwable $e) { error_log('Hearn Cash stages: ' . $e->getMessage()); }
        }
        $fund = null;
        if (hfHasDatabase() && $model === 'fund') {
            try {
                $fund = QueueService::preview(getHearnifyDB(), array_map(static fn($t) => (float) $t['php'], $tiers));
                $fund['fund_label'] = waizMoneyDisplay($fund['fund_php'], 'PHP', $currency)['label'];
                $fund['waiting_label'] = waizMoneyDisplay($fund['waiting_php'], 'PHP', $currency)['label'];
                foreach ($fund['tiers'] as &$ft) $ft['needed_label'] = waizMoneyDisplay($ft['needed_php'], 'PHP', $currency)['label'];
                unset($ft);
            } catch (Throwable $e) { error_log('Hearn Cash fund: ' . $e->getMessage()); $fund = null; }
        }
        // The latest cash-out after it left the line (2026-10-23): in review, approved (being sent), paid with its
        // reference, or declined — so the vault always says where the money is, not only the amount picker.
        $latest = null;
        if (hfHasDatabase() && $uid > 0) {
            try {
                $q = getHearnifyDB()->prepare("SELECT request_uuid, status, cash_amount, net_amount, currency_code, method, payout_masked,
                                                      payment_reference, admin_note, created_at, updated_at, paid_at
                                                 FROM hf_redemptions
                                                WHERE user_id = ? AND points = 0 AND created_at >= NOW() - INTERVAL 30 DAY
                                                ORDER BY id DESC LIMIT 1");
                $q->execute([$uid]);
                if ($r = $q->fetch(PDO::FETCH_ASSOC)) {
                    $net = (float) $r['net_amount'] > 0 ? (float) $r['net_amount'] : (float) $r['cash_amount'];
                    $latest = [
                        'id'           => substr((string) $r['request_uuid'], 0, 8),
                        'status'       => (string) $r['status'],
                        'amount_label' => function_exists('waizMoneyDisplay')
                            ? waizMoneyDisplay($net, (string) ($r['currency_code'] ?: 'PHP'), $currency)['label']
                            : self::money($net, (string) ($r['currency_code'] ?: 'PHP')),
                        'method'       => (string) $r['method'],
                        'masked'       => (string) $r['payout_masked'],
                        'reference'    => (string) $r['status'] === 'paid' ? (string) ($r['payment_reference'] ?? '') : '',
                        'at'           => (string) ($r['paid_at'] ?: ($r['updated_at'] ?: $r['created_at'])),
                        // Sent by the system TON wallet (Withdraw now, 2026-11-13) — the operator's note itself never leaves.
                        'auto'         => str_starts_with((string) ($r['admin_note'] ?? ''), 'Automatic TON payout'),
                    ];
                }
            } catch (Throwable $e) { error_log('Hearn latest cash-out: ' . $e->getMessage()); }
        }
        return [
            'latest'        => $latest,
            'balance'       => round($balance, 2),
            'balance_label' => function_exists('waizMoneyDisplay')
                ? waizMoneyDisplay($balance, 'PHP', $currency)['label']
                : ('₱' . number_format($balance, 2)),
            'currency'      => $currency,
            'symbol'        => (string) ($loc['symbol'] ?? '₱'),
            'tiers'         => $tiers,
            'next_tier'     => self::nextTier($balance, $currency),
            'withdrawn_today' => self::withdrawnToday($uid),
            'queue'         => $queue,
            'streak'        => StreakService::converter($user),
            'advance'       => $advance,
            'fees'          => $fees,
            'rules'         => self::rules(),
            'model'         => $model,
            // Task stages (2026-10-24): per amount, its four stages and the shortest total time.
            'task_plan'     => $taskPlan,
            // The line before a request is made (2026-10-23, 'fund' rule only): the fund, who is waiting, and — per
            // amount — how much more the fund needs (₱ and ads) before a request made now would reach review.
            'fund'          => $fund,
        ];
    }

    private static function nextTier(float $balance, string $currency): ?array
    {
        foreach (self::tiers($currency) as $php) {
            if ($balance < $php) return ['php' => $php, 'short_by' => round($php - $balance, 2), 'percent' => (int) floor($balance / $php * 100)];
        }
        return null;
    }

    /* ===================================================================== */
    /*  MONEY GUARD (owner, 2026-11-13)                                        */
    /* ===================================================================== */

    /**
     * "Aggressively protect our system — the admin is not rich; the system only earns from ads." A balance may never
     * be HIGHER than its own ledger explains (Hearn Cash: hf_cash_ledger, 377 of 379 balances match it exactly;
     * Points: hf_point_ledger, 1,599 of 1,602). A higher balance appeared without a record — a bug or tampering — so
     * nothing is withdrawn from it until support has looked. Called under the row lock, inside the transaction; the
     * alert is written after the rollback (flushAlerts), so it is never lost with it.
     */
    private static array $alerts = [];

    public static function assertLedger(PDO $db, int $uid, float $balance, string $where, string $asset = 'cash'): void
    {
        $sql = $asset === 'points'
            ? "SELECT COALESCE(SUM(IF(direction = 'credit', points, -points)), 0) FROM hf_point_ledger WHERE user_id = ?"
            : "SELECT COALESCE(SUM(IF(direction = 'credit', amount, -amount)), 0) FROM hf_cash_ledger WHERE user_id = ?";
        $q = $db->prepare($sql);
        $q->execute([$uid]);
        $excess = round($balance - (float) $q->fetchColumn(), 2);
        if ($excess > ($asset === 'points' ? 0.0 : 0.01)) {
            self::$alerts[] = [$uid, $asset . '_ledger_mismatch', ['where' => $where, 'balance' => $balance, 'excess' => $excess]];
            throw new DomainException('BALANCE_REVIEW');
        }
    }

    /** Write the guard's alerts to hf_security_events — call after the transaction has ended. */
    public static function flushAlerts(): void
    {
        $alerts = self::$alerts;
        self::$alerts = [];
        if (!$alerts || !hfHasDatabase()) return;
        try {
            $db = getHearnifyDB();
            if ($db->inTransaction()) { self::$alerts = $alerts; return; }
            $ins = $db->prepare('INSERT INTO hf_security_events(user_id,event_type,severity,ip_hash,details_json,created_at) VALUES(?,?,?,?,?,NOW())');
            foreach ($alerts as [$uid, $type, $details]) {
                $ins->execute([$uid ?: null, $type, 'high', hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '')), json_encode($details)]);
            }
        } catch (Throwable $e) { error_log('Hearn money guard alert: ' . $e->getMessage() . ' ' . json_encode($alerts)); }
    }

    /** One withdrawal request per day, for Hearn Cash AND Points (the published rule). */
    public static function withdrawnToday(int $uid): bool
    {
        if (!hfHasDatabase() || $uid <= 0) return false;
        try {
            $st = getHearnifyDB()->prepare('SELECT COUNT(*) FROM hf_redemptions WHERE user_id = ? AND created_at >= CURDATE()');
            $st->execute([$uid]);
            return ((int) $st->fetchColumn()) > 0;
        } catch (Throwable $e) { return false; }
    }

    /**
     * The withdrawal rules, in one place, so the app, PaldEarn and the dashboard
     * all state the same terms. These describe what the code actually does —
     * rule 3 is enforced in withdraw(), rule 2 by the tier gate.
     */
    public static function rules(): array
    {
        $release = PayoutTaskService::model() === 'tasks'
            ? PayoutTaskService::rulesText()
            : [
                'Requests are paid in the order they are made — first come, first served — from the payout fund. Nobody is picked at random and nothing is required besides your balance.',
                'Every confirmed rewarded ad watched in Hearnify adds to the payout fund. When the fund covers the request at the front of the line, it moves to manual payout review and your Hearn Cash is debited then.',
                'Your position, the amount ahead of you and the fund are shown live. You can cancel a waiting request at any time without a charge.',
            ];
        return array_merge([
            WaizWithdrawalLimits::DESCRIPTION,
            'Choose an amount only after your Hearn Cash balance reaches it.',
            'You can submit one withdrawal request per day.',
            'Withdrawals are reviewed within 3 business days after submission for payout review.',
            // Owner, 2026-11-26: big requests take longer (same words in the Hearn Cash screen).
            'Requests of $2 (₱120) or more take longer to process — bigger payouts are checked carefully first.',
        ], $release, [
            'Wallet fees are shown before you confirm and are deducted from the transfer amount.',
            'Configured Hearn Cash rewards are credited at their stated amount; no hidden multiplier changes them.',
            'Approved means ready for transfer. A payout is complete only after the administrator records the transfer reference and marks it paid.',
        ]);
    }

    /* ===================================================================== */
    /*  WITHDRAWING                                                           */
    /* ===================================================================== */

    /**
     * Request a payout and send it into payout review.
     *
     * The history of this method is the history of the gate. It first inserted a
     * `pending` redemption on the spot, so money was owed before anything had
     * funded it. It then opened a ROYALTY ADVANCE that had to be earned back in
     * verified rewarded ads (RecoupmentService). New requests now go through
     * QueueService as an auditable record while disclosed requirements are met.
     * The requested balance moves to pending once the
     * request enters review; an external transfer is complete only when marked paid.
     *
     * RecoupmentService is deliberately NOT called from here any more. It stays
     * loaded only so advances opened before this shipped can still be released
     * or cancelled through release()/cancelAdvance().
     */
    public static function withdraw(array $user, float $tierPhp, string $method, string $accountName, string $account, string $qrPath = ''): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');

        $tierPhp = (float) $tierPhp;
        $loc = hfLocalePayload($user);
        $currency = (string) ($loc['currency'] ?? 'PHP');
        if (!is_finite($tierPhp) || $tierPhp !== floor($tierPhp) || !in_array((int) $tierPhp, self::tiers($currency), true)) throw new DomainException('INVALID_TIER');
        $details = self::payoutDetails($method, $accountName, $account, $qrPath);
        if (self::withdrawnToday($uid)) throw new DomainException('ALREADY_WITHDREW_TODAY');

        $db = getHearnifyDB();
        if (RecoupmentService::open($db, $uid)) throw new DomainException('ADVANCE_ALREADY_OPEN');
        if (QueueService::open($db, $uid))      throw new DomainException('QUEUE_ALREADY_OPEN');

        // The queue table's DDL runs BEFORE the transaction opens. MySQL commits
        // implicitly on DDL, so a CREATE TABLE inside the transaction below would
        // silently end it and leave the rest of this method unprotected.
        QueueService::ensureSchema();
        StreakService::ensureSchema();

        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT cash_balance FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([$uid]);
            $balance = (float) ($lock->fetchColumn() ?: 0);
            if ($balance < $tierPhp) throw new DomainException('TIER_NOT_REACHED');
            self::assertLedger($db, $uid, $balance, 'request');
            if (self::withdrawnToday($uid)) throw new DomainException('ALREADY_WITHDREW_TODAY');
            if (QueueService::open($db, $uid)) throw new DomainException('QUEUE_ALREADY_OPEN');

            $loc      = hfLocalePayload($user);
            $currency = (string) ($loc['currency'] ?? 'PHP');
            $local    = function_exists('waizConvertFromPhp')
                ? (float) waizConvertFromPhp($tierPhp, $currency, 'payout') : $tierPhp;

            // The rule in force is copied into the request: task stages scaled to this amount, or the payout line.
            $model = PayoutTaskService::model();
            $row = QueueService::enqueue(
                $db, $uid, $tierPhp, $currency, $local, $method,
                hfEncryptPayout($details['plain']), $details['masked'], $qrPath,
                $model, $model === 'tasks' ? PayoutTaskService::scale(PayoutTaskService::stages(), $tierPhp) : null
            );
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            self::flushAlerts();
            throw $e;
        }

        // Read the request back through state() so the app reports whether the
        // handoff to payout review completed or still needs a retry.
        $queue = QueueService::state($user) ?: QueueService::present($row, $user);
        return [
            'id'       => 'Q-' . substr((string) $row['request_uuid'], 0, 8),
            'amount'   => (float) $row['cash_amount'],
            'label'    => self::money((float) $row['cash_amount'], (string) $row['currency_code']),
            'currency' => (string) $row['currency_code'],
            'status'   => (string) ($queue['status'] ?? 'queued'),
            'queue'    => $queue,
        ];
    }

    /**
     * Move a submitted request from the legacy queue table into payout review.
     *
     * Called only when disclosed requirements are met, and re-checks them here.
     * The row is re-read FOR UPDATE inside the lock so two simultaneous reads
     * cannot both release it, and the queue row is marked released in the same
     * transaction that writes the redemption — there is no window in which the
     * money is queued twice or debited without a payout row.
     *
     * Legacy queue movement and payout bonuses are disabled. The stored amount
     * and disclosed wallet fee determine the redemption record.
     */
    public static function releaseQueued(array $user, array $row, string $source = 'operator'): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');
        $db = getHearnifyDB();

        $db->beginTransaction();
        try {
            $again = $db->prepare("SELECT * FROM hf_cash_queue WHERE id = ? AND user_id = ? AND status = 'queued' FOR UPDATE");
            $again->execute([(int) $row['id'], $uid]);
            $row = $again->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('NO_OPEN_QUEUE');

            // What the request still owes: its amount less the Withdraw now steps already paid (2026-11-14).
            $tierPhp  = PayoutTaskService::remainingPhp($row);
            $currency = (string) $row['currency_code'];
            $cash = (float) $row['cash_amount'];
            if ((float) ($row['now_paid_php'] ?? 0) > 0) $cash = round($cash * $tierPhp / max(0.01, (float) $row['tier_php']), 2);
            if ($tierPhp <= 0) throw new DomainException('NO_OPEN_QUEUE');

            $lock = $db->prepare('SELECT cash_balance FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([$uid]);
            $balance = (float) $lock->fetchColumn();
            if ($balance < $tierPhp) throw new DomainException('TIER_NOT_REACHED');
            self::assertLedger($db, $uid, $balance, 'release:' . $source);

            // Exactly the amount still owed leaves the balance. 'fund' = the line paid it (QueueService::releaseFunded,
            // which checked the fund under its lock); 'operator' = the dashboard paid it outside the fund.
            $out = self::settle(
                $db, $uid, $tierPhp, $currency, $cash,
                (string) $row['method'], null,
                (string) $row['payout_encrypted'], (string) $row['payout_masked'], (string) ($row['payout_qr'] ?? '')
            );
            QueueService::markReleased($db, (int) $row['id'], $out['uuid'], $source);
            PayoutTaskService::fundingRecord($db, $row, $tierPhp);
            $db->commit();
            unset($out['uuid']);
            return $out;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            self::flushAlerts();
            throw $e;
        }
    }

    /**
     * Withdraw now methods (owner, 2026-11-14: "add GCash, Maya and PayPal to Withdraw now"): TON is sent by the system
     * wallet (or by the team, when it cannot); GCash, Maya and PayPal go to the team's payout review and are sent by hand.
     * The same countries as the normal cash-out: the e-wallets in the Philippines, PayPal and TON everywhere.
     */
    public static function nowMethods(array $user): array
    {
        return hfUserCountry($user) === 'PH' ? ['GCash', 'Maya', 'PayPal', 'TON'] : ['PayPal', 'TON'];
    }

    /**
     * Withdraw now, step 1 (2026-11-12; ₱20 steps since 2026-11-14): quote the step the listener's own rewarded ads have
     * funded (PayoutTaskService::funding — ₱20 once the funded part reaches ₱20). The quote is kept on the request; the
     * confirmation must come after the countdown and never pays more than this quote.
     */
    public static function withdrawNowQuote(array $user): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');
        QueueService::ensureSchema();
        $db = getHearnifyDB();
        $row = QueueService::open($db, $uid);
        if (!$row || (string) ($row['model'] ?? '') !== 'tasks') throw new DomainException('NO_OPEN_QUEUE');
        $f = PayoutTaskService::funding($db, $row);
        if ((int) PulseService::watchValue()['redeem_now'] !== 1) throw new DomainException('NOW_UNAVAILABLE');
        if ($f['funded_php'] <= 0) throw new DomainException('NOTHING_FUNDED');
        if (!$f['redeem_now']) throw new DomainException('NOW_BELOW_MINIMUM');
        $db->prepare("UPDATE hf_cash_queue SET now_quote = ?, now_quoted_at = NOW() WHERE id = ? AND status = 'queued'")
           ->execute([json_encode(['row' => (int) $row['id'], 'php' => (float) $f['now_php']]), (int) $row['id']]);
        $cur = (string) $row['currency_code'];
        hfLocaleEngine();
        $display = (string) (hfLocalePayload($user)['currency'] ?? $cur);
        $conv = static fn(float $php): float => function_exists('waizConvertFromPhp') ? (float) waizConvertFromPhp($php, $cur, 'payout') : $php;
        $gross = $conv((float) $f['now_php']);
        $label = static fn(float $amount): string => waizMoneyDisplay($amount, $cur, $display)['label'];
        $methods = self::nowMethods($user);
        $fees = [];
        foreach ($methods as $m) {
            $fee = self::feeFor($m, $cur, $gross);
            $fees[$m] = ['fee_label' => $label($fee), 'net_label' => $label(max(0.0, $gross - $fee))];
        }
        $own = (string) $row['method'];
        return [
            'quote' => [
                'amount_label' => $label($gross), 'fee_label' => $fees['TON']['fee_label'], 'net_label' => $fees['TON']['net_label'],
                'fees'         => $fees,
                'full_label'   => $label((float) $row['cash_amount']),
                // The request carries on for the rest (2026-11-14): nothing is forfeited.
                'step'         => true,
                'rest_label'   => $label($conv((float) $f['rest_php'])),
                'paid_label'   => $label($conv((float) $f['paid_php'])),
                'percent'      => $f['percent'],
                'now_pct'      => $f['now_pct'],
                'contribution_pct' => (int) $f['contribution_pct'],
                'methods'      => $methods,
                // The request's own payout details can be reused when they are one of the methods (never a QR here).
                'own_method'   => in_array($own, $methods, true) && (string) ($row['payout_qr'] ?? '') === '' ? $own : '',
                'method_is_ton'=> $own === 'TON',
                'masked'       => in_array($own, $methods, true) ? (string) $row['payout_masked'] : '',
            ],
            'confirm_seconds' => (int) $f['confirm_seconds'],
        ];
    }

    /**
     * Withdraw now, step 2: after the countdown, pay ONE step of the request (₱20 — owner, 2026-11-14) to TON, GCash, Maya
     * or PayPal. The step leaves the balance like any withdrawal; the request stays open for the rest and its funding
     * meter starts again from zero ("it will reset the funding recording"). Nothing is forfeited any more. When the step
     * empties the request, the request closes. Locks the request and then the balance, like releaseQueued().
     */
    public static function withdrawNow(array $user, string $accountName = '', string $account = '', string $method = ''): array
    {
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');
        if (self::withdrawnToday($uid)) throw new DomainException('ALREADY_WITHDREW_TODAY');
        QueueService::ensureSchema();
        $wv = PulseService::watchValue();
        if ((int) $wv['redeem_now'] !== 1) throw new DomainException('NOW_UNAVAILABLE');
        $method = $method !== '' ? $method : 'TON';   // a client from before 2026-11-14 only knew TON
        if (!in_array($method, self::nowMethods($user), true)) throw new DomainException('INVALID_PAYOUT_DETAILS');
        $db = getHearnifyDB();
        $db->beginTransaction();
        try {
            $q = $db->prepare("SELECT * FROM hf_cash_queue WHERE user_id = ? AND status = 'queued' AND model = 'tasks' ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $q->execute([$uid]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('NO_OPEN_QUEUE');
            $quote = json_decode((string) ($row['now_quote'] ?? ''), true);
            $age = null;
            if (!empty($row['now_quoted_at'])) {
                $a = $db->prepare('SELECT TIMESTAMPDIFF(SECOND, ?, NOW())');
                $a->execute([(string) $row['now_quoted_at']]);
                $age = (int) $a->fetchColumn();
            }
            if (!is_array($quote) || (int) ($quote['row'] ?? 0) !== (int) $row['id'] || $age === null || $age > 300) throw new DomainException('NOW_REQUOTE');
            if ($age < (int) $wv['confirm_seconds'] - 1) throw new DomainException('NOW_TOO_SOON');
            // The request's own details when they are this method and nothing new was typed; otherwise the typed ones.
            if ($account === '' && (string) $row['method'] === $method && (string) ($row['payout_qr'] ?? '') === '') {
                $encrypted = (string) $row['payout_encrypted'];
                $masked = (string) $row['payout_masked'];
            } else {
                $d = self::payoutDetails($method, $accountName, $account);
                $encrypted = hfEncryptPayout($d['plain']);
                $masked = $d['masked'];
            }
            $f = PayoutTaskService::funding($db, $row);
            $php = round(min((float) $quote['php'], (float) $f['now_php'], PayoutTaskService::remainingPhp($row)), 2);
            if ($php <= 0 || ((float) $f['cap_php'] <= 0 && $php < PayoutTaskService::NOW_MIN_PHP)) throw new DomainException('NOW_BELOW_MINIMUM');
            $lock = $db->prepare('SELECT cash_balance FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([$uid]);
            $balance = (float) $lock->fetchColumn();
            if ($balance < $php) throw new DomainException('TIER_NOT_REACHED');
            self::assertLedger($db, $uid, $balance, 'withdraw_now');
            $cur = (string) $row['currency_code'];
            $gross = function_exists('waizConvertFromPhp') ? (float) waizConvertFromPhp($php, $cur, 'payout') : $php;
            if ($gross <= 0) throw new DomainException('NOW_BELOW_MINIMUM');
            $out = self::settle($db, $uid, $php, $cur, $gross, $method, null, $encrypted, $masked, '');
            // How this step was funded (the window since the last step), before the meter starts again.
            PayoutTaskService::fundingRecord($db, $row, $php);
            $left = round(PayoutTaskService::remainingPhp($row) - $php, 2);
            if ($left <= 0.004) {
                // The last step: the whole request is paid.
                $upd = $db->prepare("UPDATE hf_cash_queue SET status = 'released', released_at = NOW(), redemption_uuid = ?, release_source = 'funded',
                                     released_php = COALESCE(released_php, 0) + ?, now_paid_php = now_paid_php + ?, now_quote = NULL, funding_reset_at = NOW()
                                     WHERE id = ? AND status = 'queued'");
                $upd->execute([$out['uuid'], $php, $php, (int) $row['id']]);
            } else {
                $upd = $db->prepare("UPDATE hf_cash_queue SET now_paid_php = now_paid_php + ?, released_php = COALESCE(released_php, 0) + ?, funding_reset_at = NOW(),
                                     now_quote = NULL, now_quoted_at = NULL WHERE id = ? AND status = 'queued'");
                $upd->execute([$php, $php, (int) $row['id']]);
            }
            if ($upd->rowCount() !== 1) throw new DomainException('NO_OPEN_QUEUE');
            $db->commit();
            $uuid = (string) $out['uuid'];
            unset($out['uuid']);
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            self::flushAlerts();
            throw $e;
        }
        // TON: no review (owner, 2026-11-13) — the system wallet sends it when it can; otherwise it waits in payout review
        // for the team. GCash, Maya and PayPal always go to payout review and are sent by hand.
        $auto = $method === 'TON' ? HearnTonPayout::submit($uuid, $account !== '' ? $account : HearnTonPayout::storedAddress($encrypted)) : ['auto' => false];
        return $out + ['released_php' => $php, 'left_php' => max(0.0, $left), 'rest_php' => 0.0, 'kept_php' => 0.0, 'step' => true, 'method' => $method,
                       'auto_ton' => !empty($auto['auto']), 'usdt' => $auto['usdt'] ?? null];
    }

    /** Restore the exact cash debit inside the administrator's locked rejection transaction. */
    public static function refundCashIn(PDO $db, array $redemption, string $reference): bool
    {
        if (!$db->inTransaction()) throw new LogicException('Cash refunds require a transaction.');
        if ((int) $redemption['points'] > 0) return false;
        $uid=(int)$redemption['user_id'];
        $previous=$db->prepare("SELECT id FROM hf_cash_ledger WHERE user_id=? AND direction='credit' AND event_type='redemption_refund' AND reference_id=? LIMIT 1");
        $previous->execute([$uid,$reference]);
        if($previous->fetchColumn()!==false)return true;
        $q=$db->prepare("SELECT amount FROM hf_cash_ledger WHERE user_id=? AND direction='debit' AND reference_id=? LIMIT 1");
        $q->execute([$uid,'hearn-wd-'.substr((string)$redemption['request_uuid'],0,16)]);
        $amount=$q->fetchColumn();
        if ($amount === false || (float)$amount <= 0) throw new DomainException('CASH_DEBIT_NOT_FOUND');
        $db->prepare('UPDATE hf_users SET cash_balance=cash_balance+? WHERE id=?')->execute([$amount,$uid]);
        $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
            VALUES(?,'credit',?,(SELECT cash_balance FROM hf_users WHERE id=?),'redemption_refund',?,NOW())")
            ->execute([$uid,$amount,$uid,$reference]);
        return true;
    }

    /** Leave the line. Costs nothing — nothing was ever taken. */
    public static function cancelQueue(array $user): bool
    {
        return QueueService::cancel((int) ($user['id'] ?? 0));
    }

    /**
     * Release a fully recouped advance. LEGACY: only rows opened before the
     * queue replaced this gate can reach here — withdraw() no longer creates
     * any. Kept so nobody mid-meter at deploy loses their progress.
     *
     * settle() is the only place a Hearn Cash redemption row is created and the
     * only place the balance is debited; this and releaseQueued() are its two
     * callers, and each holds the user row under one lock across both writes, so
     * a double tap cannot pay twice and a failure cannot debit without queueing.
     */
    public static function release(array $user): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');

        $db  = getHearnifyDB();
        $row = RecoupmentService::open($db, $uid);
        if (!$row) throw new DomainException('NO_OPEN_ADVANCE');

        $db->beginTransaction();
        try {
            // Re-read under the lock. The meter may have moved either way since
            // the screen was drawn.
            $again = $db->prepare("SELECT * FROM hf_recoupment WHERE id = ? AND status = 'open' FOR UPDATE");
            $again->execute([(int) $row['id']]);
            $row = $again->fetch(PDO::FETCH_ASSOC);
            if (!$row) throw new DomainException('NO_OPEN_ADVANCE');

            $progress = RecoupmentService::progress($db, $row, $user);
            if (!$progress['ready']) throw new DomainException('NOT_RECOUPED');

            $lock = $db->prepare('SELECT cash_balance FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([$uid]);
            if ((float) $lock->fetchColumn() < (float) $row['tier_php']) throw new DomainException('TIER_NOT_REACHED');

            $out = self::settle(
                $db, $uid, (float) $row['tier_php'], (string) $row['currency_code'],
                (float) $row['cash_amount'], (string) $row['method'], null,
                (string) $row['payout_encrypted'], (string) $row['payout_masked']
            );

            $db->prepare("UPDATE hf_recoupment
                             SET status = 'released', released_at = NOW(), redemption_uuid = ?
                           WHERE id = ?")
               ->execute([$out['uuid'], (int) $row['id']]);

            $db->commit();
            unset($out['uuid']);
            return $out + ['recoupment' => null];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Give up an open advance. Costs nothing — nothing was ever taken. */
    public static function cancelAdvance(array $user): bool
    {
        if (!hfHasDatabase()) return false;
        $uid = (int) ($user['id'] ?? 0);
        return $uid > 0 && RecoupmentService::cancel(getHearnifyDB(), $uid);
    }

    /**
     * Debit the balance and queue the payout. Assumes an open transaction.
     *
     * The FEE is applied here, once, on the way out — see feeFor(). The row
     * records gross, fee and net so the dashboard shows what will actually be
     * sent rather than what was requested.
     */
    /**
     * Hearn Cash v2 (owner, 2026-11-19): withdraw a picked amount at once — ₱30 / $0.50 and up, no progress, no line.
     * The Hearn Cash leaves the balance now (ledger "hearn-wd-…", so a decline in the Redeem center refunds it through
     * refundCashIn) and the request waits in payout review; TON waits for the admin's "Send on TON".
     */
    public static function withdrawDirect(array $user, int $php, string $method, string $accountName, string $account, string $qrPath = ''): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        $uid = (int) ($user['id'] ?? 0);
        if ($uid <= 0) throw new DomainException('AUTH_REQUIRED');
        $s = HearnRunService::settings(true);
        if ($s['withdraw_open'] !== 1) throw new DomainException('HC_WITHDRAW_PAUSED');
        if (!in_array($php, $s['options_php'], true)) throw new DomainException('INVALID_TIER');
        if (!in_array($method, ['GCash', 'Maya', 'PayPal', 'TON'], true)) throw new DomainException('INVALID_PAYOUT_DETAILS');
        $details = self::payoutDetails($method, $accountName, $account, $qrPath);
        if (self::withdrawnToday($uid)) throw new DomainException('ALREADY_WITHDREW_TODAY');
        $currency = HearnRunService::currencyOf($user);
        $gross = waizCashMoneyLabel((float) $php, $currency, 'payout');
        $db = getHearnifyDB();
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT cash_balance FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([$uid]);
            $balance = (float) ($lock->fetchColumn() ?: 0);
            if ($balance + 0.00001 < $php) throw new DomainException('TIER_NOT_REACHED');
            self::assertLedger($db, $uid, $balance, 'direct');
            if (self::withdrawnToday($uid)) throw new DomainException('ALREADY_WITHDREW_TODAY');
            // Economy v4 (owner, 2026-12-08): the weekly allowance, under the lock, with what this request sends.
            require_once dirname(__DIR__, 2) . '/shared/weekly-allowance.php';
            $net0 = max(0.0, (float) $gross['amount'] - self::feeFor($method, $gross['currency'], (float) $gross['amount']));
            $allow = waizAllowanceFor($db, 'hearnify', $uid, waizAllowanceNormalize(hfSettings()['weekly_allowance'] ?? null),
                waizAllowancePhp($net0, $gross['currency']), $gross['currency']);
            if (!$allow['ok']) throw new WaizWeeklyLimitException($allow['message']);
            $out = self::settle($db, $uid, (float) $php, $gross['currency'], (float) $gross['amount'], $method, $details['plain'], '', '', $qrPath);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            self::flushAlerts();
            throw $e;
        }
        unset($out['uuid']);
        // To the cent: the shared formatter shows US dollars in whole dollars ($0.50 would read $1).
        $out['label'] = waizCashAmountLabel((float) $out['net'], $gross['currency']);
        $out['gross_label'] = waizCashAmountLabel((float) $out['amount'], $gross['currency']);
        $out['fee_label'] = waizCashAmountLabel((float) $out['fee'], $gross['currency']);
        return $out + ['hc' => HearnRunService::hcForPhp((float) $php), 'method' => $method];
    }

    private static function settle(
        PDO $db, int $uid, float $tierPhp, string $currency, float $gross,
        string $method, ?string $account, string $encrypted = '', string $masked = '', string $qrPath = ''
    ): array {
        $fee = self::feeFor($method, $currency, $gross);
        $net = max(0.0, round($gross - $fee, 2));

        // Never below zero (money guard, 2026-11-13): every caller checked the balance under its lock; the row must
        // still hold the amount at the moment it is taken, or nothing is paid.
        $debit = $db->prepare('UPDATE hf_users SET cash_balance = cash_balance - ? WHERE id = ? AND cash_balance >= ?');
        $debit->execute([$tierPhp, $uid, $tierPhp]);
        if ($debit->rowCount() !== 1) throw new DomainException('TIER_NOT_REACHED');

        $uuid = bin2hex(random_bytes(16));
        $db->prepare('INSERT INTO hf_redemptions
                        (request_uuid, app_key, user_id, points, currency_code, cash_amount,
                         fee_amount, net_amount, method, payout_encrypted, payout_masked,
                         status, created_at, updated_at)
                      VALUES (?, "hearnify", ?, 0, ?, ?, ?, ?, ?, ?, ?, "pending", NOW(), NOW())')
           ->execute([
               $uuid, $uid, $currency, $gross, $fee, $net, $method,
               $account !== null ? hfEncryptPayout($account) : $encrypted,
               $account !== null ? self::mask($account) : $masked,
           ]);
        // A request paid to a QR keeps the image the Redeem dashboard shows (2026-10-22).
        if ($qrPath !== '') $db->prepare('UPDATE hf_redemptions SET payout_qr = ? WHERE request_uuid = ?')->execute([$qrPath, $uuid]);

        $db->prepare('INSERT INTO hf_cash_ledger (user_id, direction, amount, balance_after, event_type, reference_id, created_at)
                      VALUES (?, "debit", ?, (SELECT cash_balance FROM hf_users WHERE id = ?), "hearn_withdraw", ?, NOW())')
           ->execute([$uid, $tierPhp, $uid, 'hearn-wd-' . substr($uuid, 0, 16)]);

        return [
            'uuid'     => $uuid,
            'id'       => substr($uuid, 0, 8),
            'amount'   => $gross,
            'fee'      => $fee,
            'net'      => $net,
            'label'    => self::money($net, $currency),
            'gross_label' => self::money($gross, $currency),
            'fee_label'   => self::money($fee, $currency),
            'currency' => $currency,
            'status'   => 'pending',
        ];
    }

    /**
     * What the wallet provider costs to pay out, in the player's currency.
     *
     * Authored in PESOS per method and converted like every other amount, so a
     * ₱10 GCash fee is the same real cost wherever the player is. It rounds UP —
     * under-charging a fee means absorbing the difference on every payout.
     */
    /**
     * What the wallet provider costs to pay out, in the player's currency.
     *
     * Authored in PESOS per method, because that is where the cost is actually
     * incurred. Converting it is where this gets interesting, and where a naive
     * version overcharges badly:
     *
     *   ₱10 → USD with 'require' (round UP to the currency's step) is $1, and
     *   the dollar step is a whole dollar. $1 is ₱60. The player is charged six
     *   times the fee because of a rounding rule.
     *
     * So the conversion rounds DOWN, in the player's favour, and the result is
     * capped twice: never more than 1.5× the intended fee once converted back,
     * and never more than a tenth of the payout. Where a currency's granularity
     * makes a fair fee impossible — a ₱10 fee simply cannot be expressed in
     * whole dollars — the fee is ZERO. Absorbing a few pesos is the right side
     * to err on; charging 6× is not.
     */
    public static function feeFor(string $method, string $currency, float $gross = 0.0): float
    {
        $s   = hfSettings();
        $key = 'fee_' . preg_replace('/[^a-z]/', '', strtolower($method));
        $php = (float) ($s[$key] ?? $s['fee_default'] ?? 0);
        if ($php <= 0) return 0.0;

        if (!function_exists('waizConvertFromPhp')) {
            $fee = round($php, 2);
            return $gross > 0 ? min($fee, round($gross * 0.10, 2)) : $fee;
        }

        $fee = (float) waizConvertFromPhp($php, $currency, 'payout');

        // Rounding down took it to nothing. Try the smallest expressible amount,
        // and keep it only if that is still close to the fee we meant.
        if ($fee <= 0) {
            $up = (float) waizConvertFromPhp($php, $currency, 'require');
            $worth = function_exists('waizConvertToPhp') ? (float) waizConvertToPhp($up, $currency) : $php;
            $fee = ($worth <= $php * 1.5) ? $up : 0.0;
        } else {
            $worth = function_exists('waizConvertToPhp') ? (float) waizConvertToPhp($fee, $currency) : $php;
            if ($worth > $php * 1.5) $fee = 0.0;
        }

        // A fee must never be a meaningful share of the payout.
        if ($gross > 0) $fee = min($fee, floor($gross * 0.10 * 100) / 100);

        return max(0.0, round($fee, 2));
    }

    /** Public so RecoupmentService labels an advance with the SAME formatter.
     *  One money formatter for this app; two would eventually disagree. */
    public static function money(float $amount, string $currency): string
    {
        // Load the locale engine here rather than trusting the caller to have
        // done it. release() reaches progress() without going through
        // hfLocalePayload(), and a formatter that silently falls back to a
        // hard-coded ₱ would label a USD payout in pesos. The loader is
        // statically guarded, so this costs nothing after the first call.
        if (function_exists('hfLocaleEngine')) hfLocaleEngine();
        return function_exists('waizDisplayMoney')
            ? waizDisplayMoney($amount, $currency)
            : ('₱' . number_format($amount, 2));
    }

    /** Validate and seal the same two-field wallet contract used by Learnify. */
    public static function payoutDetails(string $method, string $name, string $account, string $qrPath = ''): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $account = trim($account);
        // GoTyme Bank is no longer offered (owner, 2026-11-24); requests already made with it stay payable in the dashboard.
        if (!in_array($method, ['GCash', 'Maya', 'PayPal', 'TON'], true)) throw new DomainException('INVALID_PAYOUT_DETAILS');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) throw new DomainException('ACCOUNT_NAME_REQUIRED');
        // A QR payout (2026-10-22): the player's QR image replaces the typed account.
        if ($qrPath !== '') {
            return ['name' => $name, 'account' => '', 'qr' => $qrPath,
                    'plain' => "Account name: {$name}\nQR code: {$qrPath}", 'masked' => $name . ' · QR code'];
        }
        if ($account === '' || mb_strlen($account) > 190) throw new DomainException('ACCOUNT_REQUIRED');

        if ($method === 'PayPal' && !filter_var($account, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('ACCOUNT_EMAIL_INVALID');
        }
        if (in_array($method, ['GCash', 'Maya'], true)) {
            $digits = preg_replace('/\D+/', '', $account) ?? '';
            if (!preg_match('/^(?:63|0)?9\d{9}$/', $digits)) throw new DomainException('ACCOUNT_NUMBER_INVALID');
            $account = $digits;
        } elseif ($method === 'TON') {
            // A raw address (0:<64 hex>) or the 48-character user-friendly form (UQ…/EQ…).
            if (!preg_match('/^(?:-?[01]:[a-fA-F0-9]{64}|[A-Za-z0-9_-]{48})$/D', $account)) throw new DomainException('ACCOUNT_TON_INVALID');
        }

        $kind = $method === 'PayPal' ? 'Email' : ($method === 'TON' ? 'USDT on TON address' : 'Mobile number');
        return [
            'name' => $name,
            'account' => $account,
            'plain' => "Account name: {$name}\n{$kind}: {$account}",
            'masked' => $name . ' · ' . self::mask($account),
        ];
    }

    private static function mask(string $account): string
    {
        $len = strlen($account);
        if ($len <= 4) return str_repeat('*', max(0, $len - 1)) . substr($account, -1);
        return substr($account, 0, 2) . str_repeat('*', max(1, $len - 5)) . substr($account, -3);
    }
}

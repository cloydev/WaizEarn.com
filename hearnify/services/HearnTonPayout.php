<?php
declare(strict_types=1);

/**
 * HEARNIFY PAYOUTS SENT ON TON BY THE SYSTEM WALLET (2026-11-13).
 *
 * The wallet connected in the Pald Earn dashboard sends them (PaldEarn\TonJobService: one sender, one message at a time,
 * every message emulated by the wallet contract before it is broadcast, paid only when the chain shows the USDT
 * arriving). Two ways in:
 *  - Withdraw now (owner: "no review — the user decided and funded it; TON only, so autosend"): submit(), at once;
 *  - any other Hearnify payout to a TON wallet — Hearn Cash or Points — once an operator APPROVES it in the dashboard
 *    (owner: "the admin approves so the system wallet sends the payout automatically"): submitApproved().
 * Either way the redemption is marked FIRST (approved + "Automatic TON payout" in admin_note — the sender only sends a
 * payout its app still wants that way), then the job is queued. sync() reads the job back:
 *   paid                          → the redemption is PAID, its reference = the transaction hash;
 *   proven never sent / bounced   → rejected and what was taken returns to the balance (Hearn Cash or Points), once;
 *   dropped, or never queued      → back to the operator for a hand payout;
 *   waiting for wallet funds      → stays approved and retries by itself.
 * Anything the sender cannot take (wallet not Live, an amount outside its limits, the sender unreachable) is left exactly
 * as it was: Withdraw now stays pending in payout review, an approved payout waits for a hand payout. Never a lost payout.
 */
final class HearnTonPayout
{
    private const MARK = 'Automatic TON payout';
    private const APPROVED = 'Automatic TON payout (approved)';

    /** Pald Earn's code — its database and the TON sender — loaded on demand. */
    private static function pald(): bool
    {
        static $ok = null;
        if ($ok !== null) return $ok;
        try {
            require_once dirname(__DIR__, 2) . '/shared/app-dbs.php';
            $ok = waizPaldearnPdo() !== null && class_exists('\\PaldEarn\\TonJobService');
        } catch (Throwable $e) {
            error_log('HearnTonPayout: ' . $e->getMessage());
            $ok = false;
        }
        return $ok;
    }

    /** Automatic sending is possible right now (a connected system wallet in Live mode). */
    public static function live(): bool
    {
        try { return self::pald() && \PaldEarn\TonJobService::live(); } catch (Throwable $e) { return false; }
    }

    /** USDT micro-units for an amount in the request's currency — through pesos and the pool's ₱ per US$. Rounded down. */
    public static function usdtMicro(float $amount, string $currency): int
    {
        $php = strtoupper($currency) === 'PHP' ? $amount : (function_exists('waizConvertToPhp') ? waizConvertToPhp($amount, $currency) : $amount);
        $rate = max(1.0, (float) (PulseService::adPoolSettings()['php_per_usd'] ?? 60));
        return max(0, (int) floor(round($php / $rate * 1e6, 3)));
    }

    /** The TON address inside a stored payout destination ("Account name: …\nTON address: …"). Server-side only. */
    public static function storedAddress(string $stored): string
    {
        $stored = trim($stored);
        $plain = '';
        if (str_starts_with($stored, 'plain:')) {
            $p = base64_decode(substr($stored, 6), true);
            $plain = $p !== false ? $p : '';
        } elseif (($raw = base64_decode($stored, true)) !== false && strlen($raw) > 28) {
            foreach (array_unique(array_filter([function_exists('hfPayoutKeyMaterial') ? hfPayoutKeyMaterial() : '', 'development-only-key'])) as $m) {
                $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', $m, true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'hearnify-payout-v1');
                if ($p !== false && $p !== '') { $plain = $p; break; }
            }
        }
        return preg_match('/TON address:\s*(\S+)/', $plain, $m) ? trim($m[1]) : '';
    }

    /** Withdraw now: hand the just-created (pending) redemption to the system sender. Never throws. */
    public static function submit(string $uuid, string $address): array
    {
        return self::hand($uuid, $address, 'pending', 'auto');
    }

    /** An operator approved a TON redemption in the dashboard: the system wallet sends it. Never throws. */
    public static function submitApproved(string $uuid): array
    {
        if (!hfHasDatabase() || $uuid === '') return ['auto' => false, 'reason' => 'no request'];
        try {
            $q = getHearnifyDB()->prepare("SELECT payout_encrypted FROM hf_redemptions WHERE request_uuid = ? AND method = 'TON' AND status = 'approved'");
            $q->execute([$uuid]);
            $enc = $q->fetchColumn();
        } catch (Throwable $e) { return ['auto' => false, 'reason' => 'the request could not be read']; }
        if ($enc === false) return ['auto' => false, 'reason' => 'not an approved TON payout'];
        $address = self::storedAddress((string) $enc);
        if ($address === '') return ['auto' => false, 'reason' => 'this request has no typed TON address (a QR code is paid by hand)'];
        return self::hand($uuid, $address, 'approved', 'approved');
    }

    /**
     * Hand one TON redemption to the system sender: mark it first (approved + ours, so the sender wants it the moment the
     * job exists), then queue the job; if the sender refuses it, the mark is taken back and nothing else changed.
     */
    private static function hand(string $uuid, string $address, string $from, string $source): array
    {
        if (!hfHasDatabase() || $uuid === '' || $address === '') return ['auto' => false, 'reason' => 'no destination'];
        if (!self::live()) return ['auto' => false, 'reason' => 'the system wallet is not live'];
        $mark = $source === 'approved' ? self::APPROVED : self::MARK;
        try {
            $db = getHearnifyDB();
            $q = $db->prepare("SELECT * FROM hf_redemptions WHERE request_uuid = ? AND method = 'TON' AND status = ?");
            $q->execute([$uuid, $from]);
            $r = $q->fetch(PDO::FETCH_ASSOC);
            if (!$r) return ['auto' => false, 'reason' => 'not a TON payout in that state'];
            if (str_starts_with((string) $r['admin_note'], self::MARK)) return ['auto' => true, 'already' => true];
            $amount = (float) $r['net_amount'] > 0 ? (float) $r['net_amount'] : (float) $r['cash_amount'];
            $micro = self::usdtMicro($amount, (string) $r['currency_code']);
            if ($micro <= 0) return ['auto' => false, 'reason' => 'amount too small'];
            $usdt = number_format($micro / 1e6, 2, '.', '');
            $upd = $db->prepare("UPDATE hf_redemptions SET status = 'approved', admin_note = ?, updated_at = NOW() WHERE id = ? AND status = ?");
            $upd->execute([$mark . ' · ' . $usdt . ' USDT on TON · queuing', (int) $r['id'], $from]);
            if ($upd->rowCount() !== 1) return ['auto' => false, 'reason' => 'the request changed meanwhile'];
            try {
                $job = \PaldEarn\TonJobService::enqueue('hearnify', 'hf-' . $uuid, (string) $r['user_id'], $address, $micro, 'Hearnify payout', $source);
            } catch (Throwable $e) {
                error_log('HearnTonPayout enqueue ' . $uuid . ': ' . $e->getMessage());
                $job = ['ok' => false, 'reason' => 'the sender could not be reached'];
            }
            if (empty($job['ok'])) {
                $db->prepare("UPDATE hf_redemptions SET status = ?, admin_note = ?, updated_at = NOW() WHERE id = ? AND status = 'approved' AND admin_note = ?")
                   ->execute([$from, (string) ($r['admin_note'] ?? ''), (int) $r['id'], $mark . ' · ' . $usdt . ' USDT on TON · queuing']);
                return ['auto' => false, 'reason' => (string) ($job['reason'] ?? 'the sender refused it')];
            }
            $db->prepare('UPDATE hf_redemptions SET admin_note = ? WHERE id = ?')
               ->execute([$mark . ' · ' . $usdt . ' USDT on TON · job #' . (int) ($job['job']['id'] ?? 0), (int) $r['id']]);
            self::kickLater();
            return ['auto' => true, 'usdt' => $usdt, 'job' => (int) ($job['job']['id'] ?? 0)];
        } catch (Throwable $e) {
            // Marked but maybe not queued: sync() settles either case (no job after ten minutes → back to the operator).
            error_log('HearnTonPayout hand ' . $uuid . ': ' . $e->getMessage());
            return ['auto' => false, 'reason' => 'the sender could not be reached'];
        }
    }

    /** The automatic job behind a redemption (null = not an automatic payout). */
    public static function job(string $uuid): ?array
    {
        if ($uuid === '' || !self::pald()) return null;
        try { return \PaldEarn\TonJobService::get('hearnify', 'hf-' . $uuid); } catch (Throwable $e) { return null; }
    }

    /** What the Hearn Cash screen shows about a released Withdraw now. */
    public static function view(string $uuid): ?array
    {
        if ($uuid === '' || !hfHasDatabase()) return null;
        try {
            $q = getHearnifyDB()->prepare('SELECT status, payment_reference, admin_note FROM hf_redemptions WHERE request_uuid = ?');
            $q->execute([$uuid]);
            $r = $q->fetch(PDO::FETCH_ASSOC);
            if (!$r) return null;
            $auto = str_starts_with((string) $r['admin_note'], self::MARK);
            return ['auto' => $auto, 'status' => (string) $r['status'], 'tx' => (string) $r['status'] === 'paid' ? (string) $r['payment_reference'] : ''];
        } catch (Throwable $e) { return null; }
    }

    /**
     * Settle automatic payouts from the sender's jobs (a listener's own, or the oldest 30 for everyone). Cheap; once per
     * request. A proven failure returns what was taken (Hearn Cash or Points), once.
     */
    public static function sync(int $uid = 0): void
    {
        static $done = [];
        if (isset($done[$uid]) || !hfHasDatabase()) return;
        $done[$uid] = true;
        try {
            $db = getHearnifyDB();
            $sql = "SELECT *, TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS age_s FROM hf_redemptions
                     WHERE method = 'TON' AND status = 'approved' AND admin_note LIKE ?" . ($uid > 0 ? ' AND user_id = ?' : '') . ' ORDER BY id LIMIT 30';
            $q = $db->prepare($sql);
            $q->execute($uid > 0 ? [self::MARK . '%', $uid] : [self::MARK . '%']);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (!$rows) return;
            if (!self::pald()) return;
            foreach ($rows as $r) {
                $job = \PaldEarn\TonJobService::get('hearnify', 'hf-' . $r['request_uuid']);
                if (!$job) {
                    // Marked but never queued (the process stopped in between): back to the operator after ten minutes.
                    if ((int) $r['age_s'] > 600) self::backToReview($db, $r, ['id' => 0, 'last_error' => 'it was never queued']);
                    continue;
                }
                if ($job['status'] === 'paid' && $job['tx_hash'] !== '') self::markPaid($db, $r, $job);
                elseif (in_array($job['status'], ['rejected_before_send', 'failed_confirmed'], true)) self::returnFunded($db, $r, $job);
                elseif ($job['status'] === 'cancelled') self::backToReview($db, $r, $job);
            }
        } catch (Throwable $e) { error_log('HearnTonPayout sync: ' . $e->getMessage()); }
        self::kickLater();
    }

    private static function approvedByOperator(array $r): bool
    {
        return str_starts_with((string) ($r['admin_note'] ?? ''), self::APPROVED);
    }

    private static function markPaid(PDO $db, array $r, array $job): void
    {
        $upd = $db->prepare("UPDATE hf_redemptions SET status = 'paid', paid_at = NOW(), payment_reference = ?, updated_at = NOW() WHERE id = ? AND status = 'approved'");
        $upd->execute([$job['tx_hash'], (int) $r['id']]);
        if ($upd->rowCount() !== 1) return;
        self::notify((int) $r['user_id'], 'tonpaid', '✅ <b>' . (self::approvedByOperator($r) ? 'Withdrawal paid' : 'Withdraw now paid') . '</b>' . "\n\n"
            . number_format($job['net_micro'] / 1e6, 2) . ' USDT arrived in your TON wallet ' . hfEscape((string) $r['payout_masked']) . '.'
            . "\nTransaction: <code>" . hfEscape(substr($job['tx_hash'], 0, 16)) . '…</code>');
    }

    /** The sender proved the payout never left (or bounced back): what was taken returns — Hearn Cash or Points — once. */
    private static function returnFunded(PDO $db, array $r, array $job): void
    {
        $points = false;
        $db->beginTransaction();
        try {
            $q = $db->prepare('SELECT * FROM hf_redemptions WHERE id = ? FOR UPDATE');
            $q->execute([(int) $r['id']]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row || (string) $row['status'] !== 'approved') { $db->commit(); return; }
            $ref = 'refund-' . $row['request_uuid'];
            if ((int) $row['points'] > 0) {
                // A Points cash-out: the Points return, exactly as an operator's decline returns them — once.
                $points = true;
                $seen = $db->prepare("SELECT id FROM hf_point_ledger WHERE user_id = ? AND event_type = 'redemption_refund' AND reference_id = ? LIMIT 1");
                $seen->execute([(int) $row['user_id'], $ref]);
                if ($seen->fetchColumn() === false) {
                    $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?')->execute([(int) $row['points'], (int) $row['user_id']]);
                    $db->prepare("INSERT INTO hf_point_ledger (user_id, direction, points, balance_after, event_type, reference_id, created_at)
                                  VALUES (?, 'credit', ?, (SELECT points_balance FROM hf_users WHERE id = ?), 'redemption_refund', ?, NOW())")
                       ->execute([(int) $row['user_id'], (int) $row['points'], (int) $row['user_id'], $ref]);
                }
            } else {
                HearnCashService::refundCashIn($db, $row, $ref);
            }
            $db->prepare("UPDATE hf_redemptions SET status = 'rejected', refund_reference = ?, admin_note = CONCAT(COALESCE(admin_note, ''), ?), updated_at = NOW() WHERE id = ?")
               ->execute([$ref, ' · not sent: ' . mb_substr((string) $job['last_error'], 0, 120), (int) $row['id']]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('HearnTonPayout return ' . $r['request_uuid'] . ': ' . $e->getMessage());
            return;
        }
        self::notify((int) $r['user_id'], 'tonreturn', '↩️ <b>' . (self::approvedByOperator($r) ? 'Your withdrawal could not be sent' : 'Withdraw now could not be sent') . '</b>' . "\n\n"
            . 'The TON network did not accept the payout to ' . hfEscape((string) $r['payout_masked']) . '. '
            . ($points ? 'Your points are back in your balance' : 'The amount is back in your Hearn Cash') . ' — check your TON address and try again.');
    }

    /**
     * The sender dropped the job without sending it (or it was never queued) while the payout is still approved — never
     * left hanging: it goes back to the operator, marked so this never picks it up again, for a hand payout. A Withdraw
     * now returns to payout review (pending); a payout the operator already approved stays approved. Nothing was sent.
     */
    private static function backToReview(PDO $db, array $r, array $job): void
    {
        $db->prepare("UPDATE hf_redemptions SET status = ?, admin_note = ?, updated_at = NOW() WHERE id = ? AND status = 'approved'")
           ->execute([self::approvedByOperator($r) ? 'approved' : 'pending',
                      'Manual payout — the automatic TON sender stopped (job #' . (int) $job['id'] . ': ' . mb_substr((string) $job['last_error'], 0, 120) . ')', (int) $r['id']]);
    }

    private static function notify(int $uid, string $kind, string $html): void
    {
        try {
            $q = getHearnifyDB()->prepare('SELECT telegram_id FROM hf_users WHERE id = ?');
            $q->execute([$uid]);
            StreakService::notify((int) $q->fetchColumn(), $uid, $kind, $html);
        } catch (Throwable $e) { error_log('HearnTonPayout notify: ' . $e->getMessage()); }
    }

    /**
     * Let the system sender take a step after this response has gone out (Pald Earn's own maintenance runs it only every
     * five minutes). At most once every 20 seconds across all listeners; Pald Earn's lock keeps it to one runner.
     */
    public static function kickLater(): void
    {
        static $armed = false;
        if ($armed) return;
        $armed = true;
        register_shutdown_function(static function (): void {
            try {
                $db = getHearnifyDB();
                if ($db->inTransaction()) return;
                $last = (int) $db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'ton_sender_kick'")->fetchColumn();
                if (time() - $last < 20) return;
                $db->prepare("INSERT INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at) VALUES ('ton_sender_kick', ?, 'int', NOW())
                              ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()")->execute([(string) time()]);
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
                if (!self::pald() || !\PaldEarn\TonJobService::live()) return;
                \PaldEarn\ObsidianService::payoutWork();
            } catch (Throwable $e) { error_log('HearnTonPayout kick: ' . $e->getMessage()); }
        });
    }
}
